<?php

declare(strict_types=1);

namespace Lohndruckerei\Mensura\Tests\Backend;

use Lohndruckerei\Mensura\Service\Calculation\CalculationContext;
use Lohndruckerei\Mensura\Service\Calculation\CalculationResult;
use Lohndruckerei\Mensura\Service\Calculation\Catalog;
use Lohndruckerei\Mensura\Service\Calculation\PriceEngine;
use Lohndruckerei\Mensura\Service\Cart\LineItemFactory;
use Lohndruckerei\Mensura\Service\Demo\DemoCatalog;
use Lohndruckerei\Mensura\Service\Repeat\RepeatOfLookup;
use Lohndruckerei\Mensura\Service\Repeat\RepeatOfResolver;
use PHPUnit\Framework\TestCase;
use Shopware\Core\Checkout\Cart\LineItem\LineItem;

/**
 * Hinweise im Payload `ldMensura.hints` (M29-1 a, INTEGRATION.md 1): Der CartProcessor setzt sie bei jeder
 * Warenkorbberechnung über `LineItemFactory::applyResult`. cart/add rechnet aus der Eingabe des Kunden (dort entstehen
 * repeat.dropped, option.replaced …), die Neuberechnung im Warenkorb aus der bereinigten Konfiguration im Payload.
 * Die Tests mit echter Warenkorbposition laufen nur mit Shopware (Container), die übrigen überall.
 */
final class PayloadHintsTest extends TestCase
{
    private const CUSTOMER = 'c0000000000000000000000000000001';

    public static function setUpBeforeClass(): void
    {
        if (!class_exists(LineItem::class) && is_file('/var/www/html/vendor/autoload.php')) {
            require_once '/var/www/html/vendor/autoload.php';
        }
    }

    public function testWithoutHintsEmptyList(): void
    {
        $payload = LineItemFactory::payload($this->calculate([]), $this->catalog());

        self::assertSame([], $payload['hints']);
        self::assertArrayNotHasKey('errors', $payload);
    }

    public function testCalculationIdFromServerInPayloadAndResponse(): void
    {
        $expected = $this->calculate([])->getConfiguration()->calculationId;
        self::assertMatchesRegularExpression('/^[0-9a-f]{32}$/', (string) $expected);
        // PT-1: mitgeschickte calculationId wird ignoriert und überschrieben
        $result = $this->calculate([], null, 'de', ['calculationId' => 'f0000000000000000000000000000000']);
        self::assertSame($expected, $result->toStoreApi()['configuration']['calculationId']);
        self::assertSame($expected, LineItemFactory::payload($result, $this->catalog())['configuration']['calculationId']);
    }

    public function testRepeatDroppedAndOptionReplacedInPayload(): void
    {
        $payload = LineItemFactory::payload($this->calculate(['farbigkeit' => '5-5-partiell'], ['orderNumber' => '99999', 'position' => 3, 'source' => 'configurator']), $this->catalog());

        self::assertSame(['repeat.dropped', 'option.replaced'], array_column($payload['hints'], 'code'));
        self::assertSame(['code' => 'repeat.dropped', 'field' => 'repeatOf', 'reason' => 'not_found'], array_intersect_key($payload['hints'][0], array_flip(['code', 'field', 'reason'])));
        self::assertStringContainsString('99999 - 3', $payload['hints'][0]['message']);
        self::assertSame(['options.farbigkeit', '5-5-partiell', '4-0'], [$payload['hints'][1]['field'], $payload['hints'][1]['requested'], $payload['hints'][1]['taken']]);
        $this->assertContractShape($payload['hints']);
    }

    public function testMessageInLanguageOfContext(): void
    {
        $payload = LineItemFactory::payload($this->calculate(['farbigkeit' => '5-5-partiell'], null, 'en'), $this->catalog('en'));

        self::assertStringStartsWith('Colours “5-5-partiell”', $payload['hints'][0]['message']);
    }

    public function testRecalculationKeepsInputHintsAndReplacesOthers(): void
    {
        // Neuberechnung aus der bereinigten Konfiguration: eigene Hinweise ersetzen, Eingabe-Hinweise bleiben, nichts doppelt
        $previous = [
            ['code' => 'repeat.dropped', 'message' => 'verworfen', 'field' => 'repeatOf', 'reason' => 'foreign'],
            ['code' => 'option.replaced', 'message' => 'ersetzt', 'field' => 'options.farbigkeit', 'requested' => 'x', 'taken' => '4-0'],
            ['code' => 'price.minimum_applied', 'message' => 'alt', 'field' => null],
            ['code' => 'option.reset', 'message' => 'alt', 'field' => 'options.schnitt'],
            'kaputt',
        ];
        $current = [
            ['code' => 'price.best_price', 'message' => 'neu', 'field' => 'perMotif', 'fix' => ['perMotif' => 5], 'params' => ['x' => 1]],
            ['code' => 'option.excluded', 'message' => 'neu', 'field' => 'options.schnitt'],
        ];
        $hints = LineItemFactory::hints($current, $previous);

        self::assertSame(
            [['repeat.dropped', 'repeatOf'], ['option.replaced', 'options.farbigkeit'], ['price.best_price', 'perMotif'], ['option.excluded', 'options.schnitt']],
            array_map(static fn (array $h) => [$h['code'], $h['field']], $hints),
        );
        self::assertArrayNotHasKey('params', $hints[2], 'nur Felder aus dem Vertrag');
        self::assertSame($hints, LineItemFactory::hints($current, $hints), 'erneute Berechnung: gleiche Liste, nicht angehängt');
        self::assertSame([], LineItemFactory::hints([], [['code' => 'price.minimum_applied', 'message' => 'alt', 'field' => null]]));
    }

    public function testCartRecalculationOnLineItem(): void
    {
        if (!class_exists(LineItem::class)) {
            self::markTestSkipped('nur mit Shopware (Container)');
        }
        $catalog = $this->catalog();
        // cart/add: aus der Eingabe
        $lineItem = LineItemFactory::create($this->calculate(['farbigkeit' => '5-5-partiell'], ['orderNumber' => '99999', 'position' => 3, 'source' => 'configurator']), $catalog);
        $added = $lineItem->getPayloadValue('ldMensura')['hints'];
        self::assertSame(['repeat.dropped', 'option.replaced'], array_column($added, 'code'));

        // Warenkorbberechnung (CartProcessor): aus der bereinigten Konfiguration des Payloads, zweimal
        for ($i = 0; $i < 2; ++$i) {
            $configuration = $lineItem->getPayloadValue('ldMensura')['configuration'];
            $recalculated = (new PriceEngine())->calculate($configuration, $catalog, $this->context('de'));
            self::assertSame([], $recalculated->toStoreApi()['hints'], 'bereinigte Konfiguration erzeugt die Hinweise nicht neu');
            LineItemFactory::applyResult($lineItem, $recalculated, $catalog);
            self::assertSame($added, $lineItem->getPayloadValue('ldMensura')['hints']);
        }

        // Position ohne Hinweise: [] und bleibt []
        $plain = LineItemFactory::create($this->calculate([]), $catalog);
        LineItemFactory::applyResult($plain, $this->calculate([]), $catalog);
        self::assertSame([], $plain->getPayloadValue('ldMensura')['hints']);

        // ältere Position ohne Schlüssel hints: wie [] behandelt
        $old = LineItemFactory::create($this->calculate([]), $catalog);
        $payload = $old->getPayloadValue('ldMensura');
        unset($payload['hints']);
        $old->setPayloadValue('ldMensura', $payload);
        LineItemFactory::applyResult($old, $this->calculate([]), $catalog);
        self::assertSame([], $old->getPayloadValue('ldMensura')['hints']);
    }

    public function testContractExample(): void
    {
        $example = json_decode((string) file_get_contents(__DIR__ . '/../../docs/contract/fixtures/payload/hints.example.json'), true);
        $this->assertContractShape($example['ldMensura']['hints']);
        self::assertSame($example['ldMensura']['hints'], LineItemFactory::hints([], $example['ldMensura']['hints']), 'Beispiel übersteht die Neuberechnung');
    }

    /** @param list<array<string, mixed>> $hints */
    private function assertContractShape(array $hints): void
    {
        foreach ($hints as $hint) {
            self::assertSame([], array_diff(array_keys($hint), ['code', 'message', 'field', 'fix', 'reason', 'requested', 'taken']));
            self::assertMatchesRegularExpression('/^[a-z_]+(\.[a-z_]+)+$/', $hint['code']);
            self::assertIsString($hint['message']);
        }
    }

    /**
     * @param array<string, string>     $options
     * @param array<string, mixed>|null $repeatOf
     */
    private function calculate(array $options, ?array $repeatOf = null, string $language = 'de', array $extra = []): CalculationResult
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
        ] + ($repeatOf !== null ? ['repeatOf' => $repeatOf] : []) + $extra;

        return (new PriceEngine())->calculate($request, $this->catalog($language), $this->context($language));
    }

    private function context(string $language): CalculationContext
    {
        $lookup = new class implements RepeatOfLookup {
            public function byLineItemId(string $lineItemId): array
            {
                return [];
            }

            public function byOrderPosition(string $orderNumber, int $position): array
            {
                return [];
            }

            public function positionsOfCustomer(string $customerId, int $limit, int $offset, ?string $lineItemId = null): array
            {
                return ['rows' => [], 'total' => 0];
            }
        };

        return new CalculationContext(
            customerGroupId: DemoCatalog::CUSTOMER_GROUP_GEWERBE,
            language: $language,
            now: new \DateTimeImmutable('2026-11-06 10:00', new \DateTimeZone('Europe/Berlin')),
            repeatOf: new RepeatOfResolver($lookup, self::CUSTOMER),
        );
    }

    private function catalog(string $language = 'de'): Catalog
    {
        return new Catalog(DemoCatalog::catalog($language, DemoCatalog::PRODUCT_ID));
    }
}
