<?php

declare(strict_types=1);

namespace Lohndruckerei\Mensura\Service\Pricing;

use Lohndruckerei\Mensura\Service\Calculation\MarginGuard;

/**
 * Optionen je m² statt pauschal (umg-30-5 Punkt 7), reines PHP. Comdatek rechnet Laminat, UV-Lack, 4/4-Druck und
 * Konturschnitt je m². Ein pauschaler VK (je Position, Stück oder Motiv) verliert dann bei großen Flächen Geld und ist
 * bei kleinen zu teuer.
 *
 * Geprüft wird jede Zuordnung Kalkulation × Optionswert (× Material):
 * - `flat_sale`: EK hat einen Anteil je m² (`per_area`, `per_area_net`), der VK aber keinen, nur pauschale Anteile.
 *   Vorschlag: VK je m² = EK je m² ÷ (1 − Zielmarge) (MarginGuard::suggestion), pauschale VK-Anteile ohne eigenen
 *   EK entfallen. Pauschale Anteile mit eigenem EK (z. B. Kontur 0,50 € je Stück Rüstkosten) bleiben.
 * - `missing_purchase`: Optionswert der Schwerpunkt-Optionen (Laminat, UV-Lack, 4/4, Kontur) mit pauschalem VK und
 *   ganz ohne EK. Kein Vorschlag (EK je m² fehlt), nur der Hinweis „EK je m² eintragen“.
 * Ein VK je m², der schon da ist, wird nie gesenkt (MAX mit dem Vorschlag); daher meldet die Prüfung ihn nicht.
 */
final class OptionAreaPriceAudit
{
    public const AREA_TYPES = ['per_area', 'per_area_net'];
    public const FLAT_TYPES = ['per_order', 'per_piece', 'per_motif'];
    /** Schwerpunkt aus umg-30-5 Punkt 7 (technische Namen von Gruppe oder Wert) */
    public const FOCUS = '/lamin|uv|lack|4-4|beidseit|kontur/i';

    /**
     * @param list<array<string, mixed>> $assignments Felder `id`, `calculation`, `material`, `group`, `value`, `priceComponents`, `marginMax`
     *
     * @return list<array<string, mixed>> Befunde mit `kind`, `before`, `after` (Preisanteile) und Kennzahlen
     */
    public static function audit(array $assignments, float $targetMargin): array
    {
        $findings = [];
        foreach ($assignments as $assignment) {
            $components = \is_array($assignment['priceComponents'] ?? null) ? array_values(array_filter($assignment['priceComponents'], 'is_array')) : [];
            if ($components === []) {
                continue;
            }
            $purchaseArea = self::sum($components, self::AREA_TYPES, 'purchase');
            $saleArea = self::sum($components, self::AREA_TYPES, 'sale');
            $saleFlat = self::sum($components, self::FLAT_TYPES, 'sale');
            $purchaseAny = self::sum($components, array_merge(self::AREA_TYPES, self::FLAT_TYPES), 'purchase');
            $base = [
                'id' => (string) $assignment['id'],
                'calculation' => (string) ($assignment['calculation'] ?? ''),
                'material' => (string) ($assignment['material'] ?? ''),
                'group' => (string) ($assignment['group'] ?? ''),
                'value' => (string) ($assignment['value'] ?? ''),
                'before' => $components,
            ];
            if ($purchaseArea > 0 && $saleArea <= 0 && $saleFlat > 0) {
                $target = MarginGuard::percent($assignment['marginMax'] ?? null) ?? $targetMargin;
                $saleRate = (float) MarginGuard::suggestion($purchaseArea, null, $target);
                $findings[] = $base + [
                    'kind' => 'flat_sale',
                    'purchasePerSqm' => round($purchaseArea, 2),
                    'flatSale' => round($saleFlat, 2),
                    'salePerSqm' => $saleRate,
                    'targetMargin' => $target,
                    // ab dieser Fläche (m² je Position) bringt der Vorschlag mehr als der bisherige Pauschalbetrag
                    'breakEvenSqm' => $saleRate > 0 ? round($saleFlat / $saleRate, 2) : null,
                    'after' => self::convert($components, $saleRate),
                ];
                continue;
            }
            if ($purchaseAny <= 0 && $saleArea <= 0 && $saleFlat > 0
                && preg_match(self::FOCUS, $base['group'] . ' ' . $base['value']) === 1) {
                $findings[] = $base + ['kind' => 'missing_purchase', 'flatSale' => round($saleFlat, 2), 'after' => null];
            }
        }

        return $findings;
    }

    /**
     * Neuer Satz Preisanteile: VK des ersten Anteils je m² = Vorschlag; pauschale VK-Anteile ohne EK entfallen
     * (Anteil mit EK behält EK und VK). Andere Anteile (Bohrung, Prozent, Faktor …) bleiben, wie sie sind.
     *
     * @param list<array<string, mixed>> $components
     *
     * @return list<array<string, mixed>>
     */
    public static function convert(array $components, float $salePerSqm): array
    {
        $result = [];
        $set = false;
        foreach ($components as $component) {
            $type = (string) ($component['type'] ?? '');
            if (\in_array($type, self::AREA_TYPES, true) && !$set && is_numeric($component['purchase'] ?? null) && (float) $component['purchase'] > 0) {
                $component['sale'] = $salePerSqm;
                $set = true;
            } elseif (\in_array($type, self::FLAT_TYPES, true) && is_numeric($component['sale'] ?? null)
                && !(is_numeric($component['purchase'] ?? null) && (float) $component['purchase'] > 0)) {
                continue;
            }
            $result[] = $component;
        }

        return $result;
    }

    /**
     * @param list<array<string, mixed>> $components
     * @param list<string>               $types
     */
    private static function sum(array $components, array $types, string $side): float
    {
        $sum = 0.0;
        foreach ($components as $component) {
            if (\in_array($component['type'] ?? null, $types, true) && is_numeric($component[$side] ?? null)) {
                $sum += (float) $component[$side];
            }
        }

        return $sum;
    }
}
