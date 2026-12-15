<?php

declare(strict_types=1);

namespace Lohndruckerei\Mensura\Service\Calendar;

/**
 * Tage je Art für Lieferzeit und Datenschluss (Ordo-Vertrag 1.29, admin-api.md 5.19; UEBERGABE-KALENDER „Mensura“).
 *
 * Mit Ordo liest Mensura den zentralen Arbeitstage-Kalender (`ordo.work_calendar`, {@see OrdoWorkCalendar}); ohne Ordo gilt der
 * eigene aus `workingDays` + `holidays` ({@see MensuraAcceptanceCalendar}), dort sind alle Arten gleich.
 */
interface WorkDays
{
    /** Annahmetag (frei durch `closed`, `no_orders`): Datenschluss, Beginn der Lieferzeit */
    public const ORDERS = 'orders';
    /** Produktionstag (frei durch `closed`, `no_production`): Lieferzeit in Werktagen */
    public const PRODUCTION = 'production';

    public function isDay(\DateTimeImmutable $day, string $type): bool;

    /** `mensura` oder `ordo` */
    public function source(): string;
}
