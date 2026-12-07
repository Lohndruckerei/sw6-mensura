<?php

declare(strict_types=1);

namespace Lohndruckerei\Mensura\Tests\Backend;

use Lohndruckerei\Mensura\Service\Calculation\Alternatives;
use Lohndruckerei\Mensura\Service\Calculation\CalculationContext;
use Lohndruckerei\Mensura\Service\Calculation\Catalog;
use Lohndruckerei\Mensura\Service\Calculation\ConfiguratorBuilder;
use Lohndruckerei\Mensura\Service\Calculation\PriceEngine;
use Lohndruckerei\Mensura\Service\Demo\DemoCatalog;
use PHPUnit\Framework\TestCase;

/**
 * Preise je Kachel (calculate mit `alternatives: true`, P1 c/P2 a): jede Zahl muss genau dem entsprechen, was ein
 * einzelner calculate-Aufruf mit dieser Wahl liefert – delta = (Preis mit dem Wert) − price.total, Material-Preis =
 * Gesamtpreis nach einem Materialwechsel wie im Shop (Optionen nach state.js syncOptions aus den Konfigurator-Daten).
 */
final class AlternativesTest extends TestCase
{
    private const FIXTURE = __DIR__ . '/../../docs/contract/fixtures/calculate/alu-kacheln-alternativen.request.json';

    public function testEveryNumberMatchesASingleCalculation(): void
    {
        $request = json_decode((string) file_get_contents(self::FIXTURE), true, 512, \JSON_THROW_ON_ERROR);
        $catalog = new Catalog(DemoCatalog::catalog('de', $request['productId']));
        $context = self::context();
        $api = $this->withAlternatives($request, $catalog, $context);
        $total = $api['price']['total'];
        $alternatives = $api['alternatives'];

        // Materialien: alle des Produkts, aktuelles = price.total, sonst wie ein echter Wechsel
        $data = self::plain((new ConfiguratorBuilder())->build($catalog, $context));
        self::assertSame(array_column($data['materials'], 'id'), array_column($alternatives['materials'], 'id'));
        foreach ($alternatives['materials'] as $row) {
            if ($row['id'] === $request['materialId']) {
                self::assertSame($total, $row['total']);
                continue;
            }
            $switched = $request;
            $switched['materialId'] = $row['id'];
            $switched['options'] = self::switchOptions($data, $request['options'], $row['id']);
            $single = $this->single($switched, $catalog, $context);
            self::assertSame($single['valid'] ? $single['price']['total'] : null, $row['total'], 'Material ' . $row['id']);
        }

        // Optionen: sichtbare Auswahlgruppen, ohne Lieferzeit; delta gegen einzelne Aufrufe
        self::assertSame(['farbigkeit', 'veredelung', 'schnitt', 'bohrung', 'datencheck'], array_keys($alternatives['options']));
        $checked = 0;
        foreach ($alternatives['options'] as $group => $rows) {
            foreach ($rows as $row) {
                $single = $this->single(['options' => [$group => $row['value']] + $request['options']] + $request, $catalog, $context);
                if ($row['delta'] === null) {
                    self::assertTrue(!$single['valid'] || $single['configuration']['options'][$group] !== $row['value'], "$group={$row['value']} ist bestellbar");
                    self::assertNotEmpty($row['reason']);
                    continue;
                }
                self::assertSame($row['value'], $single['configuration']['options'][$group]);
                self::assertEqualsWithDelta($single['price']['total'] - $total, $row['delta'], 0.0001, "delta $group={$row['value']}");
                if ($row['value'] === $request['options'][$group]) {
                    self::assertSame(0.0, $row['delta'], 'aktuelle Wahl');
                }
                ++$checked;
            }
        }
        self::assertGreaterThan(10, $checked);
        ContractTest::assertNoPurchaseData($alternatives);
        LogisticsTest::assertNoLogistics($alternatives, 'alternatives');
    }

    public function testPriceHintSwitches(): void
    {
        $request = json_decode((string) file_get_contents(self::FIXTURE), true, 512, \JSON_THROW_ON_ERROR);

        // Gruppe mit showPriceHint false fehlt
        $data = DemoCatalog::catalog('de', $request['productId']);
        $data['groups'][DemoCatalog::id('group.veredelung')]['showPriceHint'] = false;
        $api = $this->withAlternatives($request, new Catalog($data), self::context());
        self::assertArrayNotHasKey('veredelung', $api['alternatives']['options']);
        self::assertArrayHasKey('farbigkeit', $api['alternatives']['options']);

        // display.showPriceHints false (Produktprofil bzw. Plugin-Einstellung): keine Aufpreise, Materialpreise bleiben
        $data = DemoCatalog::catalog('de', $request['productId']);
        $data['profile']['display'] = ['showPriceHints' => false];
        $api = $this->withAlternatives($request, new Catalog($data), self::context());
        self::assertSame([], $api['alternatives']['options']);
        self::assertCount(2, $api['alternatives']['materials']);

        $hidden = new CalculationContext(customerGroupId: DemoCatalog::CUSTOMER_GROUP_GEWERBE, display: ['showPriceHints' => false] + CalculationContext::DISPLAY_DEFAULTS);
        self::assertSame([], $this->withAlternatives($request, new Catalog(DemoCatalog::catalog('de', $request['productId'])), $hidden)['alternatives']['options']);
    }

    public function testNotOrderableAndInvalid(): void
    {
        $request = json_decode((string) file_get_contents(self::FIXTURE), true, 512, \JSON_THROW_ON_ERROR);
        // Acryl nur bis 400 × 400 mm: 1000 × 500 geht mit Alu, nicht mit Acryl
        $data = DemoCatalog::catalog('de', $request['productId']);
        $data['materials'][DemoCatalog::MATERIAL_ACRYL]['widthMax'] = 400;
        $data['materials'][DemoCatalog::MATERIAL_ACRYL]['heightMax'] = 400;
        $catalog = new Catalog($data);
        $materials = array_column($this->withAlternatives($request, $catalog, self::context())['alternatives']['materials'], null, 'id');
        self::assertNotNull($materials[DemoCatalog::MATERIAL_ALU]['total']);
        self::assertNull($materials[DemoCatalog::MATERIAL_ACRYL]['total']);
        self::assertStringStartsWith('format.', $materials[DemoCatalog::MATERIAL_ACRYL]['reason']);

        // ungültige Konfiguration: keine alternatives
        $request['format'] = ['width' => 1000, 'height' => 99999];
        self::assertArrayNotHasKey('alternatives', $this->withAlternatives($request, $catalog, self::context()));
    }

    /**
     * Optionen nach einem Materialwechsel, wie das Frontend sie bildet (state.js syncOptions/defaultValue).
     *
     * @param array<string, mixed>  $data
     * @param array<string, string> $options
     *
     * @return array<string, string>
     */
    private static function switchOptions(array $data, array $options, string $materialId): array
    {
        $material = array_values(array_filter($data['materials'], static fn (array $m) => $m['id'] === $materialId))[0];
        $result = $material['defaults'] ?? [];
        foreach ($options as $group => $value) {
            foreach ($data['groups'] as $g) {
                if ($g['technicalName'] !== $group) {
                    continue;
                }
                foreach ($g['values'] as $v) {
                    if ($v['technicalName'] === $value && (!isset($v['availableForMaterials']) || \in_array($materialId, $v['availableForMaterials'], true))) {
                        $result[$group] = $value;
                    }
                }
            }
        }

        return $result;
    }

    /** @return array<string, mixed> */
    private function withAlternatives(array $request, Catalog $catalog, CalculationContext $context): array
    {
        $result = (new PriceEngine())->calculate($request, $catalog, $context);
        $alternatives = (new Alternatives())->build($result, $catalog, $context);
        if ($alternatives !== null) {
            $result->setAlternatives($alternatives);
        }

        return self::plain($result->toStoreApi());
    }

    /** @return array<string, mixed> */
    private function single(array $request, Catalog $catalog, CalculationContext $context): array
    {
        return self::plain((new PriceEngine())->calculate($request, $catalog, $context)->toStoreApi());
    }

    private static function context(): CalculationContext
    {
        return ContractTest::context(DemoCatalog::CUSTOMER_GROUP_GEWERBE);
    }

    /** @return array<string, mixed> */
    private static function plain(array $data): array
    {
        return json_decode((string) json_encode($data, \JSON_PRESERVE_ZERO_FRACTION), true);
    }
}
