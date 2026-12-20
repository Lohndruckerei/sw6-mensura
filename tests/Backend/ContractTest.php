<?php

declare(strict_types=1);

namespace Lohndruckerei\Mensura\Tests\Backend;

use Lohndruckerei\Mensura\Service\Calculation\Alternatives;
use Lohndruckerei\Mensura\Service\Calculation\CalculationContext;
use Lohndruckerei\Mensura\Service\Calculation\Catalog;
use Lohndruckerei\Mensura\Service\Calculation\ConfiguratorBuilder;
use Lohndruckerei\Mensura\Service\Calculation\PriceEngine;
use Lohndruckerei\Mensura\Service\Demo\DemoCatalog;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Vertragstest (docs/contract): Die Engine rechnet jeden Beispielfall aus fixtures/calculate und muss das
 * Sollergebnis treffen – Preise auf den Cent. Die Antworten landen zusätzlich in build/contract/ und werden
 * von check-all.sh bzw. der GitHub-Prüfung gegen die JSON-Schemas validiert.
 */
final class ContractTest extends TestCase
{
    private const CONTRACT = __DIR__ . '/../../docs/contract';
    private const BUILD = __DIR__ . '/../../build/contract';

    /** Felder, die das Backend zusätzlich liefern darf, wenn ein Beispielfall sie nicht vorgibt. */
    private const OPTIONAL = ['delivery', 'matrix', 'alternatives', 'priceComposition', 'orderDeadline'];

    /** @return iterable<string, array{string}> */
    public static function calculateFixtures(): iterable
    {
        foreach (glob(self::CONTRACT . '/fixtures/calculate/*.request.json') ?: [] as $file) {
            $name = basename($file, '.request.json');
            yield $name => [$name];
        }
    }

    #[DataProvider('calculateFixtures')]
    public function testCalculateFixture(string $name): void
    {
        $request = self::json(self::CONTRACT . "/fixtures/calculate/$name.request.json");
        $expected = self::json(self::CONTRACT . "/fixtures/calculate/$name.expected.json");

        $catalog = new Catalog(DemoCatalog::catalog('de', $request['productId']));
        $context = self::context(DemoCatalog::CUSTOMER_GROUP_GEWERBE);
        $result = (new PriceEngine())->calculate($request, $catalog, $context, true);
        // Preise je Kachel (alternatives: true) – geprüft, wo der Beispielfall sie vorgibt
        $alternatives = (new Alternatives())->build($result, $catalog, $context);
        if ($alternatives !== null) {
            $result->setAlternatives($alternatives);
        }
        $actual = self::roundTrip($result->toStoreApi());
        self::write("calculate/$name.json", $result->toStoreApi());

        foreach (self::OPTIONAL as $key) {
            if (!\array_key_exists($key, $expected)) {
                unset($actual[$key]);
            }
        }
        // PT-1: calculationId setzt der Server immer; die älteren Beispielfälle nennen sie nicht
        self::assertMatchesRegularExpression('/^[0-9a-f]{32}$/', (string) ($actual['configuration']['calculationId'] ?? ''), "calculationId $name");
        if (!\array_key_exists('calculationId', $expected['configuration'] ?? [])) {
            unset($actual['configuration']['calculationId']);
        }
        self::assertEquals($expected, $actual, "Beispielfall $name");
        self::assertSame(
            json_encode($expected['price'] ?? null),
            json_encode($actual['price'] ?? null),
            "Preise $name auf den Cent",
        );
        self::assertNoPurchaseData($result->toStoreApi());
        LogisticsTest::assertNoLogistics($result->toStoreApi(), "calculate/$name");
    }

    /** @return iterable<string, array{string}> */
    public static function configuratorFixtures(): iterable
    {
        foreach (glob(self::CONTRACT . '/fixtures/configurator/*.json') ?: [] as $file) {
            yield basename($file, '.json') => [basename($file, '.json')];
        }
    }

    #[DataProvider('configuratorFixtures')]
    public function testConfiguratorFixture(string $name): void
    {
        $expected = self::json(self::CONTRACT . "/fixtures/configurator/$name.json");
        $raw = (new ConfiguratorBuilder())->build(new Catalog(DemoCatalog::catalog('de', $expected['productId'])), self::context(DemoCatalog::CUSTOMER_GROUP_GEWERBE));
        $actual = self::roundTrip($raw);
        self::write("configurator/$name.json", $raw);

        self::assertEquals($expected, $actual);
        self::assertNoPurchaseData($actual);
        LogisticsTest::assertNoLogistics($actual, "configurator/$name");
    }

    /**
     * Sets je Material (README „Sets je Material“): Die Gruppen, die ein Client laut Konfigurator-Daten zeigt
     * (materials[].calculation.optionSet, dann materials[].optionSet, dazu Folge-Sets der gewählten Werte), sind
     * genau die activeGroups der Engine – auch wenn die Materialien eines Produkts zu verschiedenen Kalkulationen gehören.
     */
    public function testActiveGroupsPerMaterialMatchEngine(): void
    {
        $productId = DemoCatalog::PRODUCT_ID;
        $context = self::context(DemoCatalog::CUSTOMER_GROUP_GEWERBE);
        $data = self::roundTrip((new ConfiguratorBuilder())->build(new Catalog(DemoCatalog::catalog('de', $productId)), $context));
        $followSets = [];
        $order = [];
        $delivery = [];
        foreach ($data['groups'] as $position => $group) {
            $order[$group['technicalName']] = $position;
            if (($group['type'] ?? '') === 'delivery') {
                $delivery[] = $group['technicalName'];
            }
            foreach ($group['values'] as $value) {
                if (!empty($value['optionSet'])) {
                    $followSets[$group['technicalName']][$value['technicalName']] = $value['optionSet'];
                }
            }
        }
        self::assertNull($data['startSet'], 'a01 hat Materialien zweier Kalkulationen – startSet nur zur Kompatibilität');

        $seen = [];
        foreach ($data['materials'] as $material) {
            $options = $material['defaults'] ?? $data['defaults']['options'];
            $queue = array_values(array_filter([$material['calculation']['optionSet'] ?? null, $material['optionSet'] ?: null]));
            $groups = [];
            for ($i = 0; $i < \count($queue); ++$i) {
                foreach ($data['sets'][$queue[$i]] ?? [] as $group) {
                    $groups[$group] = true;
                    $follow = $followSets[$group][$options[$group] ?? ''] ?? null;
                    if ($follow !== null && !\in_array($follow, $queue, true)) {
                        $queue[] = $follow;
                    }
                }
            }
            // Lieferzeit-Gruppe (type delivery) läuft über deliveryValue, nicht über activeGroups
            $groups = array_values(array_diff(array_keys($groups), $delivery));
            usort($groups, static fn (string $a, string $b) => ($order[$a] ?? \PHP_INT_MAX) <=> ($order[$b] ?? \PHP_INT_MAX));

            $request = [
                'schema' => 1,
                'productId' => $productId,
                'materialId' => $material['id'],
                'format' => ['width' => 600, 'height' => 400],
                'motifs' => 1,
                'perMotif' => 1,
                'options' => array_intersect_key($options, array_flip($groups)),
            ];
            $engine = (new PriceEngine())->calculate($request, new Catalog(DemoCatalog::catalog('de', $productId)), $context, true)->toStoreApi();
            $active = $engine['activeGroups'];
            usort($active, static fn (string $a, string $b) => ($order[$a] ?? \PHP_INT_MAX) <=> ($order[$b] ?? \PHP_INT_MAX));
            self::assertSame($active, $groups, 'aktive Gruppen ' . $material['technicalName']);
            $seen[$material['technicalName']] = $groups;
        }
        self::assertContains('veredelung', $seen['alu-3mm'] ?? []);
        self::assertNotContains('veredelung', $seen['acryl-5mm'] ?? ['veredelung'], 'Acryl zeigt keine Veredelung');
    }

    public static function context(?string $customerGroupId = null, string $language = 'de'): CalculationContext
    {
        return new CalculationContext(
            customerGroupId: $customerGroupId,
            language: $language,
            now: new \DateTimeImmutable('2026-11-06 10:00', new \DateTimeZone('Europe/Berlin')),
        );
    }

    /** Keine Einkaufspreise in Store-API-Antworten (CLAUDE.md, KONZEPT 3b). */
    public static function assertNoPurchaseData(mixed $data, string $path = ''): void
    {
        if (\is_object($data)) {
            $data = (array) $data;
        }
        if (!\is_array($data)) {
            return;
        }
        foreach ($data as $key => $value) {
            self::assertDoesNotMatchRegularExpression('/purchase|marg|contribution/i', (string) $key, "EK-Feld in Store-API-Antwort: $path.$key");
            self::assertNoPurchaseData($value, "$path.$key");
        }
    }

    /** @return array<string, mixed> */
    private static function json(string $file): array
    {
        return json_decode((string) file_get_contents($file), true, 512, \JSON_THROW_ON_ERROR);
    }

    /** @return array<string, mixed> */
    private static function roundTrip(array $data): array
    {
        return json_decode((string) json_encode($data, \JSON_PRESERVE_ZERO_FRACTION | \JSON_THROW_ON_ERROR), true);
    }

    private static function write(string $relative, array $data): void
    {
        $file = (getenv('MENSURA_BUILD') ?: self::BUILD) . '/' . $relative;
        if (!is_dir(\dirname($file))) {
            mkdir(\dirname($file), 0777, true);
        }
        file_put_contents($file, (string) json_encode($data, \JSON_PRETTY_PRINT | \JSON_UNESCAPED_UNICODE | \JSON_UNESCAPED_SLASHES | \JSON_PRESERVE_ZERO_FRACTION));
    }
}
