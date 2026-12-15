<?php

declare(strict_types=1);

namespace Lohndruckerei\Mensura\Service\Calendar;

use Shopware\Core\System\SystemConfig\SystemConfigService;

/**
 * Lesedienst „nächster Datenschluss“ für den Arbeitsplatz-Kopf und andere Plugins (INTEGRATION.md Abschnitt 10,
 * KONZEPT-STATIONEN 11.12). Datenschluss = Annahmeschluss `orderCutoff` an einem Annahmetag; Bestellungen bis
 * einschließlich der Minute `orderCutoff` zählen für diesen Tag (wie `DeliveryCalendar`), deshalb ist `deadline` die
 * letzte Sekunde dieser Minute.
 *
 * Öffentlich für andere Plugins ist nur `next()` (einfaches Array, lose Kopplung).
 */
class DataCutoff
{
    public const TIMEZONE = 'Europe/Berlin';
    public const DEFAULT_CUTOFF = '11:30';
    private const CONFIG = 'LdMensura.config.';
    private const SEARCH_DAYS = 366;

    public function __construct(private readonly SystemConfigService $config)
    {
    }

    /**
     * @return array{timezone: string, now: string, cutoff: string, deadline: string|null, day: string|null, acceptsNow: bool, calendarSource: string}
     */
    public function next(?\DateTimeInterface $now = null): array
    {
        return self::compute(
            \DateTimeImmutable::createFromInterface($now ?? new \DateTimeImmutable())->setTimezone(new \DateTimeZone(self::TIMEZONE)),
            self::cutoffOrDefault($this->config->get(self::CONFIG . 'orderCutoff')),
            $this->calendar(),
        );
    }

    /**
     * Kalenderquelle. Später: zuerst Ordos zentraler Kalender, wenn vorhanden und lesbar, sonst dieser.
     */
    public function calendar(): AcceptanceCalendar
    {
        $workingDays = $this->config->get(self::CONFIG . 'workingDays');
        $holidays = preg_split('/[\s,;]+/', (string) ($this->config->get(self::CONFIG . 'holidays') ?? '')) ?: [];

        return new MensuraAcceptanceCalendar(
            \is_array($workingDays) ? array_values(array_map('intval', $workingDays)) : [],
            array_values(array_filter(array_map('trim', $holidays), static fn (string $d) => preg_match('/^\d{4}-\d{2}-\d{2}$/', $d) === 1)),
        );
    }

    /**
     * Reine Rechnung (ohne Shopware, für Tests). `$now` muss schon in Europe/Berlin sein.
     *
     * @return array{timezone: string, now: string, cutoff: string, deadline: string|null, day: string|null, acceptsNow: bool, calendarSource: string}
     */
    public static function compute(\DateTimeImmutable $now, string $cutoff, AcceptanceCalendar $calendar): array
    {
        [$hour, $minute] = array_map('intval', explode(':', $cutoff));
        $today = $now->setTime(0, 0);
        $deadline = null;
        for ($i = 0; $i <= self::SEARCH_DAYS; ++$i) {
            $day = $today->modify('+' . $i . ' day');
            if (!$calendar->isAcceptanceDay($day)) {
                continue;
            }
            $candidate = $day->setTime($hour, $minute, 59);
            if ($candidate >= $now) {
                $deadline = $candidate;
                break;
            }
        }

        $day = null;
        if ($deadline !== null) {
            $diff = (int) $today->diff($deadline->setTime(0, 0))->format('%a');
            $day = match ($diff) {
                0 => 'today',
                1 => 'tomorrow',
                default => 'later',
            };
        }

        return [
            'timezone' => self::TIMEZONE,
            'now' => $now->format(\DateTimeInterface::ATOM),
            'cutoff' => $cutoff,
            'deadline' => $deadline?->format(\DateTimeInterface::ATOM),
            'day' => $day,
            'acceptsNow' => $day === 'today',
            'calendarSource' => $calendar->source(),
        ];
    }

    public static function cutoffOrDefault(mixed $value): string
    {
        return \is_string($value) && preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $value) === 1 ? $value : self::DEFAULT_CUTOFF;
    }
}
