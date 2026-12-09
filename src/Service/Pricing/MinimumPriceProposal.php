<?php

declare(strict_types=1);

namespace Lohndruckerei\Mensura\Service\Pricing;

use Lohndruckerei\Mensura\Service\Calculation\MarginGuard;

/**
 * Mindestpreis je Position einheitlich (umg-30-5 Punkt 6), reines PHP:
 *   Vorschlag Mindest-VK = MAX(bisheriger Mindest-VK; Mindestpreis je Position (Altshop 17,00 €); Mindest-EK ÷ (1 − Zielmarge))
 *
 * Wie in der Engine gilt der Wert des Materials vor dem der Kalkulation. Mindest-EK: Material, sonst ein übergebener
 * Mindestpreis des Lieferanten (optional, heute leer), sonst Kalkulation. Zielmarge: Kalkulation (`marginMax`),
 * sonst Einstellung. Ein Vorschlag senkt nie; gleiche Werte sind kein Vorschlag.
 *
 * Wohin geschrieben würde: an das Material, wenn es einen eigenen Mindest-EK oder Mindest-VK hat oder der Lieferant
 * einen Mindestpreis nennt (je Material verschieden, 6–15 €); sonst an die Kalkulation.
 */
final class MinimumPriceProposal
{
    /**
     * @param list<array<string, mixed>>        $calculations Felder `id`, `technicalName`, `minimumPricePurchase`, `minimumPriceSale`, `marginMax`
     * @param list<array<string, mixed>>        $materials    Felder `id`, `technicalName`, `minimumPricePurchase`, `minimumPriceSale`, `calculationIds`
     * @param array<string, float>              $supplierMinimum Material-ID → Mindestpreis je Position beim Lieferanten (EK)
     *
     * @return list<array<string, mixed>> je Ziel (Material oder Kalkulation) eine Zeile mit `target`, `id`, `technicalName`,
     *                                    `calculation`, `minimumPurchase`, `purchaseSource`, `current`, `suggestion`, `margin`
     */
    public static function propose(array $calculations, array $materials, array $supplierMinimum, float $positionMinimum, float $targetMargin): array
    {
        $byId = [];
        foreach ($calculations as $calculation) {
            $byId[(string) $calculation['id']] = $calculation;
        }
        $rows = [];
        $calculationTargets = [];
        foreach ($materials as $material) {
            $own = self::num($material['minimumPricePurchase'] ?? null) !== null || self::num($material['minimumPriceSale'] ?? null) !== null
                || isset($supplierMinimum[(string) $material['id']]);
            foreach ($material['calculationIds'] ?? [] as $calculationId) {
                $calculation = $byId[(string) $calculationId] ?? null;
                if ($calculation === null) {
                    continue;
                }
                if (!$own) {
                    $calculationTargets[(string) $calculationId] = true;
                    continue;
                }
                $purchase = self::num($material['minimumPricePurchase'] ?? null);
                $source = 'material';
                if ($purchase === null && isset($supplierMinimum[(string) $material['id']])) {
                    [$purchase, $source] = [$supplierMinimum[(string) $material['id']], 'supplier'];
                }
                if ($purchase === null) {
                    [$purchase, $source] = [self::num($calculation['minimumPricePurchase'] ?? null), 'calculation'];
                }
                $current = self::num($material['minimumPriceSale'] ?? null) ?? self::num($calculation['minimumPriceSale'] ?? null);
                $rows[] = self::row('material', $material, (string) $calculation['technicalName'], $purchase, $purchase === null ? null : $source, $current, $calculation, $positionMinimum, $targetMargin);
            }
        }
        foreach ($calculations as $calculation) {
            $hasMaterials = false;
            foreach ($materials as $material) {
                if (\in_array((string) $calculation['id'], array_map('strval', $material['calculationIds'] ?? []), true)) {
                    $hasMaterials = true;
                    break;
                }
            }
            if ($hasMaterials && !isset($calculationTargets[(string) $calculation['id']])) {
                continue;
            }
            $purchase = self::num($calculation['minimumPricePurchase'] ?? null);
            $rows[] = self::row('calculation', $calculation, (string) $calculation['technicalName'], $purchase, $purchase === null ? null : 'calculation', self::num($calculation['minimumPriceSale'] ?? null), $calculation, $positionMinimum, $targetMargin);
        }

        // ein Material in mehreren Kalkulationen: der höchste Vorschlag zählt
        $merged = [];
        foreach ($rows as $row) {
            $key = $row['target'] . '|' . $row['id'];
            if (!isset($merged[$key]) || $row['suggestion'] > $merged[$key]['suggestion']) {
                $merged[$key] = $row;
            }
        }

        return array_values($merged);
    }

    /**
     * @param array<string, mixed> $owner
     * @param array<string, mixed> $calculation
     *
     * @return array<string, mixed>
     */
    private static function row(string $target, array $owner, string $calculationName, ?float $purchase, ?string $source, ?float $current, array $calculation, float $positionMinimum, float $globalTarget): array
    {
        $targetMargin = MarginGuard::percent($calculation['marginMax'] ?? null) ?? $globalTarget;
        $suggestion = MarginGuard::minimumSuggestion($purchase, $current, $positionMinimum, $targetMargin);

        return [
            'target' => $target,
            'id' => (string) $owner['id'],
            'technicalName' => (string) $owner['technicalName'],
            'calculation' => $calculationName,
            'minimumPurchase' => $purchase,
            'purchaseSource' => $source,
            'current' => $current,
            'suggestion' => $suggestion,
            'raises' => $current === null || $suggestion > $current + 0.004,
            'targetMargin' => $targetMargin,
            'marginBefore' => MarginGuard::margin($purchase, $current),
            'marginAfter' => MarginGuard::margin($purchase, $suggestion),
        ];
    }

    private static function num(mixed $value): ?float
    {
        return is_numeric($value) ? (float) $value : null;
    }
}
