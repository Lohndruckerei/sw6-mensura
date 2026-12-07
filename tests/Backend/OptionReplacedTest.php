<?php

declare(strict_types=1);

namespace Lohndruckerei\Mensura\Tests\Backend;

use Lohndruckerei\Mensura\Service\Calculation\Catalog;
use Lohndruckerei\Mensura\Service\Calculation\PriceEngine;
use Lohndruckerei\Mensura\Service\Demo\DemoCatalog;
use PHPUnit\Framework\TestCase;

/**
 * Hinweis `option.replaced` (M27-1 a, Vertrag README „Ersetzte Option“): Werte, die das Produkt nicht anbietet, werden wie
 * bisher ersetzt, aber immer gemeldet – nie zusätzlich zu `option.reset`/`option.excluded` für dieselbe Gruppe.
 * Dieselbe Engine rechnet calculate, cart/add und die Warenkorbberechnung.
 *
 * Abgrenzung (mit Mensura-Entwicklung abgestimmt, 07.12.2026):
 * - `option.reset`: Den Wert bietet ein anderes Material des Produkts an (Zuordnung der Kalkulation und Profilregel),
 *   es geht also um einen Kalkulations- bzw. Materialwechsel.
 * - `option.replaced`: Kein Material des Produkts bietet den Wert an (das Profil schränkt ein, der Wert ist unbekannt oder
 *   nicht mehr vorhanden), die Gruppe ist ausgeblendet oder sie hat keine Vorauswahl (dann `taken: null`).
 * - `option.excluded` (Ausschlussregel) und `option.fixed` (Profil fest) bleiben unverändert.
 */
final class OptionReplacedTest extends TestCase
{
    public function testValueTheProductDoesNotOfferIsReplacedWithHint(): void
    {
        // wie SW10100 mit 5-5-partiell: bisher als option.reset („gibt es bei Aluverbund nicht“), obwohl kein Material ihn hat
        $api = $this->calculate(['farbigkeit' => '5-5-partiell']);
        self::assertTrue($api['valid']);
        self::assertSame('4-0', $api['configuration']['options']['farbigkeit']);
        self::assertSame([[
            'code' => 'option.replaced',
            'message' => 'Farbigkeit „5-5-partiell“ gibt es bei diesem Produkt nicht – jetzt „4/0 einseitig“',
            'field' => 'options.farbigkeit',
            'requested' => '5-5-partiell',
            'taken' => '4-0',
        ]], $api['hints']);

        $en = $this->calculate(['farbigkeit' => '5-5-partiell'], language: 'en');
        self::assertSame('Colours “5-5-partiell” is not available for this product – now “4/0 printed one side”', $en['hints'][0]['message']);
    }

    public function testValueOfAnotherMaterialStaysOptionReset(): void
    {
        // 5/0 Day & Night gibt es bei Acryl: Materialwechsel → weiter option.reset, kein option.replaced
        $api = $this->calculate(['farbigkeit' => '5-0-dn']);
        self::assertSame(['option.reset'], array_column($api['hints'], 'code'));
        self::assertSame('4-0', $api['configuration']['options']['farbigkeit']);
    }

    public function testRestrictedByProfileAndHiddenGroup(): void
    {
        $data = DemoCatalog::catalog('de', DemoCatalog::PRODUCT_ID);
        $data['profile']['options'] = [
            ['optionGroupId' => DemoCatalog::id('group.schnitt'), 'materialId' => null, 'mode' => 'restrict', 'valueIds' => [DemoCatalog::id('value.schnitt.recht')], 'defaultValueId' => null, 'position' => null],
            ['optionGroupId' => DemoCatalog::id('group.veredelung'), 'materialId' => null, 'mode' => 'hidden', 'valueIds' => [], 'defaultValueId' => DemoCatalog::id('value.veredelung.keine'), 'position' => null],
        ];
        $api = $this->calculate(['schnitt' => 'kontur', 'veredelung' => 'uv-1'], $data);
        $hints = array_map(static fn (array $h) => [$h['code'], $h['field'], $h['requested'] ?? null, $h['taken'] ?? null], $api['hints']);
        self::assertEqualsCanonicalizing([
            ['option.replaced', 'options.schnitt', 'kontur', 'recht'],
            ['option.replaced', 'options.veredelung', 'uv-1', 'keine'],
        ], $hints);
    }

    public function testGroupWithoutPreselectStaysOpenWithTakenNull(): void
    {
        $data = DemoCatalog::catalog('de', DemoCatalog::PRODUCT_ID);
        $data['calculations'][DemoCatalog::id('calculation.aluverbund')]['preselect'] = [DemoCatalog::id('group.farbigkeit') => false];
        $api = $this->calculate(['farbigkeit' => 'gibt-es-nicht'], $data);
        self::assertFalse($api['valid'], 'Pflichtgruppe ohne Wahl: option.choose');
        $replaced = array_values(array_filter($api['hints'], static fn (array $h) => $h['code'] === 'option.replaced'));
        self::assertCount(1, $replaced);
        self::assertNull($replaced[0]['taken']);
        self::assertSame('Farbigkeit „gibt-es-nicht“ gibt es bei diesem Produkt nicht – bitte wählen', $replaced[0]['message']);
    }

    public function testNoHintForOfferedValuesAndNoDuplicateWithExcluded(): void
    {
        self::assertSame([], $this->calculate(['farbigkeit' => '4-4', 'schnitt' => 'kontur'])['hints']);
        foreach ($this->calculate(['farbigkeit' => '5-5-partiell', 'veredelung' => 'quatsch'])['hints'] as $hint) {
            self::assertSame('option.replaced', $hint['code']);
        }
    }

    /**
     * @param array<string, string>     $options
     * @param array<string, mixed>|null $data
     *
     * @return array<string, mixed>
     */
    private function calculate(array $options, ?array $data = null, string $language = 'de'): array
    {
        $request = [
            'schema' => 1,
            'productId' => DemoCatalog::PRODUCT_ID,
            'materialId' => DemoCatalog::MATERIAL_ALU,
            'format' => ['width' => 500, 'height' => 500],
            'motifs' => 1,
            'perMotif' => 1,
            'options' => $options + ['farbigkeit' => '4-0', 'veredelung' => 'keine', 'schnitt' => 'recht', 'bohrung' => 'nein', 'datencheck' => 'check'],
            'deliveryValue' => 'at-5',
        ];
        $catalog = new Catalog($data ?? DemoCatalog::catalog($language, DemoCatalog::PRODUCT_ID));
        $result = (new PriceEngine())->calculate($request, $catalog, ContractTest::context(DemoCatalog::CUSTOMER_GROUP_GEWERBE, $language));

        return json_decode((string) json_encode($result->toStoreApi()), true);
    }
}
