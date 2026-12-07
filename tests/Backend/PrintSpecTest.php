<?php

declare(strict_types=1);

namespace Lohndruckerei\Mensura\Tests\Backend;

use Lohndruckerei\Mensura\Migration\Migration1794200700PrintSpec;
use Lohndruckerei\Mensura\Migration\Migration1794200800PrintSpecDefaults;
use Lohndruckerei\Mensura\Service\Calculation\Catalog;
use Lohndruckerei\Mensura\Service\Calculation\CalculationResult;
use Lohndruckerei\Mensura\Service\Calculation\PriceEngine;
use Lohndruckerei\Mensura\Service\Calculation\PrintSpec;
use Lohndruckerei\Mensura\Service\Cart\LineItemFactory;
use PHPUnit\Framework\TestCase;

if (!class_exists(\Shopware\Core\Framework\Migration\MigrationStep::class)) {
    require_once __DIR__ . '/Stubs/ShopwareMigrationStep.php';
}

/**
 * Druckangaben `print` im Payload `ldMensura` und im Schnappschuss (INTEGRATION.md 1, Vertrag M25-1).
 */
final class PrintSpecTest extends TestCase
{
    public function testFirstValueWithEntryPerFieldInSetOrder(): void
    {
        $data = EngineCatalog::catalog();
        $config = $this->config();
        [$first, $second] = $this->selectedValueIds($data, $config);
        $data['values'][$first] += ['printSides' => 2, 'printWhite' => 'partial'];
        $data['values'][$second] += ['printSides' => 1, 'printWhite' => 'full', 'printWhiteOrder' => 'under'];

        $result = $this->calculate($data, $config);
        $payload = LineItemFactory::payload($result, new Catalog($data));
        self::assertSame(['sides' => 2, 'white' => 'partial', 'whiteOrder' => 'under'], $payload['print']);
        self::assertSame($payload['print'], $result->toSnapshot()['configuration']['print'], 'Schnappschuss trägt dieselben Angaben');
        self::assertArrayNotHasKey('print', $result->toStoreApi()['configuration'], 'Store-API-Konfiguration bleibt beim Schema');
    }

    public function testWhiteWinsOverNone(): void
    {
        $data = EngineCatalog::catalog();
        $config = $this->config();
        [$first, $second] = $this->selectedValueIds($data, $config);
        $data['values'][$first] += ['printSides' => 1, 'printWhite' => 'none'];
        $data['values'][$second] += ['printWhite' => 'full', 'printWhiteOrder' => 'over'];
        self::assertSame(['sides' => 1, 'white' => 'full', 'whiteOrder' => 'over'], $this->print($data, $config), 'späteres full schlägt früheres none');

        $data['values'][$first]['printWhite'] = 'partial';
        $data['values'][$second]['printWhite'] = 'none';
        self::assertSame('partial', $this->print($data, $config)['white'], 'späteres none überschreibt partial nicht');
    }

    public function testMissingWhenNothingDeterminedAndUnknownValuesIgnored(): void
    {
        $data = EngineCatalog::catalog();
        $config = $this->config();
        self::assertArrayNotHasKey('print', LineItemFactory::payload($this->calculate($data, $config), new Catalog($data)));
        self::assertArrayNotHasKey('print', $this->calculate($data, $config)->toSnapshot()['configuration']);

        [$first] = $this->selectedValueIds($data, $config);
        $data['values'][$first] += ['printSides' => 3, 'printWhite' => 'Full', 'printWhiteOrder' => 'unten'];
        self::assertNull($this->print($data, $config), 'unbekannte Werte wie keine Angabe');

        $data['values'][$first]['printWhiteOrder'] = 'only';
        self::assertSame(['sides' => null, 'white' => null, 'whiteOrder' => 'only'], $this->print($data, $config), 'ein Feld reicht, die anderen bleiben null');
    }

    public function testFixtureShapeMatchesContract(): void
    {
        $fixture = json_decode((string) file_get_contents(__DIR__ . '/../../docs/contract/fixtures/payload/print.example.json'), true);
        $print = $fixture['ldMensura']['print'];
        self::assertSame(['sides', 'white', 'whiteOrder'], array_keys($print));
        // 5-5-partiell aus dem Beispiel deckt sich mit dem Startwert
        $default = Migration1794200700PrintSpec::DEFAULTS['farbigkeit']['5-5-partiell'];
        self::assertSame($print, PrintSpec::resolve([['printSides' => $default[0], 'printWhite' => $default[1], 'printWhiteOrder' => $default[2]]]));
    }

    public function testDefaultsOnlyUseAllowedValues(): void
    {
        foreach (Migration1794200700PrintSpec::DEFAULTS as $group => $values) {
            foreach ($values as $value => [$sides, $white, $order]) {
                self::assertTrue($sides === null || PrintSpec::isSides($sides), $group . '/' . $value);
                self::assertTrue($white === null || PrintSpec::isWhite($white), $group . '/' . $value);
                self::assertTrue($order === null || PrintSpec::isWhiteOrder($order), $group . '/' . $value);
            }
        }
    }

    public function testFollowUpDefaultsM26Only(): void
    {
        // Benutzerentscheidung Runde 26 a/a/a
        self::assertSame([
            'druck' => ['mehrseitig' => ['print_sides' => 1]],
            'weissdruck' => [
                'weissdruck-partiell-4c' => ['print_white_order' => 'under'],
                'weissdruck-flaechig-4c' => ['print_white_order' => 'under'],
                '4c-weissdruck-flaechig' => ['print_white_order' => 'over'],
            ],
        ], Migration1794200800PrintSpecDefaults::DEFAULTS);
        $checks = ['print_sides' => PrintSpec::isSides(...), 'print_white' => PrintSpec::isWhite(...), 'print_white_order' => PrintSpec::isWhiteOrder(...)];
        foreach (Migration1794200800PrintSpecDefaults::DEFAULTS as $group => $values) {
            foreach ($values as $value => $columns) {
                foreach ($columns as $column => $default) {
                    self::assertTrue($checks[$column]($default), $group . '/' . $value . '/' . $column);
                    // nur Felder, die die erste Migration leer ließ
                    $first = Migration1794200700PrintSpec::DEFAULTS[$group][$value];
                    self::assertNull($first[array_search($column, array_keys($checks), true)], $group . '/' . $value . '/' . $column);
                }
            }
        }
        // 5-0-dn bleibt 1/full/over
        self::assertArrayNotHasKey('farbigkeit', Migration1794200800PrintSpecDefaults::DEFAULTS);
        self::assertSame([1, 'full', 'over'], Migration1794200700PrintSpec::DEFAULTS['farbigkeit']['5-0-dn']);
    }

    /**
     * @param array<string, mixed> $data
     * @param array<string, mixed> $config
     *
     * @return array{sides: ?int, white: ?string, whiteOrder: ?string}|null
     */
    private function print(array $data, array $config): ?array
    {
        return LineItemFactory::payload($this->calculate($data, $config), new Catalog($data))['print'] ?? null;
    }

    /**
     * @param array<string, mixed> $data
     * @param array<string, mixed> $config
     */
    private function calculate(array $data, array $config): CalculationResult
    {
        return (new PriceEngine())->calculate($config, new Catalog($data), ContractTest::context());
    }

    /**
     * @param array<string, mixed> $data
     * @param array<string, mixed> $config
     *
     * @return list<string>
     */
    private function selectedValueIds(array $data, array $config): array
    {
        $ids = array_values($this->calculate($data, $config)->getConfiguration()->options);
        self::assertGreaterThanOrEqual(2, \count($ids));

        return $ids;
    }

    /** @return array<string, mixed> */
    private function config(): array
    {
        return [
            'schema' => 1,
            'productId' => EngineCatalog::PRODUCT_ID,
            'materialId' => EngineCatalog::MATERIAL_ALU,
            'format' => ['width' => 600, 'height' => 400],
            'motifs' => 1,
            'perMotif' => 1,
            'options' => ['farbigkeit' => '4-0', 'veredelung' => 'keine', 'bohrung' => 'nein', 'schnitt' => 'recht'],
            'deliveryValue' => 'standard',
        ];
    }
}
