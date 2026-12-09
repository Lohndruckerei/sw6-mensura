<?php

declare(strict_types=1);

namespace Lohndruckerei\Mensura\Service\PurchasePrice;

use Lohndruckerei\Mensura\Service\Calculation\MarginGuard;
use Lohndruckerei\Mensura\Service\Calculation\Tiers;

/**
 * EK-Abgleich mit dem Lieferanten (umg-30-5 Punkt 5, INTEGRATION.md Abschnitt 10), reines PHP ohne Datenbank.
 *
 * Ein Lieferantenpreis („Stand“) je Material hat diese Form:
 *   { "minimumPosition": 8.50 | null, "tiers": { "1": 17.50, "5": 17.50, "20": 17.50, "50": 17.50 } }
 * - `minimumPosition` = Preis einer Position 100 × 100 mm × 1 (Mindestpreis je Position beim Lieferanten)
 * - `tiers` = EK €/m² bei 1, 5, 20 und 50 m² Gesamtfläche (Grundausführung ohne Optionen)
 *
 * Verglichen wird (1) mit dem letzten gespeicherten Stand (hat sich beim Lieferanten etwas geändert?) und (2) mit dem
 * gepflegten EK des Materials (`pricePurchase`, EK-Staffel, `minimumPricePurchase`; stimmt Mensura noch?).
 * Gemeldet wird jede Abweichung ab einem Cent. Alles hier enthält EK: nur mit `ld_mensura.purchase` (KONZEPT 3b).
 */
final class PurchasePriceCheck
{
    /** Gesamtflächen in m², an denen der Lieferant gefragt bzw. verglichen wird */
    public const LEVELS = ['1' => 1.0, '5' => 5.0, '20' => 20.0, '50' => 50.0];

    /** Kleinste gemeldete Abweichung in EUR */
    public const TOLERANCE = 0.005;

    /**
     * Probeanfragen an den Lieferanten (Endformat mm, Stück): eine kleinste Position und je Stufe n × 1 m².
     *
     * @return list<array{key: string, width: int, height: int, quantity: int}>
     */
    public static function probes(): array
    {
        $probes = [['key' => 'min', 'width' => 100, 'height' => 100, 'quantity' => 1]];
        foreach (self::LEVELS as $key => $area) {
            $probes[] = ['key' => (string) $key, 'width' => 1000, 'height' => 1000, 'quantity' => (int) $area];
        }

        return $probes;
    }

    /**
     * Stand aus den Antworten auf die Probeanfragen: Gesamtpreis ÷ (Fläche × Stück) = €/m².
     *
     * @param array<string, float> $prices Probe-Schlüssel → Nettopreis gesamt
     *
     * @return array{minimumPosition: ?float, tiers: array<string, float>}|null null = keine verwertbare Antwort
     */
    public static function fromProbes(array $prices): ?array
    {
        $state = ['minimumPosition' => null, 'tiers' => []];
        foreach (self::probes() as $probe) {
            $price = $prices[$probe['key']] ?? null;
            if (!is_numeric($price) || (float) $price <= 0) {
                continue;
            }
            if ($probe['key'] === 'min') {
                $state['minimumPosition'] = round((float) $price, 2);
                continue;
            }
            $area = $probe['width'] * $probe['height'] / 1e6 * $probe['quantity'];
            $state['tiers'][$probe['key']] = round((float) $price / $area, 2);
        }

        return self::normalize($state);
    }

    /**
     * Stand aus einer Zeile der Preisliste (TSV wie `comdatek-ek-folien-platten-*.tsv`): `min_pos`, `m2_1`, `m2_5`, …
     *
     * @param array<string, string> $row
     *
     * @return array{minimumPosition: ?float, tiers: array<string, float>}|null
     */
    public static function fromListRow(array $row): ?array
    {
        $state = ['minimumPosition' => self::number($row['min_pos'] ?? null), 'tiers' => []];
        foreach (array_keys(self::LEVELS) as $key) {
            $value = self::number($row['m2_' . $key] ?? null);
            if ($value !== null) {
                $state['tiers'][(string) $key] = $value;
            }
        }

        return self::normalize($state);
    }

    /**
     * Gepflegter EK des Materials an denselben Stellen (Material-EK-Staffel, sonst Grund-EK).
     *
     * @param array<string, mixed> $material Felder `pricePurchase`, `minimumPricePurchase`, `tiers`, `tierBasis`
     *
     * @return array{minimumPosition: ?float, tiers: array<string, float>}
     */
    public static function fromMaterial(array $material): array
    {
        $base = is_numeric($material['pricePurchase'] ?? null) ? (float) $material['pricePurchase'] : null;
        $tier = Tiers::forSide($material['tiers'] ?? null, \is_string($material['tierBasis'] ?? null) ? $material['tierBasis'] : null, 'purchase');
        $state = [
            'minimumPosition' => is_numeric($material['minimumPricePurchase'] ?? null) ? round((float) $material['minimumPricePurchase'], 2) : null,
            'tiers' => [],
        ];
        foreach (self::LEVELS as $key => $area) {
            // nur Staffeln nach Gesamtfläche (wie beim Lieferanten); andere Basis: an jeder Stelle der Grund-EK
            $rate = MarginGuard::rateAt($base, $tier !== null && $tier['basis'] === 'total_area' ? $tier : null, $area);
            if ($rate !== null) {
                $state['tiers'][(string) $key] = round($rate, 2);
            }
        }

        return $state;
    }

    /**
     * Abweichungen zwischen zwei Ständen, Stelle für Stelle (`min`, `1`, `5`, `20`, `50`).
     * Fehlt eine Stelle auf einer Seite, wird sie nicht gemeldet.
     *
     * @param array{minimumPosition: ?float, tiers: array<string, float>}|null $before
     * @param array{minimumPosition: ?float, tiers: array<string, float>}      $after
     *
     * @return list<array{level: string, before: float, after: float, diff: float, percent: ?float}>
     */
    public static function diff(?array $before, array $after): array
    {
        if ($before === null) {
            return [];
        }
        $pairs = ['min' => [$before['minimumPosition'] ?? null, $after['minimumPosition'] ?? null]];
        foreach (array_keys(self::LEVELS) as $key) {
            $pairs[(string) $key] = [$before['tiers'][(string) $key] ?? null, $after['tiers'][(string) $key] ?? null];
        }
        $changes = [];
        foreach ($pairs as $level => [$old, $new]) {
            if ($old === null || $new === null || abs($new - $old) < self::TOLERANCE) {
                continue;
            }
            $changes[] = [
                'level' => (string) $level,
                'before' => $old,
                'after' => $new,
                'diff' => round($new - $old, 2),
                'percent' => $old > 0 ? round(($new - $old) / $old * 100, 1) : null,
            ];
        }

        return $changes;
    }

    /**
     * Ein Material im Lauf: Vergleich mit dem letzten Stand und mit dem gepflegten EK.
     *
     * @param array<string, mixed>                                              $material
     * @param array{minimumPosition: ?float, tiers: array<string, float>}|null $previous letzter gespeicherter Stand
     * @param array{minimumPosition: ?float, tiers: array<string, float>}      $current  Stand des Lieferanten jetzt
     *
     * @return array{status: string, sinceLastRun: list<array<string, mixed>>, againstMensura: list<array<string, mixed>>}
     *         status: `new` (erster Stand), `changed` (Lieferant hat geändert), `unchanged`
     */
    public static function compare(array $material, ?array $previous, array $current): array
    {
        $sinceLastRun = self::diff($previous, $current);

        return [
            'status' => $previous === null ? 'new' : ($sinceLastRun === [] ? 'unchanged' : 'changed'),
            'sinceLastRun' => $sinceLastRun,
            'againstMensura' => self::diff(self::fromMaterial($material), $current),
        ];
    }

    /**
     * Übernahme in die EK-Felder des Materials (nur auf ausdrücklichen Wunsch): Grund-EK = Satz bei 1 m²,
     * EK-Staffel nach Gesamtfläche mit den Stufen des Lieferanten, Mindest-EK je Position. VK bleibt unberührt.
     *
     * @param array<string, mixed>                                         $material
     * @param array{minimumPosition: ?float, tiers: array<string, float>} $current
     *
     * @return array<string, mixed> nur die zu schreibenden Felder (leer = nichts zu tun)
     */
    public static function takeOver(array $material, array $current): array
    {
        $update = [];
        if ($current['minimumPosition'] !== null) {
            $update['minimumPricePurchase'] = $current['minimumPosition'];
        }
        if ($current['tiers'] !== []) {
            $steps = [];
            $last = null;
            foreach ($current['tiers'] as $key => $rate) {
                if ($rate === $last) {
                    continue;
                }
                // die erste Stufe gilt ab 0 m² (wie bei Comdatek: unter 1 m² der Satz von 1 m²)
                $steps[] = ['from' => $steps === [] ? 0.0 : (float) $key, 'price' => $rate];
                $last = $rate;
            }
            $update['pricePurchase'] = $steps[0]['price'];
            $tiers = \is_array($material['tiers'] ?? null) ? $material['tiers'] : [];
            if ($tiers !== [] && array_is_list($tiers)) {
                // altes Staffelformat (EK und VK in einer Liste): nicht umbauen, nur Grund- und Mindest-EK
                $tiers = null;
            } elseif (\count($steps) > 1) {
                $tiers['purchase'] = ['basis' => 'total_area', 'steps' => $steps];
            } else {
                unset($tiers['purchase']);
            }
            if ($tiers !== null) {
                $update['tiers'] = $tiers === [] ? null : $tiers;
            }
        }
        $before = self::fromMaterial($material);
        $after = self::fromMaterial(array_merge($material, $update));

        return self::diff($before, $after) === [] && ($before['minimumPosition'] === $after['minimumPosition']) ? [] : $update;
    }

    /**
     * @param array{minimumPosition: ?float, tiers: array<string, float>} $state
     *
     * @return array{minimumPosition: ?float, tiers: array<string, float>}|null
     */
    private static function normalize(array $state): ?array
    {
        return $state['minimumPosition'] === null && $state['tiers'] === [] ? null : $state;
    }

    private static function number(mixed $value): ?float
    {
        if (\is_string($value)) {
            $value = str_replace(',', '.', trim($value));
        }
        if (!is_numeric($value) || (float) $value <= 0) {
            return null;
        }

        return round((float) $value, 2);
    }
}
