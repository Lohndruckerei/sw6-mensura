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
            'Material mat-a: Spalte „Versandklasse“ hat unbekannten Wert „Palette“ (erlaubt: plate, flat, roll, parcel)',
            'Material mat-b: Spalte „Abholung“ erwartet ja/nein, nicht „vielleicht“',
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
            ['Material mat-a: Spalte „Layout“ hat unbekannten Wert „kachel“ (erlaubt: compact, guided, simple, tiles)'],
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
            ['Optionswert bohrung|ecken-4: Spalte „Bohrbild“ hat unbekannten Wert „kreis“ (erlaubt: none, corners, even, top, bottom, contour)'],
            $plan->sheets()['Optionen']['errors'],
        );
        self::assertSame(['folie-test: Spalte „Bohrungen gleichmäßig“ erwartet von–bis, z. B. 2-40, nicht „viele“'], $plan->sheets()['Kalkulationen']['errors']);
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
            'Optionswert druck|mehrseitig: Spalte „Druck Seiten“: Ungültige Angabe „3“ für Seiten. Erlaubt: 1, 2 oder leer.',
            'Optionswert druck|weiss-unter: Spalte „Druck Weiß“: Ungültige Angabe „Partial“ für Weißdruck. Erlaubt: none, partial, full oder leer.',
            'Optionswert druck|weiss-unter: Spalte „Druck Weiß-Reihenfolge“: Ungültige Angabe „unten“ für Weiß-Reihenfolge. Erlaubt: under, over, only oder leer.',
            'Optionswert druck|ohne: Spalte „Druck Seiten“: Ungültige Angabe „zwei“ für Seiten. Erlaubt: 1, 2 oder leer.',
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
        self::assertSame(['Optionsgruppe laminat: Spalte „Gruppe Position“ erwartet eine ganze Zahl ab 0, nicht „vorne“'], $plan->sheets()['Optionen']['errors']);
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
    private function plan(array $state): ImportPlan
    {
        return (new SortimentImport($state, $this->ids()))->plan($this->sheets());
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
