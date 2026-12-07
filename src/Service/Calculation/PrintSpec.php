<?php

declare(strict_types=1);

namespace Lohndruckerei\Mensura\Service\Calculation;

/**
 * Druckangaben `print` einer Position (INTEGRATION.md 1, Vertrag M25-1 vom 06.12.2026): bedruckte Seiten, Weißdruck und
 * Weiß-Reihenfolge, gepflegt je Optionswert (`printSides`, `printWhite`, `printWhiteOrder`; leer = keine Angabe).
 *
 * Ermittlung aus den gewählten Optionswerten in Set-Reihenfolge (Lieferzeit zuletzt):
 * - je Feld gilt der erste Wert mit Angabe; unbekannte Werte zählen wie keine Angabe
 * - `white: none` eines späteren Werts überschreibt kein früheres `partial`/`full`, ein späteres `partial`/`full`
 *   dagegen ein früheres `none` (Weiß gewinnt)
 * - `print` fehlt (null), wenn keines der drei Felder bestimmt ist
 */
final class PrintSpec
{
    /** Neue Werte nur ergänzen, bestehende ändern ihre Bedeutung nie (Vertrag). */
    public const SIDES = [1, 2];
    public const WHITE_NONE = 'none';
    public const WHITE = [self::WHITE_NONE, 'partial', 'full'];
    public const WHITE_ORDER = ['under', 'over', 'only'];

    /**
     * Prüfregeln je Feld des Optionswerts (Spalte => [Feld, Bezeichnung, erlaubte Werte]), gemeinsam für
     * PrintSpecValidator (Schreiben über die DAL) und den Sortiment-Import.
     */
    public const FIELDS = [
        'print_sides' => ['printSides', 'Seiten', self::SIDES],
        'print_white' => ['printWhite', 'Weißdruck', self::WHITE],
        'print_white_order' => ['printWhiteOrder', 'Weiß-Reihenfolge', self::WHITE_ORDER],
    ];

    /** Fehlermeldung für einen ungültigen Wert eines Felds (Spalte aus FIELDS) oder null, wenn er gültig oder leer ist. */
    public static function violation(string $column, mixed $value): ?string
    {
        if ($value === null || !isset(self::FIELDS[$column])) {
            return null;
        }
        [, $label, $allowed] = self::FIELDS[$column];
        $valid = match ($column) {
            'print_sides' => self::isSides($value),
            'print_white' => self::isWhite($value),
            default => self::isWhiteOrder($value),
        };
        if ($valid) {
            return null;
        }

        return \sprintf('Ungültige Angabe „%s“ für %s. Erlaubt: %s oder leer.', \is_scalar($value) ? (string) $value : get_debug_type($value), $label, implode(', ', $allowed));
    }

    public static function isSides(mixed $value): bool
    {
        return \is_int($value) && \in_array($value, self::SIDES, true);
    }

    public static function isWhite(mixed $value): bool
    {
        return \is_string($value) && \in_array($value, self::WHITE, true);
    }

    public static function isWhiteOrder(mixed $value): bool
    {
        return \is_string($value) && \in_array($value, self::WHITE_ORDER, true);
    }

    /**
     * @return array{sides: ?int, white: ?string, whiteOrder: ?string}|null
     */
    public static function forConfiguration(NormalizedConfiguration $config, Catalog $catalog): ?array
    {
        $values = array_values($config->options);
        if ($config->deliveryValueId !== null) {
            $values[] = $config->deliveryValueId;
        }

        return self::resolve(array_map(static fn (string $id): array => $catalog->value($id) ?? [], $values));
    }

    /**
     * @param list<array<string, mixed>> $values Optionswerte in Set-Reihenfolge
     *
     * @return array{sides: ?int, white: ?string, whiteOrder: ?string}|null
     */
    public static function resolve(array $values): ?array
    {
        $sides = null;
        $white = null;
        $whiteOrder = null;
        foreach ($values as $value) {
            $valueSides = isset($value['printSides']) && is_numeric($value['printSides']) ? (int) $value['printSides'] : null;
            if ($sides === null && self::isSides($valueSides)) {
                $sides = $valueSides;
            }
            $valueWhite = $value['printWhite'] ?? null;
            if (self::isWhite($valueWhite) && ($white === null || ($white === self::WHITE_NONE && $valueWhite !== self::WHITE_NONE))) {
                $white = $valueWhite;
            }
            $valueOrder = $value['printWhiteOrder'] ?? null;
            if ($whiteOrder === null && self::isWhiteOrder($valueOrder)) {
                $whiteOrder = $valueOrder;
            }
        }

        if ($sides === null && $white === null && $whiteOrder === null) {
            return null;
        }

        return ['sides' => $sides, 'white' => $white, 'whiteOrder' => $whiteOrder];
    }
}
