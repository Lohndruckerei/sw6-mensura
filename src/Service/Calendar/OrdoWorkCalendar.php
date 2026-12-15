<?php

declare(strict_types=1);

namespace Lohndruckerei\Mensura\Service\Calendar;

/**
 * Zentraler Arbeitstage-Kalender von Ordo (Dienst `ordo.work_calendar`, Ordo-Vertrag 1.29, admin-api.md 5.19.2).
 *
 * Lose gekoppelt: keine Ordo-Klassen, nur die öffentliche Methode `isDay(string 'JJJJ-MM-TT', string $type): bool`.
 * Annahmetage sind die Art `orders` (frei durch `closed`, `no_orders`), Produktionstage die Art `production`; gesetzliche
 * Feiertage (Bundesland der Ordo-Einrichtung) gelten für alle Arten. Schlägt das Lesen fehl, antwortet für diesen Tag der
 * Mensura-Kalender (Rückfall), damit Lieferzeit und Datenschluss nie ausfallen.
 */
final class OrdoWorkCalendar implements AcceptanceCalendar, WorkDays
{
    public const SOURCE = 'ordo';

    public function __construct(private readonly object $ordo, private readonly WorkDays $fallback)
    {
    }

    /**
     * Ordo, wenn der Dienst da ist und `isDay` anbietet, sonst der Rückfall.
     */
    public static function orFallback(?object $ordo, MensuraAcceptanceCalendar $fallback): AcceptanceCalendar&WorkDays
    {
        return $ordo !== null && method_exists($ordo, 'isDay') ? new self($ordo, $fallback) : $fallback;
    }

    public function isDay(\DateTimeImmutable $day, string $type): bool
    {
        try {
            return (bool) $this->ordo->isDay($day->format('Y-m-d'), $type);
        } catch (\Throwable) {
            return $this->fallback->isDay($day, $type);
        }
    }

    public function isAcceptanceDay(\DateTimeImmutable $day): bool
    {
        return $this->isDay($day, self::ORDERS);
    }

    public function source(): string
    {
        return self::SOURCE;
    }
}
