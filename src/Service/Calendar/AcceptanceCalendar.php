<?php

declare(strict_types=1);

namespace Lohndruckerei\Mensura\Service\Calendar;

/**
 * Annahmetage für den Datenschluss (INTEGRATION.md Abschnitt 10).
 *
 * Heute gibt es nur die Mensura-eigene Quelle (Abschnitt 9: `workingDays` + `holidays`). Sobald Ordo den zentralen
 * Arbeitstage-Kalender als Dienst anbietet (KONZEPT-STATIONEN 11.13), kommt eine zweite Umsetzung dazu, die dort die
 * Tagesart „Annahmetag“ liest und `ordo` als Quelle meldet; fällt sie aus, gilt wieder die eigene.
 */
interface AcceptanceCalendar
{
    public function isAcceptanceDay(\DateTimeImmutable $day): bool;

    /** `mensura` oder `ordo` (Feld `calendarSource`) */
    public function source(): string;
}
