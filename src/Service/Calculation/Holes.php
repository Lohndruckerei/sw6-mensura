<?php

declare(strict_types=1);

namespace Lohndruckerei\Mensura\Service\Calculation;

/**
 * Bohrungen (I8, docs/contract/README.md „Bohrungen“): Einstellungen zusammenführen und die Eingabe
 * `configuration.holes` gegen den gewählten Wert (holePattern/holeCount) prüfen. Ohne Shopware, rein rechnend.
 *
 * Einstellungen: Grundwerte ⊕ Optionsgruppe ⊕ Kalkulation ⊕ Material (je `holeSettings`, gesetzte Schlüssel gewinnen).
 * Anzahl je Stück: corners 4, top/bottom 2 (bzw. holeCount des Werts), even und contour/manual vom Kunden,
 * contour/auto aus der Datei (Proba, im Warenkorb mit Vorrang). Gesamt = je Stück × Stück (Zählung je Motiv offen, I8-10).
 */
final class Holes
{
    public const PATTERNS = ['none', 'corners', 'even', 'top', 'bottom', 'contour'];
    public const SOURCES = ['auto', 'manual'];

    public const DEFAULTS = [
        'diameters' => [4, 5, 6, 8, 10],
        'defaultDiameterMm' => 5,
        'minDiameterMm' => 4,
        'freeDiameter' => true,
        'edgeMm' => 10,
        'edgeMinFactor' => 2,
        'evenCount' => ['min' => 2, 'max' => 40],
        'autoRequiresFile' => true,
    ];

    /** feste Anzahl je Stück, wenn der Wert keine eigene `holeCount` hat */
    private const FIXED_COUNT = ['corners' => 4, 'top' => 2, 'bottom' => 2];

    public static function isPattern(mixed $pattern): bool
    {
        return \is_string($pattern) && \in_array($pattern, self::PATTERNS, true);
    }

    /**
     * Wirksame Einstellungen in Vertragsform (configurator.schema.json `groups[].holes`).
     *
     * @param array<string, mixed>|null ...$layers Gruppe, Kalkulation, Material (null = nichts überschrieben)
     *
     * @return array{diameters: list<array{mm: float|int, label: string}>, defaultDiameterMm: float|int, minDiameterMm: float|int, freeDiameter: bool, edgeMm: float|int, edgeMinFactor: float|int, evenCount: array{min: int, max: int}, autoRequiresFile: bool}
     */
    public static function settings(?array ...$layers): array
    {
        $merged = self::DEFAULTS;
        foreach ($layers as $layer) {
            foreach ($layer ?? [] as $key => $value) {
                if ($value === null || !\array_key_exists($key, self::DEFAULTS)) {
                    continue;
                }
                if ($key === 'evenCount' && \is_array($value)) {
                    $merged['evenCount'] = $value + $merged['evenCount'];
                    continue;
                }
                $merged[$key] = $value;
            }
        }

        $diameters = [];
        foreach (\is_array($merged['diameters']) ? $merged['diameters'] : [] as $entry) {
            $mm = \is_array($entry) ? ($entry['mm'] ?? null) : $entry;
            if (!is_numeric($mm) || (float) $mm <= 0) {
                continue;
            }
            $mm = self::number($mm);
            $label = \is_array($entry) && \is_string($entry['label'] ?? null) && $entry['label'] !== '' ? $entry['label'] : self::label($mm);
            $diameters[] = ['mm' => $mm, 'label' => $label];
        }

        return [
            'diameters' => $diameters,
            'defaultDiameterMm' => self::number(is_numeric($merged['defaultDiameterMm']) ? $merged['defaultDiameterMm'] : self::DEFAULTS['defaultDiameterMm']),
            'minDiameterMm' => self::number(is_numeric($merged['minDiameterMm']) ? $merged['minDiameterMm'] : self::DEFAULTS['minDiameterMm']),
            'freeDiameter' => (bool) $merged['freeDiameter'],
            'edgeMm' => self::number(is_numeric($merged['edgeMm']) ? $merged['edgeMm'] : self::DEFAULTS['edgeMm']),
            'edgeMinFactor' => self::number(is_numeric($merged['edgeMinFactor']) ? $merged['edgeMinFactor'] : self::DEFAULTS['edgeMinFactor']),
            'evenCount' => [
                'min' => max(1, (int) ($merged['evenCount']['min'] ?? self::DEFAULTS['evenCount']['min'])),
                'max' => max(1, (int) ($merged['evenCount']['max'] ?? self::DEFAULTS['evenCount']['max'])),
            ],
            'autoRequiresFile' => (bool) $merged['autoRequiresFile'],
        ];
    }

    /** Anzeige des Durchmessers (I8-12 offen: nur Lochmaß), z. B. „Ø 5 mm“, „Ø 5,5 mm“. */
    public static function label(float|int $mm): string
    {
        return 'Ø ' . str_replace('.', ',', (string) self::number($mm)) . ' mm';
    }

    /**
     * Prüft die Eingabe für den gewählten Wert.
     *
     * @param array<string, mixed> $value    Optionswert (holePattern, holeCount)
     * @param array<string, mixed> $settings Holes::settings()
     * @param array<string, mixed> $input    configuration.holes
     * @param int|null             $fileCount Zählung aus der Datei (Payload ldProba.contours.hole.count, nur Warenkorb)
     * @param bool                 $fileAnalysed Proba hat die Datei ausgewertet (count kann trotzdem null sein: nicht sicher gezählt)
     *
     * @return array{holes: array<string, mixed>|null, input: array<string, mixed>|null, perPiece: int, errors: list<array<string, mixed>>, hints: list<array<string, mixed>>, blockers: list<array<string, mixed>>}
     */
    public static function evaluate(array $value, array $settings, array $input, int $width, int $height, int $quantity, bool $inCart, ?int $fileCount, Messages $messages, bool $fileAnalysed = false): array
    {
        $out = ['holes' => null, 'input' => null, 'perPiece' => 0, 'errors' => [], 'hints' => [], 'blockers' => []];
        $pattern = $value['holePattern'] ?? null;
        // alte Werte ohne Bohrbild (z. B. „bohrung: ja“) rechnen wie bisher, ohne Block
        if (!self::isPattern($pattern) || $pattern === 'none') {
            return $out;
        }

        $count = self::positive($input['count'] ?? null);
        $source = \is_string($input['source'] ?? null) && \in_array($input['source'], self::SOURCES, true) ? $input['source'] : 'manual';
        $diameter = is_numeric($input['diameterMm'] ?? null) && (float) $input['diameterMm'] > 0 ? self::number($input['diameterMm']) : $settings['defaultDiameterMm'];
        $edge = null;
        $edgeInput = null;
        if ($pattern !== 'contour') {
            $edgeInput = is_numeric($input['edgeMm'] ?? null) && (float) $input['edgeMm'] >= 0 ? self::number($input['edgeMm']) : null;
            // ohne Eingabe wächst der Rand mit dem Durchmesser (Vertrag 05.12.2026): max(Vorgabe, Faktor × Durchmesser)
            $edge = $edgeInput ?? max($settings['edgeMm'], self::number($settings['edgeMinFactor'] * $diameter));
        }

        // Eingabe in Vertragsform (configuration.holes), wie das Frontend sie sendet (state.js holesInput), damit
        // „Ändern“ im Warenkorb sie wieder öffnet: count nur bei even/contour, source nur bei contour, edgeMm nur bei Eingabe
        // (sonst errechnet, wirksamer Rand steht im Ergebnis holes.edgeMm)
        $normalizedInput = array_filter([
            'count' => \in_array($pattern, ['even', 'contour'], true) ? $count : null,
            'source' => $pattern === 'contour' ? $source : null,
            'diameterMm' => $diameter,
            'edgeMm' => $edgeInput,
        ], static fn ($v) => $v !== null);

        $perPiece = null;
        $countSource = 'fixed';
        switch ($pattern) {
            case 'corners':
            case 'top':
            case 'bottom':
                $perPiece = self::positive($value['holeCount'] ?? null) ?? self::FIXED_COUNT[$pattern];
                break;
            case 'even':
                $countSource = 'manual';
                if ($count === null) {
                    $out['errors'][] = $messages->message('hole.count_required', [], 'holes.count');
                } elseif ($count < $settings['evenCount']['min'] || $count > $settings['evenCount']['max']) {
                    $out['errors'][] = $messages->message(
                        'hole.count_range',
                        ['min' => $settings['evenCount']['min'], 'max' => $settings['evenCount']['max']],
                        'holes.count',
                        ['count' => max($settings['evenCount']['min'], min($settings['evenCount']['max'], $count))],
                    );
                } else {
                    $perPiece = $count;
                }
                break;
            case 'contour':
                if ($source === 'manual') {
                    $countSource = 'manual';
                    if ($count === null) {
                        $out['errors'][] = $messages->message('hole.count_required', [], 'holes.count');
                    } else {
                        $perPiece = $count;
                    }
                    break;
                }
                // auto: im Warenkorb gilt die Zählung der Datei (Proba), auch gegen die Eingabe (I8-5)
                if ($inCart && $fileCount !== null && $fileCount > 0) {
                    $perPiece = $fileCount;
                    $countSource = 'file';
                    if ($count !== null && $count !== $fileCount) {
                        $out['hints'][] = $messages->message('hole.count_from_file', ['count' => $fileCount], 'holes.count', ['count' => $fileCount]);
                    }
                    break;
                }
                if ($inCart && $fileAnalysed) {
                    // Datei ausgewertet, aber nicht sicher gezählt (count null): Eingabe des Kunden bzw. pending, nicht gesperrt
                    if ($count !== null) {
                        $perPiece = $count;
                        $countSource = 'manual';
                    } else {
                        $countSource = 'pending';
                        $out['hints'][] = $messages->message('hole.count_pending', [], 'holes.count');
                    }
                    break;
                }
                if ($inCart && $settings['autoRequiresFile']) {
                    // Position bleibt im Warenkorb (Preis mit der Eingabe bzw. ohne Bohrungen), ist aber nicht bestellbar
                    $out['blockers'][] = $messages->message('hole.file_required', [], 'holes.source');
                }
                if ($count !== null) {
                    // vom Frontend aus dem Proba-Ereignis ldProba:analysis übernommen
                    $perPiece = $count;
                    $countSource = 'file';
                } else {
                    $countSource = 'pending';
                    $out['hints'][] = $messages->message('hole.count_pending', [], 'holes.count');
                }
                break;
        }

        // Durchmesser: aus der Liste oder frei (wenn erlaubt), nie unter dem Mindestmaß
        $listed = \in_array($diameter, array_map(static fn (array $d) => $d['mm'], $settings['diameters']), false);
        if ($diameter < $settings['minDiameterMm'] || (!$listed && !$settings['freeDiameter'])) {
            $out['errors'][] = $messages->message(
                'hole.diameter_min',
                ['min' => self::label($settings['minDiameterMm'])],
                'holes.diameterMm',
                ['diameterMm' => $settings['defaultDiameterMm']],
            );
        }
        if ($edge !== null) {
            $minEdge = self::number($settings['edgeMinFactor'] * $diameter);
            if ($edge < $minEdge) {
                $out['errors'][] = $messages->message('hole.edge_min', ['min' => str_replace('.', ',', (string) $minEdge)], 'holes.edgeMm', ['edgeMm' => $minEdge]);
            } elseif (\in_array($pattern, ['top', 'bottom'], true) ? (2 * $edge >= $width || $edge >= $height) : 2 * $edge >= min($width, $height)) {
                // corners/even: Bohrungen an gegenüberliegenden Rändern, dazwischen muss Platz bleiben;
                // top/bottom: zwei Bohrungen an einer langen Kante (Breite), Rand < Höhe
                $out['errors'][] = $messages->message('hole.edge_too_large', ['edge' => str_replace('.', ',', (string) $edge)], 'holes.edgeMm');
            }
        }

        $out['input'] = $normalizedInput;
        $out['perPiece'] = $perPiece ?? 0;
        $out['holes'] = [
            'pattern' => $pattern,
            'perPiece' => $perPiece,
            'total' => $perPiece !== null ? $perPiece * max(1, $quantity) : null,
            'countSource' => $countSource,
            'diameterMm' => $diameter,
            'edgeMm' => $edge,
        ];

        return $out;
    }

    private static function positive(mixed $value): ?int
    {
        if ((\is_int($value) || (\is_string($value) && ctype_digit($value)) || (\is_float($value) && floor($value) === $value)) && (int) $value >= 1) {
            return min((int) $value, 100000);
        }

        return null;
    }

    /** Ganze Zahl als int, sonst float (JSON „5“ statt „5.0“). */
    private static function number(mixed $value): float|int
    {
        $float = round((float) $value, 2);

        return floor($float) === $float ? (int) $float : $float;
    }
}
