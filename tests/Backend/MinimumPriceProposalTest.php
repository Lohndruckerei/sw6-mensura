<?php

declare(strict_types=1);

namespace Lohndruckerei\Mensura\Tests\Backend;

use Lohndruckerei\Mensura\Service\Calculation\MarginGuard;
use Lohndruckerei\Mensura\Service\Pricing\MinimumPriceProposal;
use PHPUnit\Framework\TestCase;

/**
 * Mindestpreis je Position (umg-30-5 Punkt 6): Vorschlag = MAX(bisher; Altshop 17,00 €; Mindest-EK ÷ 0,70).
 * Sollwerte: Comdatek-Mindest-EK kaschiert 15,00 → 21,43; Platten 12,50 → 17,86; Folien 8,50 → 17,00; DEV 12,50 → steigt.
 */
final class MinimumPriceProposalTest extends TestCase
{
    public function testRule(): void
    {
        self::assertSame(21.43, MarginGuard::minimumSuggestion(15.0, 12.5, 17.0, 30.0));
        self::assertSame(17.86, MarginGuard::minimumSuggestion(12.5, 12.5, 17.0, 30.0));
        self::assertSame(17.0, MarginGuard::minimumSuggestion(8.5, null, 17.0, 30.0));
        self::assertSame(25.0, MarginGuard::minimumSuggestion(12.5, 25.0, 17.0, 30.0), 'höherer Mindestpreis wird nicht gesenkt');
        self::assertSame(17.0, MarginGuard::minimumSuggestion(null, 12.5, 17.0, 30.0), 'ohne EK der Shop-Mindestpreis');
        self::assertSame(18.75, MarginGuard::minimumSuggestion(15.0, null, 17.0, 20.0), 'Zielmarge der Kalkulation');
    }

    public function testProposalPerMaterialAndCalculation(): void
    {
        $calculations = [
            ['id' => 'c1', 'technicalName' => 'cd-kaschiert', 'minimumPricePurchase' => 15.0, 'minimumPriceSale' => 20.0, 'marginMax' => null],
            ['id' => 'c2', 'technicalName' => 'aluverbund', 'minimumPricePurchase' => 12.5, 'minimumPriceSale' => 12.5, 'marginMax' => null],
            ['id' => 'c3', 'technicalName' => 'banner', 'minimumPricePurchase' => 7.15, 'minimumPriceSale' => 30.0, 'marginMax' => null],
        ];
        $materials = [
            // Lieferant nennt 8,50 € Mindestpreis → eigener Vorschlag am Material
            ['id' => 'm1', 'technicalName' => 'alu-3mm', 'minimumPricePurchase' => null, 'minimumPriceSale' => null, 'calculationIds' => ['c2']],
            // ohne eigene Werte → zählt die Kalkulation
            ['id' => 'm2', 'technicalName' => 'alu-4mm', 'minimumPricePurchase' => null, 'minimumPriceSale' => null, 'calculationIds' => ['c2']],
            ['id' => 'm3', 'technicalName' => 'kaschiert-alu', 'minimumPricePurchase' => null, 'minimumPriceSale' => null, 'calculationIds' => ['c1']],
        ];
        $rows = MinimumPriceProposal::propose($calculations, $materials, ['m1' => 8.5], 17.0, 30.0);
        $find = static function (string $target, string $id) use ($rows): array {
            foreach ($rows as $row) {
                if ($row['target'] === $target && $row['id'] === $id) {
                    return $row;
                }
            }
            self::fail("Zeile $target $id fehlt");
        };

        $alu3 = $find('material', 'm1');
        self::assertSame([8.5, 'supplier', 12.5, 17.0, true], [$alu3['minimumPurchase'], $alu3['purchaseSource'], $alu3['current'], $alu3['suggestion'], $alu3['raises']]);
        self::assertSame(17.86, $find('calculation', 'c2')['suggestion'], 'DEV 12,50 → Kalkulation aluverbund');
        self::assertSame(21.43, $find('calculation', 'c1')['suggestion'], 'kaschiert EK 15,00');
        $banner = $find('calculation', 'c3');
        self::assertSame(30.0, $banner['suggestion']);
        self::assertFalse($banner['raises'], 'über der Zielmarge: bleibt');
        self::assertCount(4, $rows);
    }
}
