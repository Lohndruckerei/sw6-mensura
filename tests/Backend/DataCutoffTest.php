<?php

declare(strict_types=1);

namespace Lohndruckerei\Mensura\Tests\Backend;

use Lohndruckerei\Mensura\Service\Calendar\AcceptanceCalendar;
use Lohndruckerei\Mensura\Service\Calendar\DataCutoff;
use Lohndruckerei\Mensura\Service\Calendar\MensuraAcceptanceCalendar;
use Lohndruckerei\Mensura\Service\Calendar\OrdoWorkCalendar;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Lesedienst Datenschluss (INTEGRATION.md Abschnitt 10).
 */
final class DataCutoffTest extends TestCase
{
    private const TZ = 'Europe/Berlin';

    /** @return iterable<string, array{string, string, string|null, string|null, list<string>}> */
    public static function cases(): iterable
    {
        // Di 15.12.2026
        yield 'vor Schluss heute' => ['2026-12-15 10:12:05', '2026-12-15T11:30:59+01:00', 'today', null, []];
        yield 'Minute 11:30 zählt noch' => ['2026-12-15 11:30:40', '2026-12-15T11:30:59+01:00', 'today', null, []];
        yield 'nach Schluss morgen' => ['2026-12-15 11:31:00', '2026-12-16T11:30:59+01:00', 'tomorrow', null, []];
        // Fr 18.12. nach Schluss → Mo 21.12.
        yield 'Freitag nach Schluss Montag' => ['2026-12-18 15:00:00', '2026-12-21T11:30:59+01:00', 'later', null, []];
        // Sa 19.12. → Mo 21.12.
        yield 'Samstag' => ['2026-12-19 09:00:00', '2026-12-21T11:30:59+01:00', 'later', null, []];
        // So 20.12. → Mo 21.12. ist morgen
        yield 'Sonntag' => ['2026-12-20 09:00:00', '2026-12-21T11:30:59+01:00', 'tomorrow', null, []];
        // Mi 23.12. nach Schluss, 24./25. Feiertag → Mo 28.12.
        yield 'Feiertage übersprungen' => ['2026-12-23 12:00:00', '2026-12-28T11:30:59+01:00', 'later', null, ['2026-12-24', '2026-12-25']];
        // Sommerzeit: Versatz +02:00
        yield 'Sommerzeit' => ['2027-06-01 08:00:00', '2027-06-01T11:30:59+02:00', 'today', null, []];
        yield 'eigene Uhrzeit' => ['2026-12-15 13:00:00', '2026-12-15T14:00:59+01:00', 'today', '14:00', []];
    }

    /** @param list<string> $holidays */
    #[DataProvider('cases')]
    public function testNextDeadline(string $now, string $deadline, ?string $day, ?string $cutoff, array $holidays): void
    {
        $result = DataCutoff::compute(
            new \DateTimeImmutable($now, new \DateTimeZone(self::TZ)),
            $cutoff ?? DataCutoff::DEFAULT_CUTOFF,
            new MensuraAcceptanceCalendar([1, 2, 3, 4, 5], $holidays),
        );

        static::assertSame($deadline, $result['deadline']);
        static::assertSame($day, $result['day']);
        static::assertSame($day === 'today', $result['acceptsNow']);
        static::assertSame('mensura', $result['calendarSource']);
        static::assertSame(self::TZ, $result['timezone']);
        static::assertSame($cutoff ?? '11:30', $result['cutoff']);
    }

    /** Ordo-Kalender (Vertrag 1.29): Annahmetage = Art `orders`; Do 24.12. annahmefrei, Fr 25.12. Feiertag → Mo 28.12. */
    public function testOrdoCalendarDecidesAcceptanceDays(): void
    {
        $ordo = new class {
            /** @var list<array{string, string}> */
            public array $asked = [];

            public function isDay(string $day, string $type = 'work', ?string $carrier = null): bool
            {
                $this->asked[] = [$day, $type];

                return !\in_array($day, ['2026-12-24', '2026-12-25', '2026-12-26', '2026-12-27'], true);
            }
        };
        $calendar = OrdoWorkCalendar::orFallback($ordo, new MensuraAcceptanceCalendar([1, 2, 3, 4, 5], []));
        $result = DataCutoff::compute(new \DateTimeImmutable('2026-12-23 12:00', new \DateTimeZone(self::TZ)), '11:30', $calendar);

        static::assertSame('2026-12-28T11:30:59+01:00', $result['deadline']);
        static::assertSame('ordo', $result['calendarSource']);
        static::assertSame(['2026-12-23', 'orders'], $ordo->asked[0]);
    }

    public function testOrdoFailureFallsBackToMensuraDays(): void
    {
        $broken = new class {
            public function isDay(string $day, string $type = 'work'): bool
            {
                throw new \RuntimeException('Kalender nicht lesbar');
            }
        };
        $calendar = OrdoWorkCalendar::orFallback($broken, new MensuraAcceptanceCalendar([1, 2, 3, 4, 5], []));
        // Fr 18.12. nach Schluss → Mo 21.12. aus dem Mensura-Kalender
        $result = DataCutoff::compute(new \DateTimeImmutable('2026-12-18 15:00', new \DateTimeZone(self::TZ)), '11:30', $calendar);
        static::assertSame('2026-12-21T11:30:59+01:00', $result['deadline']);

        // ohne Ordo-Dienst (oder ohne isDay) bleibt es der eigene Kalender
        static::assertSame('mensura', OrdoWorkCalendar::orFallback(null, new MensuraAcceptanceCalendar([], []))->source());
        static::assertSame('mensura', OrdoWorkCalendar::orFallback(new \stdClass(), new MensuraAcceptanceCalendar([], []))->source());
    }

    public function testFieldsMatchContractSchema(): void
    {
        $schema = json_decode((string) file_get_contents(__DIR__ . '/../../docs/contract/schema/data-cutoff.schema.json'), true, 512, \JSON_THROW_ON_ERROR);
        $result = ['apiVersion' => 1] + DataCutoff::compute(
            new \DateTimeImmutable('2026-12-15 10:00', new \DateTimeZone(self::TZ)),
            '11:30',
            new MensuraAcceptanceCalendar([], []),
        );

        static::assertSame($schema['required'], array_keys($result));
    }

    public function testNoAcceptanceDayGivesNull(): void
    {
        $never = new class implements AcceptanceCalendar {
            public function isAcceptanceDay(\DateTimeImmutable $day): bool
            {
                return false;
            }

            public function source(): string
            {
                return 'mensura';
            }
        };
        $result = DataCutoff::compute(new \DateTimeImmutable('2026-12-15 10:00', new \DateTimeZone(self::TZ)), '11:30', $never);

        static::assertNull($result['deadline']);
        static::assertNull($result['day']);
        static::assertFalse($result['acceptsNow']);
    }

    public function testInvalidCutoffFallsBackToDefault(): void
    {
        static::assertSame('11:30', DataCutoff::cutoffOrDefault('25:00'));
        static::assertSame('11:30', DataCutoff::cutoffOrDefault(null));
        static::assertSame('09:05', DataCutoff::cutoffOrDefault('09:05'));
    }

    public function testEmptyOrInvalidWorkingDaysMeanMondayToFriday(): void
    {
        $calendar = new MensuraAcceptanceCalendar([0, 9], []);

        static::assertTrue($calendar->isAcceptanceDay(new \DateTimeImmutable('2026-12-18')));
        static::assertFalse($calendar->isAcceptanceDay(new \DateTimeImmutable('2026-12-19')));
    }
}
