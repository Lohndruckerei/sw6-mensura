<?php

declare(strict_types=1);

namespace Lohndruckerei\Mensura\Tests\Backend;

use Lohndruckerei\Mensura\Service\Calculation\CalculationContext;
use Lohndruckerei\Mensura\Service\Calculation\CalculationResult;
use Lohndruckerei\Mensura\Service\Calculation\Catalog;
use Lohndruckerei\Mensura\Service\Calculation\Holes;
use Lohndruckerei\Mensura\Service\Calculation\PriceEngine;
use Lohndruckerei\Mensura\Service\Demo\DemoCatalog;
use PHPUnit\Framework\TestCase;

/** Bohrungen (I8, docs/contract/README.md „Bohrungen“): Lage, Anzahl, Prüfungen, per_hole, Warenkorb mit Datei. */
final class HolesTest extends TestCase
{
    private const MATERIAL = '0194e1a0000070008000000000000b01';

    public function testCornersAddPerHolePrice(): void
    {
        $with = $this->calculate(['bohrung' => 'ecken-4']);
        $without = $this->calculate(['bohrung' => 'nein']);

        self::assertTrue($with->isValid());
        self::assertSame(['pattern' => 'corners', 'perPiece' => 4, 'total' => 40, 'countSource' => 'fixed', 'diameterMm' => 5, 'edgeMm' => 10], $with->toStoreApi()['holes']);
        self::assertEqualsWithDelta(10.0, $with->getSaleTotal() - $without->getSaleTotal(), 0.001, '4 × 0,25 € × 10 Stück');
        self::assertEqualsWithDelta(3.2, $with->getPurchaseTotal() - $without->getPurchaseTotal(), 0.001, 'EK 4 × 0,08 € × 10 Stück');
        self::assertArrayNotHasKey('holes', $without->toStoreApi(), 'keine Bohrung: kein Block');
        self::assertSame($with->toStoreApi()['holes'], $with->toSnapshot()['holes']);
    }

    public function testLegacyValueWithoutPatternCalculatesAsBefore(): void
    {
        $legacy = $this->calculate(['bohrung' => 'ja']);
        $without = $this->calculate(['bohrung' => 'nein']);

        self::assertTrue($legacy->isValid());
        self::assertArrayNotHasKey('holes', $legacy->toStoreApi());
        self::assertArrayNotHasKey('holes', $legacy->toStoreApi()['configuration']);
        self::assertEqualsWithDelta($without->getSaleTotal(), $legacy->getSaleTotal(), 0.001, 'Demo: VK ohne Aufpreis');
        self::assertEqualsWithDelta(2.0, $legacy->getPurchaseTotal() - $without->getPurchaseTotal(), 0.001, 'EK per_piece 0,20 € × 10 Stück');
    }

    public function testEvenNeedsCountInRange(): void
    {
        self::assertSame(['hole.count_required'], $this->codes($this->calculate(['bohrung' => 'gleichmaessig']), 'errors'));
        $tooMany = $this->calculate(['bohrung' => 'gleichmaessig'], ['count' => 41]);
        self::assertSame(['hole.count_range'], $this->codes($tooMany, 'errors'));
        self::assertSame(['count' => 40], $tooMany->toStoreApi()['errors'][0]['fix']);

        $six = $this->calculate(['bohrung' => 'gleichmaessig'], ['count' => 6]);
        self::assertTrue($six->isValid());
        self::assertSame(['perPiece' => 6, 'total' => 60, 'countSource' => 'manual'], array_intersect_key($six->toStoreApi()['holes'], ['perPiece' => 1, 'total' => 1, 'countSource' => 1]));
        self::assertSame(['count' => 6, 'diameterMm' => 5], $six->toStoreApi()['configuration']['holes'], 'wie gesendet, Rand nur bei Eingabe');
    }

    public function testDiameterAndEdgeChecks(): void
    {
        self::assertSame(['hole.diameter_min'], $this->codes($this->calculate(['bohrung' => 'ecken-4'], ['diameterMm' => 3]), 'errors'));
        self::assertTrue($this->calculate(['bohrung' => 'ecken-4'], ['diameterMm' => 7, 'edgeMm' => 14])->isValid(), 'freier Durchmesser erlaubt (Vorgabe)');
        // je Material überschrieben: kein freier Durchmesser
        $catalog = DemoCatalog::catalog('de', DemoCatalog::PRODUCT_ID);
        $catalog['materials'][self::MATERIAL]['holeSettings'] = ['freeDiameter' => false];
        self::assertSame(['hole.diameter_min'], $this->codes($this->calculate(['bohrung' => 'ecken-4'], ['diameterMm' => 7, 'edgeMm' => 14], $catalog), 'errors'));
        self::assertTrue($this->calculate(['bohrung' => 'ecken-4'], ['diameterMm' => 8, 'edgeMm' => 16], $catalog)->isValid());

        self::assertSame(['hole.edge_min'], $this->codes($this->calculate(['bohrung' => 'ecken-4'], ['edgeMm' => 8]), 'errors'), '< 2 × 5 mm');
        self::assertSame(['hole.edge_min'], $this->codes($this->calculate(['bohrung' => 'ecken-4'], ['diameterMm' => 6, 'edgeMm' => 10]), 'errors'), 'eingegebener Rand wird geprüft');
        // ohne Randeingabe wächst der Rand mit: max(10, 2 × Durchmesser)
        $grown = $this->calculate(['bohrung' => 'ecken-4'], ['diameterMm' => 8]);
        self::assertTrue($grown->isValid());
        self::assertSame(16, $grown->toStoreApi()['holes']['edgeMm']);
        self::assertSame(['diameterMm' => 8], $grown->toStoreApi()['configuration']['holes']);
        self::assertSame(10, $this->calculate(['bohrung' => 'ecken-4'], ['diameterMm' => 4])->toStoreApi()['holes']['edgeMm'], 'Vorgabe bleibt Mindestwert');
        self::assertSame(['hole.edge_too_large'], $this->codes($this->calculate(['bohrung' => 'ecken-4'], ['edgeMm' => 250]), 'errors'), '2 × 250 mm ≥ 500 mm Höhe');
        self::assertTrue($this->calculate(['bohrung' => 'oben-2'], ['edgeMm' => 300])->isValid(), 'top: 2 × 300 < 1000 Breite, 300 < 500 Höhe');
        self::assertSame(['hole.edge_too_large'], $this->codes($this->calculate(['bohrung' => 'oben-2'], ['edgeMm' => 500]), 'errors'), 'top: Rand ≥ Höhe');
    }

    public function testContourManualAndAutoOutsideCart(): void
    {
        self::assertSame(['hole.count_required'], $this->codes($this->calculate(['bohrung' => 'kontur'], ['source' => 'manual']), 'errors'));

        $pending = $this->calculate(['bohrung' => 'kontur'], ['source' => 'auto']);
        self::assertTrue($pending->isValid());
        self::assertContains('hole.count_pending', $this->codes($pending, 'hints'));
        self::assertSame(['pattern' => 'contour', 'perPiece' => null, 'total' => null, 'countSource' => 'pending', 'diameterMm' => 5, 'edgeMm' => null], $pending->toStoreApi()['holes']);
        self::assertEqualsWithDelta($this->calculate(['bohrung' => 'nein'])->getSaleTotal(), $pending->getSaleTotal(), 0.001, 'Preis ohne Bohrungen');

        $fromEvent = $this->calculate(['bohrung' => 'kontur'], ['source' => 'auto', 'count' => 7]);
        self::assertSame(['perPiece' => 7, 'countSource' => 'file'], array_intersect_key($fromEvent->toStoreApi()['holes'], ['perPiece' => 1, 'countSource' => 1]));
        self::assertSame([], $fromEvent->getConfiguration()->blockers, 'außerhalb des Warenkorbs nie gesperrt');
        self::assertSame(['count' => 7, 'source' => 'auto', 'diameterMm' => 5], $fromEvent->toStoreApi()['configuration']['holes'], 'kein Rand bei contour');
    }

    public function testCartUsesFileCountAndBlocksWithoutFile(): void
    {
        $context = ContractTest::context(DemoCatalog::CUSTOMER_GROUP_GEWERBE);

        $file = $this->calculate(['bohrung' => 'kontur'], ['source' => 'auto', 'count' => 7], null, $context->forCart(9));
        self::assertTrue($file->isValid());
        self::assertSame(['perPiece' => 9, 'total' => 90, 'countSource' => 'file'], array_intersect_key($file->toStoreApi()['holes'], ['perPiece' => 1, 'total' => 1, 'countSource' => 1]));
        self::assertContains('hole.count_from_file', $this->codes($file, 'hints'));
        self::assertSame([], $file->getConfiguration()->blockers);

        $same = $this->calculate(['bohrung' => 'kontur'], ['source' => 'auto', 'count' => 9], null, $context->forCart(9));
        self::assertNotContains('hole.count_from_file', $this->codes($same, 'hints'), 'Hinweis nur bei Abweichung');

        $missing = $this->calculate(['bohrung' => 'kontur'], ['source' => 'auto', 'count' => 7], null, $context->forCart(null));
        self::assertTrue($missing->isValid(), 'Position bleibt mit Preis');
        self::assertSame(['hole.file_required'], array_column($missing->getConfiguration()->blockers, 'code'));

        // Datei ausgewertet, aber nicht sicher gezählt (count null): Eingabe bzw. pending, keine Sperre
        $uncounted = $this->calculate(['bohrung' => 'kontur'], ['source' => 'auto', 'count' => 7], null, $context->forCart(null, true));
        self::assertSame([], $uncounted->getConfiguration()->blockers);
        self::assertSame(['perPiece' => 7, 'countSource' => 'manual'], array_intersect_key($uncounted->toStoreApi()['holes'], ['perPiece' => 1, 'countSource' => 1]));
        $pending = $this->calculate(['bohrung' => 'kontur'], ['source' => 'auto'], null, $context->forCart(null, true));
        self::assertSame([], $pending->getConfiguration()->blockers);
        self::assertSame('pending', $pending->toStoreApi()['holes']['countSource']);

        // ohne autoRequiresFile bestellbar
        $catalog = DemoCatalog::catalog('de', DemoCatalog::PRODUCT_ID);
        $catalog['calculations'][$this->calculationId($catalog)]['holeSettings'] = ['autoRequiresFile' => false];
        self::assertSame([], $this->calculate(['bohrung' => 'kontur'], ['source' => 'auto'], $catalog, $context->forCart(null))->getConfiguration()->blockers);
    }

    public function testSettingsMergeAndLabels(): void
    {
        $settings = Holes::settings(['edgeMm' => 12, 'diameters' => [5, ['mm' => 6.5, 'label' => 'M6']]], null, ['evenCount' => ['max' => 20], 'edgeMm' => null]);

        self::assertSame([['mm' => 5, 'label' => 'Ø 5 mm'], ['mm' => 6.5, 'label' => 'M6']], $settings['diameters']);
        self::assertSame(12, $settings['edgeMm'], 'null überschreibt nicht');
        self::assertSame(['min' => 2, 'max' => 20], $settings['evenCount']);
        self::assertSame('Ø 5,5 mm', Holes::label(5.5));
        self::assertTrue(Holes::isPattern('contour'));
        self::assertFalse(Holes::isPattern('ja'));
    }

    /**
     * @param array<string, string>     $options
     * @param array<string, mixed>|null $holes
     * @param array<string, mixed>|null $catalog
     */
    private function calculate(array $options, ?array $holes = null, ?array $catalog = null, ?CalculationContext $context = null): CalculationResult
    {
        $request = [
            'schema' => 1,
            'productId' => DemoCatalog::PRODUCT_ID,
            'materialId' => self::MATERIAL,
            'format' => ['width' => 1000, 'height' => 500],
            'motifs' => 1,
            'perMotif' => 10,
            'options' => $options + ['farbigkeit' => '4-0', 'veredelung' => 'keine', 'schnitt' => 'recht', 'datencheck' => 'kein'],
            'deliveryValue' => 'at-5',
        ];
        if ($holes !== null) {
            $request['holes'] = $holes;
        }

        return (new PriceEngine())->calculate(
            $request,
            new Catalog($catalog ?? DemoCatalog::catalog('de', DemoCatalog::PRODUCT_ID)),
            $context ?? ContractTest::context(DemoCatalog::CUSTOMER_GROUP_GEWERBE),
        );
    }

    /** @return list<string> */
    private function codes(CalculationResult $result, string $list): array
    {
        return array_column($result->toStoreApi()[$list], 'code');
    }

    /** @param array<string, mixed> $catalog */
    private function calculationId(array $catalog): string
    {
        foreach ($catalog['calculations'] as $id => $calculation) {
            if ($calculation['technicalName'] === 'aluverbund') {
                return $id;
            }
        }
        self::fail('Kalkulation aluverbund fehlt');
    }
}
