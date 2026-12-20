<?php

declare(strict_types=1);

namespace Lohndruckerei\Mensura\Tests\Backend;

use Lohndruckerei\Mensura\Service\Calculation\Catalog;
use Lohndruckerei\Mensura\Service\Calculation\CalculationContext;
use Lohndruckerei\Mensura\Service\Calculation\DeliveryCalendar;
use Lohndruckerei\Mensura\Service\Calculation\PriceEngine;
use Lohndruckerei\Mensura\Service\Demo\DemoCatalog;
use PHPUnit\Framework\TestCase;

/**
 * F3 und F4 (Vertrag 20.12.2026): Annahmeschluss mit Server-Zeit, geschlossene Werktage bis zum Liefertermin und
 * Preisaufbau ohne EK in calculate.
 */
final class OrderDeadlineTest extends TestCase
{
    private static function at(string $time, array $holidays = []): CalculationContext
    {
        return new CalculationContext(now: new \DateTimeImmutable($time, new \DateTimeZone('Europe/Berlin')), holidays: $holidays);
    }

    public function testOrderDeadlineTodayTomorrowLater(): void
    {
        self::assertSame([
            'timezone' => 'Europe/Berlin',
            'now' => '2026-12-21T09:15:00+01:00',
            'cutoff' => '11:30',
            'deadline' => '2026-12-21T11:30:59+01:00',
            'day' => 'today',
        ], (new DeliveryCalendar(self::at('2026-12-21 09:15')))->orderDeadline());
        // nach dem Annahmeschluss: nächster Annahmetag
        self::assertSame('tomorrow', (new DeliveryCalendar(self::at('2026-12-21 11:31')))->orderDeadline()['day']);
        // Freitag nach Schluss, Feiertag am Montag → Dienstag
        $later = (new DeliveryCalendar(self::at('2026-12-18 12:00', ['2026-12-21'])))->orderDeadline();
        self::assertSame(['2026-12-22T11:30:59+01:00', 'later'], [$later['deadline'], $later['day']]);
        self::assertNull((new DeliveryCalendar(new CalculationContext(orderCutoff: null)))->orderDeadline());
    }

    public function testClosedDaysUntilDelivery(): void
    {
        // Mo 21.12. 9:00, Betriebsferien 24.12.–01.01. (Wochenenden zählen nicht als geschlossen)
        $holidays = ['2026-12-24', '2026-12-25', '2026-12-28', '2026-12-29', '2026-12-30', '2026-12-31', '2027-01-01'];
        $calendar = new DeliveryCalendar(self::at('2026-12-21 09:00', $holidays));
        self::assertSame('2027-01-06', $calendar->dateFor(5)->format('Y-m-d'));
        self::assertSame($holidays, $calendar->closedDaysFor(5));
        self::assertSame([], $calendar->closedDaysFor(1), 'Lieferung am 22.12. – keine geschlossenen Tage dazwischen');
    }

    public function testCalculateCarriesDeadlineClosedDaysAndComposition(): void
    {
        $request = json_decode((string) file_get_contents(__DIR__ . '/../../docs/contract/fixtures/calculate/alu-mindestpreis-datencheck.request.json'), true);
        $catalog = new Catalog(DemoCatalog::catalog('de', $request['productId']));
        $context = new CalculationContext(customerGroupId: DemoCatalog::CUSTOMER_GROUP_GEWERBE, now: new \DateTimeImmutable('2026-12-21 09:00', new \DateTimeZone('Europe/Berlin')), holidays: ['2026-12-24', '2026-12-25']);
        $api = (new PriceEngine())->calculate($request, $catalog, $context)->toStoreApi();

        self::assertSame('today', $api['orderDeadline']['day']);
        self::assertSame(['goods' => 12.5, 'flats' => [['group' => 'datencheck', 'value' => 'check', 'label' => 'Daten-Check', 'amount' => 4.9]]], $api['priceComposition']);
        self::assertEqualsWithDelta($api['price']['total'], $api['priceComposition']['goods'] + array_sum(array_column($api['priceComposition']['flats'], 'amount')), 0.001);
        $at5 = array_values(array_filter($api['delivery'], static fn (array $d) => $d['value'] === 'at-5'))[0] ?? null;
        self::assertNotNull($at5);
        self::assertSame(['2026-12-24', '2026-12-25'], $at5['closedDays'] ?? null);
        ContractTest::assertNoPurchaseData($api);
    }
}
