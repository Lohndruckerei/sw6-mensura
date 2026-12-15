<?php

declare(strict_types=1);

namespace Lohndruckerei\Mensura\Service\Calendar;

/**
 * Annahmetage aus den Mensura-Einstellungen (INTEGRATION.md Abschnitt 9): Wochentag in `workingDays` und nicht in
 * `holidays`. Leere oder ungültige Wochentage → Mo–Fr (wie `DeliveryCalendar`).
 */
final class MensuraAcceptanceCalendar implements AcceptanceCalendar
{
    public const SOURCE = 'mensura';

    /** @var list<int> */
    private readonly array $workingDays;

    /**
     * @param list<int>    $workingDays ISO-Wochentage, 1 = Montag
     * @param list<string> $holidays    YYYY-MM-DD
     */
    public function __construct(array $workingDays, private readonly array $holidays)
    {
        $days = array_values(array_filter($workingDays, static fn (int $d) => $d >= 1 && $d <= 7));
        $this->workingDays = $days === [] ? [1, 2, 3, 4, 5] : $days;
    }

    public function isAcceptanceDay(\DateTimeImmutable $day): bool
    {
        return \in_array((int) $day->format('N'), $this->workingDays, true)
            && !\in_array($day->format('Y-m-d'), $this->holidays, true);
    }

    public function source(): string
    {
        return self::SOURCE;
    }
}
