<?php

declare(strict_types=1);

namespace Lohndruckerei\Mensura\Tests\Backend;

use Lohndruckerei\Mensura\Service\PurchasePrice\PriceListFile;
use Lohndruckerei\Mensura\Service\PurchasePrice\PurchasePriceCheck;
use PHPUnit\Framework\TestCase;

/**
 * EK-Abgleich mit dem Lieferanten (umg-30-5 Punkt 5, INTEGRATION.md Abschnitt 10). Werte aus der Comdatek-Liste vom
 * 07.12.2026 (`fragenkatalog/sortiment/quellen/comdatek-ek-folien-platten-2026-12-07.tsv`): Polystyrol 1 mm P126/M66
 * 15,10/12,10/10,10/8,10 €/m², Aluverbund 3 mm P124/M29 29,50 €/m² ohne Staffel.
 */
final class PurchasePriceCheckTest extends TestCase
{
    private const LIST = "# Kommentar\ncode\tmaterial\tmin_pos\tm2_1\tm2_5\tm2_20\tm2_50\tmax\n"
        . "P126/M66\tPolystyrol 1 mm\t6,00\t15.10\t12.10\t10.10\t8.10\t1000x2000\n"
        . "p124 / m29\tAlu 3 mm\t12.5\t29.5\t29.5\t29.5\t29.5\t1500x3050\n"
        . "P999\tohne Preis\t\t\t\t\t\t\n";

    public function testPriceListIsParsedWithCommaAndCodeNormalized(): void
    {
        $parsed = PriceListFile::parse(self::LIST);
        self::assertSame(['P126/M66', 'P124/M29'], array_keys($parsed['prices']));
        self::assertSame(6.0, $parsed['prices']['P126/M66']['minimumPosition']);
        self::assertSame([1 => 15.1, 5 => 12.1, 20 => 10.1, 50 => 8.1], $parsed['prices']['P126/M66']['tiers']);
        self::assertCount(1, $parsed['errors'], 'Zeile ohne Preis wird gemeldet');
    }

    public function testProbesGiveRatePerSquareMetre(): void
    {
        // Antwort des Preisrechners: Gesamtpreis je Probe → €/m²
        $state = PurchasePriceCheck::fromProbes(['min' => 6.0, '1' => 15.1, '5' => 60.5, '20' => 202.0, '50' => 405.0]);
        self::assertSame(['minimumPosition' => 6.0, 'tiers' => [1 => 15.1, 5 => 12.1, 20 => 10.1, 50 => 8.1]], $state);
        self::assertNull(PurchasePriceCheck::fromProbes([]), 'keine Antwort');
        self::assertSame('min', PurchasePriceCheck::probes()[0]['key']);
        self::assertSame(['width' => 1000, 'height' => 1000, 'quantity' => 20], array_diff_key(PurchasePriceCheck::probes()[3], ['key' => 1]));
    }

    public function testCompareWithMensuraTiersAndLastRun(): void
    {
        $current = PriceListFile::parse(self::LIST)['prices']['P126/M66'];
        // DEV ps-100: EK-Staffel 0/2/10/25/50 m² → 15,10/12,10/10,10/9,10/8,10; Mindest-EK fehlt
        $material = ['pricePurchase' => 15.1, 'minimumPricePurchase' => null, 'tierBasis' => null, 'tiers' => [
            'purchase' => ['basis' => 'total_area', 'steps' => [
                ['from' => 0, 'price' => 15.1], ['from' => 2, 'price' => 12.1], ['from' => 10, 'price' => 10.1], ['from' => 25, 'price' => 9.1], ['from' => 50, 'price' => 8.1],
            ]],
        ]];
        $first = PurchasePriceCheck::compare($material, null, $current);
        self::assertSame('new', $first['status']);
        self::assertSame([], $first['sinceLastRun']);
        self::assertSame([], $first['againstMensura'], 'gleich an den Stellen 1/5/20/50 m²; fehlender Mindest-EK wird nicht gemeldet');

        // Lieferant erhöht 5 m² auf 12,60
        $raised = $current;
        $raised['tiers'][5] = 12.6;
        $second = PurchasePriceCheck::compare($material, $current, $raised);
        self::assertSame('changed', $second['status']);
        self::assertSame([['level' => '5', 'before' => 12.1, 'after' => 12.6, 'diff' => 0.5, 'percent' => 4.1]], $second['sinceLastRun']);
        self::assertSame('5', $second['againstMensura'][0]['level']);

        self::assertSame('unchanged', PurchasePriceCheck::compare($material, $current, $current)['status']);
    }

    public function testCompareWithoutTiersUsesBasePurchasePrice(): void
    {
        // Aluverbund: Mensura EK 29,50 ohne Staffel, aber EK-Staffel nach Stück zählt nicht (andere Basis)
        $material = ['pricePurchase' => 29.5, 'minimumPricePurchase' => 12.5, 'tiers' => ['purchase' => ['basis' => 'quantity', 'steps' => [['from' => 0, 'price' => 1.0]]]]];
        $state = ['minimumPosition' => 12.5, 'tiers' => [1 => 29.5, 5 => 29.5, 20 => 29.5, 50 => 29.5]];
        self::assertSame([], PurchasePriceCheck::compare($material, null, $state)['againstMensura']);
        $state['minimumPosition'] = 15.0;
        self::assertSame([['level' => 'min', 'before' => 12.5, 'after' => 15.0, 'diff' => 2.5, 'percent' => 20.0]], PurchasePriceCheck::compare($material, null, $state)['againstMensura']);
    }

    public function testTakeOverSetsOnlyPurchaseFieldsAndKeepsSaleTiers(): void
    {
        $saleTier = ['basis' => 'total_area', 'steps' => [['from' => 0, 'price' => 16.53]]];
        $material = ['pricePurchase' => 14.0, 'minimumPricePurchase' => null, 'priceSale' => 16.53, 'tiers' => ['sale' => $saleTier]];
        $current = ['minimumPosition' => 6.0, 'tiers' => [1 => 15.1, 5 => 12.1, 20 => 10.1, 50 => 10.1]];
        $update = PurchasePriceCheck::takeOver($material, $current);
        self::assertSame(15.1, $update['pricePurchase']);
        self::assertSame(6.0, $update['minimumPricePurchase']);
        self::assertSame($saleTier, $update['tiers']['sale'], 'VK-Staffel bleibt');
        self::assertSame([['from' => 0.0, 'price' => 15.1], ['from' => 5.0, 'price' => 12.1], ['from' => 20.0, 'price' => 10.1]], $update['tiers']['purchase']['steps']);
        self::assertArrayNotHasKey('priceSale', $update);

        // schon gleich → nichts zu tun
        self::assertSame([], PurchasePriceCheck::takeOver(array_merge($material, $update), $current));

        // ohne Staffel beim Lieferanten: EK-Staffel entfällt, nur Grund-EK
        $flat = PurchasePriceCheck::takeOver(['pricePurchase' => 28.0, 'tiers' => ['purchase' => $saleTier]], ['minimumPosition' => null, 'tiers' => [1 => 29.5, 5 => 29.5]]);
        self::assertSame(['pricePurchase' => 29.5, 'tiers' => null], $flat);

        // altes Staffelformat wird nicht umgebaut
        $legacy = PurchasePriceCheck::takeOver(['pricePurchase' => 28.0, 'tiers' => [['from' => 10, 'purchase' => 1.0, 'sale' => 2.0]]], ['minimumPosition' => null, 'tiers' => [1 => 29.5, 5 => 25.0]]);
        self::assertSame(['pricePurchase' => 29.5], $legacy);
    }
}
