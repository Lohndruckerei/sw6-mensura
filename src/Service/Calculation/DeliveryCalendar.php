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
        $date = $this->next($this->accepted(), WorkDays::PRODUCTION, true);
        for ($i = 0; $i < $days; ++$i) {
            $date = $this->next($date, WorkDays::PRODUCTION, false);
        }

        return $date;
    }

    /** Annahmetag einer Bestellung von jetzt (nach dem Annahmeschluss der nächste) */
    private function accepted(): \DateTimeImmutable
    {
        $now = $this->context->now;

        return $this->next($now->setTime(0, 0), WorkDays::ORDERS, !$this->afterCutoff($now));
    }

    /**
     * Werktage Mo–Fr ohne Produktion (Betriebsferien, Feiertage) nach dem Annahmetag und vor dem Liefertermin, aufsteigend
     * als YYYY-MM-DD (F3, Vertrag 20.12.2026). Sie verschieben den Liefertermin; Wochenenden zählen nicht als „geschlossen“.
     *
     * @return list<string>
     */
    public function closedDaysFor(int $days): array
    {
        $date = $this->dateFor($days);
        $closed = [];
        for ($day = $this->accepted()->modify('+1 day'); $day < $date; $day = $day->modify('+1 day')) {
            if ((int) $day->format('N') <= 5 && !$this->calendar->isDay($day, WorkDays::PRODUCTION)) {
                $closed[] = $day->format('Y-m-d');
            }
        }

        return $closed;
    }

    /**
     * Nächster Annahmeschluss wie der Lesedienst DataCutoff (F3, Vertrag 20.12.2026): letzte Sekunde der Minute
     * `orderCutoff` am nächsten Annahmetag ab jetzt. null ohne gültigen Annahmeschluss.
     *
     * @return array{timezone: string, now: string, cutoff: string, deadline: string|null, day: string|null}|null
     */
    public function orderDeadline(): ?array
    {
        $cutoff = $this->context->orderCutoff;
        if ($cutoff === null || !preg_match('/^([0-2]\d):([0-5]\d)$/', $cutoff, $m)) {
            return null;
        }
        $now = $this->context->now->setTimezone(new \DateTimeZone('Europe/Berlin'));
        $today = $now->setTime(0, 0);
        $deadline = null;
        for ($i = 0; $i <= self::SEARCH_DAYS; ++$i) {
            $day = $today->modify('+' . $i . ' day');
            if (!$this->calendar->isDay($day, WorkDays::ORDERS)) {
                continue;
            }
            $candidate = $day->setTime((int) $m[1], (int) $m[2], 59);
            if ($candidate >= $now) {
                $deadline = $candidate;
                break;
            }
        }
        $day = null;
        if ($deadline !== null) {
            $day = match ((int) $today->diff($deadline->setTime(0, 0))->format('%a')) {
                0 => 'today',
                1 => 'tomorrow',
                default => 'later',
            };
        }

        return [
            'timezone' => 'Europe/Berlin',
            'now' => $now->format(\DateTimeInterface::ATOM),
            'cutoff' => $cutoff,
            'deadline' => $deadline?->format(\DateTimeInterface::ATOM),
            'day' => $day,
        ];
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
