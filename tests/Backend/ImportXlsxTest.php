<?php

declare(strict_types=1);

namespace Lohndruckerei\Mensura\Tests\Backend;

use Lohndruckerei\Mensura\Service\Calculation\PrintSpec;
use Lohndruckerei\Mensura\Service\Import\ImportPlan;
use Lohndruckerei\Mensura\Service\Import\SortimentImport;
use Lohndruckerei\Mensura\Service\Import\XlsxReader;
use PHPUnit\Framework\TestCase;

/**
 * Sortiment-Import (`mensura:import:xlsx`, KONZEPT 3e) gegen die Mini-Fixture tests/Backend/fixtures/import/sortiment-mini.xlsx
 * (erzeugt von erzeugen.py). Der Bestand wird hier aus den Schreibaufträgen nachgebildet, so prüft der Test auch die
 * Wiederholbarkeit: ein zweiter Lauf auf den geschriebenen Stand plant nichts mehr.
 */
final class ImportXlsxTest extends TestCase
{
    private const BUSINESS = 'd1b7cd1014c3482b93d50cef59cfe1de';
    private const SUPPLIER = 'aa00000000000000000000000000000a';
    private const PRODUCT = 'bb00000000000000000000000000000b';
    private const FEATURE = 'fa00000000000000000000000000000f';
    private const ACCESSORY_PRODUCT = 'cc00000000000000000000000000000c';

    public function testReaderReadsSheetsAndCells(): void
    {
        $sheets = $this->sheets();

        self::assertSame(['Anleitung', 'Kategorien', 'Artikel', 'Kalkulationen', 'Materialien', 'Staffeln', 'Optionen', 'Optionspreise', 'Listen'], array_keys($sheets));
        self::assertSame('Technischer Name', $sheets['Materialien'][0][0]);
        self::assertSame('mat-a', $sheets['Materialien'][2][0]);
        self::assertSame('1,25', $sheets['Kalkulationen'][2][13], 'Text mit Komma bleibt Text');
        self::assertSame('0.5', $sheets['Kalkulationen'][2][12], 'Zahl als Text in Punktschreibweise');
        self::assertSame('', $sheets['Kalkulationen'][2][11] ?? '', 'leere Zelle');
    }

    public function testFirstRunPlansOnlyConfirmedRows(): void
    {
        $plan = $this->plan($this->state());
        $sheets = $plan->sheets();

        self::assertSame(0, $plan->errorCount(), implode("\n", $plan->lines()));
        self::assertSame(['rows' => 3, 'confirmed' => 2, 'skipped' => 1], array_intersect_key($sheets['Materialien'], ['rows' => 0, 'confirmed' => 0, 'skipped' => 0]));
        self::assertSame(['Optionsgruppe laminat', 'Optionswert laminat|kein-laminat', 'Optionswert laminat|matt'], $sheets['Optionen']['new'], 'Entwurf (glanz, entwurf-gruppe) übersprungen');
        self::assertSame(['Optionsset folie-test', 'Kalkulation folie-test'], $sheets['Kalkulationen']['new']);
        self::assertSame(['Merkmal haltbarkeit', 'Material mat-a', 'Material mat-b', 'Merkmalswert haltbarkeit mat-a', 'Merkmalswert haltbarkeit mat-b', 'Merkmalswert einsatz mat-b', 'Gruppenstaffel Gewerbe material mat-a'], $sheets['Materialien']['new']);
        self::assertSame(['Merkmal einsatz' => [['field' => 'choices', 'old' => ['innen'], 'new' => ['innen', 'außen']]]], $sheets['Materialien']['changed'], 'vorhandenes Merkmal: Auswahl nur ergänzt');
        self::assertContains('Artikel fehlt, Produktprofil nicht angelegt (Artikel kommen über den Shopware-Import) (1): SW-T2', $sheets['Artikel']['hints']);
        self::assertContains('Kategorien legt der Mensura-Import nicht an (Shopware Import/Export).', $sheets['Kategorien']['hints']);

        $writes = $this->writes($plan);
        self::assertSame(
            ['ld_mensura_option_group', 'ld_mensura_option_value', 'ld_mensura_option_set', 'ld_mensura_calculation', 'ld_mensura_feature', 'ld_mensura_material', 'ld_mensura_calculation#2', 'ld_mensura_feature_value', 'ld_mensura_calculation_option_value', 'ld_mensura_customer_group_tier', 'ld_mensura_product_profile'],
            array_keys($writes),
            'Schreibreihenfolge: Fremdschlüssel zuerst, Zuordnung Kalkulation ↔ Material nach den Materialien',
        );

        $calculation = $writes['ld_mensura_calculation'][0];
        self::assertSame('folie-test', $calculation['technicalName']);
        self::assertSame([['type' => 'per_piece', 'purchase' => 0.5, 'sale' => 1.25]], $calculation['priceComponents'], 'Komma-Zahl aus Textzelle');
        self::assertSame([1, 2, 5], $calculation['quantitySteps']);
        self::assertTrue($calculation['allowRotation']);
        self::assertSame(self::SUPPLIER, $calculation['supplierId']);
        self::assertSame([['supplierId' => self::SUPPLIER, 'code' => 'K-7']], $calculation['supplierCodes']);
        self::assertSame($writes['ld_mensura_option_set'][0]['id'], $calculation['optionSetId']);
        self::assertSame(['purchase' => null, 'sale' => ['basis' => 'quantity', 'steps' => [['from' => 10.0, 'discount' => 5.0]]]], ['purchase' => $calculation['tiers']['purchase'] ?? null, 'sale' => $calculation['tiers']['sale']]);

        $material = $writes['ld_mensura_material'][0];
        self::assertSame(5.0, $material['pricePurchase'], 'EK wird geschrieben (Store-API-Schutz bleibt unverändert)');
        self::assertSame(10.0, $material['priceSale']);
        self::assertSame([['width' => 1330, 'length' => null], ['width' => 1500, 'length' => 3050]], $material['rawFormats']);
        self::assertSame(0.38, $material['weightPerSqm'], 'g/m² → kg/m²');
        self::assertSame(['group' => 'monomer'], $material['properties']);
        self::assertSame(['name' => 'Material A', 'badges' => ['innen', 'außen'], 'description' => 'Text A'], $material['translations']['de-DE']);
        self::assertSame(['name' => 'Material A EN', 'badges' => ['innen', 'außen'], 'description' => 'Text A'], $material['translations']['en-GB'], 'Systemsprache: englischer Name, sonst deutsche Texte');
        self::assertSame(['name' => 'Material B'], $writes['ld_mensura_material'][1]['translations']['en-GB'], 'ohne Name EN: deutscher Name als Rückfall, leere Zellen nicht gesetzt');
        self::assertSame(['basis' => 'total_area', 'steps' => [['from' => 0.0, 'price' => 10.0], ['from' => 5.0, 'price' => 8.0]]], $material['tiers']['sale'], 'Stufen sortiert');
        self::assertSame(['basis' => 'total_area', 'steps' => [['from' => 0.0, 'price' => 5.0]]], $material['tiers']['purchase']);

        self::assertCount(2, $writes['ld_mensura_calculation#2'][0]['materials'], 'mat-a und mat-b der Kalkulation zugeordnet');

        $tier = $writes['ld_mensura_customer_group_tier'][0];
        self::assertSame(self::BUSINESS, $tier['customerGroupId']);
        self::assertSame($material['id'], $tier['materialId']);
        self::assertSame(12.0, $tier['priceSale']);
        self::assertSame(['basis' => 'total_area', 'steps' => [['from' => 0.0, 'price' => 12.0], ['from' => 5.0, 'price' => 9.5]]], $tier['tiers']);

        $matt = $writes['ld_mensura_calculation_option_value'][1];
        self::assertSame([['type' => 'per_area', 'purchase' => 2.5, 'sale' => 5.0]], $matt['priceComponents']);
        self::assertSame(['excludes' => [$writes['ld_mensura_option_value'][0]['id']]], $matt['conditions']);
        self::assertFalse($matt['isDefault']);

        $profile = $writes['ld_mensura_product_profile'][0];
        self::assertSame(self::PRODUCT, $profile['productId']);
        self::assertSame('guided', $profile['layout']);
        self::assertSame([$material['id'], $writes['ld_mensura_material'][1]['id']], array_column($profile['materials'], 'materialId'));
        [$none, $mattValue] = [$writes['ld_mensura_option_value'][0]['id'], $writes['ld_mensura_option_value'][1]['id']];
        self::assertSame([
            ['optionGroupId' => $writes['ld_mensura_option_group'][0]['id'], 'materialId' => null, 'mode' => 'restrict', 'valueIds' => [$mattValue, $none], 'defaultValueId' => $mattValue, 'position' => 1],
            ['optionGroupId' => $writes['ld_mensura_option_group'][0]['id'], 'materialId' => $material['id'], 'mode' => 'fixed', 'valueIds' => null, 'defaultValueId' => $mattValue, 'position' => 2],
        ], array_map(static fn (array $row) => array_diff_key($row, ['id' => 0]), $profile['options']), 'Optionsregeln: erster Wert = Standard, @material nur für dieses Material');
        self::assertContains('Merkmal neu angelegt (Typ enum, Auswahl aus den Werten) (1): haltbarkeit', $sheets['Materialien']['hints']);
        $feature = $writes['ld_mensura_feature'][0];
        self::assertSame(['haltbarkeit', 'enum', ['3 J', '1-3 J']], [$feature['technicalName'], $feature['type'], $feature['choices']], '„3J“ → „3 J“, „1 - 3 J“ → „1-3 J“');
        self::assertSame('Haltbarkeit', $feature['translations']['en-GB']['name'], 'neues Merkmal: Systemsprache aus dem deutschen Namen');
        self::assertSame([['id' => self::FEATURE, 'choices' => ['innen', 'außen']]], [$writes['ld_mensura_feature'][1]]);
        self::assertSame(
            [[$feature['id'], $material['id'], ['value' => '3 J']], [$feature['id'], $writes['ld_mensura_material'][1]['id'], ['value' => '1-3 J']], [self::FEATURE, $writes['ld_mensura_material'][1]['id'], ['value' => ['außen', 'innen']]]],
            array_map(static fn (array $row) => [$row['featureId'], $row['materialId'], $row['value']], $writes['ld_mensura_feature_value']),
        );
    }

    public function testSecondRunOnWrittenStateChangesNothing(): void
    {
        $state = $this->apply($this->state(), $this->plan($this->state()));
        $again = $this->plan($state);

        self::assertSame(0, $again->changeCount(), implode("\n", $again->lines()));
        self::assertSame([], $again->writes());
        self::assertSame(8, $again->sheets()['Materialien']['unchanged'], 'mat-a, mat-b, Gruppenstaffel, 2 Merkmale, 3 Merkmalswerte');
        self::assertSame(0, $again->errorCount());
    }

    public function testMaterialSourceBecomesDefaultSupplierForLieferLotse(): void
    {
        // INTEGRATION.md 11: „Lieferant“ vor „Quelle“, Großschreibung, Code leer → null; unbekannte Lieferanten meldet der LieferLotse
        $sheets = self::withColumns($this->sheets(), 'Materialien', [
            2 => ['Quelle' => 'Comdatek', 'Lieferantencode' => ' 29.1 '],
            3 => ['Quelle' => 'Linea', 'Lieferant' => 'intern'],
        ]);
        $plan = $this->plan($this->state());
        self::assertSame([], $plan->supplierAssignments(), 'ohne Quelle keine Zuordnung');

        $plan = $this->plan($this->state(), $sheets);
        $materials = array_column($this->writes($plan)['ld_mensura_material'], 'id', 'technicalName');
        self::assertSame([
            ['materialId' => $materials['mat-a'], 'label' => 'mat-a', 'supplierNumber' => 'COMDATEK', 'code' => '29.1', 'isDefault' => true],
            ['materialId' => $materials['mat-b'], 'label' => 'mat-b', 'supplierNumber' => 'INTERN', 'code' => null, 'isDefault' => true],
        ], $plan->supplierAssignments());

        // zählt nicht als Mensura-Änderung: die Gegenprobe bleibt leer, gemeldet wird trotzdem jedes Mal (Wiederholung entscheidet der LieferLotse)
        $again = $this->plan($this->apply($this->state(), $plan), $sheets);
        self::assertSame(0, $again->changeCount(), implode("\n", $again->lines()));
        self::assertCount(2, $again->supplierAssignments());
        self::assertSame($materials['mat-a'], $again->supplierAssignments()[0]['materialId'], 'vorhandenes Material behält seine ID');
    }

    public function testChangedFieldsShowOldAndNewAndWriteOnlyThem(): void
    {
        $state = $this->apply($this->state(), $this->plan($this->state()));
        $sheets = $this->sheets();
        $sheets['Materialien'][2][7] = '10,90'; // VK je Einheit mat-a 10 → 10,90
        $sheets['Optionen'][2][1] = 'Laminat (neu)';
        $plan = (new SortimentImport($state, $this->ids()))->plan($sheets);

        self::assertSame(['Material mat-a' => [['field' => 'priceSale', 'old' => 10.0, 'new' => 10.9]]], $plan->sheets()['Materialien']['changed']);
        self::assertSame([['field' => 'translations.de-DE.name', 'old' => 'Laminat', 'new' => 'Laminat (neu)']], $plan->sheets()['Optionen']['changed']['Optionsgruppe laminat']);
        $writes = $this->writes($plan);
        self::assertSame([['id' => $state['materials']['mat-a']['id'], 'priceSale' => 10.9]], $writes['ld_mensura_material']);
        self::assertContains('      priceSale: 10 → 10.9', $plan->lines());
    }

    public function testOptionRulesOnlyAddOrReplaceTheNamedGroup(): void
    {
        $state = $this->apply($this->state(), $this->plan($this->state()));
        $profile = $state['products']['SW-T1']['profile'];
        $rowId = $profile['@optionRows']['laminat|'];
        $sheets = $this->sheets();
        $sheets['Artikel'][2][11] = 'laminat=fixed:kein-laminat'; // Regel ohne Material ändern, Regel @mat-a fehlt im Template
        $plan = (new SortimentImport($state, $this->ids()))->plan($sheets);

        self::assertSame(0, $plan->errorCount(), implode("\n", $plan->lines()));
        $options = $this->writes($plan)['ld_mensura_product_profile'][0]['options'];
        self::assertSame([[
            'id' => $rowId, 'optionGroupId' => $state['groups']['laminat']['id'], 'materialId' => null, 'mode' => 'fixed',
            'valueIds' => null, 'defaultValueId' => $state['values']['laminat']['kein-laminat']['id'],
        ]], $options, 'bestehende Zeile behält ID, Regel @mat-a bleibt unangetastet');
    }

    public function testFeatureErrors(): void
    {
        $state = $this->state();
        $state['features']['wasserfest'] = ['id' => 'fe00000000000000000000000000000e', 'type' => 'bool', 'choices' => null];
        $sheets = $this->sheets();
        $sheets['Materialien'][2][13] = 'Wasserfest: ja; ohne Doppelpunkt; Haltbarkeit: 3 J; Haltbarkeit: 4 J';
        $plan = (new SortimentImport($state, $this->ids()))->plan($sheets);
        $errors = $plan->sheets()['Materialien']['errors'];

        self::assertCount(3, $errors, implode("\n", $plan->lines()));
        self::assertStringContainsString('„wasserfest“ hat Typ bool', $errors[0]);
        self::assertStringContainsString('„ohne Doppelpunkt“ (erwartet Merkmal: Wert)', $errors[1]);
        self::assertStringContainsString('„Haltbarkeit“ doppelt', $errors[2]);
        self::assertSame('haltbarkeit_aussen_uv', SortimentImport::slug(' Haltbarkeit außen (UV) '));
        self::assertSame('7 J', SortimentImport::featureValue('7J'));
        self::assertSame('3-4 J', SortimentImport::featureValue('3 – 4  J'));
    }

    public function testInvalidOptionRulesAreErrors(): void
    {
        $sheets = $this->sheets();
        $sheets['Artikel'][2][11] = 'laminat=restrict:glanz; ld-format=fixed:850x2000; laminat@mat-x=inherit; laminat=zeigen:matt; kaputt';
        $plan = (new SortimentImport($this->state(), $this->ids()))->plan($sheets);
        $errors = $plan->sheets()['Artikel']['errors'];

        self::assertCount(5, $errors, implode("\n", $plan->lines()));
        self::assertStringContainsString('Werte fehlen in Gruppe „laminat“: glanz', $errors[0], 'Entwurf-Wert gilt als unbekannt');
        self::assertStringContainsString('Optionsgruppe „ld-format“ fehlt', $errors[1]);
        self::assertStringContainsString('Material „mat-x“ fehlt', $errors[2]);
        self::assertStringContainsString('unbekannter Modus „zeigen“', $errors[3]);
        self::assertStringContainsString('Optionsregel „kaputt“ (erwartet', $errors[4]);
        self::assertArrayNotHasKey('options', $this->writes($plan)['ld_mensura_product_profile'][0] ?? [], 'fehlerhafte Regeln: keine Optionen geplant');
    }

    public function testRequiredGroupWithoutValueIsAnErrorPerMaterial(): void
    {
        $sheets = $this->sheets();
        $sheets['Optionspreise'][2][12] = 'Entwurf';   // kein-laminat (alle Materialien) fehlt
        $sheets['Optionspreise'][3][12] = 'Entwurf';   // matt (alle Materialien) fehlt
        $sheets['Optionspreise'][4][12] = 'bestätigt'; // nur mat-a: matt
        $sheets['Kalkulationen'][2][5] = 'fixed';      // feste Formate verlangt, keine Format-Gruppe zugeordnet
        $plan = (new SortimentImport($this->state(), $this->ids()))->plan($sheets);

        self::assertSame([
            'folie-test: Pflichtgruppe „Format (formatMode fixed)“ ohne zugeordneten Wert (alle Materialien) – nicht rechenbar',
            'folie-test: Pflichtgruppe „laminat“ ohne zugeordneten Wert (Material mat-b) – nicht rechenbar',
        ], $plan->sheets()['Optionspreise']['errors'], implode("\n", $plan->lines()));

        $sheets['Optionen'][2][4] = 'nein'; // laminat keine Pflicht mehr
        $sheets['Kalkulationen'][2][5] = 'free';
        $plan = (new SortimentImport($this->state(), $this->ids()))->plan($sheets);
        self::assertSame(0, $plan->errorCount(), implode("\n", $plan->lines()));
    }

    public function testArticleWithoutCalculationGetsNoProfile(): void
    {
        $sheets = $this->sheets();
        $sheets['Artikel'][2][5] = '';  // SW-T1 ohne Kalkulation (Handelsware)
        $sheets['Artikel'][2][6] = '';
        $plan = (new SortimentImport($this->state(), $this->ids()))->plan($sheets);

        self::assertSame(0, $plan->errorCount(), implode("\n", $plan->lines()));
        self::assertArrayNotHasKey('ld_mensura_product_profile', $this->writes($plan));
        self::assertContains('ohne Kalkulation, kein Produktprofil angelegt (Shopware-Preis) (1): SW-T1', $plan->sheets()['Artikel']['hints']);
    }

    public function testEmptyCellsKeepDefaultsAndExistingValues(): void
    {
        $sheets = $this->sheets();
        foreach ([2, 3, 5] as $column) {
            $sheets['Optionen'][2][$column] = ''; // Typ, Darstellung, Geltung der neuen Gruppe leer
        }
        $plan = (new SortimentImport($this->state(), $this->ids()))->plan($sheets);
        self::assertSame(0, $plan->errorCount(), implode("\n", $plan->lines()));
        $group = $this->writes($plan)['ld_mensura_option_group'][0];
        self::assertSame([], array_intersect_key($group, ['type' => 0, 'displayType' => 0, 'scope' => 0]), 'neu: Standardwerte der Definition greifen');

        $state = $this->apply($this->state(), $this->plan($this->state()));
        $sheets = $this->sheets();
        $sheets['Optionen'][2][5] = '';      // Geltung der bestehenden Gruppe leer
        $sheets['Materialien'][2][7] = '';   // VK je Einheit mat-a leer
        $plan = (new SortimentImport($state, $this->ids()))->plan($sheets);
        self::assertSame(0, $plan->changeCount(), 'Bestand: leere Zelle leert nichts');
    }

    public function testShippingClassAndPickupForVectura(): void
    {
        $writes = $this->writes($this->plan($this->state()));
        self::assertSame('roll', $writes['ld_mensura_calculation'][0]['shippingClass']);
        [$a, $b] = $writes['ld_mensura_material'];
        self::assertSame(['roll', true], [$a['shippingClass'], $a['pickupAllowed']]);
        self::assertArrayNotHasKey('shippingClass', $b, 'leere Zelle setzt das Feld nicht');
        self::assertFalse($b['pickupAllowed']);
        $values = array_column($writes['ld_mensura_option_value'], null, 'technicalName');
        self::assertSame('flat', $values['matt']['shippingClass']);
        self::assertArrayNotHasKey('shippingClass', $values['kein-laminat']);

        $sheets = $this->sheets();
        $sheets['Materialien'][2][16] = 'Palette';   // Versandklasse mat-a unbekannt
        $sheets['Materialien'][3][17] = 'vielleicht'; // Abholung mat-b kein ja/nein
        $plan = (new SortimentImport($this->state(), $this->ids()))->plan($sheets);
        self::assertSame([
            'Material mat-a: Zeile 3, Spalte „Versandklasse“ hat unbekannten Wert „Palette“ (erlaubt: plate, flat, roll, parcel)',
            'Material mat-b: Zeile 4, Spalte „Abholung“ erwartet ja/nein, nicht „vielleicht“',
        ], $plan->sheets()['Materialien']['errors']);
    }

    public function testMaterialLayout(): void
    {
        [$a, $b] = $this->writes($this->plan($this->state()))['ld_mensura_material'];
        self::assertSame('simple', $a['layout']);
        self::assertArrayNotHasKey('layout', $b, 'leere Zelle setzt das Feld nicht');

        $sheets = $this->sheets();
        $sheets['Materialien'][2][18] = 'tiles'; // Kacheln (P1 c, 07.12.2026)
        $plan = (new SortimentImport($this->state(), $this->ids()))->plan($sheets);
        self::assertSame([], $plan->sheets()['Materialien']['errors']);
        self::assertSame('tiles', $this->writes($plan)['ld_mensura_material'][0]['layout']);

        $sheets['Materialien'][2][18] = 'kachel'; // Layout mat-a unbekannt
        $plan = (new SortimentImport($this->state(), $this->ids()))->plan($sheets);
        self::assertSame(
            ['Material mat-a: Zeile 3, Spalte „Layout“ hat unbekannten Wert „kachel“ (erlaubt: compact, guided, simple, tiles)'],
            $plan->sheets()['Materialien']['errors'],
        );
    }

    public function testCalculationStartFormat(): void
    {
        $calculation = $this->writes($this->plan($this->state()))['ld_mensura_calculation'][0];
        self::assertSame([1000, 700], [$calculation['startWidth'], $calculation['startHeight']], 'Startbreite/Starthöhe (I9)');
    }

    public function testMissingRequiredFieldsAreErrorsInTheDryRun(): void
    {
        $sheets = $this->sheets();
        $sheets['Optionen'][2][1] = '';      // Gruppe Name der neuen Gruppe
        $sheets['Materialien'][3][2] = '';   // Name mat-b
        $plan = (new SortimentImport($this->state(), $this->ids()))->plan($sheets);

        self::assertSame(['Optionsgruppe laminat: Pflichtfeld fehlt (translations.de-DE.name)'], $plan->sheets()['Optionen']['errors']);
        self::assertSame(['Material mat-b: Pflichtfeld fehlt (translations.de-DE.name)'], $plan->sheets()['Materialien']['errors']);
    }

    public function testErrorsBlockAndUnknownKeysAreOnlyReported(): void
    {
        $state = $this->state();
        $state['calculations']['alt-kalk'] = ['id' => 'cc00000000000000000000000000000c', 'name' => 'Alt'];
        $sheets = $this->sheets();
        $sheets['Materialien'][3][6] = 'sechs';        // EK mat-b keine Zahl
        $sheets['Kalkulationen'][2][4] = 'quadrat';    // Einheit unbekannt (Blatt Listen)
        $sheets['Staffeln'][2][1] = 'gibt-es-nicht';   // Besitzer fehlt
        $plan = (new SortimentImport($state, $this->ids()))->plan($sheets);

        self::assertSame(3, $plan->errorCount(), implode("\n", $plan->lines()));
        self::assertStringContainsString('erwartet eine Zahl, nicht „sechs“', $plan->sheets()['Materialien']['errors'][0]);
        self::assertStringContainsString('unbekannten Wert „quadrat“', $plan->sheets()['Kalkulationen']['errors'][0]);
        self::assertStringContainsString('gibt-es-nicht: Besitzer fehlt', $plan->sheets()['Staffeln']['errors'][0]);
        self::assertContains('in Mensura, nicht im Template (1 Kalkulation): alt-kalk', $plan->sheets()['Kalkulationen']['hints']);
    }

    public function testValueParsing(): void
    {
        self::assertSame(1.25, SortimentImport::number('1,25'));
        self::assertSame(1500.0, SortimentImport::number('1500'));
        self::assertNull(SortimentImport::number('1.500,00 €'));
        self::assertNull(SortimentImport::integer('0.5'));
        self::assertTrue(SortimentImport::bool('Ja'));
        self::assertFalse(SortimentImport::bool('nein'));
        self::assertNull(SortimentImport::bool('vielleicht'));
        self::assertSame(['a', 'b'], SortimentImport::list(' a ; ;b'));
        self::assertTrue(SortimentImport::same([['from' => 0, 'price' => 1]], [['price' => 1.0, 'from' => 0.0]]));
        self::assertFalse(SortimentImport::same([1, 2], [2, 1]));
        self::assertTrue(SortimentImport::same([], null));
    }

    // ------------------------------------------------------------------------------------------------

    /** @return array<string, list<array<int, string>>> */
    public function testHoles(): void
    {
        $sheets = $this->holeSheets();
        $plan = (new SortimentImport($this->state(), $this->ids()))->plan($sheets);
        self::assertSame(0, $plan->errorCount(), implode("\n", $plan->lines()));
        $writes = $this->writes($plan);

        $group = array_column($writes['ld_mensura_option_group'], null, 'technicalName')['bohrung'];
        self::assertSame('holes', $group['type'], 'Typ holes, auch wenn das Blatt Listen ihn nicht nennt');
        $values = array_column($writes['ld_mensura_option_value'], null, 'technicalName');
        self::assertSame(['corners', 4], [$values['ecken-4']['holePattern'], $values['ecken-4']['holeCount']]);
        self::assertSame('contour', $values['kontur']['holePattern']);
        self::assertArrayNotHasKey('holeCount', $values['kontur'], 'leere Zelle setzt das Feld nicht');

        $assignments = array_values(array_filter($writes['ld_mensura_calculation_option_value'], static fn (array $a) => $a['optionValueId'] === $values['ecken-4']['id']));
        self::assertSame([['type' => 'per_hole', 'purchase' => 0.08, 'sale' => 0.25]], $assignments[0]['priceComponents']);
        self::assertSame([['type' => 'per_hole', 'purchase' => 0.1, 'sale' => 0.3]], $assignments[1]['priceComponents'], 'je Material');
        self::assertNotNull($assignments[1]['materialId']);

        $calculation = $writes['ld_mensura_calculation'][0];
        self::assertSame(['diameters' => [4.0, 5.0, 6.0], 'edgeMm' => 12.0, 'evenCount' => ['min' => 2, 'max' => 20]], $calculation['holeSettings']);

        // zweiter Lauf auf dem geschriebenen Stand: nichts zu tun
        $again = (new SortimentImport($this->apply($this->state(), $plan), $this->ids()))->plan($sheets);
        self::assertSame([], $again->writes(), implode("\n", $again->lines()));

        // bestehende Einstellungen: leere Zellen lassen die übrigen Schlüssel stehen
        $state = $this->apply($this->state(), $plan);
        $state['calculations']['folie-test']['holeSettings'] = ['edgeMm' => 15, 'autoRequiresFile' => false];
        $kept = $this->writes((new SortimentImport($state, $this->ids()))->plan($sheets))['ld_mensura_calculation'][0]['holeSettings'];
        self::assertSame(['edgeMm' => 12.0, 'autoRequiresFile' => false, 'diameters' => [4.0, 5.0, 6.0], 'evenCount' => ['min' => 2, 'max' => 20]], $kept);
    }

    public function testHoleErrors(): void
    {
        $sheets = $this->holeSheets();
        $optionen = $sheets['Optionen'];
        $optionen[\count($optionen) - 2][\array_search('Bohrbild', $optionen[0], true)] = 'kreis';
        $sheets['Optionen'] = $optionen;
        $sheets['Kalkulationen'][2][\array_search('Bohrungen gleichmäßig', $sheets['Kalkulationen'][0], true)] = 'viele';
        $plan = (new SortimentImport($this->state(), $this->ids()))->plan($sheets);

        self::assertSame(
            ['Optionswert bohrung|ecken-4: Zeile 7, Spalte „Bohrbild“ hat unbekannten Wert „kreis“ (erlaubt: none, corners, even, top, bottom, contour)'],
            $plan->sheets()['Optionen']['errors'],
        );
        self::assertSame(['folie-test: Zeile 3, Spalte „Bohrungen gleichmäßig“ erwartet von–bis, z. B. 2-40, nicht „viele“'], $plan->sheets()['Kalkulationen']['errors']);
    }

    public function testPrintSpec(): void
    {
        $sheets = $this->printSheets(['mehrseitig' => ['1', '', ''], 'weiss-unter' => ['', 'partial', 'under'], 'ohne' => ['', '', '']]);
        $plan = (new SortimentImport($this->state(), $this->ids()))->plan($sheets);
        self::assertSame(0, $plan->errorCount(), implode("\n", $plan->lines()));
        $values = array_column($this->writes($plan)['ld_mensura_option_value'], null, 'technicalName');
        self::assertSame(1, $values['mehrseitig']['printSides'], 'Seiten als Zahl');
        self::assertSame(['partial', 'under'], [$values['weiss-unter']['printWhite'], $values['weiss-unter']['printWhiteOrder']]);
        foreach (['printSides', 'printWhite', 'printWhiteOrder'] as $field) {
            self::assertArrayNotHasKey($field, $values['ohne'], 'leere Zelle = keine Angabe, Feld wird nicht gesetzt');
        }
        self::assertArrayNotHasKey('printWhite', $values['mehrseitig']);

        // zweiter Lauf auf dem geschriebenen Stand: nichts zu tun
        $state = $this->apply($this->state(), $plan);
        $again = (new SortimentImport($state, $this->ids()))->plan($sheets);
        self::assertSame([], $again->writes(), implode("\n", $again->lines()));

        // gepflegter Bestand: leere Zelle lässt ihn stehen, geänderte Zelle schreibt nur dieses Feld
        $state['values']['druck']['ohne'] += ['printSides' => 2, 'printWhite' => 'none'];
        $changed = $this->printSheets(['mehrseitig' => ['2', '', ''], 'weiss-unter' => ['', 'partial', 'under'], 'ohne' => ['', '', '']]);
        $writes = $this->writes((new SortimentImport($state, $this->ids()))->plan($changed))['ld_mensura_option_value'];
        self::assertCount(1, $writes);
        self::assertSame(['id' => $state['values']['druck']['mehrseitig']['id'], 'printSides' => 2], $writes[0]);
    }

    public function testPrintSpecErrors(): void
    {
        $plan = (new SortimentImport($this->state(), $this->ids()))->plan(
            $this->printSheets(['mehrseitig' => ['3', '', ''], 'weiss-unter' => ['', 'Partial', 'unten'], 'ohne' => ['zwei', '', '']]),
        );
        self::assertSame([
            'Optionswert druck|mehrseitig: Zeile 7, Spalte „Druck Seiten“: Ungültige Angabe „3“ für Seiten. Erlaubt: 1, 2 oder leer.',
            'Optionswert druck|weiss-unter: Zeile 8, Spalte „Druck Weiß“: Ungültige Angabe „Partial“ für Weißdruck. Erlaubt: none, partial, full oder leer.',
            'Optionswert druck|weiss-unter: Zeile 8, Spalte „Druck Weiß-Reihenfolge“: Ungültige Angabe „unten“ für Weiß-Reihenfolge. Erlaubt: under, over, only oder leer.',
            'Optionswert druck|ohne: Zeile 9, Spalte „Druck Seiten“: Ungültige Angabe „zwei“ für Seiten. Erlaubt: 1, 2 oder leer.',
        ], $plan->sheets()['Optionen']['errors']);
        // gleiche Regeln wie beim Schreiben über die DAL (PrintSpecValidator)
        self::assertNull(PrintSpec::violation('print_sides', 2));
        self::assertNull(PrintSpec::violation('print_white', null));
        self::assertNotNull(PrintSpec::violation('print_white_order', 'Over'));
    }

    public function testFullImportOnEmptyStockNumbersInSheetOrder(): void
    {
        $writes = $this->writes($this->plan($this->state()));
        self::assertSame([1], array_column($writes['ld_mensura_option_group'], 'position'), 'laminat, Entwurfsgruppe zählt nicht');
        self::assertSame(['kein-laminat' => 1, 'matt' => 2], array_column($writes['ld_mensura_option_value'], 'position', 'technicalName'));
        self::assertSame([1, 2], array_column($writes['ld_mensura_calculation_option_value'], 'position'));
    }

    public function testPartialFileKeepsPositionsOfAllGroups(): void
    {
        // Bestand: laminat steht an Stelle 2 zwischen zwei Gruppen, die die Datei nicht enthält; Werte und Preise umsortiert
        $state = $this->apply($this->state(), $this->plan($this->state()));
        $state['groups']['vorn'] = ['id' => 'c0000000000000000000000000000001', 'position' => 1];
        $state['groups']['hinten'] = ['id' => 'c0000000000000000000000000000003', 'position' => 3];
        $state['groups']['laminat']['position'] = 2;
        $state['values']['laminat']['kein-laminat']['position'] = 7;
        $state['values']['laminat']['matt']['position'] = 4;
        foreach ($state['assignments'] as $key => $row) {
            $state['assignments'][$key]['position'] = $row['position'] + 10;
        }

        $plan = (new SortimentImport($state, $this->ids()))->plan($this->sheets());

        self::assertSame(0, $plan->changeCount(), implode("\n", $plan->lines()));
        self::assertSame([], $plan->writes());
    }

    public function testNewGroupIsAppendedOrPlacedByColumn(): void
    {
        $state = $this->apply($this->state(), $this->plan($this->state()));
        $state['groups']['hinten'] = ['id' => 'c0000000000000000000000000000007', 'position' => 7];
        // neue IDs zufällig, damit sie nicht mit dem Bestand aus der festen Folge zusammenfallen
        $neu = ['Gruppe' => 'neu', 'Gruppe Name' => 'Neu', 'Typ' => 'standard', 'Darstellung' => 'radio', 'Pflicht' => 'nein', 'Geltung' => 'position', 'Wert' => 'a', 'Wert Name' => 'A', 'Status' => SortimentImport::STATUS_CONFIRMED];

        // ohne Spalte: hinten angefügt (höchste Position 7 → 8), Werte der neuen Gruppe ab 1; Bestand unverändert
        $plan = (new SortimentImport($state))->plan($this->optionSheets([], [$neu]));
        $groups = array_column($this->writes($plan)['ld_mensura_option_group'], null, 'technicalName');
        self::assertSame(['neu'], array_keys($groups), implode("\n", $plan->lines()));
        self::assertSame(8, $groups['neu']['position']);
        self::assertSame([1], array_column($this->writes($plan)['ld_mensura_option_value'], 'position'));
        self::assertContains('  i neu, hinten angefügt (Position) (2): neu → 8, neu|a → 1', $plan->lines());

        // mit Spalte: neue Gruppe an vorgegebener Stelle, vorhandene Gruppe nur, wenn die Zelle gefüllt ist
        $plan = (new SortimentImport($state))->plan($this->optionSheets(['laminat' => '5'], [$neu + ['Gruppe Position' => '3']]));
        $groups = array_column($this->writes($plan)['ld_mensura_option_group'], null, 'id');
        self::assertSame(3, array_column($groups, 'position', 'technicalName')['neu']);
        self::assertSame(['id' => $state['groups']['laminat']['id'], 'position' => 5], $groups[$state['groups']['laminat']['id']], 'Bestand: nur die Position');
        self::assertSame([['field' => 'position', 'old' => 1, 'new' => 5]], $plan->sheets()['Optionen']['changed']['Optionsgruppe laminat']);
        self::assertContains('  i Position aus Spalte „Gruppe Position“ geändert (1): laminat: 1 → 5', $plan->lines());

        // ungültige Position ist ein Fehler
        $plan = (new SortimentImport($state))->plan($this->optionSheets(['laminat' => 'vorne'], []));
        self::assertSame(['Optionsgruppe laminat: Zeile 3, Spalte „Gruppe Position“ erwartet eine ganze Zahl ab 0, nicht „vorne“'], $plan->sheets()['Optionen']['errors']);
    }

    /**
     * Mini-Template mit Spalte „Gruppe Position“ (Positionen, M31-1 a): Position je vorhandener Gruppenzeile und weitere Zeilen.
     *
     * @param array<string, string>             $positions Gruppe => Zelle „Gruppe Position“
     * @param list<array<string, string>>       $extra     zusätzliche Zeilen (Spalte => Wert)
     *
     * @return array<string, list<list<mixed>>>
     */
    private function optionSheets(array $positions, array $extra): array
    {
        $sheets = $this->sheets();
        $optionen = &$sheets['Optionen'];
        $optionen[0][] = 'Gruppe Position';
        $optionen[1][] = 'position';
        $seen = [];
        for ($i = 2; $i < \count($optionen); ++$i) {
            $group = $optionen[$i][0];
            $optionen[$i][] = !isset($seen[$group]) ? ($positions[$group] ?? '') : '';
            $seen[$group] = true;
        }
        foreach ($extra as $cells) {
            $optionen[] = array_map(static fn (string $column) => $cells[$column] ?? '', $optionen[0]);
        }
        unset($optionen);

        return $sheets;
    }

    /**
     * Mini-Template mit Gruppe druck und den Spalten der Druckangaben (M25-1).
     *
     * @param array<string, array{0: string, 1: string, 2: string}> $values Wert => [Seiten, Weiß, Reihenfolge]
     *
     * @return array<string, list<list<mixed>>>
     */
    private function printSheets(array $values): array
    {
        $sheets = $this->sheets();
        $columns = ['Druck Seiten', 'Druck Weiß', 'Druck Weiß-Reihenfolge'];
        $optionen = &$sheets['Optionen'];
        foreach ($columns as $column) {
            $optionen[0][] = $column;
            $optionen[1][] = '–';
            for ($i = 2; $i < \count($optionen); ++$i) {
                $optionen[$i][] = '';
            }
        }
        $first = true;
        foreach ($values as $value => $print) {
            $cells = ['Gruppe' => 'druck', 'Wert' => $value, 'Wert Name' => $value, 'Status' => SortimentImport::STATUS_CONFIRMED]
                + array_combine($columns, $print)
                + ($first ? ['Gruppe Name' => 'Druck', 'Typ' => 'standard', 'Darstellung' => 'radio', 'Pflicht' => 'nein', 'Geltung' => 'position'] : []);
            $optionen[] = array_map(static fn (string $column) => $cells[$column] ?? '', $optionen[0]);
            $first = false;
        }
        unset($optionen);

        return $sheets;
    }

    public function testCalculationRoundingLimitsFactorAndFormula(): void
    {
        $sheets = self::withColumns($this->sheets(), 'Kalkulationen', [2 => [
            'Flächenrundung m²' => '0,1', 'Endpreis runden auf €' => '0,05', 'Max. Motive' => '5', 'Max. Menge' => '1000',
            'Formel' => 'flaeche * materialpreis', 'Preisfaktor VK' => '1,1',
        ]]);
        $sheets = self::withColumns($sheets, 'Materialien', [2 => ['Flächenrundung m²' => '0,25']]);
        $plan = (new SortimentImport($this->state(), $this->ids()))->plan($sheets);
        self::assertSame(0, $plan->errorCount(), implode("\n", $plan->lines()));

        $calculation = $this->writes($plan)['ld_mensura_calculation'][0];
        self::assertSame([0.1, 0.05, 5, 1000, 'flaeche * materialpreis'], [$calculation['areaRounding'], $calculation['priceRounding'], $calculation['maxMotifs'], $calculation['maxQuantity'], $calculation['formula']]);
        self::assertSame([
            ['type' => 'per_piece', 'purchase' => 0.5, 'sale' => 1.25],
            ['type' => 'factor', 'purchase' => null, 'sale' => 1.1],
        ], $calculation['priceComponents'], 'Faktor neben dem Preis je Stück');
        self::assertContains('eigene Formel übernommen, die Engine rechnet sie noch nicht (Standardformel gilt, KONZEPT 4) (1): folie-test', $plan->sheets()['Kalkulationen']['hints']);
        self::assertSame(0.25, array_column($this->writes($plan)['ld_mensura_material'], null, 'technicalName')['mat-a']['areaRounding']);

        $again = (new SortimentImport($this->apply($this->state(), $plan), $this->ids()))->plan($sheets);
        self::assertSame([], $again->writes(), implode("\n", $again->lines()));

        // vorhandener Faktor: nur die gefüllte Seite ändert sich, der übrige Preisanteil bleibt
        $state = $this->apply($this->state(), $plan);
        $state['calculations']['folie-test']['priceComponents'] = [['type' => 'per_piece', 'purchase' => 0.5, 'sale' => 1.25], ['type' => 'factor', 'purchase' => 1.05, 'sale' => 1.2]];
        $components = $this->writes((new SortimentImport($state, $this->ids()))->plan($sheets))['ld_mensura_calculation'][0]['priceComponents'];
        self::assertSame(['type' => 'factor', 'purchase' => 1.05, 'sale' => 1.1], $components[1]);

        $broken = self::withColumns($this->sheets(), 'Kalkulationen', [2 => ['Max. Menge' => '0', 'Flächenrundung m²' => '-1', 'Preisfaktor EK' => 'viel']]);
        self::assertSame([
            'Kalkulation folie-test: Zeile 3, Spalte „Flächenrundung m²“ erwartet eine Zahl größer 0, nicht „-1“',
            'Kalkulation folie-test: Zeile 3, Spalte „Max. Menge“ erwartet eine ganze Zahl ab 1, nicht „0“',
            'folie-test: Zeile 3, Spalte „Preisfaktor EK“ erwartet einen Faktor größer 0 (z. B. 1,1), nicht „viel“',
        ], (new SortimentImport($this->state(), $this->ids()))->plan($broken)->sheets()['Kalkulationen']['errors']);
    }

    public function testOptionValueTranslationFormatAvailabilityMediaAndSupplier(): void
    {
        $sheets = self::withColumns($this->sheets(), 'Optionen', [3 => [
            'Wert Name EN' => 'Matte laminate', 'Zugabe Breite mm' => '10', 'Zugabe Höhe mm' => '-2', 'Faktor Höhe' => '2',
            'Wert Badges' => 'neu; beliebt', 'Verfügbar bis Menge' => '50', 'Verfügbar bis m²' => '12,5', 'Verfügbar nur Material' => 'mat-a',
            'Wert Bild' => 'https://shop.example/media/ab/Laminat-Matt.jpg?ts=1', 'Lieferant' => 'TESTLIEF', 'Lieferantencode' => 'LM-1',
        ]]);
        $state = $this->state() + ['media' => ['laminat-matt.jpg' => ['ee00000000000000000000000000000e']]];
        $plan = (new SortimentImport($state, $this->ids()))->plan($sheets);
        self::assertSame(0, $plan->errorCount(), implode("\n", $plan->lines()));

        $writes = $this->writes($plan);
        $value = array_column($writes['ld_mensura_option_value'], null, 'technicalName')['matt'];
        $material = array_column($writes['ld_mensura_material'], null, 'technicalName')['mat-a'];
        self::assertSame([10, -2, 2.0], [$value['widthAdd'], $value['heightAdd'], $value['heightFactor']]);
        self::assertArrayNotHasKey('widthFactor', $value, 'leere Zelle setzt nichts');
        self::assertSame(['maxQuantity' => 50, 'maxArea' => 12.5, 'materialIds' => [$material['id']]], $value['availability']);
        self::assertSame('ee00000000000000000000000000000e', $value['mediaId']);
        self::assertSame([['supplierId' => self::SUPPLIER, 'code' => 'LM-1']], $value['supplierCodes']);
        self::assertSame(['name' => 'Laminat matt', 'badges' => ['neu', 'beliebt']], $value['translations']['de-DE']);
        self::assertSame(['name' => 'Matte laminate', 'badges' => ['neu', 'beliebt']], $value['translations']['en-GB'], 'englischer Name, sonst deutsch');

        $again = (new SortimentImport($this->apply($state, $plan), $this->ids()))->plan($sheets);
        self::assertSame([], $again->writes(), implode("\n", $again->lines()));

        // vorhandene Verfügbarkeit: leere Zellen lassen die übrigen Schlüssel stehen; Bild fehlt → Hinweis, bleibt
        $stock = $this->apply($state, $plan);
        $stock['values']['laminat']['matt']['availability'] = ['maxQuantity' => 50, 'maxArea' => 12.5, 'materialIds' => [$material['id']], 'extra' => 1];
        $stock['media'] = [];
        $partial = self::withColumns($sheets, 'Optionen', [3 => ['Verfügbar bis Menge' => '80', 'Verfügbar bis m²' => '', 'Verfügbar nur Material' => '']]);
        $plan = (new SortimentImport($stock, $this->ids()))->plan($partial);
        [$value] = $this->writes($plan)['ld_mensura_option_value']; // nur die geänderten Felder, ohne technischen Namen
        self::assertSame(['maxQuantity' => 80, 'maxArea' => 12.5, 'materialIds' => [$material['id']], 'extra' => 1], $value['availability']);
        self::assertArrayNotHasKey('mediaId', $value);
        self::assertContains('Bild nicht in den Shopware-Medien, Bild nicht gesetzt (1): Optionswert laminat|matt (laminat-matt.jpg)', $plan->sheets()['Optionen']['hints']);

        $broken = self::withColumns($this->sheets(), 'Optionen', [3 => ['Verfügbar nur Material' => 'mat-x', 'Verfügbar bis Menge' => 'viele', 'Lieferantencode' => 'LM-1', 'Faktor Breite' => '0']]);
        self::assertSame([
            'Optionswert laminat|matt: Zeile 4, Spalte „Faktor Breite“ erwartet eine Zahl größer 0, nicht „0“',
            'Optionswert laminat|matt: Zeile 4, Spalte „Verfügbar bis Menge“ erwartet eine ganze Zahl ab 1, nicht „viele“',
            'Optionswert laminat|matt: Zeile 4, Spalte „Lieferantencode“ braucht einen Lieferanten (Spalte „Lieferant“)',
            'Optionswert laminat|matt: Zeile 4, Spalte „Verfügbar nur Material“: Material fehlt (mat-x)',
        ], (new SortimentImport($state, $this->ids()))->plan($broken)->sheets()['Optionen']['errors']);
    }

    public function testInlineTiersAndCustomerGroupRules(): void
    {
        $sheets = self::withColumns($this->sheets(), 'Kalkulationen', [2 => [
            'Staffel EK' => '0:10; 1:9,5; 10:5%', 'Kundengruppen-Aufschlag' => 'Endkunde: 15 @ 0,05; gewerbe: 0',
        ]]);
        $sheets = self::withColumns($sheets, 'Materialien', [3 => ['Staffelbasis' => 'quantity', 'Staffel EK' => '5:21,57; 0:23,00']]);
        $state = $this->state() + ['customerGroups' => ['endkunde' => 'c100000000000000000000000000000c', 'gewerbe' => self::BUSINESS]];
        $plan = (new SortimentImport($state, $this->ids()))->plan($sheets);
        self::assertSame(0, $plan->errorCount(), implode("\n", $plan->lines()));

        $writes = $this->writes($plan);
        $calculation = $writes['ld_mensura_calculation'][0];
        self::assertSame(['basis' => 'total_area', 'steps' => [['from' => 0.0, 'price' => 10.0], ['from' => 1.0, 'price' => 9.5], ['from' => 10.0, 'discount' => 5.0]]], $calculation['tiers']['purchase']);
        self::assertArrayHasKey('sale', $calculation['tiers'], 'VK-Seite aus dem Blatt Staffeln bleibt daneben');
        $material = array_column($writes['ld_mensura_material'], null, 'technicalName')['mat-b'];
        self::assertSame(['purchase' => ['basis' => 'quantity', 'steps' => [['from' => 0.0, 'price' => 23.0], ['from' => 5.0, 'price' => 21.57]]]], $material['tiers'], 'sortiert, erste Stufe ab 0');
        self::assertSame('quantity', $material['tierBasis']);

        $rules = $writes['ld_mensura_customer_group_rule'];
        self::assertSame([
            ['calculationId' => $calculation['id'], 'customerGroupId' => 'c100000000000000000000000000000c', 'surchargePercent' => 15.0, 'priceRounding' => 0.05],
            ['calculationId' => $calculation['id'], 'customerGroupId' => self::BUSINESS, 'surchargePercent' => 0.0],
        ], array_map(static fn (array $r) => array_diff_key($r, ['id' => 0]), $rules));
        self::assertSame(['ld_mensura_calculation', 'ld_mensura_customer_group_rule'], \array_slice(array_column($plan->writes(), 'entity'), 3, 2), 'Regel nach der Kalkulation');
        self::assertArrayNotHasKey('purchase', $rules[0], 'kein EK an der Aufschlagsregel');

        $again = (new SortimentImport($this->apply($state, $plan), $this->ids()))->plan($sheets);
        self::assertSame([], $again->writes(), implode("\n", $again->lines()));

        // Fehler: beide Wege für dieselbe Seite, Schreibweise, unbekannte Gruppe, fehlende Basis
        $broken = self::withColumns($this->sheets(), 'Materialien', [2 => ['Staffelbasis' => 'total_area', 'Staffel VK' => '0:10'], 3 => ['Staffel EK' => '0:10']]);
        $broken = self::withColumns($broken, 'Kalkulationen', [2 => ['Staffel EK' => '1:2:3', 'Kundengruppen-Aufschlag' => 'Händler: 5; Endkunde: viel']]);
        $sheetsOf = (new SortimentImport($state, $this->ids()))->plan($broken)->sheets();
        self::assertSame([
            'folie-test: Zeile 3, Spalte „Staffel EK“ erwartet „ab:Preis“ oder „ab:Rabatt%“ mit „;“ getrennt, z. B. 1:23,00; 5:21,57, nicht „1:2:3“',
            'folie-test: Zeile 3, Spalte „Kundengruppen-Aufschlag“: Kundengruppe „Händler“ fehlt in Shopware',
            'folie-test: Zeile 3, Spalte „Kundengruppen-Aufschlag“: „Endkunde: viel“ (erwartet Kundengruppe: Prozent, z. B. Endkunde: 15 oder Endkunde: 15 @ 0,05)',
        ], $sheetsOf['Kalkulationen']['errors']);
        self::assertSame(['mat-b: Zeile 4, Spalte „Staffel EK“ braucht eine Staffelbasis (Spalte „Staffelbasis“, z. B. quantity)'], $sheetsOf['Materialien']['errors']);
        self::assertSame(['material mat-a: Staffel VK steht auch in „Staffel EK/VK“ des Blatts Materialien – nur einen Weg nutzen'], $sheetsOf['Staffeln']['errors']);
    }

    public function testHoleSettingsAtGroupAndMaterial(): void
    {
        $sheets = self::withColumns($this->sheets(), 'Optionen', [2 => ['Bohr-Ø mm' => '5;8', 'Bohr-Rand mm' => '10']]);
        $sheets = self::withColumns($sheets, 'Materialien', [2 => ['Bohr-Ø Standard' => '6,6', 'Bohr-Ø frei' => 'nein']]);
        $plan = (new SortimentImport($this->state(), $this->ids()))->plan($sheets);
        self::assertSame(0, $plan->errorCount(), implode("\n", $plan->lines()));
        $writes = $this->writes($plan);
        self::assertSame(['diameters' => [5.0, 8.0], 'edgeMm' => 10.0], $writes['ld_mensura_option_group'][0]['holeSettings']);
        self::assertSame(['defaultDiameterMm' => 6.6, 'freeDiameter' => false], array_column($writes['ld_mensura_material'], null, 'technicalName')['mat-a']['holeSettings']);
        $again = (new SortimentImport($this->apply($this->state(), $plan), $this->ids()))->plan($sheets);
        self::assertSame([], $again->writes(), implode("\n", $again->lines()));

        $broken = self::withColumns($this->sheets(), 'Materialien', [3 => ['Bohr-Ø frei' => 'vielleicht']]);
        self::assertSame(['mat-b: Zeile 4, Spalte „Bohr-Ø frei“ erwartet ja/nein, nicht „vielleicht“'], (new SortimentImport($this->state(), $this->ids()))->plan($broken)->sheets()['Materialien']['errors']);
    }

    public function testUseCasesWithMaterialAndProfileSuitability(): void
    {
        $sheets = $this->sheets();
        $sheets['Anwendungsfälle'] = self::sheet(['Technischer Name', 'Name', 'Name EN', 'Material', 'Artikelnummer', 'Eignung', 'Status'], [
            ['schild-aussen', 'Schild außen', 'Outdoor sign', 'mat-a', '', '5', 'bestätigt'],
            ['schild-aussen', '', '', 'mat-b', '', '1', 'bestätigt'],
            ['schild-aussen', '', '', '', 'SW-T1', '3', 'bestätigt'],
            ['entwurf', 'Entwurf', '', 'mat-a', '', '2', 'Entwurf'],
        ]);
        $plan = (new SortimentImport($this->state(), $this->ids()))->plan($sheets);
        self::assertSame(0, $plan->errorCount(), implode("\n", $plan->lines()));
        $writes = $this->writes($plan);
        $useCase = $writes['ld_mensura_use_case'][0];
        self::assertSame(['schild-aussen', true, ['de-DE' => ['name' => 'Schild außen'], 'en-GB' => ['name' => 'Outdoor sign']]], [$useCase['technicalName'], $useCase['active'], $useCase['translations']]);
        $assignments = $writes['ld_mensura_use_case_assignment'];
        self::assertSame([5, 1, 3], array_column($assignments, 'suitability'));
        self::assertSame($writes['ld_mensura_product_profile'][0]['id'], $assignments[2]['productProfileId'], 'Profil aus dem Blatt Artikel');
        self::assertArrayNotHasKey('materialId', $assignments[2]);

        $again = (new SortimentImport($this->apply($this->state(), $plan), $this->ids()))->plan($sheets);
        self::assertSame([], $again->writes(), implode("\n", $again->lines()));

        $sheets['Anwendungsfälle'] = self::sheet(['Technischer Name', 'Name', 'Material', 'Artikelnummer', 'Eignung', 'Status'], [
            ['schild-aussen', 'Schild außen', 'mat-a', 'SW-T1', '5', 'bestätigt'],
            ['schild-aussen', '', 'mat-x', '', '5', 'bestätigt'],
            ['schild-aussen', '', 'mat-b', '', '7', 'bestätigt'],
            ['schild-aussen', '', '', 'SW-T2', '1', 'bestätigt'],
        ]);
        self::assertSame([
            'Anwendungsfall schild-aussen: Zeile 3: entweder Material oder Artikelnummer, nicht beides',
            'Anwendungsfall schild-aussen: Zeile 4, Spalte „Material“: Material „mat-x“ fehlt',
            'Eignung schild-aussen material:mat-b: Zeile 5, Spalte „Eignung“ erwartet eine ganze Zahl von 0 bis 5, nicht „7“',
            'Anwendungsfall schild-aussen: Zeile 6, Spalte „Artikelnummer“: Artikel „SW-T2“ hat kein Produktprofil (Blatt Artikel)',
        ], (new SortimentImport($this->state(), $this->ids()))->plan($sheets)->sheets()['Anwendungsfälle']['errors']);
    }

    public function testAccessoryRules(): void
    {
        $sheets = $this->sheets();
        $header = ['Auslöser', 'Auslöser-Schlüssel', 'Artikelnummer', 'Mengenregel', 'Faktor', 'Stufe', 'Name', 'Grund', 'Name EN', 'Status'];
        $sheets['Zubehör'] = self::sheet($header, [
            ['material', 'mat-a', 'SW-Z1', 'per_hole', '1', 'recommended', 'Abstandshalter', 'Für die Wandmontage mit Abstand', 'Spacer', 'bestätigt'],
            ['option_value', 'laminat : matt', 'SW-Z1', '', '', '', 'Rakel', '', '', 'bestätigt'],
        ]);
        $plan = (new SortimentImport($this->stateWithAccessory(), $this->ids()))->plan($sheets);
        self::assertSame(0, $plan->errorCount(), implode("\n", $plan->lines()));
        $writes = $this->writes($plan);
        [$material, $option] = $writes['ld_mensura_accessory_rule'];
        $materialId = array_column($writes['ld_mensura_material'], null, 'technicalName')['mat-a']['id'];
        self::assertSame(['material', $materialId, self::ACCESSORY_PRODUCT, 'per_hole', 1.0, 'recommended'], [$material['triggerType'], $material['materialId'], $material['productId'], $material['quantityRule'], $material['quantityFactor'], $material['level']]);
        self::assertSame(['de-DE' => ['name' => 'Abstandshalter', 'reason' => 'Für die Wandmontage mit Abstand'], 'en-GB' => ['name' => 'Spacer', 'reason' => 'Für die Wandmontage mit Abstand']], $material['translations']);
        self::assertSame(['fixed', 1.0, 'recommended', true], [$option['quantityRule'], $option['quantityFactor'], $option['level'], $option['active']], 'Vorgaben bei leeren Zellen');
        self::assertSame(array_column($writes['ld_mensura_option_value'], null, 'technicalName')['matt']['id'], $option['optionValueId']);

        $again = (new SortimentImport($this->apply($this->stateWithAccessory(), $plan), $this->ids()))->plan($sheets);
        self::assertSame([], $again->writes(), implode("\n", $again->lines()));

        $sheets['Zubehör'] = self::sheet($header, [
            ['material', 'mat-a', 'SW-FEHLT', 'fixed', '1', 'recommended', 'X', '', '', 'bestätigt'],
            ['feature', 'haltbarkeit', 'SW-Z1', '', '', '', 'X', '', '', 'bestätigt'],
            ['option_value', 'matt', 'SW-Z1', '', '', '', 'X', '', '', 'bestätigt'],
            ['material', 'mat-b', 'SW-Z1', 'je-stueck', '0', 'pflicht', '', '', '', 'bestätigt'],
        ]);
        self::assertSame([
            'Zubehör material mat-a → SW-FEHLT: Zeile 3, Spalte „Artikelnummer“: Artikel „SW-FEHLT“ fehlt in Shopware (Zubehör kommt über den Shopware-Import)',
            'Zubehör feature haltbarkeit → SW-Z1: Zeile 4, Spalte „Auslöser“ hat unbekannten Wert „feature“ (erlaubt: material, option_value, use_case)',
            'Zubehör option_value matt → SW-Z1: Zeile 5, Spalte „Auslöser-Schlüssel“: Optionswert „matt“ fehlt (Schreibweise gruppe:wert)',
            'Zubehör material mat-b → SW-Z1: Zeile 6, Spalte „Mengenregel“ hat unbekannten Wert „je-stueck“ (erlaubt: fixed, per_piece, per_hole, per_perimeter, per_area)',
            'Zubehör material mat-b → SW-Z1: Zeile 6, Spalte „Faktor“ erwartet eine Zahl größer 0, nicht „0“',
            'Zubehör material mat-b → SW-Z1: Zeile 6, Spalte „Stufe“ hat unbekannten Wert „pflicht“ (erlaubt: recommended, required)',
            'Zubehör material mat-b → SW-Z1: Pflichtfeld fehlt (translations.de-DE.name)',
        ], (new SortimentImport($this->stateWithAccessory(), $this->ids()))->plan($sheets)->sheets()['Zubehör']['errors']);
    }

    public function testLogisticsRulesAreNeverOverwritten(): void
    {
        $sheets = $this->sheets();
        $header = ['Kalkulation', 'Material', 'Gruppe', 'Wert', 'Kostenart', 'Form', 'Betrag', 'Rampe von mm', 'Rampe bis mm', 'Mindestbetrag', 'Mindest-Geltung', 'Gültig ab', 'Aktiv', 'Notiz', 'Bemerkung', 'Status'];
        $rows = [
            ['', 'mat-a', '', '', 'bulky', 'per_sqm', '17,77', '1000', '1400', '', '', '', 'ja', '', 'nur Info', 'bestätigt'],
            ['folie-test', '', '', '', 'base', 'per_sqm', '0,43', '', '', '', '', '01.12.2026', '', 'Folien Grundversand', '', 'bestätigt'],
            ['folie-test', '', 'laminat', 'matt', 'express', 'per_sqm', '4,18', '', '', '25', 'order', '46357', '', '', '', 'bestätigt'],
        ];
        $sheets['Logistik'] = self::sheet($header, $rows);
        $plan = (new SortimentImport($this->state(), $this->ids()))->plan($sheets);
        self::assertSame(0, $plan->errorCount(), implode("\n", $plan->lines()));
        $writes = $this->writes($plan);
        [$bulky, $base, $express] = $writes['ld_mensura_logistics_rule'];
        self::assertSame(['bulky', 'per_sqm', 17.77, 1000, 1400, null, 'manual', true], [$bulky['costType'], $bulky['form'], $bulky['value'], $bulky['rampFrom'], $bulky['rampTo'], $bulky['validFrom'], $bulky['source'], $bulky['active']]);
        self::assertArrayNotHasKey('calculationId', $bulky, 'Material allein');
        self::assertSame(['2026-12-01', 'Folien Grundversand'], [$base['validFrom'], $base['note']]);
        self::assertSame([$writes['ld_mensura_calculation'][0]['id'], 25.0, 'order', '2026-12-01'], [$express['calculationId'], $express['minimumAmount'], $express['minimumScope'], $express['validFrom']], 'Optionswert auf Kalkulation beschränkt, Datum als Excel-Zahl');
        self::assertNotNull($express['optionValueId']);
        self::assertArrayNotHasKey('note', $bulky, 'Bemerkung wird nicht importiert, leere Notiz setzt nichts');

        $stock = $this->apply($this->state(), $plan);
        $again = (new SortimentImport($stock, $this->ids()))->plan($sheets);
        self::assertSame([], $again->writes(), implode("\n", $again->lines()));

        // vorhanden: Betrag ändern ist ein Fehler, Aktiv und Notiz dürfen sich ändern; neues Gültig ab = neue Regel
        $rows[0][6] = '18,00';
        $rows[1][12] = 'nein';
        $rows[1][13] = 'abgelöst';
        $rows[] = ['folie-test', '', '', '', 'base', 'per_sqm', '0,45', '', '', '', '', '01.03.2027', '', '', '', 'bestätigt'];
        $sheets['Logistik'] = self::sheet($header, $rows);
        $changed = (new SortimentImport($stock, $this->ids()))->plan($sheets);
        self::assertSame(['Logistikanteil material:mat-a bulky: Zeile 3: Regel nicht überschreiben (geändert: value) – neue Zeile mit späterem „Gültig ab“ anlegen'], $changed->sheets()['Logistik']['errors']);
        self::assertSame(['Logistikanteil calculation:folie-test base ab 2026-12-01' => [
            ['field' => 'active', 'old' => true, 'new' => false],
            ['field' => 'note', 'old' => 'Folien Grundversand', 'new' => 'abgelöst'],
        ]], $changed->sheets()['Logistik']['changed']);
        self::assertSame(['Logistikanteil calculation:folie-test base ab 2027-03-01'], $changed->sheets()['Logistik']['new']);

        $sheets['Logistik'] = self::sheet($header, [
            ['', 'mat-a', '', '', 'bulky', 'per_sqm', '1', '1000', '1050', '', '', '', '', '', '', 'bestätigt'],
            ['folie-test', 'mat-a', '', '', 'base', 'per_sqm', '1', '', '', '', '', '', '', '', '', 'bestätigt'],
            ['folie-test', '', '', '', 'versand', 'per_qm', '1', '', '', '', '', '31.02.2027', '', '', '', 'bestätigt'],
            ['folie-test', '', '', '', 'other', 'per_position', '1', '', '', '', 'order', '', '', '', '', 'bestätigt'],
            ['', '', 'laminat', 'glanz', 'express', 'per_sqm', '1', '', '', '', '', '', '', '', '', 'bestätigt'],
            ['folie-test', '', '', '', 'quantity', 'percent', '', '', '', '', '', '', '', '', '', 'bestätigt'],
        ]);
        self::assertSame([
            'Logistikanteil material:mat-a bulky: Zeile 3: „Rampe bis mm“ muss mindestens 100 mm über „Rampe von mm“ liegen',
            'Logistik Zeile 4: Material und Kalkulation zusammen geht nicht (Ziel ist genau eins: Kalkulation, Material oder Optionswert)',
            'Logistik: Zeile 5, Spalte „Kostenart“ hat unbekannten Wert „versand“ (erlaubt: base, quantity, bulky, express, multi_source, other)',
            'Logistik: Zeile 5, Spalte „Form“ hat unbekannten Wert „per_qm“ (erlaubt: percent, per_sqm, per_piece, per_position)',
            'Logistik: Zeile 5, Spalte „Gültig ab“ erwartet ein Datum TT.MM.JJJJ, nicht „31.02.2027“',
            'Logistikanteil calculation:folie-test other: Zeile 6: „Mindest-Geltung“ nur zusammen mit „Mindestbetrag“',
            'Logistik Zeile 7: Optionswert „laminat:glanz“ fehlt',
            'Logistikanteil calculation:folie-test quantity: Pflichtfeld fehlt (value)',
        ], (new SortimentImport($this->state(), $this->ids()))->plan($sheets)->sheets()['Logistik']['errors']);
    }

    public function testSwatchesAndInputColumns(): void
    {
        $sheets = self::withColumns($this->sheets(), 'Optionen', [
            2 => ['Darstellung' => 'swatches'],
            3 => ['Wert Farbe' => '#D4202C', 'Wert Code' => '751-031', 'Wert Eingabe' => 'Farbnummer', 'Wert Eingabe EN' => 'Colour number',
                'Wert Eingabe Beispiel' => '751-031', 'Wert Eingabe Pflicht' => 'ja', 'Wert Eingabe max. Zeichen' => '20', 'Wert Eingabe Muster' => '[0-9]{3}-[0-9]{3}'],
        ]);
        $plan = (new SortimentImport($this->state(), $this->ids()))->plan($sheets);
        self::assertSame(0, $plan->errorCount(), implode("\n", $plan->lines()));
        $writes = $this->writes($plan);
        self::assertSame('swatches', array_column($writes['ld_mensura_option_group'], null, 'technicalName')['laminat']['displayType'] ?? null);
        $matt = array_column($writes['ld_mensura_option_value'], null, 'technicalName')['matt'];
        self::assertSame(['#d4202c', '751-031'], [$matt['color'], $matt['colorCode']]);
        self::assertSame(['required' => true, 'maxLength' => 20, 'pattern' => '[0-9]{3}-[0-9]{3}'], $matt['input']);
        self::assertSame('Farbnummer', $matt['translations']['de-DE']['inputLabel']);
        self::assertSame('751-031', $matt['translations']['de-DE']['inputPlaceholder']);
        self::assertSame('Colour number', $matt['translations']['en-GB']['inputLabel']);

        // zweiter Lauf: nichts zu tun; leere Zellen ändern nichts, nur gefüllte Schlüssel
        $state = $this->apply($this->state(), $plan);
        $again = (new SortimentImport($state, $this->ids()))->plan($sheets);
        self::assertSame([], $again->writes(), implode("\n", $again->lines()));
        $partial = self::withColumns($this->sheets(), 'Optionen', [3 => ['Wert Eingabe max. Zeichen' => '40']]);
        $values = $this->writes((new SortimentImport($state, $this->ids()))->plan($partial))['ld_mensura_option_value'];
        self::assertCount(1, $values);
        self::assertSame(['required' => true, 'maxLength' => 40, 'pattern' => '[0-9]{3}-[0-9]{3}'], $values[0]['input']);
        self::assertArrayNotHasKey('color', $values[0], 'leere Zelle ändert nichts');

        // nur Beschriftung: freie Eingabe mit Vorgaben
        $label = self::withColumns($this->sheets(), 'Optionen', [3 => ['Wert Eingabe' => 'Text']]);
        $matt = array_column($this->writes((new SortimentImport($this->state(), $this->ids()))->plan($label))['ld_mensura_option_value'], null, 'technicalName')['matt'];
        self::assertSame(['required' => false, 'maxLength' => 60], $matt['input']);

        $broken = self::withColumns($this->sheets(), 'Optionen', [
            2 => ['Darstellung' => 'farbfelder'],
            3 => ['Wert Farbe' => 'rot', 'Wert Eingabe Muster' => '(a+)+', 'Wert Eingabe max. Zeichen' => '500', 'Wert Eingabe Pflicht' => 'vielleicht'],
        ]);
        $errors = (new SortimentImport($this->state(), $this->ids()))->plan($broken)->sheets()['Optionen']['errors'];
        self::assertSame([
            'Optionsgruppe laminat: Zeile 3, Spalte „Darstellung“ hat unbekannten Wert „farbfelder“ (erlaubt: select, tiles, radio, checkbox, number, multi, swatches)',
            'Optionswert laminat|matt: Zeile 4, Spalte „Wert Farbe“: Farbe als #rrggbb, z. B. #d4202c, nicht „rot“',
            'Optionswert laminat|matt: Zeile 4, Spalte „Wert Eingabe Pflicht“ erwartet ja/nein, nicht „vielleicht“',
            'Optionswert laminat|matt: Zeile 4, Spalte „Wert Eingabe max. Zeichen“ erwartet eine ganze Zahl von 1 bis 200, nicht „500“',
            'Optionswert laminat|matt: Zeile 4, Spalte „Wert Eingabe Muster“: Muster: wiederholte Gruppe mit Wiederholung oder Alternative darin (z. B. (a+)+ oder (a|b)*) ist nicht erlaubt',
        ], $errors);
    }

    public function testMinFormatAtValueAndAssignment(): void
    {
        $sheets = self::withColumns($this->sheets(), 'Optionen', [3 => ['Wert Mindestformat' => '100X100']]);
        $sheets = self::withColumns($sheets, 'Optionspreise', [3 => ['Mindestformat' => '150 × ']]);
        $plan = (new SortimentImport($this->state(), $this->ids()))->plan($sheets);
        self::assertSame(0, $plan->errorCount(), implode("\n", $plan->lines()));
        $writes = $this->writes($plan);
        self::assertSame(['width' => 100, 'height' => 100], array_column($writes['ld_mensura_option_value'], null, 'technicalName')['matt']['minFormat']);
        $assignments = $writes['ld_mensura_calculation_option_value'];
        self::assertSame(['width' => 150, 'height' => null], $assignments[1]['minFormat'], 'nur Breite');
        self::assertArrayNotHasKey('minFormat', $assignments[0], 'leere Zelle setzt nichts');

        $again = (new SortimentImport($this->apply($this->state(), $plan), $this->ids()))->plan($sheets);
        self::assertSame([], $again->writes(), implode("\n", $again->lines()));

        // Grenze über dem größten Format (Breite max 1370, Höhe max 900, Drehen erlaubt): Hinweis, kein Fehler
        $tooBig = self::withColumns($sheets, 'Optionen', [3 => ['Wert Mindestformat' => '1000x1000']]);
        $tooBig = self::withColumns($tooBig, 'Optionspreise', [3 => ['Mindestformat' => '']]);
        $tooBig = self::withColumns($tooBig, 'Kalkulationen', [2 => ['Höhe max' => '900']]);
        $plan = (new SortimentImport($this->state(), $this->ids()))->plan($tooBig);
        self::assertSame(0, $plan->errorCount(), implode("\n", $plan->lines()));
        self::assertContains('Mindestformat über dem größten Format, Wert nie wählbar (2): laminat:matt bei folie-test/mat-a (ab 1000×1000, höchstens 1370×900), laminat:matt bei folie-test/mat-b (ab 1000×1000, höchstens 1370×900)', $plan->sheets()['Optionspreise']['hints']);

        self::assertSame([['width' => 100, 'height' => 100], ['width' => null, 'height' => 80], ['width' => 1500, 'height' => 3050], null, null, null], [
            SortimentImport::minFormat('100 × 100'), SortimentImport::minFormat('x80'), SortimentImport::minFormat('1500x3050'),
            SortimentImport::minFormat('0x100'), SortimentImport::minFormat('x'), SortimentImport::minFormat('groß'),
        ]);
        $broken = self::withColumns($this->sheets(), 'Optionen', [3 => ['Wert Mindestformat' => 'groß']]);
        self::assertSame(
            ['Optionswert laminat|matt: Zeile 4, Spalte „Wert Mindestformat“ erwartet Breite x Höhe in mm, z. B. 100x100 (nur ein Maß: 100x oder x100), nicht „groß“'],
            (new SortimentImport($this->state(), $this->ids()))->plan($broken)->sheets()['Optionen']['errors'],
        );
    }

    public function testDateCells(): void
    {
        self::assertSame(['2026-12-01', '2026-12-01', '2026-12-01', null, false, false], [
            SortimentImport::date('01.12.2026'), SortimentImport::date('2026-12-01'), SortimentImport::date('46357'),
            SortimentImport::date(' '), SortimentImport::date('1.12.26'), SortimentImport::date('morgen'),
        ]);
    }

    /** @return array<string, mixed> Bestand mit einem Zubehörprodukt SW-Z1 */
    private function stateWithAccessory(): array
    {
        $state = $this->state();
        $state['products']['SW-Z1'] = ['id' => self::ACCESSORY_PRODUCT, 'profile' => null];

        return $state;
    }

    /**
     * Ein Blatt aus Kopfzeile und Datenzeilen (Zeile 2 = Zielfeld „–“).
     *
     * @param list<string>       $header
     * @param list<list<string>> $rows
     *
     * @return list<list<string>>
     */
    private static function sheet(array $header, array $rows): array
    {
        return [$header, array_fill(0, \count($header), '–'), ...$rows];
    }

    /**
     * Spalten an ein Blatt anhängen bzw. Zellen setzen: `[Zeilenindex (0-basiert, Daten ab 2) => [Spalte => Wert]]`.
     *
     * @param array<string, list<list<mixed>>>      $sheets
     * @param array<int, array<string, string>>     $byRow
     *
     * @return array<string, list<list<mixed>>>
     */
    private static function withColumns(array $sheets, string $sheet, array $byRow): array
    {
        $rows = $sheets[$sheet];
        foreach ($byRow as $index => $cells) {
            foreach ($cells as $column => $value) {
                $position = array_search($column, $rows[0], true);
                if ($position === false) {
                    $rows[0][] = $column;
                    $rows[1][] = '–';
                    $position = \count($rows[0]) - 1;
                }
                $rows[$index][$position] = $value; // Zeilen sind dünn besetzt (Spaltenindex → Wert), nicht auffüllen
            }
        }
        $sheets[$sheet] = $rows;

        return $sheets;
    }

    /**
     * Mini-Template mit Bohrungen (I8): Gruppe bohrung (Typ holes) mit ecken-4 und kontur, Preise €/Bohrung allgemein und
     * je Material, Einstellungen an der Kalkulation.
     *
     * @return array<string, list<list<mixed>>>
     */
    private function holeSheets(): array
    {
        $sheets = $this->sheets();
        $status = SortimentImport::STATUS_CONFIRMED;
        $add = static function (array &$rows, array $columns, array $byRow): void {
            foreach ($columns as $column) {
                $rows[0][] = $column;
                $rows[1][] = '–';
                for ($i = 2; $i < \count($rows); ++$i) {
                    $rows[$i][] = $byRow[$i][$column] ?? '';
                }
            }
        };
        $row = static function (array $header, array $cells): array {
            return array_map(static fn (string $column) => $cells[$column] ?? '', $header);
        };

        $optionen = &$sheets['Optionen'];
        $add($optionen, ['Bohrbild', 'Bohrungen je Stk'], []);
        $optionen[] = $row($optionen[0], ['Gruppe' => 'bohrung', 'Gruppe Name' => 'Bohrungen', 'Typ' => 'holes', 'Darstellung' => 'radio', 'Pflicht' => 'nein', 'Geltung' => 'position', 'Wert' => 'ecken-4', 'Wert Name' => '4 Ecken', 'Bohrbild' => 'corners', 'Bohrungen je Stk' => '4', 'Status' => $status]);
        $optionen[] = $row($optionen[0], ['Gruppe' => 'bohrung', 'Wert' => 'kontur', 'Wert Name' => 'nach Bohrkontur', 'Bohrbild' => 'contour', 'Status' => $status]);
        unset($optionen);

        $preise = &$sheets['Optionspreise'];
        $add($preise, ['€/Bohrung EK', '€/Bohrung VK'], []);
        $preise[] = $row($preise[0], ['Kalkulation' => 'folie-test', 'Gruppe' => 'bohrung', 'Wert' => 'ecken-4', 'Aktiv' => 'ja', 'Standard' => 'nein', '€/Bohrung EK' => '0,08', '€/Bohrung VK' => '0,25', 'Status' => $status]);
        $preise[] = $row($preise[0], ['Kalkulation' => 'folie-test', 'Material' => 'mat-a', 'Gruppe' => 'bohrung', 'Wert' => 'ecken-4', 'Aktiv' => 'ja', 'Standard' => 'nein', '€/Bohrung EK' => '0,1', '€/Bohrung VK' => '0,3', 'Status' => $status]);
        unset($preise);

        $add($sheets['Kalkulationen'], ['Bohr-Ø mm', 'Bohr-Rand mm', 'Bohrungen gleichmäßig'], [2 => ['Bohr-Ø mm' => '4;5;6', 'Bohr-Rand mm' => '12', 'Bohrungen gleichmäßig' => '2-20']]);

        return $sheets;
    }

    private function sheets(): array
    {
        return XlsxReader::read(__DIR__ . '/fixtures/import/sortiment-mini.xlsx');
    }

    /** @param array<string, mixed> $state */
    /** @param array<string, list<array<int, string>>>|null $sheets */
    private function plan(array $state, ?array $sheets = null): ImportPlan
    {
        return (new SortimentImport($state, $this->ids()))->plan($sheets ?? $this->sheets());
    }

    /** Feste ID-Folge, damit beide Läufe vergleichbar sind. */
    private function ids(): \Closure
    {
        $counter = 0;

        return static function () use (&$counter): string {
            return \sprintf('%032x', ++$counter + 0xf0000);
        };
    }

    /** @return array<string, mixed> */
    private function state(): array
    {
        return [
            'businessGroupId' => self::BUSINESS,
            'suppliers' => ['TESTLIEF' => self::SUPPLIER],
            'products' => ['SW-T1' => ['id' => self::PRODUCT, 'profile' => null]],
            'features' => ['einsatz' => ['id' => self::FEATURE, 'type' => 'multi', 'choices' => ['innen'], 'position' => 1, 'translations.de-DE.name' => 'Einsatz']],
        ];
    }

    /**
     * Schreibaufträge je Entität (eine zweite Liste derselben Entität als `<entity>#2`).
     *
     * @return array<string, list<array<string, mixed>>>
     */
    private function writes(ImportPlan $plan): array
    {
        $writes = [];
        foreach ($plan->writes() as $write) {
            $key = isset($writes[$write['entity']]) ? $write['entity'] . '#2' : $write['entity'];
            $writes[$key] = $write['payload'];
        }

        return $writes;
    }

    /**
     * Schreibaufträge auf den Bestand anwenden (wie die Datenbank, nur flach) – Gegenprobe für die Wiederholbarkeit.
     *
     * @param array<string, mixed> $state
     *
     * @return array<string, mixed>
     */
    private function apply(array $state, ImportPlan $plan): array
    {
        $names = [];
        $find = static function (array $list, string $id): ?string {
            foreach ($list as $key => $row) {
                if (($row['id'] ?? null) === $id) {
                    return (string) $key;
                }
            }

            return null;
        };
        $flat = static function (array $current, array $payload): array {
            foreach ($payload as $field => $value) {
                if ($field === 'translations') {
                    foreach ($value as $locale => $fields) {
                        foreach ($fields as $name => $text) {
                            $current['translations.' . $locale . '.' . $name] = $text;
                        }
                    }
                    continue;
                }
                if (\is_array($value) && \in_array($field, ['groups', 'materials', 'options'], true)) {
                    continue;
                }
                $current[$field] = $value;
            }

            return $current;
        };
        foreach ($plan->writes() as $write) {
            foreach ($write['payload'] as $payload) {
                $id = $payload['id'];
                switch ($write['entity']) {
                    case 'ld_mensura_option_group':
                        $key = $find($state['groups'] ?? [], $id) ?? $payload['technicalName'];
                        $state['groups'][$key] = $flat($state['groups'][$key] ?? [], $payload);
                        $names[$id] = $key;
                        break;
                    case 'ld_mensura_option_value':
                        $group = $names[$payload['optionGroupId']];
                        $state['values'][$group][$payload['technicalName']] = $flat([], $payload);
                        $names[$id] = $group . '|' . $payload['technicalName'];
                        break;
                    case 'ld_mensura_option_set':
                        $set = $flat($state['sets'][$payload['technicalName']] ?? [], $payload);
                        foreach ($payload['groups'] as $row) {
                            $set['@groups'][] = $names[$row['optionGroupId']];
                            $set['@groupRows'][$names[$row['optionGroupId']]] = $row['id'];
                        }
                        $state['sets'][$payload['technicalName']] = $set;
                        break;
                    case 'ld_mensura_calculation':
                        $key = $find($state['calculations'] ?? [], $id) ?? $payload['technicalName'];
                        $names[$id] = $key;
                        $state['calculations'][$key] = $flat($state['calculations'][$key] ?? [], $payload);
                        foreach ($payload['materials'] ?? [] as $material) {
                            $state['materials'][$names[$material['id']]]['@calculations'][] = $key;
                        }
                        break;
                    case 'ld_mensura_material':
                        $key = $find($state['materials'] ?? [], $id) ?? $payload['technicalName'];
                        $names[$id] = $key;
                        $state['materials'][$key] = $flat($state['materials'][$key] ?? ['@calculations' => []], $payload);
                        break;
                    case 'ld_mensura_calculation_option_value':
                        [$group, $value] = explode('|', $names[$payload['optionValueId']]);
                        $key = $names[$payload['calculationId']] . '|' . ($payload['materialId'] !== null ? $names[$payload['materialId']] : '') . '|' . $group . '|' . $value;
                        $state['assignments'][$key] = $flat([], $payload);
                        break;
                    case 'ld_mensura_feature':
                        $key = $find($state['features'] ?? [], $id) ?? $payload['technicalName'];
                        $names[$id] = $key;
                        $state['features'][$key] = $flat($state['features'][$key] ?? [], $payload);
                        break;
                    case 'ld_mensura_feature_value':
                        $key = $names[$payload['featureId'] ?? ''] ?? null;
                        $key ??= $find($state['features'], $payload['featureId']);
                        $state['featureValues'][$key . '|' . $names[$payload['materialId']]] = $flat([], $payload);
                        break;
                    case 'ld_mensura_customer_group_tier':
                        $level = isset($payload['materialId']) ? 'material:' . $payload['materialId'] : 'calculation:' . $payload['calculationId'];
                        $state['groupTiers'][$level] = $flat([], $payload);
                        break;
                    case 'ld_mensura_use_case':
                        $state['useCases'][$payload['technicalName']] = $flat([], $payload);
                        $names[$id] = $payload['technicalName'];
                        break;
                    case 'ld_mensura_use_case_assignment':
                        $target = isset($payload['materialId']) ? 'material:' . $names[$payload['materialId']] : 'profile:SW-T1';
                        $state['useCaseAssignments'][$names[$payload['useCaseId']] . '|' . $target] = $flat([], $payload);
                        break;
                    case 'ld_mensura_accessory_rule':
                        $trigger = $payload['triggerType'] === 'option_value' ? str_replace('|', ':', $names[$payload['optionValueId']]) : $names[$payload['materialId'] ?? $payload['useCaseId']];
                        $number = array_search($payload['productId'], array_map(static fn (array $p) => $p['id'], $state['products']), true);
                        $state['accessories'][$payload['triggerType'] . '|' . $trigger . '|' . $number] = $flat([], $payload);
                        break;
                    case 'ld_mensura_logistics_rule':
                        $key = $find($state['logistics'] ?? [], $id);
                        if ($key === null) {
                            $calculation = isset($payload['calculationId']) ? $names[$payload['calculationId']] : '';
                            $target = isset($payload['optionValueId']) ? 'option:' . $calculation . '|' . $names[$payload['optionValueId']]
                                : (isset($payload['materialId']) ? 'material:' . $names[$payload['materialId']] : 'calculation:' . $calculation);
                            $key = $target . '|' . $payload['costType'] . '|' . ($payload['validFrom'] ?? '');
                        }
                        $state['logistics'][$key] = $flat($state['logistics'][$key] ?? [], $payload);
                        break;
                    case 'ld_mensura_customer_group_rule':
                        $state['groupRules'][$payload['calculationId'] . '|' . $payload['customerGroupId']] = $flat([], $payload);
                        break;
                    case 'ld_mensura_product_profile':
                        $profile = $flat([], $payload);
                        foreach ($payload['materials'] as $row) {
                            $pair = $names[$row['calculationId']] . '|' . ($row['materialId'] !== null ? $names[$row['materialId']] : '');
                            $profile['@materials'][] = $pair;
                            $profile['@materialRows'][$pair] = $row['id'];
                        }
                        foreach ($payload['options'] ?? [] as $row) {
                            $key = $names[$row['optionGroupId']] . '|' . ($row['materialId'] !== null ? $names[$row['materialId']] : '');
                            $value = static fn (?string $valueId) => $valueId === null ? null : explode('|', $names[$valueId])[1];
                            $profile['@options'][$key] = ['mode' => $row['mode'], 'values' => array_map($value, $row['valueIds'] ?? []), 'default' => $value($row['defaultValueId'])];
                            $profile['@optionRows'][$key] = $row['id'];
                        }
                        $state['products']['SW-T1']['profile'] = $profile;
                        break;
                }
            }
        }

        return $state;
    }
}
