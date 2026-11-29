<?php

declare(strict_types=1);

namespace Lohndruckerei\Mensura\Service\Panelization;

/**
 * Modul Teilung (docs/FOLIEN.md E-F0a, E-F3, E-F4) – reines PHP, ohne Shopware.
 *
 * Teilt ein Endformat (Breite × Höhe in mm), das in kein Rohformat passt, in gleich große Teile:
 * - Rolle (Länge leer): Bahnen in einer Richtung, Bahnbreite ≤ Netto-Breite der Rolle
 * - Platte (Breite × Länge): Raster aus Spalten × Zeilen, jedes Teil ≤ Netto-Format der Platte
 * Netto = Rohmaß − nicht bedruckbarer Rand (aus der gewählten Schnittart). Benachbarte Teile überlappen um `overlap` mm
 * (Folie z. B. 15 mm, Platte auf Stoß 0 mm).
 *
 * Richtung (Sicht auf das Motiv): `vertical` = senkrechte Nähte, Bahnen nebeneinander (Rollenbreite quer);
 * `horizontal` = waagerechte Nähte, Bahnen übereinander. Alle Teile eines Motivs liegen in derselben Richtung;
 * gemischte Richtungen gibt es nur bei individueller Teilung (Prüfung durch Mitarbeiter).
 *
 * Automatik: alle Rohformate und beide Richtungen (bzw. die gewählte) durchprobieren, geringster Verschnitt gewinnt;
 * bei Gleichstand weniger Teile, dann das kleinere Rohformat.
 */
final class Panelizer
{
    public const DIRECTIONS = ['vertical', 'horizontal'];
    public const MAX_PANELS = 50;

    /**
     * Rohformate aus Material-Daten: nur gültige Einträge, Breite > 0, Länge > 0 oder null (Rolle).
     *
     * @return list<array{width: int, length: int|null}>
     */
    public static function rawFormats(mixed $raw): array
    {
        $formats = [];
        foreach (\is_array($raw) ? $raw : [] as $row) {
            if (!\is_array($row) || !is_numeric($row['width'] ?? null) || (int) $row['width'] <= 0) {
                continue;
            }
            $length = is_numeric($row['length'] ?? null) && (int) $row['length'] > 0 ? (int) $row['length'] : null;
            $formats[] = ['width' => (int) $row['width'], 'length' => $length];
        }
        usort($formats, static fn (array $a, array $b) => [$a['width'], $a['length'] ?? PHP_INT_MAX] <=> [$b['width'], $b['length'] ?? PHP_INT_MAX]);

        return $formats;
    }

    /**
     * Passt das Format (in einer der beiden Lagen) ungeteilt in eines der Rohformate?
     *
     * @param list<array{width: int, length: int|null}> $formats
     */
    public function fits(int $width, int $height, array $formats, int $margin): bool
    {
        foreach ($formats as $format) {
            [$netWidth, $netLength] = self::net($format, $margin);
            foreach ([[$width, $height], [$height, $width]] as [$across, $along]) {
                if ($across <= $netWidth && ($netLength === null || $along <= $netLength)) {
                    return true;
                }
            }
        }

        return false;
    }

    /**
     * Größtes ungeteilt druckbares Format (Netto), für Hinweise und Korrekturvorschläge.
     *
     * @param list<array{width: int, length: int|null}> $formats
     *
     * @return array{width: int, length: int|null}|null
     */
    public function maxSize(array $formats, int $margin): ?array
    {
        $best = null;
        foreach ($formats as $format) {
            [$netWidth, $netLength] = self::net($format, $margin);
            if ($netWidth <= 0) {
                continue;
            }
            if ($best === null || $netWidth > $best['width'] || ($netWidth === $best['width'] && ($netLength === null || ($best['length'] !== null && $netLength > $best['length'])))) {
                $best = ['width' => $netWidth, 'length' => $netLength];
            }
        }

        return $best;
    }

    /**
     * Teilungsplan mit geringstem Verschnitt.
     *
     * @param list<array{width: int, length: int|null}> $formats
     * @param string   $direction `auto`, `vertical` oder `horizontal`
     * @param int|null $panels    Anzahl Bahnen quer zur Rollenbreite (Kundenwunsch); null = so wenige wie nötig
     *
     * @return array<string, mixed>|null null = mit diesen Vorgaben nicht teilbar (z. B. zu wenige Bahnen)
     */
    public function plan(int $width, int $height, array $formats, int $margin, int $overlap, string $direction = 'auto', ?int $panels = null): ?array
    {
        $directions = \in_array($direction, self::DIRECTIONS, true) ? [$direction] : self::DIRECTIONS;
        $best = null;
        foreach ($formats as $format) {
            foreach ($directions as $candidateDirection) {
                $plan = $this->candidate($width, $height, $format, $margin, $overlap, $candidateDirection, $panels);
                if ($plan === null) {
                    continue;
                }
                if ($best === null || self::better($plan, $best)) {
                    $best = $plan;
                }
            }
        }

        return $best;
    }

    /**
     * Mindestanzahl Bahnen für die gewählte Richtung (für den Korrekturvorschlag bei zu wenigen Bahnen).
     *
     * @param list<array{width: int, length: int|null}> $formats
     */
    public function minimumPanels(int $width, int $height, array $formats, int $margin, int $overlap, string $direction = 'auto'): ?int
    {
        $plan = $this->plan($width, $height, $formats, $margin, $overlap, $direction);
        if ($plan === null) {
            return null;
        }

        return $plan['direction'] === 'vertical' ? $plan['columns'] : $plan['rows'];
    }

    /**
     * @param array{width: int, length: int|null} $format
     *
     * @return array<string, mixed>|null
     */
    private function candidate(int $width, int $height, array $format, int $margin, int $overlap, string $direction, ?int $panels): ?array
    {
        [$netWidth, $netLength] = self::net($format, $margin);
        if ($netWidth <= $overlap || ($netLength !== null && $netLength <= $overlap)) {
            return null;
        }
        // quer = Richtung der Rollenbreite, längs = Laufrichtung der Rolle bzw. Plattenlänge
        [$across, $along] = $direction === 'vertical' ? [$width, $height] : [$height, $width];
        $acrossCount = self::count($across, $netWidth, $overlap, $panels);
        $alongCount = $netLength === null ? 1 : self::count($along, $netLength, $overlap, null);
        if ($acrossCount === null || $alongCount === null || $acrossCount * $alongCount > self::MAX_PANELS) {
            return null;
        }
        [$columns, $rows] = $direction === 'vertical' ? [$acrossCount, $alongCount] : [$alongCount, $acrossCount];
        $pieceWidth = self::piece($width, $columns, $overlap);
        $pieceHeight = self::piece($height, $rows, $overlap);

        $pieces = [];
        for ($row = 0; $row < $rows; ++$row) {
            for ($column = 0; $column < $columns; ++$column) {
                $x = $column * ($pieceWidth - $overlap);
                $y = $row * ($pieceHeight - $overlap);
                $pieces[] = [
                    'x' => $x,
                    'y' => $y,
                    'width' => min($pieceWidth, $width - $x),
                    'height' => min($pieceHeight, $height - $y),
                ];
            }
        }

        // Verbrauch: Rolle = Bahnen × Rollenbreite × Bahnlänge, Platte = Anzahl × Plattenfläche
        $usage = $format['length'] === null
            ? $acrossCount * $format['width'] * ($direction === 'vertical' ? $height : $width) / 1_000_000
            : $columns * $rows * $format['width'] * $format['length'] / 1_000_000;
        $area = $width * $height / 1_000_000;

        return [
            'direction' => $direction,
            'rawFormat' => $format,
            'printableWidth' => $netWidth,
            'printableLength' => $netLength,
            // nicht bedruckbarer Rand (mm); Feldname ohne „margin“, weil die Store-API keine Margen-Begriffe enthält
            'edge' => $margin,
            'overlap' => $overlap,
            'columns' => $columns,
            'rows' => $rows,
            'panels' => $columns * $rows,
            'pieces' => $pieces,
            'usage' => round($usage, 4),
            'waste' => round(max(0.0, $usage - $area), 4),
        ];
    }

    /** Anzahl Teile, damit jedes ≤ `capacity` ist; mit Vorgabe `given` nur prüfen. */
    private static function count(int $length, int $capacity, int $overlap, ?int $given): ?int
    {
        if ($given !== null) {
            return $given >= 1 && self::piece($length, $given, $overlap) <= $capacity ? $given : null;
        }
        if ($length <= $capacity) {
            return 1;
        }

        return (int) ceil(($length - $overlap) / ($capacity - $overlap));
    }

    /** Maß eines Teils bei `count` gleichen Teilen mit Überlappung (aufgerundet auf ganze mm). */
    private static function piece(int $length, int $count, int $overlap): int
    {
        return (int) ceil(($length + ($count - 1) * $overlap) / max(1, $count));
    }

    /**
     * @param array{width: int, length: int|null} $format
     *
     * @return array{0: int, 1: int|null}
     */
    private static function net(array $format, int $margin): array
    {
        return [$format['width'] - $margin, $format['length'] === null ? null : $format['length'] - $margin];
    }

    /**
     * @param array<string, mixed> $a
     * @param array<string, mixed> $b
     */
    private static function better(array $a, array $b): bool
    {
        return [$a['waste'], $a['panels'], $a['rawFormat']['width']] < [$b['waste'], $b['panels'], $b['rawFormat']['width']];
    }
}
