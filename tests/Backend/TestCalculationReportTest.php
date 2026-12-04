<?php

declare(strict_types=1);

namespace Lohndruckerei\Mensura\Tests\Backend;

use Lohndruckerei\Mensura\Service\Calculation\Catalog;
use Lohndruckerei\Mensura\Service\Calculation\PriceEngine;
use Lohndruckerei\Mensura\Service\Calculation\TestCalculationReport;
use PHPUnit\Framework\TestCase;

/**
 * Admin-Testrechner (KONZEPT 3a Punkt 4, 3b, 3d.3): EK/DB/Marge nur mit EK-Recht, Logistikanteil und Warnung nur
 * mit Logistik-Recht. Fehlt ein Recht, fehlen die Werte ganz (nicht nur ausgeblendet).
 */
final class TestCalculationReportTest extends TestCase
{
    public function testWithoutRightsOnlySalePrices(): void
    {
        $report = TestCalculationReport::build($this->calculate(self::alu353()), false, false, 15.0);

        self::assertTrue($report['result']['valid']);
        self::assertSame(353.0, $report['result']['price']['total']);
        self::assertSame(35.3, $report['result']['price']['perPiece']);
        self::assertNotEmpty($report['sale']['lines']);
        self::assertNull($report['purchase']);
        self::assertNull($report['purchaseTotal']);
        self::assertNull($report['contributionMargin']);
        self::assertNull($report['marginPercent']);
        self::assertArrayNotHasKey('logistics', $report);
        ContractTest::assertNoPurchaseData(['result' => $report['result'], 'sale' => $report['sale']]);
    }

    public function testWithPurchaseRightShowsPurchaseContributionAndMargin(): void
    {
        $report = TestCalculationReport::build($this->calculate(self::alu353()), true, false, 15.0);

        $sale = $report['result']['price']['total'];
        $purchase = $report['purchaseTotal'];
        self::assertIsFloat($purchase);
        self::assertGreaterThan(0.0, $purchase);
        self::assertNotNull($report['purchase']);
        self::assertSame(round($sale - $purchase, 2), $report['contributionMargin']);
        self::assertSame(round(($sale - $purchase) / $sale * 100, 1), $report['marginPercent']);
    }

    public function testLogisticsWarningAboveThreshold(): void
    {
        // Demo-Regel Acryl: 17,77 €/m² Sperrgut ab 1.000 mm → 1.500 × 1.000 = 120,16 € (Fixture acryl-grossformat)
        $result = $this->calculate(['materialId' => EngineCatalog::MATERIAL_ACRYL, 'format' => ['width' => 1500, 'height' => 1000]]);

        $hidden = TestCalculationReport::build($result, true, false, 15.0);
        self::assertArrayNotHasKey('logistics', $hidden, 'ohne Logistik-Recht kein Anteil und keine Warnung');

        $report = TestCalculationReport::build($result, false, true, 15.0);
        self::assertSame(120.16, $report['result']['price']['total']);
        $logistics = $report['logistics'];
        self::assertGreaterThan(0.0, $logistics['sale']);
        self::assertSame(15.0, $logistics['warnPercent']);
        self::assertSame($logistics['sharePercent'] > 15.0, $logistics['warn']);

        $low = TestCalculationReport::build($result, false, true, 100.0);
        self::assertFalse($low['logistics']['warn']);
        $strict = TestCalculationReport::build($result, false, true, 0.1);
        self::assertTrue($strict['logistics']['warn']);
    }

    /** @param array<string, mixed> $configuration */
    private function calculate(array $configuration): \Lohndruckerei\Mensura\Service\Calculation\CalculationResult
    {
        $configuration += ['schema' => 1, 'productId' => EngineCatalog::PRODUCT_ID];

        return (new PriceEngine())->calculate($configuration, new Catalog(EngineCatalog::catalog()), ContractTest::context(), true);
    }

    /** Comdatek-Beispiel 353,00 € im eingefrorenen Testkatalog (frühere Anfrage des Vertragsfalls alu-comdatek-353) */
    private static function alu353(): array
    {
        return [
            'schema' => 1,
            'productId' => EngineCatalog::PRODUCT_ID,
            'materialId' => EngineCatalog::MATERIAL_ALU,
            'format' => ['width' => 1000, 'height' => 500],
            'motifs' => 1,
            'perMotif' => 10,
            'options' => ['farbigkeit' => '4-4', 'veredelung' => 'ag-2', 'bohrung' => 'ja', 'schnitt' => 'kontur'],
            'deliveryValue' => 'standard',
        ];
    }
}
