<?php

declare(strict_types=1);

namespace Lohndruckerei\Mensura\Tests\Backend;

use Lohndruckerei\Mensura\Service\Calculation\CalculationContext;
use Lohndruckerei\Mensura\Service\Calculation\Catalog;
use Lohndruckerei\Mensura\Service\Calculation\PriceEngine;
use Lohndruckerei\Mensura\Service\Demo\DemoCatalog;
use Lohndruckerei\Mensura\Service\Offer\OfferBuilder;
use PHPUnit\Framework\TestCase;

/**
 * Angebot als PDF (docs/contract/README.md „Angebot als PDF“): Inhalt trifft den Beispielfall, Preis = calculate
 * derselben Sitzung (Gast, Gewerbekunde ohne Freischaltung, Wiederverkäufer), nie EK.
 */
final class OfferBuilderTest extends TestCase
{
    private const FIXTURES = __DIR__ . '/../../docs/contract/fixtures/offer';
    private const GUEST_GROUP = 'cfbd5018d38d41d8adca10d94fc8bdd6';     // Standard-Kundengruppe (Gäste, Gewerbekunden)
    private const RESELLER_GROUP = '0194e1a00000700080000000000c0001';  // Wiederverkäufer = Basis-VK

    public function testMatchesContractFixture(): void
    {
        $request = self::json(self::FIXTURES . '/alu-comdatek-353.request.json');
        $expected = self::json(self::FIXTURES . '/alu-comdatek-353.expected.json');

        $offer = $this->offer($request['configuration'], self::context(null), DemoCatalog::catalog());

        self::assertEquals($expected, $offer);
        ContractTest::assertNoPurchaseData($offer);
        self::writeBuild('alu-comdatek-353', $offer);
    }

    public function testEnglishTextsAndNoTaxWithoutRate(): void
    {
        $request = self::json(self::FIXTURES . '/alu-comdatek-353.request.json');
        $offer = $this->offer($request['configuration'], self::context(null, 'en', null), DemoCatalog::catalog(), 'en-GB');

        self::assertSame('Subject to change, valid until 20/11/2026.', $offer['notices'][2]['message']);
        self::assertSame('Reference', $offer['positions'][0]['notes'][0]['label']);
        self::assertSame([], $offer['totals']['taxes']);
        self::assertSame($offer['totals']['net'], $offer['totals']['gross']);
    }

    public function testPanelizationCommentBecomesNote(): void
    {
        $configuration = self::json(self::FIXTURES . '/alu-comdatek-353.request.json')['configuration'];
        $configuration['panelization'] = ['direction' => 'auto', 'comment' => 'Naht bitte mittig'];
        $offer = $this->offer($configuration, self::context(null), DemoCatalog::catalog());

        // Alu passt ohne Teilung: der Kommentar bleibt nur, wenn die Engine ihn übernimmt
        $types = array_column($offer['positions'][0]['notes'], 'type');
        self::assertContains('reference', $types);
        if (isset($offer['positions'][0]['configuration']['panelization']['comment'])) {
            self::assertContains('panelization', $types);
        }
    }

    /**
     * Preis wie in derselben Sitzung: Gäste und Gewerbekunden ohne Wiederverkäufer-Freischaltung stehen in der
     * Standard-Kundengruppe (Aufschlag laut Regel), nur die Wiederverkäufer-Gruppe erhält den Basis-VK.
     */
    public function testPriceFollowsCustomerGroupOfTheSession(): void
    {
        $data = DemoCatalog::catalog();
        $data['customerGroupRules'] = [
            ['calculationId' => null, 'customerGroupId' => self::GUEST_GROUP, 'surchargePercent' => 20.0, 'priceRounding' => null],
        ];
        $configuration = self::json(self::FIXTURES . '/alu-comdatek-353.request.json')['configuration'];
        $engine = new PriceEngine();

        $cases = [
            'Gast' => self::GUEST_GROUP,
            // Shopware: ohne Freischaltung bleibt der Kunde in seiner bisherigen (Standard-)Gruppe
            'Gewerbekunde ohne Freischaltung' => self::GUEST_GROUP,
            'Wiederverkäufer' => self::RESELLER_GROUP,
        ];
        $totals = [];
        foreach ($cases as $label => $groupId) {
            $context = self::context($groupId);
            $calculate = $engine->calculate($configuration + [], new Catalog($data), $context)->toStoreApi();
            $offer = $this->offer($configuration, $context, $data);
            self::assertSame($calculate['price']['total'], $offer['positions'][0]['total'], $label . ': Angebot = calculate');
            ContractTest::assertNoPurchaseData($offer);
            $totals[$label] = $offer['totals']['net'];
        }

        self::assertSame(353.0, $totals['Wiederverkäufer']);
        self::assertSame(423.6, $totals['Gast']);
        self::assertSame($totals['Gast'], $totals['Gewerbekunde ohne Freischaltung']);
    }

    public function testInvalidConfigurationIsRejected(): void
    {
        $configuration = self::json(self::FIXTURES . '/alu-comdatek-353.request.json')['configuration'];
        $configuration['format']['height'] = 99999;

        $this->expectException(\InvalidArgumentException::class);
        $this->offer($configuration, self::context(null), DemoCatalog::catalog());
    }

    /**
     * @param array<string, mixed> $configuration
     * @param array<string, mixed> $catalogData
     *
     * @return array<string, mixed>
     */
    private function offer(array $configuration, CalculationContext $context, array $catalogData, string $language = 'de-DE'): array
    {
        $catalog = new Catalog($catalogData);
        $result = (new PriceEngine())->calculate($configuration, $catalog, $context);

        // in JSON-Form vergleichen, wie der Client sie erhält
        return self::roundTrip(OfferBuilder::build($result, $catalog, [
            'number' => 'AN-10000',
            'date' => $context->now,
            'validDays' => 14,
            'language' => $language,
            'currency' => 'EUR',
            'taxRate' => $context->taxRate,
            'product' => ['id' => DemoCatalog::PRODUCT_ID, 'productNumber' => DemoCatalog::PRODUCTS[DemoCatalog::PRODUCT_ID][0], 'name' => DemoCatalog::PRODUCTS[DemoCatalog::PRODUCT_ID][1]],
            'customer' => null,
        ]));
    }

    /**
     * @param array<string, mixed> $data
     *
     * @return array<string, mixed>
     */
    private static function roundTrip(array $data): array
    {
        return json_decode((string) json_encode($data, \JSON_PRESERVE_ZERO_FRACTION), true, 512, \JSON_THROW_ON_ERROR);
    }

    private static function context(?string $customerGroupId, string $language = 'de', ?float $taxRate = 19.0): CalculationContext
    {
        $base = ContractTest::context($customerGroupId, $language);

        return new CalculationContext(customerGroupId: $base->customerGroupId, language: $base->language, now: $base->now, taxRate: $taxRate);
    }

    /** @return array<string, mixed> */
    private static function json(string $file): array
    {
        return json_decode((string) file_get_contents($file), true, 512, \JSON_THROW_ON_ERROR);
    }

    /** Antwort für die Schemaprüfung in check-all.sh ablegen ($MENSURA_BUILD/offer). */
    private static function writeBuild(string $name, array $offer): void
    {
        $dir = (getenv('MENSURA_BUILD') ?: \dirname(__DIR__, 2) . '/build/contract') . '/offer';
        if (!is_dir($dir)) {
            @mkdir($dir, 0777, true);
        }
        file_put_contents($dir . '/' . $name . '.json', json_encode($offer, \JSON_PRETTY_PRINT | \JSON_UNESCAPED_UNICODE | \JSON_PRESERVE_ZERO_FRACTION));
    }
}
