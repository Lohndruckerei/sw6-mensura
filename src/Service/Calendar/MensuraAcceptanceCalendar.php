<?php

declare(strict_types=1);

namespace Lohndruckerei\Mensura\Service\Calendar;

/**
 * Annahme- und Produktionstage aus den Mensura-Einstellungen (INTEGRATION.md Abschnitt 9): Wochentag in `workingDays` und
 * nicht in `holidays`. Leere oder ungültige Wochentage → Mo–Fr. Rückfall, wenn Ordo fehlt (UEBERGABE-KALENDER); alle Arten
 * von Tagen sind hier gleich.
 */
final class MensuraAcceptanceCalendar implements AcceptanceCalendar, WorkDays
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

    public function isDay(\DateTimeImmutable $day, string $type): bool
    {
        return $this->isAcceptanceDay($day);
    }

    /**
     * Aus den Rohwerten der Einstellungen (`workingDays` Liste, `holidays` Text mit Datumsangaben).
     */
    public static function fromConfig(mixed $workingDays, mixed $holidays): self
    {
        $days = preg_split('/[\s,;]+/', \is_string($holidays) ? $holidays : '') ?: [];

        return new self(
            \is_array($workingDays) ? array_values(array_map('intval', $workingDays)) : [],
            array_values(array_filter(array_map('trim', $days), static fn (string $d) => preg_match('/^\d{4}-\d{2}-\d{2}$/', $d) === 1)),
        );
    }

    public function source(): string
    {
        return self::SOURCE;
    }
}
