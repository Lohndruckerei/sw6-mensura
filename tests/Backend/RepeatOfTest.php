<?php

declare(strict_types=1);

namespace Lohndruckerei\Mensura\Tests\Backend;

use Lohndruckerei\Mensura\Service\Calculation\CalculationContext;
use Lohndruckerei\Mensura\Service\Calculation\Catalog;
use Lohndruckerei\Mensura\Service\Calculation\PriceEngine;
use Lohndruckerei\Mensura\Service\Cart\LineItemFactory;
use Lohndruckerei\Mensura\Service\Repeat\RepeatOf;
use Lohndruckerei\Mensura\Service\Repeat\RepeatOfLookup;
use Lohndruckerei\Mensura\Service\Repeat\RepeatOfResolver;
use PHPUnit\Framework\TestCase;

/**
 * „Einstellungen wie Best.-Nr. …“ – `repeatOf` (N3, INTEGRATION.md 1, Erweiterung 06.12.2026): Auflösung über
 * lineItemId und über Bestellnummer + Position, Verwerfen mit not_found / foreign / not_configurable, Gast,
 * Payload-Inhalt und Listeneintrag. Die Datenbank ersetzt ein Lookup im Speicher.
 */
final class RepeatOfTest extends TestCase
{
    private const CUSTOMER = 'c0000000000000000000000000000001';
    private const OTHER = 'c0000000000000000000000000000002';
    private const LINE_MENSURA = 'a0000000000000000000000000000001';
    private const LINE_KLASSIKO = 'a0000000000000000000000000000002';
    private const LINE_FOREIGN = 'a0000000000000000000000000000003';

    public function testResolvesByLineItemIdAndSetsAllFields(): void
    {
        $result = $this->calculate(['lineItemId' => strtoupper(self::LINE_MENSURA), 'orderNumber' => 'Eingabe egal', 'source' => 'configurator'], self::CUSTOMER);
        $config = $result->getConfiguration();

        self::assertSame([
            'lineItemId' => self::LINE_MENSURA,
            'orderNumber' => '10362',
            'position' => 1,
            'source' => 'configurator',
            'filesReused' => false,
        ], $config->repeatOf, 'lineItemId maßgeblich, Nummer und Position vom Server');
        self::assertSame([], $this->repeatHints($result));
        self::assertSame($config->repeatOf, $result->toStoreApi()['configuration']['repeatOf'], 'geprüfte Form auch in der Konfiguration');
    }

    public function testResolvesByOrderNumberAndPosition(): void
    {
        $result = $this->calculate(['orderNumber' => ' 10362 ', 'position' => '1', 'source' => 'reorder', 'filesReused' => true], self::CUSTOMER);

        self::assertSame([
            'lineItemId' => self::LINE_MENSURA,
            'orderNumber' => '10362',
            'position' => 1,
            'source' => 'reorder',
            'filesReused' => true,
        ], $result->getConfiguration()->repeatOf);
    }

    public function testFilesReusedOnlyWithReorderAndUnknownSourceIsConfigurator(): void
    {
        $repeat = $this->calculate(['lineItemId' => self::LINE_MENSURA, 'source' => 'neu', 'filesReused' => true], self::CUSTOMER)->getConfiguration()->repeatOf;

        self::assertSame('configurator', $repeat['source'] ?? null);
        self::assertFalse($repeat['filesReused'] ?? null);
    }

    public function testFilesReusedWithConfiguratorSource(): void
    {
        $repeat = $this->calculate(['lineItemId' => self::LINE_MENSURA, 'source' => 'configurator', 'filesReused' => true], self::CUSTOMER)->getConfiguration()->repeatOf;
        self::assertSame('configurator', $repeat['source'] ?? null);
        self::assertTrue($repeat['filesReused'] ?? null, 'F-5: Konfigurator darf die Druckdaten übernehmen');

        $repeat = $this->calculate(['lineItemId' => self::LINE_MENSURA, 'source' => 'configurator', 'filesReused' => 'ja'], self::CUSTOMER)->getConfiguration()->repeatOf;
        self::assertFalse($repeat['filesReused'] ?? null, 'nur echtes true zählt');
    }

    public function testNotFound(): void
    {
        foreach ([
            'unbekannte ID' => ['lineItemId' => 'f0000000000000000000000000000000', 'source' => 'configurator'],
            'unbekannte Nummer' => ['orderNumber' => '99999', 'position' => 1, 'source' => 'configurator'],
            'Position fehlt in eigener Bestellung' => ['orderNumber' => '10362', 'position' => 7, 'source' => 'configurator'],
            'kein Bezug' => ['orderNumber' => '10362', 'source' => 'configurator'],
            'ungültige ID' => ['lineItemId' => 'xyz', 'source' => 'configurator'],
        ] as $label => $input) {
            $this->assertDropped($this->calculate($input, self::CUSTOMER), RepeatOf::REASON_NOT_FOUND, $label);
        }
    }

    public function testForeignCustomer(): void
    {
        $this->assertDropped($this->calculate(['lineItemId' => self::LINE_FOREIGN, 'source' => 'configurator'], self::CUSTOMER), RepeatOf::REASON_FOREIGN, 'fremde ID');
        $this->assertDropped($this->calculate(['orderNumber' => '20001', 'position' => 1, 'source' => 'configurator'], self::CUSTOMER), RepeatOf::REASON_FOREIGN, 'fremde Nummer');
        // fremd geht vor „nicht konfigurierbar“: fremde Kunden erfahren nichts über die Position
        $this->assertDropped($this->calculate(['orderNumber' => '10362', 'position' => 1, 'source' => 'configurator'], self::OTHER), RepeatOf::REASON_FOREIGN, 'anderer Kunde');
    }

    public function testGuestIsForeignWithoutLookup(): void
    {
        $lookup = $this->lookup();
        $result = (new PriceEngine())->calculate($this->config(['lineItemId' => self::LINE_MENSURA, 'source' => 'configurator']), $this->catalog(), $this->context($lookup, null));

        $this->assertDropped($result, RepeatOf::REASON_FOREIGN, 'Gast');
        self::assertSame(0, $lookup->calls, 'Gast: keine Abfrage');
    }

    public function testNotConfigurable(): void
    {
        $this->assertDropped($this->calculate(['lineItemId' => self::LINE_KLASSIKO, 'source' => 'reorder'], self::CUSTOMER), RepeatOf::REASON_NOT_CONFIGURABLE, 'per ID');
        $this->assertDropped($this->calculate(['orderNumber' => '10362', 'position' => 2, 'source' => 'reorder'], self::CUSTOMER), RepeatOf::REASON_NOT_CONFIGURABLE, 'per Nummer');
    }

    public function testDroppedHintNamesTheReference(): void
    {
        $hints = $this->repeatHints($this->calculate(['orderNumber' => '99999', 'position' => 3, 'source' => 'configurator'], self::CUSTOMER));

        self::assertStringContainsString('99999 - 3', $hints[0]['message']);
        self::assertSame('repeatOf', $hints[0]['field']);
    }

    public function testNeverChangesPriceOrValidity(): void
    {
        $plain = (new PriceEngine())->calculate($this->config(null), $this->catalog(), ContractTest::context());
        foreach ([self::LINE_MENSURA, self::LINE_FOREIGN] as $id) {
            $result = $this->calculate(['lineItemId' => $id, 'source' => 'configurator'], self::CUSTOMER);
            self::assertTrue($result->isValid());
            self::assertSame($plain->getSaleTotal(), $result->getSaleTotal());
            self::assertSame([], $result->getConfiguration()->blockers);
        }
    }

    public function testPayloadCarriesCheckedReferenceOnly(): void
    {
        $catalog = $this->catalog();
        $ok = $this->calculate(['orderNumber' => '10362', 'position' => 1, 'source' => 'configurator'], self::CUSTOMER);
        $payload = LineItemFactory::payload($ok, $catalog);

        self::assertSame(['lineItemId' => self::LINE_MENSURA, 'orderNumber' => '10362', 'position' => 1, 'source' => 'configurator', 'filesReused' => false], $payload['repeatOf']);
        self::assertSame($payload['repeatOf'], $payload['configuration']['repeatOf'], 'Neuberechnung im Warenkorb prüft über die ID');

        $dropped = LineItemFactory::payload($this->calculate(['lineItemId' => self::LINE_FOREIGN, 'source' => 'configurator'], self::CUSTOMER), $catalog);
        self::assertArrayNotHasKey('repeatOf', $dropped);
        self::assertArrayNotHasKey('repeatOf', $dropped['configuration'], 'verworfen: auch nicht mehr in der Konfiguration');

        $none = LineItemFactory::payload((new PriceEngine())->calculate($this->config(null), $catalog, ContractTest::context()), $catalog);
        self::assertArrayNotHasKey('repeatOf', $none);
        self::assertArrayNotHasKey('repeatOf', $none['configuration']);
    }

    public function testWithoutCheckInputIsPassedOnUnchanged(): void
    {
        // Administration/Unit-Test ohne Prüfung: kein Payload-Feld, Eingabe bleibt in der Konfiguration erhalten
        $result = (new PriceEngine())->calculate($this->config(['orderNumber' => '10362', 'position' => 1, 'source' => 'configurator']), $this->catalog(), ContractTest::context());

        self::assertNull($result->getConfiguration()->repeatOf);
        self::assertSame(['orderNumber' => '10362', 'position' => 1, 'source' => 'configurator', 'filesReused' => false], $result->toStoreApi()['configuration']['repeatOf']);
        self::assertArrayNotHasKey('repeatOf', LineItemFactory::payload($result, $this->catalog()));
    }

    public function testResolverRemembersAnswers(): void
    {
        $lookup = $this->lookup();
        $resolver = new RepeatOfResolver($lookup, self::CUSTOMER);
        $parsed = RepeatOf::parse(['lineItemId' => self::LINE_MENSURA, 'source' => 'configurator']);
        $resolver->resolve($parsed);
        $resolver->resolve($parsed);

        self::assertSame(1, $lookup->calls);
    }

    public function testListEntryOnlyFromFrozenPayload(): void
    {
        $entry = RepeatOf::listEntry([
            'lineItemId' => strtoupper(self::LINE_MENSURA),
            'orderNumber' => '10362',
            'position' => '1',
            'orderDateTime' => '2026-11-20 09:15:00.000',
            'label' => 'Folie weiß mit Druck',
            'ldMensura' => json_encode([
                'schema' => 1,
                'calculation' => 'folie-weiss',
                'material' => ['id' => '0eab4df54e8230bc4fe24d31950d9ef1', 'key' => 'orajet-3551', 'name' => 'Orajet 3551 weiß glänzend'],
                'format' => ['width' => 1000, 'height' => 500, 'rotated' => false, 'unit' => 'mm'],
                'motifs' => 1, 'perMotif' => 10,
                'options' => [['group' => 'schnitt', 'groupName' => 'Schnitt', 'value' => 'kontur', 'valueName' => 'Konturschnitt']],
                'purchase' => ['total' => 1.0],
            ]),
        ]);

        self::assertSame([
            'lineItemId' => self::LINE_MENSURA,
            'orderNumber' => '10362',
            'position' => 1,
            'label' => '10362 - 1',
            'orderDate' => '2026-11-20',
            'productName' => 'Folie weiß mit Druck',
            'calculation' => 'folie-weiss',
            'material' => ['id' => '0eab4df54e8230bc4fe24d31950d9ef1', 'key' => 'orajet-3551', 'name' => 'Orajet 3551 weiß glänzend'],
            'format' => ['width' => 1000, 'height' => 500, 'unit' => 'mm'],
            'motifs' => 1,
            'perMotif' => 10,
            'options' => [['group' => 'schnitt', 'groupName' => 'Schnitt', 'value' => 'kontur', 'valueName' => 'Konturschnitt']],
        ], $entry);
        ContractTest::assertNoPurchaseData($entry);
        $example = json_decode((string) file_get_contents(__DIR__ . '/../../docs/contract/fixtures/repeat/positions.example.json'), true);
        self::assertSame(array_keys($example['positions'][0]), array_keys($entry), 'Beispiel im Vertrag hat dieselben Felder');
    }

    public function testContractExampleMatchesPayloadShape(): void
    {
        $example = json_decode((string) file_get_contents(__DIR__ . '/../../docs/contract/fixtures/payload/repeat-of.example.json'), true);
        $payload = LineItemFactory::payload($this->calculate(['lineItemId' => self::LINE_MENSURA, 'source' => 'configurator'], self::CUSTOMER), $this->catalog());

        self::assertSame(array_keys($example['ldMensura']['repeatOf']), array_keys($payload['repeatOf']));
    }

    private function assertDropped(\Lohndruckerei\Mensura\Service\Calculation\CalculationResult $result, string $reason, string $label): void
    {
        self::assertNull($result->getConfiguration()->repeatOf, $label);
        $hints = $this->repeatHints($result);
        self::assertCount(1, $hints, $label);
        self::assertSame($reason, $hints[0]['reason'], $label);
        self::assertTrue($result->isValid(), $label . ': nie eine Sperre');
        self::assertArrayNotHasKey('repeatOf', $result->toStoreApi()['configuration'], $label);
    }

    /** @return list<array<string, mixed>> */
    private function repeatHints(\Lohndruckerei\Mensura\Service\Calculation\CalculationResult $result): array
    {
        return array_values(array_filter($result->toStoreApi()['hints'], static fn (array $hint) => $hint['code'] === 'repeat.dropped'));
    }

    /** @param array<string, mixed> $repeatOf */
    private function calculate(array $repeatOf, ?string $customerId): \Lohndruckerei\Mensura\Service\Calculation\CalculationResult
    {
        return (new PriceEngine())->calculate($this->config($repeatOf), $this->catalog(), $this->context($this->lookup(), $customerId));
    }

    private function context(RepeatOfLookup $lookup, ?string $customerId): CalculationContext
    {
        return new CalculationContext(
            now: new \DateTimeImmutable('2026-11-06 10:00', new \DateTimeZone('Europe/Berlin')),
            repeatOf: new RepeatOfResolver($lookup, $customerId),
        );
    }

    private function catalog(): Catalog
    {
        return new Catalog(EngineCatalog::catalog());
    }

    /**
     * @param array<string, mixed>|null $repeatOf
     *
     * @return array<string, mixed>
     */
    private function config(?array $repeatOf): array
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
        ] + ($repeatOf !== null ? ['repeatOf' => $repeatOf] : []);
    }

    /**
     * Bestellungen: 10362 (eigener Kunde) mit Pos. 1 Mensura, Pos. 2 Klassiko (ohne ldMensura);
     * 20001 (anderer Kunde) mit Pos. 1 Mensura.
     */
    private function lookup(): RepeatOfLookup
    {
        return new class([
            ['customerId' => self::CUSTOMER, 'lineItemId' => self::LINE_MENSURA, 'orderNumber' => '10362', 'position' => 1, 'mensura' => true],
            ['customerId' => self::CUSTOMER, 'lineItemId' => self::LINE_KLASSIKO, 'orderNumber' => '10362', 'position' => 2, 'mensura' => false],
            ['customerId' => self::OTHER, 'lineItemId' => self::LINE_FOREIGN, 'orderNumber' => '20001', 'position' => 1, 'mensura' => true],
        ]) implements RepeatOfLookup {
            public int $calls = 0;

            /** @param list<array{customerId: string, lineItemId: string, orderNumber: string, position: int, mensura: bool}> $lines */
            public function __construct(private readonly array $lines)
            {
            }

            public function byLineItemId(string $lineItemId): array
            {
                ++$this->calls;

                return array_values(array_filter($this->lines, static fn (array $line) => $line['lineItemId'] === $lineItemId));
            }

            public function byOrderPosition(string $orderNumber, int $position): array
            {
                ++$this->calls;
                $orders = [];
                foreach ($this->lines as $line) {
                    if ($line['orderNumber'] !== $orderNumber) {
                        continue;
                    }
                    $orders[$line['orderNumber']] ??= ['customerId' => $line['customerId'], 'lineItemId' => null, 'orderNumber' => $orderNumber, 'position' => null, 'mensura' => false];
                    if ($line['position'] === $position) {
                        $orders[$line['orderNumber']] = $line;
                    }
                }

                return array_values($orders);
            }

            public function positionsOfCustomer(string $customerId, int $limit, int $offset, ?string $lineItemId = null): array
            {
                return ['total' => 0, 'rows' => []];
            }
        };
    }
}
