<?php

declare(strict_types=1);

namespace Lohndruckerei\Mensura\Tests\Backend;

use Lohndruckerei\Mensura\Service\Pricing\OptionAreaPriceAudit;
use PHPUnit\Framework\TestCase;

/**
 * Optionen je m² statt pauschal (umg-30-5 Punkt 7). Fälle aus dem Testshop vom 09.12.2026:
 * reboard 4/4 (EK 4,00 €/m², VK 9,00 € je Position), folie-backlit Kontur (VK 0,50 € je Position, kein EK),
 * aluverbund Kontur (VK 9,00 €/m², EK 3,00 €/m² + 0,50 € je Stück) bleibt.
 */
final class OptionAreaPriceAuditTest extends TestCase
{
    public function testFindsFlatSaleAndMissingPurchase(): void
    {
        $assignments = [
            ['id' => 'a1', 'calculation' => 'reboard', 'group' => 'farbigkeit', 'value' => '4-4', 'priceComponents' => [
                ['type' => 'per_area', 'purchase' => 4.0, 'sale' => null], ['type' => 'per_order', 'purchase' => null, 'sale' => 9.0],
            ]],
            ['id' => 'a2', 'calculation' => 'folie-backlit', 'group' => 'schnitt', 'value' => 'kontur', 'priceComponents' => [
                ['type' => 'per_order', 'purchase' => null, 'sale' => 0.5],
            ]],
            ['id' => 'a3', 'calculation' => 'aluverbund', 'group' => 'schnitt', 'value' => 'kontur', 'priceComponents' => [
                ['type' => 'per_area', 'purchase' => 3.0, 'sale' => 9.0], ['type' => 'per_piece', 'purchase' => 0.5, 'sale' => null],
            ]],
            // Daten-Check je Position ohne EK: keine Schwerpunkt-Option → kein Befund
            ['id' => 'a4', 'calculation' => 'aluverbund', 'group' => 'datencheck', 'value' => 'check', 'priceComponents' => [
                ['type' => 'per_order', 'purchase' => 0.0, 'sale' => 4.9],
            ]],
            // Blanko (Abzug je m²): kein Befund
            ['id' => 'a5', 'calculation' => 'aluverbund', 'group' => 'farbigkeit', 'value' => '0-0', 'priceComponents' => [
                ['type' => 'per_area', 'purchase' => -4.0, 'sale' => null],
            ]],
        ];
        $findings = OptionAreaPriceAudit::audit($assignments, 30.0);
        self::assertSame(['a1', 'a2'], array_column($findings, 'id'));

        $reboard = $findings[0];
        self::assertSame('flat_sale', $reboard['kind']);
        self::assertSame(5.72, $reboard['salePerSqm'], 'EK 4,00 ÷ 0,70, auf den Cent aufgerundet, damit 30 % sicher erreicht sind');
        self::assertSame(1.57, $reboard['breakEvenSqm'], 'ab 1,57 m² bringt je m² mehr als 9,00 € pauschal');
        self::assertSame([['type' => 'per_area', 'purchase' => 4.0, 'sale' => 5.72]], $reboard['after'], 'pauschaler VK ohne EK entfällt');

        self::assertSame('missing_purchase', $findings[1]['kind']);
        self::assertNull($findings[1]['after']);
    }

    public function testFlatPartWithOwnPurchaseStaysAndCalculationMarginCounts(): void
    {
        $findings = OptionAreaPriceAudit::audit([
            ['id' => 'b1', 'calculation' => 'acryl', 'group' => 'veredelung', 'value' => 'uv-lack', 'marginMax' => 40, 'priceComponents' => [
                ['type' => 'per_area', 'purchase' => 6.0, 'sale' => null], ['type' => 'per_piece', 'purchase' => 0.3, 'sale' => 2.0],
            ]],
        ], 30.0);
        self::assertSame(10.0, $findings[0]['salePerSqm'], 'Zielmarge 40 % der Kalkulation: 6,00 ÷ 0,60');
        self::assertSame([
            ['type' => 'per_area', 'purchase' => 6.0, 'sale' => 10.0],
            ['type' => 'per_piece', 'purchase' => 0.3, 'sale' => 2.0],
        ], $findings[0]['after']);
    }
}
