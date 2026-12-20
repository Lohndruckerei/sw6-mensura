<?php

declare(strict_types=1);

namespace Lohndruckerei\Mensura\Tests\Backend;

use Lohndruckerei\Mensura\Service\Calculation\Catalog;
use Lohndruckerei\Mensura\Service\Calculation\PriceEngine;
use PHPUnit\Framework\TestCase;

/**
 * Mindestpreis wie im Altshop (Vertrag 20.12.2026, LIVE-ARTIKEL A3):
 * - Pauschalen je Position (`per_order`, z. B. Daten-Check 4,90 €) kommen beim VK nach dem Mindestpreis dazu,
 *   beim EK bleiben sie im Mindestpreis.
 * - Mindestpreis je Kundengruppe an der Kundengruppen-Regel (`minimumPriceSale`), schon Gruppenpreis.
 *
 * Sollwerte Benutzer 20.12.: Gewerbe/Gast 17,00 € (+ 4,90 Check = 21,90), Wiederverkäufer 17 × 53/56 ≈ 16,09 €.
 * Material: Acryl 49,30 €/m² (Testwert), 100 × 100 mm = 0,01 m² → Ware 0,49 €, liegt unter dem Mindestpreis.
 */
final class MinimumPriceGroupTest extends TestCase
{
    private const RESELLER = '0194e1a00000700080000000000c9001';
    private const BUSINESS = '0194e1a00000700080000000000c9002';

    public function testMinimumAppliesWithoutOrderFlat(): void
    {
        $data = $this->catalog(false);

        self::assertSame(17.00, $this->total($data, self::BUSINESS));
        self::assertTrue($this->sale($data, self::BUSINESS)['minimumApplied']);
        self::assertSame(16.09, $this->total($data, self::RESELLER), 'Wiederverkäufer: eigener Mindestpreis der Gruppe');
    }

    public function testOrderFlatComesOnTopOfMinimum(): void
    {
        $data = $this->catalog(true);

        self::assertSame(21.90, $this->total($data, self::BUSINESS), '17,00 + 4,90 Daten-Check');
        self::assertSame(20.99, $this->total($data, self::RESELLER), '16,09 + 4,90 Daten-Check');

        $sale = $this->sale($data, self::BUSINESS);
        self::assertTrue($sale['minimumApplied']);
        self::assertSame(17.0, $sale['minimumDisplayed'], 'Hinweis nennt den Mindestpreis ohne Pauschale');
        self::assertSame(4.9, $this->line($sale, 'orderFlat')['amount']);
        self::assertSame('base', $this->line($sale, 'minimumSource')['source']);
        self::assertSame('customerGroup', $this->line($this->sale($data, self::RESELLER), 'minimumSource')['source']);
    }

    public function testMinimumDoesNotApplyPricesUnchanged(): void
    {
        // 1 m² = 49,30 € liegt über dem Mindestpreis: Pauschale wie bisher einfach dazu
        self::assertSame(49.30, $this->total($this->catalog(false), self::BUSINESS, 1000, 1000));
        self::assertSame(54.20, $this->total($this->catalog(true), self::BUSINESS, 1000, 1000));
        self::assertSame(54.20, $this->total($this->catalog(true), self::RESELLER, 1000, 1000));
        self::assertFalse($this->sale($this->catalog(true), self::RESELLER, 1000, 1000)['minimumApplied']);

        // knapp darüber: Ware 0,36 m² × 49,30 = 17,75 > 17 → kein Mindestpreis, + 4,90
        self::assertSame(22.65, $this->total($this->catalog(true), self::BUSINESS, 600, 600));
        // Ware 0,34 m² ≈ 16,76 < 17 (Gewerbe) → 17 + 4,90; Wiederverkäufer 16,76 > 16,09 → 16,76 + 4,90
        self::assertSame(21.90, $this->total($this->catalog(true), self::BUSINESS, 583, 583));
        self::assertSame(21.66, $this->total($this->catalog(true), self::RESELLER, 583, 583));
    }

    public function testPurchaseMinimumKeepsOrderFlatInside(): void
    {
        $data = $this->catalog(true);

        // EK: 0,01 m² × 35,30 + 2,00 Pauschale = 2,35 < 12,50 → 12,50 (Pauschale steckt im Mindestpreis wie bisher)
        self::assertSame(12.50, $this->purchase($data, self::BUSINESS));
        self::assertSame(12.50, $this->purchase($data, self::RESELLER), 'EK unabhängig von der Kundengruppe');
    }

    public function testGroupMinimumIsNotSurchargedAgain(): void
    {
        $data = $this->catalog(true);
        $data['customerGroupRules'][] = ['calculationId' => $this->calculationId(), 'customerGroupId' => self::BUSINESS, 'surchargePercent' => 15.0, 'priceRounding' => null, 'minimumPriceSale' => 20.0];
        $calculationId = $this->calculationId();
        $data['calculations'][$calculationId]['priceComponents'] = [['type' => 'per_order', 'purchase' => 2.0, 'sale' => 5.0]];

        // Mindestpreis der Gruppe 20,00 ohne +15 %, Pauschale 5,00 mit +15 % (wie alle übrigen Anteile)
        self::assertSame(25.75, $this->total($data, self::BUSINESS));
    }

    public function testBaseMinimumStillGetsGroupSurcharge(): void
    {
        $data = $this->catalog(false);
        $data['customerGroupRules'][] = ['calculationId' => null, 'customerGroupId' => self::BUSINESS, 'surchargePercent' => 10.0, 'priceRounding' => null];

        self::assertSame(18.70, $this->total($data, self::BUSINESS), 'ohne Gruppenmindestpreis wie bisher: 17 × 1,10');
    }

    public function testProfileMinimumStaysFloor(): void
    {
        $data = $this->catalog(false);
        $data['profile']['minimumPriceSale'] = 18.0;

        self::assertSame(18.00, $this->total($data, self::RESELLER), 'Profil-Mindestpreis über dem der Gruppe');
    }

    public function testRoundingDoesNotUndercutMinimumPlusFlat(): void
    {
        $data = $this->catalog(true);
        $data['customerGroupRules'][0]['priceRounding'] = 1.0;

        // 16,09 + 4,90 = 20,99 → auf ganze Euro 21,00
        self::assertSame(21.00, $this->total($data, self::RESELLER));
    }

    /**
     * Testkatalog: Acryl ohne Preisanteile, Optionsaufpreise und Logistik; Mindestpreis Kalkulation 17,00 VK / 12,50 EK,
     * Wiederverkäufer mit eigenem Mindestpreis 16,09; Pauschale je Position 4,90 VK / 2,00 EK an der Kalkulation.
     *
     * @return array<string, mixed>
     */
    private function catalog(bool $orderFlat): array
    {
        $data = EngineCatalog::catalog();
        $calculationId = $this->calculationId();
        $data['calculations'][$calculationId]['priceComponents'] = $orderFlat ? [['type' => 'per_order', 'purchase' => 2.0, 'sale' => 4.90]] : [];
        $data['calculations'][$calculationId]['minimumPriceSale'] = 17.0;
        $data['calculations'][$calculationId]['minimumPricePurchase'] = 12.50;
        $data['calculations'][$calculationId]['setupPriceSale'] = null;
        $data['calculations'][$calculationId]['setupPricePurchase'] = null;
        $data['calculations'][$calculationId]['tiers'] = null;
        foreach ($data['calculations'][$calculationId]['optionValues'] ?? [] as $index => $assignment) {
            $data['calculations'][$calculationId]['optionValues'][$index]['priceComponents'] = [];
            $data['calculations'][$calculationId]['optionValues'][$index]['tiers'] = null;
        }
        $data['logisticsRules'] = [];
        $acryl = EngineCatalog::MATERIAL_ACRYL;
        $data['materials'][$acryl]['priceSale'] = 49.30;
        $data['materials'][$acryl]['pricePurchase'] = 35.30;
        $data['materials'][$acryl]['priceComponents'] = null;
        $data['materials'][$acryl]['tiers'] = null;
        $data['materials'][$acryl]['minimumPriceSale'] = null;
        $data['materials'][$acryl]['minimumPricePurchase'] = null;
        $data['materials'][$acryl]['minArea'] = null;
        $data['materials'][$acryl]['areaRounding'] = null;
        $data['calculations'][$calculationId]['minArea'] = null;
        $data['calculations'][$calculationId]['areaRounding'] = null;
        $data['customerGroupRules'] = [
            ['calculationId' => $calculationId, 'customerGroupId' => self::RESELLER, 'surchargePercent' => 0.0, 'priceRounding' => null, 'minimumPriceSale' => 16.09],
        ];
        $data['customerGroupTiers'] = [];

        return $data;
    }

    private function calculationId(): string
    {
        foreach (EngineCatalog::catalog()['calculations'] as $id => $calculation) {
            if ($calculation['technicalName'] === 'acryl') {
                return (string) $id;
            }
        }
        self::fail('Kalkulation acryl fehlt');
    }

    /** @return array<string, mixed> */
    private function config(int $width, int $height): array
    {
        return [
            'schema' => 1,
            'productId' => EngineCatalog::PRODUCT_ID,
            'materialId' => EngineCatalog::MATERIAL_ACRYL,
            'format' => ['width' => $width, 'height' => $height],
            'motifs' => 1,
            'perMotif' => 1,
            'deliveryValue' => 'standard',
        ];
    }

    /** @param array<string, mixed> $data */
    private function total(array $data, string $group, int $width = 100, int $height = 100): ?float
    {
        $result = (new PriceEngine())->calculate($this->config($width, $height), new Catalog($data), ContractTest::context($group));
        self::assertTrue($result->isValid(), 'Berechnung gültig');

        return $result->getSaleTotal();
    }

    /** @param array<string, mixed> $data */
    private function purchase(array $data, string $group): ?float
    {
        return (new PriceEngine())->calculate($this->config(100, 100), new Catalog($data), ContractTest::context($group))->getPurchaseTotal();
    }

    /**
     * VK-Seite von price() für die normalisierte Konfiguration.
     *
     * @param array<string, mixed> $data
     *
     * @return array<string, mixed>
     */
    private function sale(array $data, string $group, int $width = 100, int $height = 100): array
    {
        $engine = new PriceEngine();
        $catalog = new Catalog($data);
        $context = ContractTest::context($group);
        $config = $engine->calculate($this->config($width, $height), $catalog, $context)->getConfiguration();
        $sale = $engine->price($config, $catalog, $context, 'sale');
        self::assertNotNull($sale);

        return $sale;
    }

    /**
     * @param array<string, mixed> $sale
     *
     * @return array<string, mixed>
     */
    private function line(array $sale, string $key): array
    {
        foreach ($sale['lines'] as $line) {
            if ($line['key'] === $key) {
                return $line;
            }
        }
        self::fail('Zeile fehlt: ' . $key);
    }
}
