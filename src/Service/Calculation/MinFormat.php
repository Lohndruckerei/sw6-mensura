<?php

declare(strict_types=1);

namespace Lohndruckerei\Mensura\Service\Calculation;

/**
 * Mindestformat je Option (Vertrag `minFormat`, docs/contract/README.md): kleinstes Endformat je Stück (mm, ohne
 * Zugaben), ab dem ein Wert wählbar ist. Ein Maß null = nur das andere zählt. Mit Drehen reicht das gedrehte Format.
 */
final class MinFormat
{
    /**
     * Gepflegten Wert vereinheitlichen; null = keine Grenze (auch bei ungültigen Angaben oder beiden Maßen leer).
     *
     * @return array{width: int|null, height: int|null}|null
     */
    public static function of(mixed $raw): ?array
    {
        if (!\is_array($raw)) {
            return null;
        }
        $size = static fn (mixed $v): ?int => is_numeric($v) && (int) $v >= 1 ? (int) $v : null;
        $min = ['width' => $size($raw['width'] ?? null), 'height' => $size($raw['height'] ?? null)];

        return $min['width'] === null && $min['height'] === null ? null : $min;
    }

    /**
     * Grenze eines gewählten Werts: Zuordnung (Zeile mit Material vor allgemeiner) vor Optionswert.
     *
     * @param array<string, mixed>|null $assignment
     * @param array<string, mixed>|null $value
     *
     * @return array{width: int|null, height: int|null}|null
     */
    public static function effective(?array $assignment, ?array $value): ?array
    {
        return self::of($assignment['minFormat'] ?? null) ?? self::of($value['minFormat'] ?? null);
    }

    /** @param array{width: int|null, height: int|null} $min */
    public static function fits(array $min, int $width, int $height, bool $allowRotation): bool
    {
        $fits = static fn (int $w, int $h): bool => ($min['width'] === null || $w >= $min['width']) && ($min['height'] === null || $h >= $min['height']);

        return $fits($width, $height) || ($allowRotation && $fits($height, $width));
    }

    /**
     * `fix` des Fehlers `option.format_min`: nur die zu kleinen Maße (ungedreht).
     *
     * @param array{width: int|null, height: int|null} $min
     *
     * @return array<string, int>
     */
    public static function fix(array $min, int $width, int $height): array
    {
        $fix = [];
        if ($min['width'] !== null && $width < $min['width']) {
            $fix['format.width'] = $min['width'];
        }
        if ($min['height'] !== null && $height < $min['height']) {
            $fix['format.height'] = $min['height'];
        }

        return $fix;
    }
}
