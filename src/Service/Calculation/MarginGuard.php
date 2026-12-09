<?php

declare(strict_types=1);

namespace Lohndruckerei\Mensura\Service\Calculation;

/**
 * Margenschutz (KONZEPT 3.5a): Schwellen, Untergrenze für Kundengruppen-Sätze und Prüfung je Staffelstufe.
 *
 * - Marge = (VK − EK) ÷ VK. Ohne EK (null oder ≤ 0) gibt es weder Ampel noch Untergrenze.
 * - Ampel: rot < Mindestmarge, gelb < Zielmarge, grün ≥ Zielmarge.
 * - Schwellen: Kalkulation (`marginMin` = Mindestmarge, `marginMax` = Zielmarge) vor Plugin-Einstellung
 *   (`minMargin`, `targetMargin`), leer = global.
 * - Untergrenze (nur Kundengruppen-Sätze, KONZEPT 2c): EK ÷ (1 − Mindestmarge) derselben Stufe. Wirkt nur mit der
 *   Plugin-Einstellung `minMarginFloorActive` (Vorgabe aus); aus = Ampel und Rechenweg zeigen nur, wo sie greifen würde.
 * - VK-Vorschlag: MAX(bisheriger VK; EK ÷ (1 − Zielmarge)), auf Cent gerundet; aufgerundet, wenn die Zielmarge sonst
 *   verfehlt würde. Ampel und Vorschlag rechnen wie der Admin (margin.js), Marge auf eine Nachkommastelle.
 *
 * Alles hier enthält EK-Werte und gehört nur in den Admin-Rechenweg mit EK-Recht (KONZEPT 3b),
 * nie in Store-API, Payload, Hinweise oder Bestell-Schnappschuss.
 */
final class MarginGuard
{
    public const DEFAULT_MIN_MARGIN = 25.0;
    public const DEFAULT_TARGET_MARGIN = 30.0;
    /** Mindestpreis je Position für Vorschläge (Plugin-Einstellung `positionMinimumSale`, Altshop 17,00 €, umg-30-5 Punkt 6) */
    public const DEFAULT_POSITION_MINIMUM_SALE = 17.0;

    public const RED = 'red';
    public const YELLOW = 'yellow';
    public const GREEN = 'green';

    /** Prozentwert 0 ≤ x < 100, sonst null (leer, ungültig). */
    public static function percent(mixed $value): ?float
    {
        if ($value === null || $value === '' || !is_numeric($value)) {
            return null;
        }
        $value = (float) $value;

        return $value >= 0 && $value < 100 ? $value : null;
    }

    /**
     * Schwellen der Kalkulation, sonst global.
     *
     * @param array<string, mixed> $calculation
     *
     * @return array{minMargin: float, targetMargin: float, minSource: string, targetSource: string}
     */
    public static function thresholds(array $calculation, CalculationContext $context): array
    {
        $min = self::percent($calculation['marginMin'] ?? null);
        $target = self::percent($calculation['marginMax'] ?? null);

        return [
            'minMargin' => $min ?? $context->minMargin,
            'targetMargin' => $target ?? $context->targetMargin,
            'minSource' => $min !== null ? 'calculation' : 'global',
            'targetSource' => $target !== null ? 'calculation' : 'global',
        ];
    }

    /** Untergrenze EK ÷ (1 − Marge); null ohne EK. */
    public static function floor(?float $purchase, float $marginPercent): ?float
    {
        if ($purchase === null || $purchase <= 0 || $marginPercent >= 100) {
            return null;
        }

        return $purchase / (1 - $marginPercent / 100);
    }

    /** Marge % auf den VK; null ohne EK oder ohne VK. */
    public static function margin(?float $purchase, ?float $sale): ?float
    {
        if ($purchase === null || $sale === null || $purchase <= 0 || $sale <= 0) {
            return null;
        }

        return ($sale - $purchase) / $sale * 100;
    }

    /**
     * Ampel zur Marge; null ohne Marge. Verglichen wird wie im Admin (margin.js `marginState`) die angezeigte Marge
     * auf eine Nachkommastelle, damit ein übernommener Vorschlag (38,57 bei EK 27,00 = 29,997 %) grün ist.
     */
    public static function state(?float $margin, float $minMargin, float $targetMargin): ?string
    {
        if ($margin === null) {
            return null;
        }
        // wie Math.round in JS (halbe Stelle Richtung +∞), nicht PHP round (vom Nullpunkt weg)
        $shown = floor($margin * 10 + 0.5) / 10;
        if ($shown < $minMargin) {
            return self::RED;
        }

        return $shown < $targetMargin ? self::YELLOW : self::GREEN;
    }

    /**
     * VK-Vorschlag MAX(VK; EK ÷ (1 − Zielmarge)) auf Cent; null ohne EK. Wie im Admin (margin.js `suggestSale`):
     * fiele die Marge kaufmännisch gerundet unter die Zielmarge (kleine Beträge: EK 0,10 → 0,14 = 28,6 %), wird auf
     * den Cent aufgerundet (0,15).
     */
    public static function suggestion(?float $purchase, ?float $sale, float $targetMargin): ?float
    {
        $floor = self::floor($purchase, $targetMargin);
        if ($floor === null) {
            return null;
        }
        $rounded = round($floor, 2);
        if (self::state(self::margin($purchase, $rounded), $targetMargin, $targetMargin) !== self::GREEN) {
            $rounded = ceil($floor * 100 - 1e-9) / 100;
        }

        return round(max($sale ?? 0.0, $rounded), 2);
    }

    /**
     * Vorschlag Mindest-VK je Position (umg-30-5 Punkt 6): MAX(bisheriger Mindest-VK; Mindestpreis je Position;
     * Mindest-EK ÷ (1 − Zielmarge)). Der bisherige Wert wird nie gesenkt. Ohne Mindest-EK zählt nur der Shop-Mindestpreis.
     * Beispiel (Zielmarge 30 %, 17,00 €): Mindest-EK 15,00 → 21,43; 12,50 → 17,86; 8,50 → 17,00; bisher 25,00 → 25,00.
     */
    public static function minimumSuggestion(?float $minimumPurchase, ?float $minimumSale, float $positionMinimum, float $targetMargin): float
    {
        $fromPurchase = $minimumPurchase !== null && $minimumPurchase > 0 ? self::suggestion($minimumPurchase, null, $targetMargin) : null;

        return round(max($minimumSale ?? 0.0, $positionMinimum, $fromPurchase ?? 0.0), 2);
    }

    /**
     * Satz je Einheit an einer Stelle des Messwerts: Stufe mit `price` ersetzt, Stufe mit `discount` mindert den Grundsatz.
     *
     * @param array{basis: string, steps: list<array{from: float, price?: float, discount?: float}>}|null $tier
     */
    public static function rateAt(?float $base, ?array $tier, float $measure): ?float
    {
        $step = $tier !== null ? Tiers::pick($tier, $measure) : null;
        if ($step !== null && isset($step['price'])) {
            return $step['price'];
        }
        if ($base === null) {
            return null;
        }

        return $step !== null && isset($step['discount']) ? $base * (1 - $step['discount'] / 100) : $base;
    }

    /**
     * Prüfung je Staffelstufe über die Vereinigung der EK- und VK-Stufen (KONZEPT 3.5a Punkt 3).
     *
     * @param array{basis: string, steps: list<array{from: float, price?: float, discount?: float}>}|null $purchaseTier
     * @param array{basis: string, steps: list<array{from: float, price?: float, discount?: float}>}|null $saleTier
     * @param array{rate: ?float, fallback: ?float, tier: array{basis: string, steps: list<array<string, float>>}|null}|null $group
     *        Kundengruppe: `rate` = Gruppen-`priceSale` (oder null), `fallback` = Basis-VK je Einheit, `tier` = Gruppenstaffel
     *        der Ebene; null = keine Gruppenstaffel
     * @param array{minMargin: float, targetMargin: float}                                                $thresholds
     *
     * @return array<string, mixed>
     */
    public static function tierCheck(?float $purchaseRate, ?array $purchaseTier, ?float $saleRate, ?array $saleTier, ?array $group, array $thresholds, ?float $currentMeasure): array
    {
        $min = $thresholds['minMargin'];
        $target = $thresholds['targetMargin'];
        $bases = array_filter([
            'purchase' => $purchaseTier['basis'] ?? null,
            'sale' => $saleTier['basis'] ?? null,
            'customerGroup' => $group['tier']['basis'] ?? null,
        ]);
        $basis = $bases['purchase'] ?? $bases['sale'] ?? $bases['customerGroup'] ?? 'none';
        $mismatch = \count(array_unique($bases)) > 1 ? $bases : null;

        $check = [
            'basis' => $basis,
            // EK und VK (bzw. Gruppe) mit verschiedener Basis: Stufen nicht vergleichbar, Prüfung nur für die Konfiguration
            'basisMismatch' => $mismatch,
            'tiers' => [],
        ];
        $row = static function (float $from, float $measure) use ($purchaseRate, $purchaseTier, $saleRate, $saleTier, $group, $min, $target): array {
            $purchase = self::rateAt($purchaseRate, $purchaseTier, $measure);
            $sale = self::rateAt($saleRate, $saleTier, $measure);
            $margin = self::margin($purchase, $sale);
            $line = [
                'from' => $from,
                'purchase' => $purchase !== null ? round($purchase, 4) : null,
                'sale' => $sale !== null ? round($sale, 4) : null,
                'marginPercent' => $margin !== null ? round($margin, 1) : null,
                'state' => self::state($margin, $min, $target),
                'suggestion' => self::suggestion($purchase, $sale, $target),
            ];
            if ($group !== null) {
                // wie die Engine: Stufen-`price` oder Gruppen-`priceSale` (ggf. mit Rabattstufe) = Satz der Gruppe;
                // nur ein Rabatt auf den Basis-VK ist kein Gruppensatz, dort wirkt keine Untergrenze
                $step = $group['tier'] !== null ? Tiers::pick($group['tier'], $measure) : null;
                $fromGroup = ($step !== null && isset($step['price'])) || $group['rate'] !== null;
                $groupRate = self::rateAt($group['rate'] ?? $group['fallback'], $group['tier'], $measure);
                $floor = $fromGroup ? self::floor($purchase, $min) : null;
                $groupMargin = self::margin($purchase, $groupRate);
                $line['customerGroup'] = [
                    'sale' => $groupRate !== null ? round($groupRate, 4) : null,
                    'marginPercent' => $groupMargin !== null ? round($groupMargin, 1) : null,
                    'state' => self::state($groupMargin, $min, $target),
                    'floor' => $floor !== null ? round($floor, 4) : null,
                    // Gruppensatz liegt unter der Untergrenze; angehoben wird nur bei `floorActive` (minMarginFloorActive)
                    'floorApplies' => $floor !== null && $groupRate !== null && $groupRate < $floor - 1e-9,
                ];
            }

            return $line;
        };

        if ($mismatch !== null) {
            if ($currentMeasure !== null) {
                $check['tiers'][] = ['current' => true] + $row($currentMeasure, $currentMeasure);
            }

            return $check;
        }

        $froms = [0.0];
        foreach ([$purchaseTier, $saleTier, $group['tier'] ?? null] as $tier) {
            foreach ($tier['steps'] ?? [] as $step) {
                $froms[] = (float) $step['from'];
            }
        }
        $froms = array_values(array_unique(array_map(static fn (float $f) => round($f, 6), $froms)));
        sort($froms);
        $current = null;
        foreach ($froms as $from) {
            if ($currentMeasure !== null && $from <= $currentMeasure + 1e-9) {
                $current = $from;
            }
        }
        foreach ($froms as $from) {
            $line = $row($from, $from);
            // Stufe 0 nur, wenn darunter überhaupt ein Satz gilt (sonst beginnt die Staffel erst ab der ersten Stufe)
            if ($from === 0.0 && \count($froms) > 1 && $line['purchase'] === null && $line['sale'] === null) {
                continue;
            }
            $check['tiers'][] = ['current' => $basis === 'none' || $from === $current] + $line;
        }

        return $check;
    }
}
