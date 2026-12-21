<?php

declare(strict_types=1);

namespace Lohndruckerei\Mensura\Tests\Backend;

use Lohndruckerei\Mensura\Service\Calculation\Catalog;
use Lohndruckerei\Mensura\Service\Calculation\CalculationContext;
use Lohndruckerei\Mensura\Service\Calculation\DeliveryCalendar;
use Lohndruckerei\Mensura\Service\Calculation\PriceEngine;
use Lohndruckerei\Mensura\Service\Calculation\Tiers;
use Lohndruckerei\Mensura\Service\Calendar\MensuraAcceptanceCalendar;
use Lohndruckerei\Mensura\Service\Calendar\OrdoWorkCalendar;
use PHPUnit\Framework\TestCase;

/**
 * Einzelregeln der Engine (KONZEPT 4, PRODUKTBEISPIELE) auf Basis der Demo-Daten, gezielt abgewandelt.
 */
final class PriceEngineTest extends TestCase
{
    private const ALU = EngineCatalog::MATERIAL_ALU;
    private const ACRYL = EngineCatalog::MATERIAL_ACRYL;

    public function testComdatekPurchaseSideRunsInParallel(): void
    {
        $result = $this->calc(['format' => ['width' => 1000, 'height' => 500], 'perMotif' => 10, 'options' => ['farbigkeit' => '4-4', 'veredelung' => 'ag-2', 'bohrung' => 'ja', 'schnitt' => 'kontur']]);

        // EK: (26 + 6 + 22 + 1,50) €/m² × 0,5 m² + 0,45 + 0,20 + 0,25 = 28,65 €/Stk → 286,50 €
        self::assertSame(353.0, $result->getSaleTotal());
        self::assertSame(286.5, $result->getPurchaseTotal());
        self::assertSame(66.5, $result->toSnapshot()['contributionMargin']);
        // Gewicht aus Material (3,8 kg/m²) × Fläche: 0,5 m² je Stück → 1,9 kg, 10 Stück → 19 kg
        self::assertSame(['perSqm' => 3.8, 'piece' => 1.9, 'total' => 19.0], $result->getWeight());
        ContractTest::assertNoPurchaseData($result->toStoreApi());
    }

    public function testMotifsMultiplyQuantity(): void
    {
        $result = $this->calc(['format' => ['width' => 1000, 'height' => 500], 'motifs' => 2, 'perMotif' => 5]);
        // 29 × 0,5 + 0,50 = 15,00 €/Stk × 10
        self::assertSame(150.0, $result->getSaleTotal());
        self::assertSame(10, $result->toStoreApi()['price']['quantity']);
    }

    public function testRotationIsAllowed(): void
    {
        $api = self::plain($this->calc(['format' => ['width' => 2500, 'height' => 1000]])->toStoreApi());
        self::assertTrue($api['valid']);
        self::assertSame(['width' => 2500, 'height' => 1000], $api['configuration']['format']);
    }

    public function testCustomerGroupSurchargeAppliesToSaleOnlyAndToMinimum(): void
    {
        $data = EngineCatalog::catalog();
        $data['customerGroupRules'][] = ['calculationId' => null, 'customerGroupId' => 'cg-gewerbe', 'surchargePercent' => 12.5, 'priceRounding' => null];
        $catalog = new Catalog($data);

        $result = (new PriceEngine())->calculate($this->config(['format' => ['width' => 1000, 'height' => 500], 'perMotif' => 10]), $catalog, ContractTest::context('cg-gewerbe'));
        self::assertSame(168.75, $result->getSaleTotal()); // 150 × 1,125
        self::assertSame(135.5, $result->getPurchaseTotal()); // (26 × 0,5 + 0,45 + 0,10) × 10, ohne Aufschlag

        $minimum = self::plain((new PriceEngine())->calculate($this->config([]), $catalog, ContractTest::context('cg-gewerbe'))->toStoreApi());
        self::assertSame(14.06, $minimum['price']['total']); // 12,50 × 1,125 = 14,0625
        self::assertSame('Mindestpreis 14,06 € je Position', $minimum['hints'][0]['message']);
    }

    public function testLegacyAndSplitTiersAreRead(): void
    {
        $legacy = Tiers::forSide([['from' => 0, 'purchase' => 4.8, 'sale' => 5.55], ['from' => 10, 'purchase' => 4.5, 'sale' => 5.25], ['from' => 25, 'discount' => 5]], 'total_area', 'sale');
        self::assertSame('total_area', $legacy['basis']);
        self::assertSame(5.25, Tiers::pick($legacy, 15.0)['price']);
        self::assertSame(5.0, Tiers::pick($legacy, 30.0)['discount']);

        $split = ['purchase' => ['basis' => 'piece_area', 'steps' => [['from' => 0, 'price' => 7.5], ['from' => 1, 'price' => 6.5]]], 'sale' => ['basis' => 'none']];
        self::assertNull(Tiers::forSide($split, null, 'sale'));
        self::assertSame(6.5, Tiers::pick(Tiers::forSide($split, null, 'purchase'), 2.0)['price']);
    }

    public function testMaterialAreaTierWithSeparatePurchaseBasisAndBestPriceHint(): void
    {
        // Banner-artig: VK Flächenstaffel über die Position, EK nach Stückfläche (Blockout, Lücke 1)
        $data = EngineCatalog::catalog();
        $data['materials'][self::ALU]['tiers'] = [
            'sale' => ['basis' => 'total_area', 'steps' => [['from' => 0, 'price' => 29.0], ['from' => 10, 'price' => 20.0]]],
            'purchase' => ['basis' => 'piece_area', 'steps' => [['from' => 0, 'price' => 26.0], ['from' => 1, 'price' => 18.0]]],
        ];
        $result = (new PriceEngine())->calculate($this->config(['format' => ['width' => 1000, 'height' => 1000], 'perMotif' => 9]), new Catalog($data), ContractTest::context());
        $api = self::plain($result->toStoreApi());

        self::assertSame(265.5, $result->getSaleTotal()); // 9 m² × 29 + 9 × 0,50
        self::assertSame(166.95, $result->getPurchaseTotal()); // 1 m² je Stück → 18 €/m²: 9 × (18 + 0,45 + 0,10)
        self::assertSame('price.best_price', $api['hints'][0]['code']); // 10 Stk = 10 m² × 20 + 5 = 205 € < 265,50 €
        self::assertSame(['perMotif' => 10], $api['hints'][0]['fix']);
        self::assertStringContainsString('205,00 €', $api['hints'][0]['message']);

        $data['calculations'][EngineCatalog::id('calculation.aluverbund')]['bestPriceMode'] = 'apply';
        $applied = (new PriceEngine())->calculate($this->config(['format' => ['width' => 1000, 'height' => 1000], 'perMotif' => 9]), new Catalog($data), ContractTest::context());
        self::assertSame(205.0, $applied->getSaleTotal());
        self::assertSame('price.best_price_applied', $applied->toStoreApi()['hints'][0]['code']);
    }

    public function testBaseAreaReplacesMaterialPrice(): void
    {
        // Sticker-Zuschnitt (Lücke 9): Wert „kontur“ ersetzt die Preisbasis durch 40 €/m² fest
        $data = EngineCatalog::catalog();
        foreach ($data['calculations'][EngineCatalog::id('calculation.aluverbund')]['optionValues'] as &$row) {
            if ($row['optionValueId'] === EngineCatalog::id('value.schnitt.kontur')) {
                $row['priceComponents'] = [['type' => 'base_area', 'purchase' => 30.0, 'sale' => 40.0]];
            }
        }
        unset($row);
        $result = (new PriceEngine())->calculate($this->config(['format' => ['width' => 1000, 'height' => 1000], 'options' => ['schnitt' => 'kontur']]), new Catalog($data), ContractTest::context());
        self::assertSame(40.5, $result->getSaleTotal()); // 40 × 1 m² + 0,50
    }

    public function testPriceTableWithIntermediateQuantityAndSetupFee(): void
    {
        // Flyer-artig (Lücke 2): Gesamtpreis je Auflage, Zwischenmengen über die Zeile darunter
        $data = EngineCatalog::catalog();
        $calcId = EngineCatalog::id('calculation.aluverbund');
        $data['calculations'][$calcId]['priceTables'] = [[
            'id' => 't1', 'name' => 'A4 4/0', 'materialId' => null, 'optionValueIds' => [EngineCatalog::id('value.farbigkeit.4-0')],
            'priceType' => 'total', 'active' => true, 'position' => 0,
            'rows' => [
                ['quantity' => 100, 'pricePurchase' => 8.0, 'priceSale' => 11.0],
                ['quantity' => 250, 'pricePurchase' => 18.0, 'priceSale' => 25.0],
                ['quantity' => 500, 'pricePurchase' => 30.0, 'priceSale' => 45.0],
            ],
        ]];
        $data['calculations'][$calcId]['priceComponents'] = [];
        $data['calculations'][$calcId]['minimumPriceSale'] = null;
        $data['calculations'][$calcId]['setupPriceSale'] = 5.0;
        $data['calculations'][$calcId]['setupPricePurchase'] = 2.0;
        $data['calculations'][$calcId]['bestPriceMode'] = 'none';

        $result = (new PriceEngine())->calculate($this->config(['format' => ['width' => 210, 'height' => 297], 'perMotif' => 300]), new Catalog($data), ContractTest::context());
        self::assertSame(35.0, $result->getSaleTotal()); // 300 × 0,10 + 5,00 Einrichtung
        self::assertSame(53.6, $result->getPurchaseTotal()); // 300 × (0,072 + 0,10 EK rechteckig) + 2,00

        // keine passende Tabelle (4/4 hat keine) → kein Preis
        $none = self::plain((new PriceEngine())->calculate($this->config(['options' => ['farbigkeit' => '4-4']]), new Catalog($data), ContractTest::context())->toStoreApi());
        self::assertFalse($none['valid']);
        self::assertSame('price.not_available', $none['errors'][0]['code']);
    }

    public function testProfileRulesFixedHiddenRestrictAndSurcharge(): void
    {
        // Duschrückwand-artig (KONZEPT 3.6): Veredelung fest, Lochbohrung ausgeblendet = Nein, Schnitt nur rechteckig, +10 %
        $data = EngineCatalog::catalog();
        $data['profile']['surchargePercent'] = 10.0;
        $data['profile']['options'] = [
            ['optionGroupId' => EngineCatalog::id('group.veredelung'), 'materialId' => null, 'mode' => 'fixed', 'valueIds' => [], 'defaultValueId' => EngineCatalog::id('value.veredelung.lam-matt'), 'position' => null],
            ['optionGroupId' => EngineCatalog::id('group.bohrung'), 'materialId' => null, 'mode' => 'hidden', 'valueIds' => [], 'defaultValueId' => EngineCatalog::id('value.bohrung.nein'), 'position' => null],
            ['optionGroupId' => EngineCatalog::id('group.schnitt'), 'materialId' => null, 'mode' => 'restrict', 'valueIds' => [EngineCatalog::id('value.schnitt.recht')], 'defaultValueId' => null, 'position' => null],
        ];
        $api = self::plain((new PriceEngine())->calculate(
            $this->config(['format' => ['width' => 1000, 'height' => 1000], 'options' => ['veredelung' => 'ag-2', 'bohrung' => 'ja', 'schnitt' => 'kontur']]),
            new Catalog($data),
            ContractTest::context(),
        )->toStoreApi());

        self::assertSame(['farbigkeit', 'veredelung', 'schnitt'], $api['activeGroups']);
        self::assertSame(['farbigkeit' => '4-0', 'veredelung' => 'lam-matt', 'schnitt' => 'recht', 'bohrung' => 'nein'], $api['configuration']['options']);
        // Schnitt „kontur“ (Profil schränkt ein) und Bohrung „ja“ (ausgeblendet) bietet das Produkt nicht an: option.replaced (M27-1 a)
        self::assertSame(['option.fixed', 'option.replaced', 'option.replaced'], array_column($api['hints'], 'code'));
        self::assertSame(
            [['options.bohrung', 'ja', 'nein'], ['options.schnitt', 'kontur', 'recht']],
            array_map(static fn (array $h) => [$h['field'], $h['requested'], $h['taken']], \array_slice($api['hints'], 1)),
        );
        self::assertSame(41.25, $api['price']['total']); // (29 + 8) × 1 + 0,50 = 37,50 × 1,10
    }

    public function testFixedFormatsPreselectTheDefaultFormat(): void
    {
        // feste Formate (z. B. Rollup): ohne Wahl den Standard der Kalkulation bzw. der Profilregel vorauswählen
        $data = EngineCatalog::catalog();
        $calcId = EngineCatalog::id('calculation.aluverbund');
        $groupId = 't-format';
        $data['groups'][$groupId] = ['id' => $groupId, 'technicalName' => 'ld-format', 'name' => 'Format', 'type' => 'format', 'scope' => 'position', 'displayType' => 'tiles', 'required' => true, 'position' => 99];
        foreach (['a4' => [210, 297, false], 'a3' => [297, 420, true]] as $name => [$width, $height, $isDefault]) {
            $data['values']['t-' . $name] = ['id' => 't-' . $name, 'optionGroupId' => $groupId, 'technicalName' => $name, 'name' => strtoupper($name), 'position' => 1, 'width' => $width, 'height' => $height];
            $data['calculations'][$calcId]['optionValues'][] = [
                'id' => 't-assign-' . $name, 'optionValueId' => 't-' . $name, 'materialId' => null, 'active' => true, 'isDefault' => $isDefault,
                'position' => 100, 'priceComponents' => null, 'tiers' => null, 'conditions' => null,
            ];
        }
        $data['calculations'][$calcId]['formatMode'] = 'fixed';
        $input = $this->config([]);
        unset($input['format']);

        $api = self::plain((new PriceEngine())->calculate($input, new Catalog($data), ContractTest::context())->toStoreApi());
        self::assertSame([], array_column($api['errors'], 'code'), 'kein format.fixed_required');
        self::assertSame(['width' => 297, 'height' => 420, 'formatValueId' => 't-a3'], $api['configuration']['format'], 'Standard der Kalkulation (isDefault)');
        self::assertSame('a3', $api['configuration']['options']['ld-format'], 'gewähltes Format auch unter options');

        // Konfigurator (Vertrag configurator.schema.json): Format-Werte mit id, defaults mit Standard-Format
        $out = self::plain((new \Lohndruckerei\Mensura\Service\Calculation\ConfiguratorBuilder())->build(new Catalog($data), ContractTest::context()));
        $format = array_values(array_filter($out['groups'], static fn (array $g) => $g['technicalName'] === 'ld-format'))[0];
        self::assertEqualsCanonicalizing(['t-a4', 't-a3'], array_column($format['values'], 'id'));
        self::assertSame(['width' => 297, 'height' => 420, 'formatValueId' => 't-a3'], $out['defaults']['format']);
        self::assertSame('a3', $out['defaults']['options']['ld-format']);
        $standard = array_values(array_filter($out['groups'], static fn (array $g) => $g['type'] === 'standard'))[0];
        self::assertArrayNotHasKey('id', $standard['values'][0], 'id nur an Format-Werten');

        $data['profile']['options'] = [['optionGroupId' => $groupId, 'materialId' => null, 'mode' => 'restrict', 'valueIds' => ['t-a4'], 'defaultValueId' => 't-a4', 'position' => null]];
        $api = self::plain((new PriceEngine())->calculate($input, new Catalog($data), ContractTest::context())->toStoreApi());
        self::assertSame(['width' => 210, 'height' => 297, 'formatValueId' => 't-a4'], $api['configuration']['format'], 'Profilregel vor Kalkulation');
        $out = self::plain((new \Lohndruckerei\Mensura\Service\Calculation\ConfiguratorBuilder())->build(new Catalog($data), ContractTest::context()));
        self::assertSame('a4', $out['defaults']['options']['ld-format']);

        // Nicht-Standard-Format gewählt (restrict a4,a3, Standard a4): mit id, nur über options, und im Widerspruch
        $data['profile']['options'][0]['valueIds'] = ['t-a4', 't-a3'];
        $calc = fn (array $in) => self::plain((new PriceEngine())->calculate($in + $input, new Catalog($data), ContractTest::context())->toStoreApi());
        $withId = $calc(['format' => ['formatValueId' => 't-a3']]);
        self::assertTrue($withId['valid'], json_encode($withId['errors']));
        self::assertSame(['width' => 297, 'height' => 420, 'formatValueId' => 't-a3'], $withId['configuration']['format'], 'mit id');

        $byName = $calc(['format' => ['width' => 297, 'height' => 420], 'options' => ['ld-format' => 'a3']]);
        self::assertSame(['width' => 297, 'height' => 420, 'formatValueId' => 't-a3'], $byName['configuration']['format'], 'ohne id: options[ld-format] gilt, nicht still der Standard');
        self::assertNotContains('format.value_reset', array_column($byName['hints'], 'code'));

        $conflict = $calc(['format' => ['formatValueId' => 't-a3'], 'options' => ['ld-format' => 'a4']]);
        self::assertSame('t-a3', $conflict['configuration']['format']['formatValueId'], 'Widerspruch: formatValueId gewinnt');
        self::assertSame('a3', $conflict['configuration']['options']['ld-format']);
        self::assertContains('format.value_reset', array_column($conflict['hints'], 'code'), 'Widerspruch nie still');

        $unknown = $calc(['options' => ['ld-format' => 'a0']]);
        self::assertSame('t-a4', $unknown['configuration']['format']['formatValueId'], 'unbekannter Name: Standard …');
        self::assertContains('format.value_reset', array_column($unknown['hints'], 'code'), '… mit Hinweis');
    }

    public function testConditionsExcludeAndRequire(): void
    {
        $data = EngineCatalog::catalog();
        foreach ($data['calculations'][EngineCatalog::id('calculation.aluverbund')]['optionValues'] as &$row) {
            if ($row['optionValueId'] === EngineCatalog::id('value.veredelung.ag-2')) {
                // Anti-Graffiti nicht mit unbedruckt
                $row['conditions'] = ['excludes' => [EngineCatalog::id('value.farbigkeit.0-0')]];
            }
            if ($row['optionValueId'] === EngineCatalog::id('value.schnitt.kontur')) {
                // Konturschnitt setzt eine Veredelung „Laminat matt“ voraus
                $row['conditions'] = ['requires' => [EngineCatalog::id('value.veredelung.lam-matt')]];
            }
        }
        unset($row);
        $api = self::plain((new PriceEngine())->calculate(
            $this->config(['options' => ['farbigkeit' => '0-0', 'veredelung' => 'ag-2', 'schnitt' => 'kontur']]),
            new Catalog($data),
            ContractTest::context(),
        )->toStoreApi());

        self::assertSame('keine', $api['configuration']['options']['veredelung']);
        self::assertSame('recht', $api['configuration']['options']['schnitt']);
        self::assertSame(['option.excluded', 'option.excluded', 'price.minimum_applied'], array_column($api['hints'], 'code'));
    }

    public function testSplitModeSharesQuantityAndChargesPerMotif(): void
    {
        $data = EngineCatalog::catalog();
        $calcId = EngineCatalog::id('calculation.aluverbund');
        $data['calculations'][$calcId]['motifMode'] = 'split';
        $data['calculations'][$calcId]['priceComponents'][] = ['type' => 'per_motif', 'purchase' => 1.0, 'sale' => 2.0];
        $data['calculations'][$calcId]['minimumPriceSale'] = null;
        $result = (new PriceEngine())->calculate($this->config(['format' => ['width' => 100, 'height' => 100], 'motifs' => 5, 'perMotif' => 100]), new Catalog($data), ContractTest::context());
        // 100 Stk gesamt × (29 × 0,01 + 0,50) + 5 Sorten × 2,00
        self::assertSame(89.0, $result->getSaleTotal());
        self::assertSame(100, $result->toStoreApi()['price']['quantity']);
    }

    public function testQuantityAndMotifLimits(): void
    {
        $data = EngineCatalog::catalog();
        $data['profile']['maxQuantity'] = 20;
        $data['calculations'][EngineCatalog::id('calculation.aluverbund')]['maxMotifs'] = 3;
        $api = self::plain((new PriceEngine())->calculate($this->config(['motifs' => 4, 'perMotif' => 10]), new Catalog($data), ContractTest::context())->toStoreApi());
        self::assertFalse($api['valid']);
        self::assertSame(['quantity.motifs_max', 'quantity.max'], array_column($api['errors'], 'code'));
        self::assertSame(['perMotif' => 5], $api['errors'][1]['fix']);
        self::assertArrayNotHasKey('price', $api);
    }

    public function testCurrencyFactorAndRoundingNeverBelowMinimum(): void
    {
        // CHF-Kanal mit Faktor 0,95: 353,00 € → 335,35 CHF (EK ebenso umgerechnet, Deckungsbeitrag in einer Währung)
        $config = $this->config(['format' => ['width' => 1000, 'height' => 500], 'perMotif' => 10, 'options' => ['farbigkeit' => '4-4', 'veredelung' => 'ag-2', 'bohrung' => 'ja', 'schnitt' => 'kontur']]);
        $chf = new CalculationContext(currency: 'CHF', currencyFactor: 0.95);
        $result = (new PriceEngine())->calculate($config, new Catalog(EngineCatalog::catalog()), $chf);
        self::assertSame(335.35, $result->getSaleTotal());
        self::assertSame(272.18, $result->getPurchaseTotal()); // 286,50 × 0,95 = 272,175
        self::assertSame('CHF', self::plain($result->toStoreApi())['price']['currency']);

        // Endpreis-Rundung auf ganze Euro darf den Mindestpreis 13,40 nicht unterschreiten (13,40 → 14, nicht 13)
        $data = EngineCatalog::catalog();
        $calcId = EngineCatalog::id('calculation.aluverbund');
        $data['calculations'][$calcId]['priceRounding'] = 1.0;
        $data['materials'][self::ALU]['minimumPriceSale'] = 13.40;
        $minimum = (new PriceEngine())->calculate($this->config([]), new Catalog($data), ContractTest::context());
        self::assertSame(14.0, $minimum->getSaleTotal());
    }

    public function testHardLimitsWithoutConfiguredLimitsAndNoOverflow(): void
    {
        // Demo-Daten setzen weder maxQuantity noch maxMotifs → feste Obergrenzen greifen
        $api = self::plain($this->calc(['perMotif' => 1e20])->toStoreApi());
        self::assertFalse($api['valid']);
        self::assertSame(['quantity.max'], array_column($api['errors'], 'code'));
        self::assertSame(['perMotif' => PriceEngine::HARD_MAX_QUANTITY], $api['errors'][0]['fix']);

        $api = self::plain($this->calc(['motifs' => PHP_INT_MAX, 'perMotif' => PHP_INT_MAX])->toStoreApi());
        self::assertFalse($api['valid']);
        self::assertSame(['quantity.motifs_max', 'quantity.max'], array_column($api['errors'], 'code'));

        // genau an der Grenze gültig; Unsinn wie Text oder negative Werte wird wie bisher zu 1
        self::assertTrue(self::plain($this->calc(['perMotif' => PriceEngine::HARD_MAX_QUANTITY])->toStoreApi())['valid']);
        self::assertSame(1, self::plain($this->calc(['perMotif' => 'abc', 'motifs' => -5])->toStoreApi())['configuration']['perMotif']);
    }

    public function testDeliveryAvailabilityAndReset(): void
    {
        $api = self::plain($this->calc(['perMotif' => 60, 'deliveryValue' => 'express'])->toStoreApi());
        self::assertSame('standard', $api['configuration']['deliveryValue']);
        self::assertSame('delivery.reset', $api['hints'][0]['code']);
        self::assertFalse($api['delivery'][1]['available']);
        self::assertSame('nur bis 50 Stück', $api['delivery'][1]['reason']);

        $express = $this->calc(['format' => ['width' => 1000, 'height' => 500], 'perMotif' => 10, 'deliveryValue' => 'express']);
        self::assertSame(195.0, $express->getSaleTotal()); // 150 × 1,30
    }

    public function testMaterialSwitchKeepsSharedGroupsAndUnknownMaterialFallsBack(): void
    {
        $api = self::plain($this->calc(['materialId' => self::ACRYL, 'options' => ['farbigkeit' => '0-0', 'bohrung' => 'ja', 'kanten' => 'ja']])->toStoreApi());
        self::assertSame(['farbigkeit' => '0-0', 'kanten' => 'ja', 'bohrung' => 'ja', 'schnitt' => 'recht'], $api['configuration']['options']);
        self::assertSame([], $api['hints']);

        $fallback = self::plain($this->calc(['materialId' => str_repeat('f', 32)])->toStoreApi());
        self::assertSame(self::ALU, $fallback['configuration']['materialId']);
        self::assertSame('material.reset', $fallback['hints'][0]['code']);
    }

    public function testDeliveryCalendarRespectsCutoffWeekendAndHolidays(): void
    {
        $tz = new \DateTimeZone('Europe/Berlin');
        $before = new DeliveryCalendar(new CalculationContext(now: new \DateTimeImmutable('2026-11-06 11:00', $tz)));
        self::assertSame('2026-11-09', $before->dateFor(1)->format('Y-m-d'));
        $after = new DeliveryCalendar(new CalculationContext(now: new \DateTimeImmutable('2026-11-06 11:45', $tz)));
        self::assertSame('2026-11-10', $after->dateFor(1)->format('Y-m-d'));
        $holiday = new DeliveryCalendar(new CalculationContext(now: new \DateTimeImmutable('2026-12-23 09:00', $tz), holidays: ['2026-12-24', '2026-12-25']));
        self::assertSame('2026-12-28', $holiday->dateFor(1)->format('Y-m-d'));
    }

    /**
     * Lieferzeit mit Ordos zentralem Kalender (Vertrag 1.29, UEBERGABE-KALENDER „Mensura“): Annahme nach `orders`,
     * Produktion nach `production`; Mensuras `workingDays`/`holidays` gelten dann nicht.
     */
    public function testDeliveryCalendarReadsOrdoOrdersAndProductionDays(): void
    {
        $tz = new \DateTimeZone('Europe/Berlin');
        $ordo = static fn (array $off) => new class($off) {
            /** @param array<string, list<string>> $off */
            public function __construct(private readonly array $off)
            {
            }

            public function isDay(string $day, string $type = 'work', ?string $carrier = null): bool
            {
                $weekend = (int) (new \DateTimeImmutable($day))->format('N') >= 6;

                return !$weekend && !\in_array($day, $this->off[$type] ?? [], true);
            }
        };
        $context = static fn (string $now, array $off) => new CalculationContext(
            now: new \DateTimeImmutable($now, $tz),
            holidays: ['2026-11-10'],
            calendar: OrdoWorkCalendar::orFallback($ordo($off), new MensuraAcceptanceCalendar([1, 2, 3, 4, 5], ['2026-11-10'])),
        );

        // Fr 06.11. 11:00, Mo 09.11. produktionsfrei → 1 Produktionstag = Di 10.11. (Mensuras Feiertag 10.11. gilt nicht)
        self::assertSame('2026-11-10', (new DeliveryCalendar($context('2026-11-06 11:00', ['production' => ['2026-11-09']])))->dateFor(1)->format('Y-m-d'));
        // Fr 06.11. annahmefrei → Annahme Mo 09.11., 1 Produktionstag = Di 10.11.
        self::assertSame('2026-11-10', (new DeliveryCalendar($context('2026-11-06 10:00', ['orders' => ['2026-11-06']])))->dateFor(1)->format('Y-m-d'));
        // Annahme heute, aber heute keine Produktion: Beginn am nächsten Produktionstag (Mo 09.11.), 0 Tage = Mo 09.11.
        self::assertSame('2026-11-09', (new DeliveryCalendar($context('2026-11-06 10:00', ['production' => ['2026-11-06']])))->dateFor(0)->format('Y-m-d'));
        // ohne Sperren wie bisher: Fr 11:00 → Mo 09.11.
        self::assertSame('2026-11-09', (new DeliveryCalendar($context('2026-11-06 11:00', [])))->dateFor(1)->format('Y-m-d'));
    }

    public function testAreaPerPositionWithMinimumAndSteps(): void
    {
        // Folie (Entscheidung 07.11.2026): Fläche = Länge × Breite × Stück der ganzen Position, bis 1 m² gleicher
        // Grundpreis, darüber in Schritten (hier 0,1 m²); Optionen je m² nutzen dieselbe abgerechnete Fläche.
        $data = EngineCatalog::catalog();
        $calcId = EngineCatalog::id('calculation.aluverbund');
        $data['materials'][self::ALU]['priceSale'] = 12.0;
        $data['materials'][self::ALU]['pricePurchase'] = 7.0;
        $data['calculations'][$calcId]['priceComponents'] = [['type' => 'per_piece', 'purchase' => 0.05, 'sale' => 0.10]];
        $data['calculations'][$calcId]['minimumPriceSale'] = null;
        $data['calculations'][$calcId]['minimumPricePurchase'] = null;
        $data['calculations'][$calcId]['minArea'] = 1.0;
        $data['calculations'][$calcId]['areaRounding'] = 0.1;
        $data['calculations'][$calcId]['areaScope'] = 'total';

        // 5 × 0,1 m² = 0,5 m² → abgerechnet 1,0 m²: 12,00 + 5 × 0,10
        $small = (new PriceEngine())->calculate($this->config(['format' => ['width' => 250, 'height' => 400], 'perMotif' => 5]), new Catalog($data), ContractTest::context());
        self::assertSame(12.5, $small->getSaleTotal());
        self::assertSame(['piece' => 0.1, 'total' => 0.5, 'billed' => 1.0], array_intersect_key($small->getAreas(), ['piece' => 0, 'total' => 0, 'billed' => 0]));
        self::assertSame(0.5, self::plain($small->toStoreApi())['price']['area']);

        // 3 × 0,41 m² = 1,23 m² → 1,3 m²; Laminat matt (+8 €/m²) auf dieselbe Fläche: (12 + 8) × 1,3 + 3 × 0,10
        $config = $this->config(['format' => ['width' => 410, 'height' => 1000], 'perMotif' => 3, 'options' => ['veredelung' => 'lam-matt']]);
        $large = (new PriceEngine())->calculate($config, new Catalog($data), ContractTest::context());
        self::assertSame(26.3, $large->getSaleTotal());
        self::assertSame(1.3, $large->getAreas()['billed']);
        self::assertSame(16.7, $large->getPurchaseTotal()); // (7 + 5,5) × 1,3 + 3 × 0,05 + 3 × 0,10 EK rechteckig

        // zum Vergleich je Stück: jedes Stück mindestens 1 m² → 3 m²
        $data['calculations'][$calcId]['areaScope'] = 'piece';
        $perPiece = (new PriceEngine())->calculate($config, new Catalog($data), ContractTest::context());
        self::assertSame(60.3, $perPiece->getSaleTotal());
    }

    public function testBasePriceMinimumAreaAndMinimumPricePerMaterial(): void
    {
        // Grundpreise und Mindestflächen je Material variabel: Folie A ab 1 m² (Kalkulation), Folie B ab 0,5 m² (Material)
        $data = EngineCatalog::catalog();
        $calcId = EngineCatalog::id('calculation.aluverbund');
        $data['calculations'][$calcId]['priceComponents'] = [];
        $data['calculations'][$calcId]['minimumPriceSale'] = null;
        $data['calculations'][$calcId]['minArea'] = 1.0;
        $data['calculations'][$calcId]['areaRounding'] = 0.1;
        $data['materials'][self::ALU]['priceSale'] = 10.0;
        $config = $this->config(['format' => ['width' => 200, 'height' => 300], 'perMotif' => 5]); // 5 × 0,06 = 0,3 m²

        $folieA = (new PriceEngine())->calculate($config, new Catalog($data), ContractTest::context());
        self::assertSame(1.0, $folieA->getAreas()['billed']);
        self::assertSame(10.0, $folieA->getSaleTotal());

        $data['materials'][self::ALU]['minArea'] = 0.5;
        $folieB = (new PriceEngine())->calculate($config, new Catalog($data), ContractTest::context());
        self::assertSame(0.5, $folieB->getAreas()['billed']);
        self::assertSame(0.5, $folieB->getAreas()['minArea']);
        self::assertSame(5.0, $folieB->getSaleTotal());

        // Grundpreis je Stück am Material (Mesh-Banner 0,20 €/Stk) und eigener Mindestpreis des Materials
        $data['materials'][self::ALU]['priceComponents'] = [['type' => 'per_piece', 'purchase' => 0.1, 'sale' => 0.20]];
        $data['materials'][self::ALU]['minimumPriceSale'] = 8.90;
        $minimum = (new PriceEngine())->calculate($config, new Catalog($data), ContractTest::context());
        self::assertSame(8.9, $minimum->getSaleTotal()); // 0,5 × 10 + 5 × 0,20 = 6,00 < 8,90
        self::assertSame('price.minimum_applied', self::plain($minimum->toStoreApi())['hints'][0]['code']);
        $larger = (new PriceEngine())->calculate($this->config(['format' => ['width' => 1000, 'height' => 1000], 'perMotif' => 2]), new Catalog($data), ContractTest::context());
        self::assertSame(20.4, $larger->getSaleTotal()); // 2 m² × 10 + 2 × 0,20 – Mindestpreis greift nicht mehr
    }

    public function testDisplaySwitchesFromPluginProfileAndGroup(): void
    {
        // Fokus auf den Gesamtpreis: Plugin blendet Aufpreise aus, Profil zusätzlich den Preis je m²,
        // Optionsgruppe Veredelung ohne Aufpreise
        $data = EngineCatalog::catalog();
        $data['profile']['display'] = ['showPerSqm' => false];
        $data['groups'][EngineCatalog::id('group.veredelung')]['showPriceHint'] = false;
        $context = new CalculationContext(display: ['showPriceHints' => false] + CalculationContext::DISPLAY_DEFAULTS);
        $out = self::plain((new \Lohndruckerei\Mensura\Service\Calculation\ConfiguratorBuilder())->build(new Catalog($data), $context));

        self::assertSame(['showPriceHints' => false, 'showArea' => true, 'showPerSqm' => false, 'showPerPiece' => true, 'showFromPrice' => true], $out['display']);
        $groups = array_column($out['groups'], null, 'technicalName');
        self::assertFalse($groups['veredelung']['showPriceHint']);
        self::assertArrayNotHasKey('showPriceHint', $groups['farbigkeit']);
    }

    public function testTotalGrossOnlyWithKnownTaxRate(): void
    {
        $config = $this->config(['format' => ['width' => 1000, 'height' => 500], 'perMotif' => 10, 'options' => ['farbigkeit' => '4-4', 'veredelung' => 'ag-2', 'bohrung' => 'ja', 'schnitt' => 'kontur']]);
        $withTax = new CalculationContext(now: new \DateTimeImmutable('2026-11-06 10:00', new \DateTimeZone('Europe/Berlin')), taxRate: 19.0);
        $price = self::plain((new PriceEngine())->calculate($config, new Catalog(EngineCatalog::catalog()), $withTax)->toStoreApi())['price'];
        self::assertSame(353.0, (float) $price['total']);
        self::assertSame(420.07, $price['totalGross']); // wie im Warenkorb: 353,00 × 1,19

        $taxFree = new CalculationContext(taxRate: 0.0);
        self::assertSame(353.0, (float) self::plain((new PriceEngine())->calculate($config, new Catalog(EngineCatalog::catalog()), $taxFree)->toStoreApi())['price']['totalGross']);
        self::assertArrayNotHasKey('totalGross', self::plain($this->calc($config)->toStoreApi())['price']);
    }

    public function testFromPriceIncludesProfileSurcharges(): void
    {
        // Spezialprodukt: Profil +10 % und +2,00 €/m², Profil-Material Alu +5 % → (29 + 2) × 1,15 = 35,65 €/m²
        $data = EngineCatalog::catalog();
        $data['profile']['surchargePercent'] = 10.0;
        $data['profile']['priceComponents'] = [['type' => 'per_area', 'sale' => 2.0]];
        $data['profile']['materials'][0]['surchargePercent'] = 5.0;
        $out = self::plain((new \Lohndruckerei\Mensura\Service\Calculation\ConfiguratorBuilder())->build(new Catalog($data), ContractTest::context()));
        self::assertSame(35.65, $out['materials'][0]['fromPricePerSqm']);
        self::assertSame(70.4, $out['materials'][1]['fromPricePerSqm']); // Acryl (62 + 2) × 1,10 – ohne Material-Aufschlag
    }

    public function testBestPriceUsesDeliveryTiersAndIgnoresInactiveTables(): void
    {
        // Express wird ab 20 Stück günstiger (Staffel am Lieferzeit-Wert ersetzt den Aufschlag +30 % durch −50 %)
        $data = EngineCatalog::catalog();
        $calcId = EngineCatalog::id('calculation.aluverbund');
        foreach ($data['calculations'][$calcId]['optionValues'] as &$row) {
            if ($row['optionValueId'] === EngineCatalog::id('value.lieferzeit.express')) {
                $row['tiers'] = ['sale' => ['basis' => 'quantity', 'steps' => [['from' => 20, 'price' => -50.0]]]];
            }
        }
        unset($row);
        // inaktive Preistabelle darf keine Schwellen liefern
        $data['calculations'][$calcId]['priceTables'] = [['id' => 'off', 'materialId' => null, 'optionValueIds' => [], 'priceType' => 'piece', 'active' => false, 'position' => 0, 'rows' => [['quantity' => 500, 'priceSale' => 0.01, 'pricePurchase' => 0.01]]]];

        $config = $this->config(['format' => ['width' => 1000, 'height' => 500], 'perMotif' => 15, 'deliveryValue' => 'express']);
        $engine = new PriceEngine();
        $catalog = new Catalog($data);
        $api = self::plain($engine->calculate($config, $catalog, ContractTest::context())->toStoreApi());
        self::assertSame(292.5, (float) $api['price']['total']); // 15 × 15,00 × 1,30
        self::assertSame('price.best_price', $api['hints'][0]['code']);
        self::assertSame(['perMotif' => 20], $api['hints'][0]['fix']); // 20 × 15,00 × 0,50 = 150,00 €

        $normalized = $engine->normalize($config, $catalog, new \Lohndruckerei\Mensura\Service\Calculation\Messages(), ContractTest::context());
        self::assertSame([['quantity', 20.0]], $engine->bestPriceThresholds($normalized, $catalog));
    }

    public function testAreaRoundingSameForPositionAndPiece(): void
    {
        // Fläche genau auf der Schwelle (1000 × 1300 mm = 1,3 m², Schrittweite 0,1) bleibt in beiden Bezügen 1,3 m²
        $rules = ['minArea' => null, 'areaRounding' => 0.1, 'areaScope' => 'total'];
        $engine = new PriceEngine();
        self::assertSame(1.3, $engine->billedArea($rules, 1000, 1300, 1));
        self::assertSame(1.3, $engine->billedArea(['areaScope' => 'piece'] + $rules, 1000, 1300, 1));
        self::assertSame(1.3, $engine->pieceArea($rules, 1000, 1300));
        // knapp darüber → nächster Schritt; je Stück × Stückzahl
        self::assertSame(1.4, $engine->billedArea($rules, 1000, 1301, 1));
        self::assertSame(2.8, $engine->billedArea(['areaScope' => 'piece'] + $rules, 1000, 1301, 2));
        self::assertSame(0.3, PriceEngine::roundArea(0.30000000000000004, $rules));
    }

    public function testLayoutTestShareFromSettings(): void
    {
        $builder = new \Lohndruckerei\Mensura\Service\Calculation\ConfiguratorBuilder();
        self::assertSame(['share' => 20], $builder->build(new Catalog(EngineCatalog::catalog()), new CalculationContext(layoutTestShare: 20))['layoutTest']);
        self::assertSame(['share' => 100], $builder->build(new Catalog(EngineCatalog::catalog()), new CalculationContext(layoutTestShare: 150))['layoutTest']);
        self::assertSame(['share' => 0], $builder->build(new Catalog(EngineCatalog::catalog()), ContractTest::context())['layoutTest']);
    }

    public function testNoPreselectionRequiresChoiceBeforePrice(): void
    {
        // Wunsch des Benutzers 08.11.2026: Kalkulation „Veredelung ohne Vorauswahl“ → kein Preis, bis gewählt
        $data = EngineCatalog::catalog();
        $calcId = EngineCatalog::id('calculation.aluverbund');
        $veredelung = EngineCatalog::id('group.veredelung');
        $data['calculations'][$calcId]['preselect'] = [$veredelung => false];
        $engine = new PriceEngine();

        $open = self::plain($engine->calculate($this->config([]), new Catalog($data), ContractTest::context(), true)->toStoreApi());
        self::assertFalse($open['valid']);
        self::assertSame(['option.choose'], array_column($open['errors'], 'code'));
        self::assertSame('options.veredelung', $open['errors'][0]['field']);
        self::assertSame('Bitte Veredelung wählen', $open['errors'][0]['message']);
        self::assertArrayNotHasKey('price', $open);
        self::assertArrayNotHasKey('veredelung', $open['configuration']['options']);
        self::assertSame(['farbigkeit', 'veredelung', 'bohrung', 'schnitt'], $open['activeGroups'], 'offene Gruppe bleibt sichtbar, in Reihenfolge');

        $chosen = self::plain($engine->calculate($this->config(['options' => ['veredelung' => 'keine']]), new Catalog($data), ContractTest::context())->toStoreApi());
        self::assertTrue($chosen['valid']);
        self::assertSame(12.5, (float) $chosen['price']['total']);

        // Konfigurator: Gruppe ohne Vorauswahl, Vorbelegung ohne diese Gruppe
        $out = self::plain((new \Lohndruckerei\Mensura\Service\Calculation\ConfiguratorBuilder())->build(new Catalog($data), ContractTest::context()));
        $groups = array_column($out['groups'], null, 'technicalName');
        self::assertFalse($groups['veredelung']['preselect']);
        self::assertArrayNotHasKey('preselect', $groups['farbigkeit']);
        self::assertArrayNotHasKey('veredelung', $out['defaults']['options']);
        self::assertArrayNotHasKey('veredelung', $out['materials'][0]['defaults']);
        self::assertSame('4-0', $out['materials'][0]['defaults']['farbigkeit']);

        // Profil überschreibt: Vorauswahl wieder an (allgemeine Regel), für Acryl gilt die Kalkulation Acryl
        $data['profile']['options'] = [['optionGroupId' => $veredelung, 'materialId' => null, 'mode' => 'inherit', 'valueIds' => null, 'defaultValueId' => null, 'preselect' => true, 'position' => null]];
        self::assertTrue($engine->calculate($this->config([]), new Catalog($data), ContractTest::context())->isValid());

        // freiwillige Gruppe ohne Vorauswahl bleibt leer, Preis trotzdem
        $data['profile']['options'] = [];
        $data['groups'][$veredelung]['required'] = false;
        $optional = self::plain($engine->calculate($this->config([]), new Catalog($data), ContractTest::context())->toStoreApi());
        self::assertTrue($optional['valid']);
        self::assertArrayNotHasKey('veredelung', $optional['configuration']['options']);
    }

    public function testMaterialDefaultsAreCheapestWithoutDiscounts(): void
    {
        // Regel 08.11.2026 „immer den günstigsten Fall vorauswählen“: Standard „Laminat matt“ (+8 €/m²) verliert gegen „keine“;
        // „0/0 unbedruckt“ (−8 €/m², Abschlag) wird nie vorausgewählt
        $data = EngineCatalog::catalog();
        foreach ($data['calculations'][EngineCatalog::id('calculation.aluverbund')]['optionValues'] as &$row) {
            if (\in_array($row['optionValueId'], [EngineCatalog::id('value.veredelung.keine'), EngineCatalog::id('value.veredelung.lam-matt')], true)) {
                $row['isDefault'] = $row['optionValueId'] === EngineCatalog::id('value.veredelung.lam-matt');
            }
        }
        unset($row);
        $out = self::plain((new \Lohndruckerei\Mensura\Service\Calculation\ConfiguratorBuilder())->build(new Catalog($data), ContractTest::context()));

        self::assertSame('keine', $out['materials'][0]['defaults']['veredelung']);
        self::assertSame('4-0', $out['materials'][0]['defaults']['farbigkeit']);
        self::assertSame('lam-matt', $out['defaults']['options']['veredelung'], 'Startkonfiguration unverändert (Standardwert)');

        // G-2 (21.12.2026): Gruppe mit preselectStandard (z. B. Daten-Check) – der Standardwert gewinnt trotz Aufpreis
        $data['groups'][EngineCatalog::id('group.veredelung')]['preselectStandard'] = true;
        $out = self::plain((new \Lohndruckerei\Mensura\Service\Calculation\ConfiguratorBuilder())->build(new Catalog($data), ContractTest::context()));
        self::assertSame('lam-matt', $out['materials'][0]['defaults']['veredelung']);
        self::assertSame('4-0', $out['materials'][0]['defaults']['farbigkeit'], 'andere Gruppen weiter günstigster Fall');
    }

    public function testEnglishTexts(): void
    {
        $api = self::plain((new PriceEngine())->calculate($this->config([]), new Catalog(EngineCatalog::catalog('en')), ContractTest::context(null, 'en'))->toStoreApi());
        self::assertSame('Minimum price 12.50 € per item', $api['hints'][0]['message']);
    }

    /** Store-API-Antwort als reines Array (wie nach JSON). */
    private static function plain(array $api): array
    {
        return json_decode((string) json_encode($api), true);
    }

    private function calc(array $overrides): \Lohndruckerei\Mensura\Service\Calculation\CalculationResult
    {
        return (new PriceEngine())->calculate($this->config($overrides), new Catalog(EngineCatalog::catalog()), ContractTest::context(), true);
    }

    /** @return array<string, mixed> */
    private function config(array $overrides): array
    {
        return $overrides + [
            'schema' => 1,
            'productId' => EngineCatalog::PRODUCT_ID,
            'materialId' => self::ALU,
            'format' => ['width' => 600, 'height' => 400],
            'motifs' => 1,
            'perMotif' => 1,
            'options' => [],
            'deliveryValue' => 'standard',
        ];
    }
}
