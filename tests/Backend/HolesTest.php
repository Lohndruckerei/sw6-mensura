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
        self::assertSame(['pattern' => 'corners', 'perPiece' => 4, 'total' => 40, 'countSource' => 'fixed', 'diameterMm' => 5.5, 'edgeMm' => 11], $with->toStoreApi()['holes']);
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
        self::assertSame(['count' => 6, 'diameterMm' => 5.5], $six->toStoreApi()['configuration']['holes'], 'wie gesendet, Rand nur bei Eingabe');
    }

    public function testDiameterAndEdgeChecks(): void
    {
        self::assertSame(['hole.diameter_min'], $this->codes($this->calculate(['bohrung' => 'ecken-4'], ['diameterMm' => 3]), 'errors'));
        self::assertTrue($this->calculate(['bohrung' => 'ecken-4'], ['diameterMm' => 7, 'edgeMm' => 14])->isValid(), 'freier Durchmesser erlaubt (Vorgabe)');
        // je Material überschrieben: kein freier Durchmesser
        $catalog = DemoCatalog::catalog('de', DemoCatalog::PRODUCT_ID);
        $catalog['materials'][self::MATERIAL]['holeSettings'] = ['freeDiameter' => false];
        self::assertSame(['hole.diameter_min'], $this->codes($this->calculate(['bohrung' => 'ecken-4'], ['diameterMm' => 7, 'edgeMm' => 14], $catalog), 'errors'));
        self::assertTrue($this->calculate(['bohrung' => 'ecken-4'], ['diameterMm' => 9, 'edgeMm' => 18], $catalog)->isValid(), 'M8 aus der Liste');

        self::assertSame(['hole.edge_min'], $this->codes($this->calculate(['bohrung' => 'ecken-4'], ['edgeMm' => 8]), 'errors'), '< 2 × 5,5 mm');
        self::assertSame(['hole.edge_min'], $this->codes($this->calculate(['bohrung' => 'ecken-4'], ['diameterMm' => 6, 'edgeMm' => 10]), 'errors'), 'eingegebener Rand wird geprüft');
        // ohne Randeingabe wächst der Rand mit: max(10, 2 × Durchmesser)
        $grown = $this->calculate(['bohrung' => 'ecken-4'], ['diameterMm' => 8]);
        self::assertTrue($grown->isValid());
        self::assertSame(16, $grown->toStoreApi()['holes']['edgeMm']);
        self::assertSame(['diameterMm' => 8], $grown->toStoreApi()['configuration']['holes']);
        self::assertSame(22, $this->calculate(['bohrung' => 'ecken-4'], ['diameterMm' => 11])->toStoreApi()['holes']['edgeMm'], 'M10: Ø 11 → 22 mm');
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
        self::assertSame(['pattern' => 'contour', 'perPiece' => null, 'total' => null, 'countSource' => 'pending', 'diameterMm' => 5.5, 'edgeMm' => null], $pending->toStoreApi()['holes']);
        self::assertEqualsWithDelta($this->calculate(['bohrung' => 'nein'])->getSaleTotal(), $pending->getSaleTotal(), 0.001, 'Preis ohne Bohrungen');

        $fromEvent = $this->calculate(['bohrung' => 'kontur'], ['source' => 'auto', 'count' => 7]);
        self::assertSame(['perPiece' => 7, 'countSource' => 'file'], array_intersect_key($fromEvent->toStoreApi()['holes'], ['perPiece' => 1, 'countSource' => 1]));
        self::assertSame([], $fromEvent->getConfiguration()->blockers, 'außerhalb des Warenkorbs nie gesperrt');
        self::assertSame(['count' => 7, 'source' => 'auto', 'diameterMm' => 5.5], $fromEvent->toStoreApi()['configuration']['holes'], 'kein Rand bei contour');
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

    public function testCartCountsPerMotif(): void
    {
        $context = ContractTest::context(DemoCatalog::CUSTOMER_GROUP_GEWERBE);
        $pages = [['page' => 1, 'count' => 4], ['page' => 2, 'count' => 2]];
        $without = $this->calculate(['bohrung' => 'nein'], null, null, null, ['motifs' => 2, 'perMotif' => 5]);

        // 2 Motive (4 und 2 Bohrungen) je 5 Stück → 30 Bohrungen, perPiece zeigt die höchste Zahl
        $result = $this->calculate(['bohrung' => 'kontur'], ['source' => 'auto', 'count' => 4], null, $context->forCart(4, true, $pages), ['motifs' => 2, 'perMotif' => 5]);
        self::assertTrue($result->isValid());
        self::assertSame(['pattern' => 'contour', 'perPiece' => 4, 'perMotif' => [4, 2], 'total' => 30, 'countSource' => 'file', 'diameterMm' => 5.5, 'edgeMm' => null], $result->toStoreApi()['holes']);
        self::assertSame($result->toStoreApi()['holes'], $result->toSnapshot()['holes']);
        self::assertEqualsWithDelta(7.5, $result->getSaleTotal() - $without->getSaleTotal(), 0.001, '30 × 0,25 €');
        self::assertNotContains('hole.per_motif_unknown', $this->codes($result, 'hints'));

        // Proba 0.8.2 bei 4/4: nur Vorderseiten mit motif, Stück je Motiv aus distribution (3 + 7)
        $fourFour = [['page' => 1, 'motif' => 1, 'count' => 4], ['page' => 2, 'motif' => null, 'count' => 4], ['page' => 3, 'motif' => 2, 'count' => 2], ['page' => 4, 'motif' => null, 'count' => 9]];
        $split = $this->calculate(['bohrung' => 'kontur'], ['source' => 'auto'], null, $context->forCart(4, true, $fourFour, [['page' => 1, 'quantity' => 3], ['page' => 3, 'quantity' => 7]]), ['motifs' => 2, 'perMotif' => 5]);
        self::assertSame(['perPiece' => 4, 'perMotif' => [4, 2], 'total' => 26], array_intersect_key($split->toStoreApi()['holes'], ['perPiece' => 1, 'perMotif' => 1, 'total' => 1]));
        self::assertEqualsWithDelta(6.5, $split->getSaleTotal() - $without->getSaleTotal(), 0.001, '26 × 0,25 €');

        // gleiche Zahl auf allen Motiven: wie bisher, ohne perMotif
        $equal = $this->calculate(['bohrung' => 'kontur'], ['source' => 'auto'], null, $context->forCart(4, true, [['page' => 1, 'count' => 4], ['page' => 2, 'count' => 4]]), ['motifs' => 2, 'perMotif' => 5]);
        self::assertSame(40, $equal->toStoreApi()['holes']['total']);
        self::assertArrayNotHasKey('perMotif', $equal->toStoreApi()['holes']);

        // weniger Seiten als Motive: höchste Zahl × Stück, mit Hinweis
        $short = $this->calculate(['bohrung' => 'kontur'], ['source' => 'auto'], null, $context->forCart(4, true, [['page' => 1, 'count' => 4]]), ['motifs' => 2, 'perMotif' => 5]);
        self::assertSame(['perPiece' => 4, 'total' => 40], array_intersect_key($short->toStoreApi()['holes'], ['perPiece' => 1, 'total' => 1]));
        self::assertContains('hole.per_motif_unknown', $this->codes($short, 'hints'));

        // null je Seite: Proba zählt nicht sicher (count null) → pending wie bisher
        $unsure = $this->calculate(['bohrung' => 'kontur'], ['source' => 'auto'], null, $context->forCart(null, true, [['page' => 1, 'count' => null], ['page' => 2, 'count' => 2]]), ['motifs' => 2, 'perMotif' => 5]);
        self::assertSame('pending', $unsure->toStoreApi()['holes']['countSource']);
    }

    public function testMotifPlan(): void
    {
        $pages = [['page' => 1, 'count' => 4], ['page' => 2, 'count' => 2]];
        self::assertSame(['perMotif' => [4, 2], 'quantities' => [5, 5]], Holes::motifPlan($pages, [], 2, 5, 10, 'multiply'), 'ohne motif: Reihenfolge im Array');
        self::assertSame(['perMotif' => [4, 2], 'quantities' => [5, 5]], Holes::motifPlan([['page' => 3, 'motif' => 2, 'count' => 2], ['page' => 1, 'motif' => 1, 'count' => 4]], [], 2, 5, 10, 'multiply'), 'motif gewinnt vor der Reihenfolge');
        self::assertSame(['perMotif' => [4, 2], 'quantities' => [3, 7]], Holes::motifPlan($pages, [['page' => 3, 'quantity' => 7], ['page' => 1, 'quantity' => 3]], 2, 5, 10, 'multiply'), 'Aufteilung in Seitenreihenfolge');
        self::assertSame(['perMotif' => [4, 2], 'quantities' => [6, 4]], Holes::motifPlan($pages, [['page' => 1, 'quantity' => 6], ['page' => 2, 'quantity' => 4]], 1, 10, 10, 'split'), 'Sorten mit Aufteilung');
        self::assertSame(['unknown' => true], Holes::motifPlan($pages, [], 2, 5, 10, 'split'), 'Sorten ohne Aufteilung: Stück je Motiv unbekannt');
        self::assertSame(['unknown' => true], Holes::motifPlan($pages, [], 1, 10, 10, 'multiply'), '1 Motiv, Seiten verschieden (z. B. Rückseite)');
        self::assertNull(Holes::motifPlan([['page' => 1, 'count' => 4], ['page' => 2, 'count' => 4]], [], 1, 10, 10, 'multiply'), '4/4, Rückseite gleich');
        self::assertSame(['unknown' => true], Holes::motifPlan($pages, [['page' => 1, 'quantity' => 10]], 1, 10, 10, 'multiply'), 'mehr Motive in der Datei als aufgeteilt');
        self::assertSame(['unknown' => true], Holes::motifPlan([['page' => 1, 'count' => 4], ['page' => 2, 'count' => null]], [], 2, 5, 10, 'multiply'), 'count null');
        self::assertSame(['unknown' => true], Holes::motifPlan($pages, [['page' => 1, 'quantity' => 4], ['page' => 2, 'quantity' => 4]], 2, 5, 10, 'multiply'), 'Aufteilung passt nicht zur Stückzahl');
        self::assertSame(['unknown' => true], Holes::motifPlan([['page' => 1, 'count' => 4]], [], 2, 5, 10, 'multiply'), 'weniger Einträge als Motive');
        self::assertNull(Holes::motifPlan([['page' => 1, 'count' => 4]], [], 1, 10, 10, 'multiply'), '1 Motiv: wie bisher');
        self::assertNull(Holes::motifPlan([['page' => 1, 'motif' => 1, 'count' => 4], ['page' => 2, 'motif' => null, 'count' => 2]], [], 1, 10, 10, 'multiply'), 'Rückseite (motif null) zählt nicht');
        self::assertSame(['perMotif' => [4, 0], 'quantities' => [5, 5]], Holes::motifPlan([['page' => 1, 'motif' => 1, 'count' => 4], ['page' => 2, 'motif' => 2, 'count' => 0]], [], 2, 5, 10, 'multiply'), 'count 0 ist eine echte Zahl');
        self::assertNull(Holes::motifPlan([], [], 2, 5, 10, 'multiply'));
    }

    public function testSettingsMergeAndLabels(): void
    {
        $settings = Holes::settings(['edgeMm' => 12, 'diameters' => [5, ['mm' => 6.5, 'label' => 'M6']]], null, ['evenCount' => ['max' => 20], 'edgeMm' => null]);

        self::assertSame([['mm' => 5, 'label' => 'Ø 5 mm'], ['mm' => 6.5, 'label' => 'M6']], $settings['diameters']);
        self::assertSame(12, $settings['edgeMm'], 'null überschreibt nicht');
        self::assertSame(['min' => 2, 'max' => 20], $settings['evenCount']);
        self::assertSame('für M5 (Ø 5,5 mm)', Holes::label(5.5));
        self::assertSame('for M6 (Ø 6.6 mm)', Holes::label(6.6, 'en'));
        self::assertSame('Ø 7,5 mm', Holes::label(7.5), 'kein Lochmaß nach ISO 273: nur Ø');

        // Grundwerte nach ISO 273 mittel (I8-12 a), Standard M5, Labels je Sprache
        $defaults = Holes::settings(null, null, null, 'en');
        self::assertSame([4.5, 5.5, 6.6, 9, 11], array_column($defaults['diameters'], 'mm'));
        self::assertSame(['for M4 (Ø 4.5 mm)', 'for M5 (Ø 5.5 mm)', 'for M6 (Ø 6.6 mm)', 'for M8 (Ø 9 mm)', 'for M10 (Ø 11 mm)'], array_column($defaults['diameters'], 'label'));
        self::assertSame(['für M4 (Ø 4,5 mm)', 'für M5 (Ø 5,5 mm)', 'für M6 (Ø 6,6 mm)', 'für M8 (Ø 9 mm)', 'für M10 (Ø 11 mm)'], array_column(Holes::settings()['diameters'], 'label'));
        self::assertSame([5.5, 4], [$defaults['defaultDiameterMm'], $defaults['minDiameterMm']]);
        self::assertTrue(Holes::isPattern('contour'));
        self::assertFalse(Holes::isPattern('ja'));
    }

    /**
     * @param array<string, string>     $options
     * @param array<string, mixed>|null $holes
     * @param array<string, mixed>|null $catalog
     * @param array<string, mixed>      $extra   weitere Felder der Anfrage (z. B. motifs/perMotif)
     */
    private function calculate(array $options, ?array $holes = null, ?array $catalog = null, ?CalculationContext $context = null, array $extra = []): CalculationResult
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
        ] + $extra;
        $request = $extra + $request;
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
