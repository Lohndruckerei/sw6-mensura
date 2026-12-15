<?php

declare(strict_types=1);

namespace Lohndruckerei\Mensura\Service\Calculation;

use Lohndruckerei\Mensura\Service\Calendar\MensuraAcceptanceCalendar;
use Lohndruckerei\Mensura\Service\Calendar\WorkDays;

/**
 * Liefertermin aus Werktagen (UEBERGABE-KALENDER „Mensura“, Ordo-Vertrag 1.29):
 * 1. Annahme: heute, wenn heute Annahmetag ist und der Annahmeschluss nicht vorbei ist, sonst der nächste Annahmetag (`orders`).
 * 2. Produktionsbeginn: dieser Tag oder der nächste Produktionstag (`production`).
 * 3. Ende: `days` Produktionstage danach.
 * Mit Ordo kommen die Tage aus dessen zentralem Kalender, sonst aus `workingDays` + `holidays` (dort sind alle Arten gleich).
 * Beispiel (Mo–Fr, 11:30): Bestellung Freitag 10:00, 5 Werktage → Freitag der Folgewoche.
 */
final class DeliveryCalendar
{
    private const SEARCH_DAYS = 366;

    private readonly WorkDays $calendar;

    public function __construct(private readonly CalculationContext $context)
    {
        $this->calendar = $context->calendar ?? new MensuraAcceptanceCalendar($context->workingDays, $context->holidays);
    }

    public function dateFor(int $days): \DateTimeImmutable
    {
        $now = $this->context->now;
        $accepted = $this->next($now->setTime(0, 0), WorkDays::ORDERS, !$this->afterCutoff($now));
        $date = $this->next($accepted, WorkDays::PRODUCTION, true);
        for ($i = 0; $i < $days; ++$i) {
            $date = $this->next($date, WorkDays::PRODUCTION, false);
        }

        return $date;
    }

    private function afterCutoff(\DateTimeImmutable $now): bool
    {
        $cutoff = $this->context->orderCutoff;
        if ($cutoff === null || !preg_match('/^([0-2]\d):([0-5]\d)$/', $cutoff, $m)) {
            return false;
        }

        return (int) $now->format('H') * 60 + (int) $now->format('i') > (int) $m[1] * 60 + (int) $m[2];
    }

    /** Nächster Tag der Art ab `$day` (mit `$includeDay` einschließlich `$day`). */
    private function next(\DateTimeImmutable $day, string $type, bool $includeDay): \DateTimeImmutable
    {
        if ($includeDay && $this->calendar->isDay($day, $type)) {
            return $day;
        }
        for ($i = 0; $i < self::SEARCH_DAYS; ++$i) {
            $day = $day->modify('+1 day');
            if ($this->calendar->isDay($day, $type)) {
                return $day;
            }
        }

        return $day;
    }
}
