<?php

declare(strict_types=1);

namespace Lohndruckerei\Mensura\Tests\Backend;

use Lohndruckerei\Mensura\Service\Calculation\Alternatives;
use Lohndruckerei\Mensura\Service\Calculation\Catalog;
use Lohndruckerei\Mensura\Service\Calculation\ConfiguratorBuilder;
use Lohndruckerei\Mensura\Service\Calculation\MinFormat;
use Lohndruckerei\Mensura\Service\Calculation\PriceEngine;
use Lohndruckerei\Mensura\Service\Demo\DemoCatalog;
use PHPUnit\Framework\TestCase;

/**
 * Mindestformat je Option (Vertrag `minFormat`, docs/contract/README.md): Fehler `option.format_min` an der Gruppe, `fix`
 * nur mit den zu kleinen Maßen, Drehen zählt, Zuordnung je Material überschreibt, kein stilles Ersetzen; alternatives
 * mit `delta` null und `reason` option.format_min; configurator liefert `values[].minFormat`.
 */
final class MinFormatTest extends TestCase
{
    private const CALCULATION = 'calculation.aluverbund';

    public function testTooSmallFormatIsAnErrorAtTheGroupAndKeepsTheValue(): void
    {
        $api = $this->calculate($this->catalog(['width' => 150, 'height' => 150]), 120, 120);

        self::assertFalse($api['valid']);
        self::assertSame([[
            'code' => 'option.format_min',
            'message' => 'Konturschnitt / Freiform: erst ab 150 × 150 mm',
            'field' => 'options.schnitt',
            'fix' => ['format.width' => 150, 'format.height' => 150],
        ]], $api['errors']);
        self::assertSame('kontur', $api['configuration']['options']['schnitt'], 'kein stilles Ersetzen');
        self::assertArrayNotHasKey('price', $api);
    }

    public function testFixOnlyNamesTheTooSmallSideAndRotationCounts(): void
    {
        // 200 × 120: Höhe zu klein, gedreht (120 × 200) ist die Breite zu klein → Fehler, fix nur die Höhe
        $api = $this->calculate($this->catalog(['width' => 150, 'height' => 150]), 200, 120);
        self::assertSame(['format.height' => 150], $api['errors'][0]['fix']);

        // nur Breite: 120 × 300 erfüllt „Breite ab 200“ gedreht (300 × 120)
        self::assertTrue($this->calculate($this->catalog(['width' => 200, 'height' => null]), 120, 300)['valid']);

        // ohne Drehen: Fehler, Text „Breite …“, fix nur die Breite
        $api = $this->calculate($this->catalog(['width' => 200, 'height' => null], rotation: false), 120, 300);
        self::assertSame('Konturschnitt / Freiform: erst ab Breite 200 mm', $api['errors'][0]['message']);
        self::assertSame(['format.width' => 200], $api['errors'][0]['fix']);

        $en = $this->calculate($this->catalog(['width' => null, 'height' => 1500], rotation: false, language: 'en'), 300, 300, 'en');
        self::assertSame('option.format_min', $en['errors'][0]['code']);
        self::assertStringEndsWith(': only from height 1,500 mm', $en['errors'][0]['message']);
    }

    public function testAssignmentPerMaterialOverridesTheValue(): void
    {
        $catalog = $this->catalog(['width' => 150, 'height' => 150], override: ['width' => 100, 'height' => 100]);
        self::assertTrue($this->calculate($catalog, 120, 120)['valid'], 'Zuordnung mit Material gewinnt');
        self::assertFalse($this->calculate($this->catalog(null, override: ['width' => 150, 'height' => 150]), 120, 120)['valid'], 'auch ohne Grenze am Wert');
    }

    public function testValidFormatAndValuesWithoutLimitAreUnchanged(): void
    {
        $api = $this->calculate($this->catalog(['width' => 150, 'height' => 150]), 150, 160);
        self::assertTrue($api['valid']);
        self::assertSame([], $api['errors']);
        self::assertNull(MinFormat::of(['width' => 0, 'height' => null]), 'ungültig/leer = keine Grenze');
        self::assertNull(MinFormat::of('100x100'));
    }

    public function testAlternativesShowTheReasonAndConfiguratorTheLimit(): void
    {
        $catalog = $this->catalog(['width' => 150, 'height' => 150]);
        $context = ContractTest::context(DemoCatalog::CUSTOMER_GROUP_GEWERBE);
        $request = $this->request(120, 120, 'recht');
        $result = (new PriceEngine())->calculate($request, $catalog, $context);
        $alternatives = self::plain((new Alternatives())->build($result, $catalog, $context));
        $rows = array_column($alternatives['options']['schnitt'], null, 'value');
        self::assertSame(['value' => 'kontur', 'delta' => null, 'reason' => 'option.format_min'], $rows['kontur']);
        self::assertSame(0.0, $rows['recht']['delta']);

        $data = self::plain((new ConfiguratorBuilder())->build($catalog, $context));
        $schnitt = array_column(array_column($data['groups'], null, 'technicalName')['schnitt']['values'], null, 'technicalName');
        self::assertSame(['width' => 150, 'height' => 150], $schnitt['kontur']['minFormat']);
        self::assertArrayNotHasKey('minFormat', $schnitt['recht']);
    }

    /**
     * Demo-Katalog a01 mit Mindestformat am Wert schnitt:kontur und optional einer Zuordnung für Alu-Verbund.
     *
     * @param array{width: int|null, height: int|null}|null $min
     * @param array{width: int|null, height: int|null}|null $override
     */
    private function catalog(?array $min, ?array $override = null, bool $rotation = true, string $language = 'de'): Catalog
    {
        $data = DemoCatalog::catalog($language, DemoCatalog::PRODUCT_ID);
        $kontur = DemoCatalog::valueId('schnitt', 'kontur');
        $data['values'][$kontur]['minFormat'] = $min;
        $calculationId = DemoCatalog::id(self::CALCULATION);
        $data['calculations'][$calculationId]['allowRotation'] = $rotation;
        if ($override !== null) {
            foreach ($data['calculations'][$calculationId]['optionValues'] as $row) {
                if ($row['optionValueId'] === $kontur) {
                    $data['calculations'][$calculationId]['optionValues'][] = ['materialId' => DemoCatalog::MATERIAL_ALU, 'minFormat' => $override] + $row;
                    break;
                }
            }
        }

        return new Catalog($data);
    }

    /** @return array<string, mixed> */
    private function request(int $width, int $height, string $schnitt = 'kontur'): array
    {
        return [
            'schema' => 1,
            'productId' => DemoCatalog::PRODUCT_ID,
            'materialId' => DemoCatalog::MATERIAL_ALU,
            'format' => ['width' => $width, 'height' => $height],
            'motifs' => 1,
            'perMotif' => 10,
            'options' => ['farbigkeit' => '4-0', 'veredelung' => 'keine', 'schnitt' => $schnitt, 'bohrung' => 'nein', 'datencheck' => 'check'],
            'deliveryValue' => 'at-5',
        ];
    }

    /** @return array<string, mixed> */
    private function calculate(Catalog $catalog, int $width, int $height, string $language = 'de'): array
    {
        $context = ContractTest::context(DemoCatalog::CUSTOMER_GROUP_GEWERBE, $language);

        return self::plain((new PriceEngine())->calculate($this->request($width, $height), $catalog, $context)->toStoreApi());
    }

    /** @return array<string, mixed> */
    private static function plain(mixed $data): array
    {
        return json_decode((string) json_encode($data, \JSON_PRESERVE_ZERO_FRACTION), true);
    }
}
