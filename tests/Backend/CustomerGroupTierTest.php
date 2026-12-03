<?php

declare(strict_types=1);

namespace Lohndruckerei\Mensura\Tests\Backend;

use Lohndruckerei\Mensura\Service\Calculation\Catalog;
use Lohndruckerei\Mensura\Service\Calculation\ConfiguratorBuilder;
use Lohndruckerei\Mensura\Service\Calculation\PriceEngine;
use Lohndruckerei\Mensura\Service\Calculation\Tiers;
use Lohndruckerei\Mensura\Service\Demo\DemoCatalog;
use PHPUnit\Framework\TestCase;

/**
 * VK-Staffel je Kundengruppe (KONZEPT 2c, Sortiment G12/G13, vorläufig „erstmal“).
 *
 * Sollwert aus Altshop/Sortiment-Template: Acrylglas 3 mm bei 1 m² – Wiederverkäufer 49,30 €, Gewerbe 92,30 €
 * (Gewerbe-Staffel ab 0: 227,60 · ab 0,5: 166,10 · ab 1: 92,30 €/m²). Die Wiederverkäufer-Stufen unter 1 m² und der
 * Gewerbe-Aufschlag +15 % (G12-Rückfall „÷ 1,15“) sind Testwerte.
 */
final class CustomerGroupTierTest extends TestCase
{
    private const RESELLER = '0194e1a00000700080000000000c9001';
    private const BUSINESS = '0194e1a00000700080000000000c9002';

    public function testResellerKeepsBasePriceAndBusinessGetsOwnTierWithoutSurcharge(): void
    {
        $data = $this->catalog();

        self::assertSame(49.30, $this->total($data, self::RESELLER), 'Wiederverkäufer: Basis-VK');
        self::assertSame(92.30, $this->total($data, self::BUSINESS), 'Gewerbe: eigene Staffel, +15 % wirkt nicht darauf');

        $source = $this->line($data, self::BUSINESS, 'tierSource');
        self::assertSame('customerGroup', $source['material']['source']);
        self::assertSame('0194e1a00000700080000000000c9101', $source['material']['id']);
        self::assertSame(1.0, $source['material']['from'], 'Stufe ab 1 m²');
        self::assertTrue($source['surchargeExempt']);
        self::assertSame(92.30, $source['rate']);
        self::assertSame(15.0, $this->line($data, self::BUSINESS, 'customerGroupPercent')['amount']);

        $base = $this->line($data, self::RESELLER, 'tierSource');
        self::assertSame('base', $base['material']['source']);
        self::assertFalse($base['surchargeExempt']);
    }

    public function testBusinessTierSteps(): void
    {
        $data = $this->catalog();

        self::assertSame(99.66, $this->total($data, self::BUSINESS, 1000, 600), '0,6 m² × 166,10 €');
        self::assertSame(68.28, $this->total($data, self::BUSINESS, 600, 500), '0,3 m² × 227,60 €');
        self::assertSame(29.58, $this->total($data, self::RESELLER, 1000, 600), 'Wiederverkäufer 0,6 m² × 49,30 € (keine Basisstaffel)');
    }

    public function testWithoutGroupTierTheSurchargeAppliesAsBefore(): void
    {
        $data = $this->catalog();
        $data['customerGroupTiers'] = [];

        self::assertSame(56.70, $this->total($data, self::BUSINESS), '49,30 € × 1,15');
        self::assertSame('base', $this->line($data, self::BUSINESS, 'tierSource')['material']['source']);
    }

    public function testMixedSharesOnlyTheGroupRateIsExempt(): void
    {
        $data = $this->catalog();
        $calculationId = $this->acrylCalculationId();
        // Rüstkosten 10 € und je Stück 5 € (Kalkulation): keine Gruppenstaffel → +15 % wie heute
        $data['calculations'][$calculationId]['setupPriceSale'] = 10.0;
        $data['calculations'][$calculationId]['priceComponents'] = [['type' => 'per_piece', 'purchase' => 2.0, 'sale' => 5.0]];

        self::assertSame(64.30, $this->total($data, self::RESELLER), '49,30 + 15,00');
        self::assertSame(109.55, $this->total($data, self::BUSINESS), '92,30 + 15,00 × 1,15');
        self::assertSame(
            $this->purchase($data, self::RESELLER),
            $this->purchase($data, self::BUSINESS),
            'EK unabhängig von der Kundengruppe',
        );
    }

    public function testCalculationLevelTiers(): void
    {
        $data = $this->catalog();
        $calculationId = $this->acrylCalculationId();
        // nur Kalkulations-Ebene: Preis-Staffel der Gruppe ersetzt den Materialpreis (wie die Basis-Kalkulationsstaffel)
        $data['customerGroupTiers'] = [[
            'id' => '0194e1a00000700080000000000c9102', 'customerGroupId' => self::BUSINESS, 'materialId' => null,
            'calculationId' => $calculationId, 'priceSale' => null,
            'tiers' => ['basis' => 'piece_area', 'steps' => [['from' => 0, 'price' => 100.0]]],
        ]];
        self::assertSame(100.00, $this->total($data, self::BUSINESS));
        $source = $this->line($data, self::BUSINESS, 'tierSource');
        self::assertSame('customerGroup', $source['calculation']['source']);
        self::assertTrue($source['surchargeExempt']);

        // Rabatt-Staffel der Gruppe auf die Zwischensumme: der Materialpreis bleibt Basis-VK, +15 % wirken weiter
        $data['customerGroupTiers'][0]['tiers'] = ['basis' => 'quantity', 'steps' => [['from' => 2, 'discount' => 10]]];
        self::assertSame(102.05, $this->total($data, self::BUSINESS, 1000, 1000, 2), '2 × 49,30 × 0,9 × 1,15');
        self::assertFalse($this->line($data, self::BUSINESS, 'tierSource', 2)['surchargeExempt']);
        self::assertSame(98.60, $this->total($data, self::RESELLER, 1000, 1000, 2), 'Wiederverkäufer ohne Rabatt');
    }

    public function testFromPricePerSqmUsesGroupPrice(): void
    {
        $data = $this->catalog();

        self::assertSame(49.30, $this->fromPrice($data, self::RESELLER));
        self::assertSame(92.30, $this->fromPrice($data, self::BUSINESS));
        $data['customerGroupTiers'] = [];
        self::assertSame(56.70, $this->fromPrice($data, self::BUSINESS), 'ohne Gruppenstaffel: Basis × 1,15');
    }

    public function testValidatorAcceptsOnlySaleSide(): void
    {
        self::assertNull(Tiers::saleSideError(['basis' => 'piece_area', 'steps' => [['from' => 0, 'price' => 1.0]]]));
        self::assertNotNull(Tiers::saleSideError(['sale' => ['basis' => 'piece_area', 'steps' => []]]));
        self::assertNotNull(Tiers::saleSideError(['purchase' => ['basis' => 'piece_area', 'steps' => []]]));
        self::assertNotNull(Tiers::saleSideError([['from' => 0, 'sale' => 1.0]]));
        self::assertNotNull(Tiers::saleSideError(['basis' => 'irgendwas', 'steps' => []]));
    }

    /**
     * Demo-Katalog, Acryl ohne Preisanteile, Mindestpreis, Logistik und Optionsaufpreise; Material = Acrylglas 3 mm.
     *
     * @return array<string, mixed>
     */
    private function catalog(): array
    {
        $data = DemoCatalog::catalog();
        $calculationId = $this->acrylCalculationId();
        $data['calculations'][$calculationId]['priceComponents'] = [];
        $data['calculations'][$calculationId]['minimumPriceSale'] = null;
        foreach ($data['calculations'][$calculationId]['optionValues'] ?? [] as $index => $assignment) {
            $data['calculations'][$calculationId]['optionValues'][$index]['priceComponents'] = [];
            $data['calculations'][$calculationId]['optionValues'][$index]['tiers'] = null;
        }
        $data['logisticsRules'] = [];
        $acryl = DemoCatalog::MATERIAL_ACRYL;
        $data['materials'][$acryl]['priceSale'] = 49.30;
        $data['materials'][$acryl]['pricePurchase'] = 35.30;
        $data['materials'][$acryl]['priceComponents'] = null;
        $data['customerGroupRules'] = [['calculationId' => null, 'customerGroupId' => self::BUSINESS, 'surchargePercent' => 15.0, 'priceRounding' => null]];
        $data['customerGroupTiers'] = [[
            'id' => '0194e1a00000700080000000000c9101',
            'customerGroupId' => self::BUSINESS,
            'materialId' => $acryl,
            'calculationId' => null,
            'priceSale' => 92.30,
            'tiers' => ['basis' => 'piece_area', 'steps' => [
                ['from' => 0, 'price' => 227.60],
                ['from' => 0.5, 'price' => 166.10],
                ['from' => 1, 'price' => 92.30],
            ]],
        ]];

        return $data;
    }

    private function acrylCalculationId(): string
    {
        foreach (DemoCatalog::catalog()['calculations'] as $id => $calculation) {
            if ($calculation['technicalName'] === 'acryl') {
                return (string) $id;
            }
        }
        self::fail('Kalkulation acryl fehlt');
    }

    /** @return array<string, mixed> */
    private function config(int $width, int $height, int $quantity): array
    {
        return [
            'schema' => 1,
            'productId' => DemoCatalog::PRODUCT_ID,
            'materialId' => DemoCatalog::MATERIAL_ACRYL,
            'format' => ['width' => $width, 'height' => $height],
            'motifs' => 1,
            'perMotif' => $quantity,
            'deliveryValue' => 'standard',
        ];
    }

    /** @param array<string, mixed> $data */
    private function total(array $data, string $group, int $width = 1000, int $height = 1000, int $quantity = 1): ?float
    {
        $result = (new PriceEngine())->calculate($this->config($width, $height, $quantity), new Catalog($data), ContractTest::context($group));
        self::assertTrue($result->isValid(), 'Berechnung gültig');

        return $result->getSaleTotal();
    }

    /** @param array<string, mixed> $data */
    private function purchase(array $data, string $group): ?float
    {
        return (new PriceEngine())->calculate($this->config(1000, 1000, 1), new Catalog($data), ContractTest::context($group))->getPurchaseTotal();
    }

    /**
     * Zeile des VK-Rechenwegs.
     *
     * @param array<string, mixed> $data
     *
     * @return array<string, mixed>
     */
    private function line(array $data, string $group, string $key, int $quantity = 1): array
    {
        $engine = new PriceEngine();
        $catalog = new Catalog($data);
        $context = ContractTest::context($group);
        $config = $engine->calculate($this->config(1000, 1000, $quantity), $catalog, $context)->getConfiguration();
        foreach ($engine->price($config, $catalog, $context, 'sale')['lines'] ?? [] as $line) {
            if ($line['key'] === $key) {
                return $line;
            }
        }
        self::fail('Zeile fehlt: ' . $key);
    }

    /** @param array<string, mixed> $data */
    private function fromPrice(array $data, string $group): ?float
    {
        $out = json_decode((string) json_encode((new ConfiguratorBuilder())->build(new Catalog($data), ContractTest::context($group))), true);
        foreach ($out['materials'] as $material) {
            if ($material['id'] === DemoCatalog::MATERIAL_ACRYL) {
                return isset($material['fromPricePerSqm']) ? (float) $material['fromPricePerSqm'] : null;
            }
        }
        self::fail('Acryl fehlt im Konfigurator');
    }
}
