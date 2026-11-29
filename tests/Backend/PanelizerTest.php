<?php

declare(strict_types=1);

namespace Lohndruckerei\Mensura\Tests\Backend;

use Lohndruckerei\Mensura\Service\Panelization\Panelizer;
use PHPUnit\Framework\TestCase;

/**
 * Modul Teilung (docs/FOLIEN.md E-F3/E-F4): Rollen- und Plattenware, Rand, Überlappung, Richtung, Kundenwunsch.
 */
final class PanelizerTest extends TestCase
{
    private const ROLLS = [['width' => 1060, 'length' => null], ['width' => 1370, 'length' => null], ['width' => 1520, 'length' => null], ['width' => 1600, 'length' => null]];

    public function testRawFormatsAreCleanedAndSorted(): void
    {
        self::assertSame(
            [['width' => 1370, 'length' => null], ['width' => 1500, 'length' => 3050]],
            Panelizer::rawFormats([['width' => 1500, 'length' => 3050], ['width' => '1370'], ['width' => 0], 'x', ['length' => 100]]),
        );
    }

    public function testFitsConsidersMarginAndBothOrientations(): void
    {
        $panelizer = new Panelizer();
        // 1.600er-Rolle, Durchschneiden (100 mm Rand) → netto 1.500 mm
        self::assertTrue($panelizer->fits(1500, 8000, self::ROLLS, 100));
        self::assertTrue($panelizer->fits(8000, 1500, self::ROLLS, 100), 'gedreht auf der Rolle');
        self::assertFalse($panelizer->fits(1501, 1501, self::ROLLS, 100));
        // auf Rolle (30 mm Rand) passt 1.570 mm
        self::assertTrue($panelizer->fits(1570, 1570, self::ROLLS, 30));
        self::assertSame(['width' => 1570, 'length' => null], $panelizer->maxSize(self::ROLLS, 30));
    }

    public function testAutomaticPlanUsesLeastWaste(): void
    {
        // 3.000 × 2.000 mm, Rand 100, Überlappung 15: 2 Bahnen der 1.060er-Rolle passen nicht (netto 960),
        // 1.370er (netto 1.270) mit 2 waagerechten Bahnen à 3 m = 8,22 m² Verbrauch ist am günstigsten
        $plan = (new Panelizer())->plan(3000, 2000, self::ROLLS, 100, 15);
        self::assertNotNull($plan);
        self::assertSame('horizontal', $plan['direction']);
        self::assertSame(1370, $plan['rawFormat']['width']);
        self::assertSame(2, $plan['panels']);
        self::assertSame([['x' => 0, 'y' => 0, 'width' => 3000, 'height' => 1008], ['x' => 0, 'y' => 993, 'width' => 3000, 'height' => 1007]], $plan['pieces']);
        self::assertEqualsWithDelta(8.22, $plan['usage'], 1e-9);
        self::assertEqualsWithDelta(2.22, $plan['waste'], 1e-9);
    }

    public function testDirectionCanBeForced(): void
    {
        $plan = (new Panelizer())->plan(3000, 2000, self::ROLLS, 100, 15, 'vertical');
        self::assertSame('vertical', $plan['direction']);
        self::assertSame(3, $plan['columns']);
        self::assertSame(1, $plan['rows']);
        foreach ($plan['pieces'] as $piece) {
            self::assertLessThanOrEqual($plan['printableWidth'], $piece['width']);
        }
    }

    public function testCustomPanelsAreCheckedAgainstPrintableWidth(): void
    {
        $panelizer = new Panelizer();
        self::assertNull($panelizer->plan(3000, 2000, self::ROLLS, 100, 15, 'vertical', 2), '2 × 1.508 mm > 1.500 mm netto');
        self::assertSame(3, $panelizer->minimumPanels(3000, 2000, self::ROLLS, 100, 15, 'vertical'));
        $plan = $panelizer->plan(3000, 2000, self::ROLLS, 100, 15, 'vertical', 4);
        self::assertSame(4, $plan['panels']);
        self::assertSame(1060, $plan['rawFormat']['width'], '4 Bahnen à 764 mm passen auf die schmalste Rolle');
    }

    public function testSheetsAreSplitIntoAGridWithoutOverlap(): void
    {
        // Schild 4.000 × 2.000 mm auf Platten 1.500 × 3.050 (Rand 0, Stoß ohne Überlappung)
        $sheets = [['width' => 1500, 'length' => 3050]];
        $panelizer = new Panelizer();
        self::assertFalse($panelizer->fits(4000, 2000, $sheets, 0));
        $plan = $panelizer->plan(4000, 2000, $sheets, 0, 0);
        self::assertNotNull($plan);
        // senkrecht: 3 × 1 Platten (1.334 × 2.000), waagerecht: 2 × 2 Platten → 3 Platten verbrauchen weniger
        self::assertSame('vertical', $plan['direction']);
        self::assertSame(3, $plan['columns']);
        self::assertSame(1, $plan['rows']);
        self::assertSame(1334, $plan['pieces'][0]['width']);
        self::assertSame(1332, $plan['pieces'][2]['width'], 'letzte Platte bis zum Rand');
        self::assertEqualsWithDelta(3 * 1.5 * 3.05, $plan['usage'], 1e-4);
    }

    public function testImpossibleWhenOverlapExceedsPrintableWidth(): void
    {
        self::assertNull((new Panelizer())->plan(3000, 3000, [['width' => 120, 'length' => null]], 100, 30));
    }
}
