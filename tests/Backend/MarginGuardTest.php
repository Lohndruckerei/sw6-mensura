<?php

declare(strict_types=1);

namespace Lohndruckerei\Mensura\Tests\Backend;

use Lohndruckerei\Mensura\Service\Calculation\CalculationContext;
use Lohndruckerei\Mensura\Service\Calculation\Catalog;
use Lohndruckerei\Mensura\Service\Calculation\ConfiguratorBuilder;
use Lohndruckerei\Mensura\Service\Calculation\MarginGuard;
use Lohndruckerei\Mensura\Service\Calculation\PriceEngine;
use Lohndruckerei\Mensura\Service\Calculation\TestCalculationReport;
use PHPUnit\Framework\TestCase;

/**
 * Margenschutz (KONZEPT 3.5a, umg-30-5 Punkte 1–4). Sollwerte von Umgebung (07.12.2026):
 * Marge = (VK − EK) ÷ VK, rot < 25 %, gelb < 30 %, grün ≥ 30 %;
 * stadur-5mm EK 27,00 → Vorschlag 38,57; hart-pvc-070 EK 16,10/15,10/14,10 (1/5/20 m²) → 23,00/21,57/20,14.
 * Die Preise im Shop bleiben unverändert, die Werte hier sind Testwerte am Acryl-Katalog der Engine-Tests.
 */
final class MarginGuardTest extends TestCase
{
    private const RESELLER = '0194e1a00000700080000000000c9001';
    private const BUSINESS = '0194e1a00000700080000000000c9002';

    /** Untergrenze eingeschaltet (`minMarginFloorActive`); die Vorgabe im Shop ist aus (Benutzer 08.12.2026). */
    private bool $floorActive = true;

    public function testStadurSuggestionFromTargetMargin(): void
    {
        // Fall Stadur: VK unter EK → rot, Vorschlag EK ÷ (1 − 30 %)
        self::assertSame(38.57, MarginGuard::suggestion(27.0, 25.0, 30.0));
        self::assertSame(MarginGuard::RED, MarginGuard::state(MarginGuard::margin(27.0, 25.0), 25.0, 30.0));
        self::assertSame(45.0, MarginGuard::suggestion(27.0, 45.0, 30.0), 'höherer VK bleibt (MAX)');
        self::assertNull(MarginGuard::suggestion(null, 25.0, 30.0), 'ohne EK kein Vorschlag');
        self::assertNull(MarginGuard::state(MarginGuard::margin(null, 25.0), 25.0, 30.0), 'ohne EK keine Ampel');

        $data = $this->catalog();
        $data['materials'][EngineCatalog::MATERIAL_ACRYL]['pricePurchase'] = 27.0;
        $data['materials'][EngineCatalog::MATERIAL_ACRYL]['priceSale'] = 25.0;
        $check = $this->check($data, self::RESELLER);

        self::assertSame(25.0, $check['minMargin']);
        self::assertSame(30.0, $check['targetMargin']);
        self::assertSame('global', $check['minSource']);
        self::assertSame('none', $check['basis']);
        self::assertCount(1, $check['tiers']);
        self::assertSame(38.57, $check['tiers'][0]['suggestion']);
        self::assertSame(MarginGuard::RED, $check['tiers'][0]['state']);
        self::assertSame(-8.0, $check['tiers'][0]['marginPercent']);
        self::assertTrue($check['tiers'][0]['current']);
    }

    public function testRoundingLikeAdmin(): void
    {
        // Ampel auf die angezeigte Marge (eine Nachkommastelle): 38,57 bei EK 27,00 = 29,997 % → 30,0 % = grün
        self::assertSame(MarginGuard::GREEN, MarginGuard::state(MarginGuard::margin(27.0, 38.57), 25.0, 30.0));
        self::assertSame(MarginGuard::YELLOW, MarginGuard::state(29.94, 25.0, 30.0), '29,94 % → 29,9 % bleibt gelb');
        self::assertSame(MarginGuard::RED, MarginGuard::state(24.94, 25.0, 30.0), '24,94 % → 24,9 % bleibt rot');
        self::assertSame(MarginGuard::YELLOW, MarginGuard::state(24.95, 25.0, 30.0), '24,95 % → 25,0 % = gelb');

        // kleine Beträge: kaufmännisch 0,14 (28,6 %) verfehlt die Zielmarge, aufgerundet 0,15 (33,3 %)
        self::assertSame(0.15, MarginGuard::suggestion(0.10, null, 30.0));
        self::assertSame(MarginGuard::GREEN, MarginGuard::state(MarginGuard::margin(0.10, 0.15), 25.0, 30.0));
        self::assertSame(0.15, MarginGuard::suggestion(0.10, 0.141, 30.0), 'niedrigerer VK zählt nicht');
    }

    public function testHartPvcTiersOverUnionOfPurchaseAndSaleSteps(): void
    {
        $data = $this->catalog();
        $acryl = EngineCatalog::MATERIAL_ACRYL;
        $data['materials'][$acryl]['pricePurchase'] = 16.10;
        $data['materials'][$acryl]['priceSale'] = 30.0;
        $data['materials'][$acryl]['tiers'] = [
            'purchase' => ['basis' => 'total_area', 'steps' => [
                ['from' => 1, 'price' => 16.10], ['from' => 5, 'price' => 15.10], ['from' => 20, 'price' => 14.10],
            ]],
            // VK-Stufe ab 10 m² gibt es nur auf der VK-Seite: die Vereinigung prüft sie mit dem EK ab 5 m²
            'sale' => ['basis' => 'total_area', 'steps' => [
                ['from' => 1, 'price' => 22.0], ['from' => 5, 'price' => 21.0], ['from' => 10, 'price' => 20.5], ['from' => 20, 'price' => 18.5],
            ]],
        ];
        $check = $this->check($data, self::RESELLER);

        self::assertSame('total_area', $check['basis']);
        self::assertNull($check['basisMismatch']);
        self::assertSame([0.0, 1.0, 5.0, 10.0, 20.0], array_column($check['tiers'], 'from'));

        // Sollwerte KONZEPT 3.5a
        self::assertSame(23.00, $this->tier($check, 1.0)['suggestion']);
        self::assertSame(21.57, $this->tier($check, 5.0)['suggestion']);
        self::assertSame(20.14, $this->tier($check, 20.0)['suggestion']);
        self::assertSame(30.0, $this->tier($check, 0.0)['suggestion'], 'VK über dem Vorschlag bleibt');

        self::assertSame(MarginGuard::GREEN, $this->tier($check, 0.0)['state'], '(30 − 16,10) ÷ 30 = 46,3 %');
        self::assertSame(MarginGuard::YELLOW, $this->tier($check, 1.0)['state'], '(22 − 16,10) ÷ 22 = 26,8 %');
        self::assertSame(26.8, $this->tier($check, 1.0)['marginPercent']);
        self::assertSame(15.1, $this->tier($check, 10.0)['purchase'], 'EK der Stufe ab 5 m²');
        self::assertSame(MarginGuard::RED, $this->tier($check, 20.0)['state'], '(18,50 − 14,10) ÷ 18,50 = 23,8 %');
        self::assertTrue($this->tier($check, 1.0)['current'], '1 × 1 m² trifft die Stufe ab 1 m²');
        self::assertFalse($this->tier($check, 5.0)['current']);
    }

    public function testDifferentBasisIsReported(): void
    {
        $data = $this->catalog();
        $data['materials'][EngineCatalog::MATERIAL_ACRYL]['tiers'] = [
            'purchase' => ['basis' => 'quantity', 'steps' => [['from' => 1, 'price' => 30.0], ['from' => 10, 'price' => 28.0]]],
            'sale' => ['basis' => 'total_area', 'steps' => [['from' => 0, 'price' => 49.30], ['from' => 5, 'price' => 45.0]]],
        ];
        $check = $this->check($data, self::RESELLER);

        self::assertSame(['purchase' => 'quantity', 'sale' => 'total_area'], $check['basisMismatch']);
        self::assertCount(1, $check['tiers'], 'nur die Stelle der Konfiguration');
        self::assertTrue($check['tiers'][0]['current']);
        self::assertSame(30.0, $check['tiers'][0]['purchase']);
        self::assertSame(49.3, $check['tiers'][0]['sale']);
    }

    public function testFloorRaisesGroupRate(): void
    {
        // Gewerbe-Preis 40,00 €/m² bei EK 35,30: Untergrenze 35,30 ÷ 0,75 = 47,07 €/m², +15 % wirkt nicht darauf
        $data = $this->catalog(40.0);
        self::assertSame(47.07, $this->total($data, self::BUSINESS));

        $floor = $this->calc($data, self::BUSINESS)->getMarginFloor();
        self::assertTrue($floor['applied']);
        self::assertSame(35.30, $floor['purchaseRate']);
        self::assertSame(25.0, $floor['minMargin']);
        self::assertEqualsWithDelta(47.066667, $floor['floor'], 1e-6);

        $source = $this->line($data, self::BUSINESS, 'tierSource');
        self::assertSame(40.0, $source['rate'], 'gepflegter Satz der Gruppe bleibt sichtbar');
        self::assertArrayNotHasKey('floor', $source, 'Untergrenze nicht im allgemeinen Rechenweg');
    }

    public function testFloorDoesNotApplyAboveIt(): void
    {
        $data = $this->catalog(92.30);
        self::assertSame(92.30, $this->total($data, self::BUSINESS), 'wie CustomerGroupTierTest');
        $floor = $this->calc($data, self::BUSINESS)->getMarginFloor();
        self::assertFalse($floor['applied']);
        self::assertEqualsWithDelta(47.066667, $floor['floor'], 1e-6);
    }

    public function testFloorUsesPurchaseOfTheSameTierAndCalculationOverride(): void
    {
        $data = $this->catalog(30.0);
        $acryl = EngineCatalog::MATERIAL_ACRYL;
        // EK-Staffel: ab 5 m² nur noch 21,00 → Untergrenze dort 28,00 €/m², der Gruppensatz 30,00 bleibt
        $data['materials'][$acryl]['tiers'] = ['purchase' => ['basis' => 'total_area', 'steps' => [['from' => 0, 'price' => 35.30], ['from' => 5, 'price' => 21.0]]]];
        self::assertSame(47.07, $this->total($data, self::BUSINESS), '1 m²: Stufe ab 0, EK 35,30');
        self::assertSame(150.0, $this->total($data, self::BUSINESS, 1000, 1000, 5), '5 m² × 30,00: Stufe ab 5, EK 21,00');

        // Kalkulation überschreibt die Mindestmarge: 10 % → 35,30 ÷ 0,9 = 39,22
        $data['calculations'][$this->acrylCalculationId()]['marginMin'] = 10.0;
        self::assertSame(39.22, $this->total($data, self::BUSINESS));
        self::assertSame('calculation', $this->calc($data, self::BUSINESS)->getMarginFloor()['minSource']);
    }

    public function testNoFloorWithoutPurchaseAndNotForBaseSalePrice(): void
    {
        $data = $this->catalog(20.0);
        $data['materials'][EngineCatalog::MATERIAL_ACRYL]['pricePurchase'] = null;
        self::assertSame(20.0, $this->total($data, self::BUSINESS), 'ohne EK keine Untergrenze');
        self::assertNull($this->calc($data, self::BUSINESS)->getMarginFloor()['floor']);

        // Basis-VK unter dem EK wird nur gewarnt, nicht angehoben
        $data = $this->catalog();
        $data['materials'][EngineCatalog::MATERIAL_ACRYL]['priceSale'] = 30.0;
        self::assertSame(30.0, $this->total($data, self::RESELLER));
        self::assertNull($this->calc($data, self::RESELLER)->getMarginFloor());
    }

    public function testGlobalSettingsFromContext(): void
    {
        $data = $this->catalog(40.0);
        $context = new CalculationContext(customerGroupId: self::BUSINESS, now: new \DateTimeImmutable('2026-11-06 10:00'), minMargin: 20.0, targetMargin: 35.0, minMarginFloorActive: true);
        $result = (new PriceEngine())->calculate($this->config(1000, 1000, 1), new Catalog($data), $context);
        self::assertEqualsWithDelta(44.13, $result->getSaleTotal(), 0.011, '35,30 ÷ 0,8 = 44,125');
        self::assertSame(['minMargin' => 20.0, 'targetMargin' => 35.0, 'minSource' => 'global', 'targetSource' => 'global'], MarginGuard::thresholds([], $context));
        self::assertNull(MarginGuard::percent(''));
        self::assertNull(MarginGuard::percent(100));
    }

    public function testReportShowsMarginsAndFloorOnlyWithPurchaseRight(): void
    {
        $data = $this->catalog(40.0);
        $engine = new PriceEngine();
        $catalog = new Catalog($data);
        $context = $this->context(self::BUSINESS);
        $result = $engine->calculate($this->config(1000, 1000, 1), $catalog, $context);
        $check = $engine->marginCheck($result->getConfiguration(), $catalog, $context);

        $hidden = TestCalculationReport::build($result, false, false, 15.0, null);
        self::assertNull($hidden['margins']);
        self::assertArrayNotHasKey('floor', $this->reportLine($hidden, 'tierSource'));
        ContractTest::assertNoPurchaseData(['result' => $hidden['result'], 'sale' => $hidden['sale']]);

        $report = TestCalculationReport::build($result, true, false, 15.0, $check);
        self::assertTrue($this->reportLine($report, 'tierSource')['floor']['applied']);
        $tier = $report['margins']['tiers'][0];
        self::assertSame(40.0, $tier['customerGroup']['sale']);
        self::assertTrue($tier['customerGroup']['floorApplies']);
        self::assertSame(47.0667, $tier['customerGroup']['floor']);
        self::assertSame(MarginGuard::RED, $tier['customerGroup']['state']);

        // Schnappschuss (Bestellung) ohne Untergrenze
        $snapshot = $result->toSnapshot();
        self::assertArrayNotHasKey('marginFloor', $snapshot['breakdown']['sale']);
        self::assertStringNotContainsString('marginFloor', (string) json_encode($snapshot));
        ContractTest::assertNoPurchaseData($result->toStoreApi());
    }

    public function testFromPriceRespectsFloor(): void
    {
        self::assertSame(47.07, $this->fromPrice($this->catalog(40.0), self::BUSINESS));
        self::assertSame(92.30, $this->fromPrice($this->catalog(92.30), self::BUSINESS));
    }

    public function testFloorSwitchedOffOnlyWarns(): void
    {
        // Vorgabe aus (Benutzer 08.12.2026, Option a): nichts wird angehoben, der Rechenweg zeigt, wo die Untergrenze greifen würde
        $this->floorActive = false;
        $data = $this->catalog(40.0);
        self::assertSame(40.0, $this->total($data, self::BUSINESS), 'Gewerbe-Preis bleibt 40,00 statt 47,07');

        $floor = $this->calc($data, self::BUSINESS)->getMarginFloor();
        self::assertFalse($floor['active']);
        self::assertTrue($floor['below'], 'würde greifen');
        self::assertFalse($floor['applied']);
        self::assertEqualsWithDelta(47.066667, $floor['floor'], 1e-6);
        self::assertSame(40.0, $this->fromPrice($data, self::BUSINESS), '„ab“-Preis ebenfalls ohne Untergrenze');

        // Ampel, Prüfung je Stufe und Vorschlag wirken trotzdem
        $engine = new PriceEngine();
        $catalog = new Catalog($data);
        $context = $this->context(self::BUSINESS);
        $result = $engine->calculate($this->config(1000, 1000, 1), $catalog, $context);
        $report = TestCalculationReport::build($result, true, false, 15.0, $engine->marginCheck($result->getConfiguration(), $catalog, $context));
        $line = $this->reportLine($report, 'tierSource')['floor'];
        self::assertSame([false, true, false], [$line['active'], $line['below'], $line['applied']]);
        self::assertFalse($report['margins']['floorActive']);
        $tier = $report['margins']['tiers'][0];
        self::assertTrue($tier['customerGroup']['floorApplies'], 'Gruppensatz liegt unter der Untergrenze');
        self::assertSame(MarginGuard::RED, $tier['customerGroup']['state']);
        self::assertSame(50.43, $tier['suggestion'], 'MAX(Basis-VK 49,30; 35,30 ÷ 0,7 = 50,43)');
    }

    public function testFloorSwitchedOffAboveFloorUnchanged(): void
    {
        $this->floorActive = false;
        $data = $this->catalog(92.30);
        self::assertSame(92.30, $this->total($data, self::BUSINESS));
        $floor = $this->calc($data, self::BUSINESS)->getMarginFloor();
        self::assertFalse($floor['below']);
        self::assertFalse($floor['applied']);
    }

    public function testDefaultContextHasFloorSwitchedOff(): void
    {
        self::assertFalse(ContractTest::context(self::BUSINESS)->minMarginFloorActive);
        self::assertTrue(ContractTest::context(self::BUSINESS)->forCart(null)->minMarginFloorActive === false);
        $on = new CalculationContext(customerGroupId: self::BUSINESS, minMarginFloorActive: true);
        self::assertTrue($on->forCart(null)->minMarginFloorActive, 'Warenkorb übernimmt den Schalter');
    }

    /**
     * Acryl-Katalog wie CustomerGroupTierTest (ohne Preisanteile, Mindestpreis, Logistik, Margen-Schwellen), EK 35,30, VK 49,30,
     * Gewerbe +15 %; mit $groupPrice eine Gewerbe-Zeile am Material (VK je Einheit, ohne Staffel).
     *
     * @return array<string, mixed>
     */
    private function catalog(?float $groupPrice = null): array
    {
        $data = EngineCatalog::catalog();
        $calculationId = $this->acrylCalculationId();
        $data['calculations'][$calculationId]['priceComponents'] = [];
        $data['calculations'][$calculationId]['minimumPriceSale'] = null;
        // leer = globale Schwellen (der Demo-Stand trägt noch den alten Korridor 20/30, siehe KONZEPT 3.5a)
        $data['calculations'][$calculationId]['marginMin'] = null;
        $data['calculations'][$calculationId]['marginMax'] = null;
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
        $data['customerGroupRules'] = [['calculationId' => null, 'customerGroupId' => self::BUSINESS, 'surchargePercent' => 15.0, 'priceRounding' => null]];
        $data['customerGroupTiers'] = $groupPrice === null ? [] : [[
            'id' => '0194e1a00000700080000000000c9101',
            'customerGroupId' => self::BUSINESS,
            'materialId' => $acryl,
            'calculationId' => null,
            'priceSale' => $groupPrice,
            'tiers' => null,
        ]];

        return $data;
    }

    private function context(string $group): CalculationContext
    {
        return new CalculationContext(
            customerGroupId: $group,
            language: 'de',
            now: new \DateTimeImmutable('2026-11-06 10:00', new \DateTimeZone('Europe/Berlin')),
            minMarginFloorActive: $this->floorActive,
        );
    }

    private function acrylCalculationId(): string
    {
        foreach (EngineCatalog::catalog()['calculations'] as $id => $calculation) {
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
            'productId' => EngineCatalog::PRODUCT_ID,
            'materialId' => EngineCatalog::MATERIAL_ACRYL,
            'format' => ['width' => $width, 'height' => $height],
            'motifs' => 1,
            'perMotif' => $quantity,
            'deliveryValue' => 'standard',
        ];
    }

    /** @param array<string, mixed> $data */
    private function calc(array $data, string $group, int $width = 1000, int $height = 1000, int $quantity = 1): \Lohndruckerei\Mensura\Service\Calculation\CalculationResult
    {
        $result = (new PriceEngine())->calculate($this->config($width, $height, $quantity), new Catalog($data), $this->context($group));
        self::assertTrue($result->isValid(), 'Berechnung gültig');

        return $result;
    }

    /** @param array<string, mixed> $data */
    private function total(array $data, string $group, int $width = 1000, int $height = 1000, int $quantity = 1): ?float
    {
        return $this->calc($data, $group, $width, $height, $quantity)->getSaleTotal();
    }

    /**
     * @param array<string, mixed> $data
     *
     * @return array<string, mixed>
     */
    private function check(array $data, string $group, int $width = 1000, int $height = 1000, int $quantity = 1): array
    {
        $engine = new PriceEngine();
        $catalog = new Catalog($data);
        $context = $this->context($group);
        $config = $engine->calculate($this->config($width, $height, $quantity), $catalog, $context)->getConfiguration();
        $check = $engine->marginCheck($config, $catalog, $context);
        self::assertIsArray($check);

        return $check;
    }

    /**
     * @param array<string, mixed> $check
     *
     * @return array<string, mixed>
     */
    private function tier(array $check, float $from): array
    {
        foreach ($check['tiers'] as $tier) {
            if (abs($tier['from'] - $from) < 1e-9) {
                return $tier;
            }
        }
        self::fail('Stufe fehlt: ' . $from);
    }

    /**
     * @param array<string, mixed> $data
     *
     * @return array<string, mixed>
     */
    private function line(array $data, string $group, string $key): array
    {
        $engine = new PriceEngine();
        $catalog = new Catalog($data);
        $context = $this->context($group);
        $config = $engine->calculate($this->config(1000, 1000, 1), $catalog, $context)->getConfiguration();
        foreach ($engine->price($config, $catalog, $context, 'sale')['lines'] ?? [] as $line) {
            if ($line['key'] === $key) {
                return $line;
            }
        }
        self::fail('Zeile fehlt: ' . $key);
    }

    /**
     * @param array<string, mixed> $report
     *
     * @return array<string, mixed>
     */
    private function reportLine(array $report, string $key): array
    {
        foreach ($report['sale']['lines'] as $line) {
            if ($line['key'] === $key) {
                return $line;
            }
        }
        self::fail('Zeile fehlt: ' . $key);
    }

    /** @param array<string, mixed> $data */
    private function fromPrice(array $data, string $group): ?float
    {
        $out = json_decode((string) json_encode((new ConfiguratorBuilder())->build(new Catalog($data), $this->context($group))), true);
        foreach ($out['materials'] as $material) {
            if ($material['id'] === EngineCatalog::MATERIAL_ACRYL) {
                return isset($material['fromPricePerSqm']) ? (float) $material['fromPricePerSqm'] : null;
            }
        }
        self::fail('Acryl fehlt im Konfigurator');
    }
}
