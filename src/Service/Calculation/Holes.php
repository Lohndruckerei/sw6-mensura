<?php

declare(strict_types=1);

namespace Lohndruckerei\Mensura\Service\Calculation;

/**
 * Bohrungen (I8, docs/contract/README.md „Bohrungen“): Einstellungen zusammenführen und die Eingabe
 * `configuration.holes` gegen den gewählten Wert (holePattern/holeCount) prüfen. Ohne Shopware, rein rechnend.
 *
 * Einstellungen: Grundwerte ⊕ Optionsgruppe ⊕ Kalkulation ⊕ Material (je `holeSettings`, gesetzte Schlüssel gewinnen).
 * Anzahl je Stück: corners 4, top/bottom 2 (bzw. holeCount des Werts), even und contour/manual vom Kunden,
 * contour/auto aus der Datei (Proba, im Warenkorb mit Vorrang). Gesamt = je Stück × Stück; zählt die Datei je Motiv
 * verschieden, Σ (Bohrungen des Motivs × Stück je Motiv) (I8-10 a, motifPlan).
 *
 * Durchmesser (I8-12 a): Grundwerte nach ISO 273 mittel, angezeigt als Schraubengröße mit Lochmaß („für M5 (Ø 5,5 mm)“);
 * gebohrt wird das Lochmaß `mm`.
 */
final class Holes
{
    public const PATTERNS = ['none', 'corners', 'even', 'top', 'bottom', 'contour'];
    public const SOURCES = ['auto', 'manual'];

    public const DEFAULTS = [
        'diameters' => [4.5, 5.5, 6.6, 9, 11],
        'defaultDiameterMm' => 5.5,
        'minDiameterMm' => 4,
        'freeDiameter' => true,
        'edgeMm' => 10,
        'edgeMinFactor' => 2,
        'evenCount' => ['min' => 2, 'max' => 40],
        'autoRequiresFile' => true,
    ];

    /** Durchgangsloch nach ISO 273 mittel (Lochmaß in mm → Schraube) für die Anzeige */
    private const ISO_273 = ['3.4' => 'M3', '4.5' => 'M4', '5.5' => 'M5', '6.6' => 'M6', '9' => 'M8', '11' => 'M10', '13.5' => 'M12'];

    /** feste Anzahl je Stück, wenn der Wert keine eigene `holeCount` hat */
    private const FIXED_COUNT = ['corners' => 4, 'top' => 2, 'bottom' => 2];

    public static function isPattern(mixed $pattern): bool
    {
        return \is_string($pattern) && \in_array($pattern, self::PATTERNS, true);
    }

    /**
     * Wirksame Einstellungen in Vertragsform (configurator.schema.json `groups[].holes`).
     *
     * @param array<string, mixed>|null $group, $calculation, $material je `holeSettings` (null = nichts überschrieben)
     * @param string                    $language Sprache der erzeugten Labels (de/en)
     *
     * @return array{diameters: list<array{mm: float|int, label: string}>, defaultDiameterMm: float|int, minDiameterMm: float|int, freeDiameter: bool, edgeMm: float|int, edgeMinFactor: float|int, evenCount: array{min: int, max: int}, autoRequiresFile: bool}
     */
    public static function settings(?array $group = null, ?array $calculation = null, ?array $material = null, string $language = 'de'): array
    {
        $merged = self::DEFAULTS;
        foreach ([$group, $calculation, $material] as $layer) {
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
            $label = \is_array($entry) && \is_string($entry['label'] ?? null) && $entry['label'] !== '' ? $entry['label'] : self::label($mm, $language);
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

    /**
     * Anzeige des Durchmessers (I8-12 a): Lochmaß nach ISO 273 mittel mit Schraubengröße, z. B. „für M5 (Ø 5,5 mm)“ bzw.
     * „for M5 (Ø 5.5 mm)“; andere Maße nur als Lochmaß („Ø 5 mm“).
     */
    public static function label(float|int $mm, string $language = 'de'): string
    {
        $number = (string) self::number($mm);
        $hole = 'Ø ' . ($language === 'en' ? $number : str_replace('.', ',', $number)) . ' mm';
        $screw = self::ISO_273[$number] ?? null;

        return $screw === null ? $hole : ($language === 'en' ? 'for ' : 'für ') . $screw . ' (' . $hole . ')';
    }

    /**
     * Bohrungen je Motiv aus der Datei (I8-10 a, Proba-Vertrag 0.8.2): `ldProba.contours.hole.pages[]` = {page, motif, count},
     * `motif` 1-basiert, `motif` null = Rückseite bei 4/4 (zählt nicht), fehlt `motif`, gilt die Reihenfolge im Array;
     * count 0 ist eine echte Zahl. Stück je Motiv aus
     * `ldProba.distribution` (in Seitenreihenfolge, bei 4/4 nur Vorderseiten), ohne Aufteilung `perMotif` je Motiv
     * (nur `multiply`).
     *
     * @param list<array<string, mixed>> $pages        [{page, motif?, count}]
     * @param list<array<string, mixed>> $distribution [{page, quantity}]
     *
     * @return array{perMotif: list<int>, quantities: list<int>}|array{unknown: true}|null null = eine Zahl für alle
     *                                                                                      (wie bisher); unknown = verschieden bzw. unvollständig, nicht zuzuordnen
     */
    public static function motifPlan(array $pages, array $distribution, int $motifs, int $perMotif, int $quantity, string $motifMode): ?array
    {
        $byMotif = [];
        foreach (array_values(array_filter($pages, 'is_array')) as $i => $entry) {
            if (\array_key_exists('motif', $entry) && $entry['motif'] === null) {
                continue; // Rückseite bei 4/4 (Proba 0.8.2): zählt nicht
            }
            $motif = \is_int($entry['motif'] ?? null) && $entry['motif'] >= 1 ? $entry['motif'] : $i + 1;
            $byMotif[$motif] = \is_int($entry['count'] ?? null) && $entry['count'] >= 0 ? $entry['count'] : null;
        }
        if ($byMotif === []) {
            return null;
        }

        $shares = [];
        foreach ($distribution as $entry) {
            if (\is_array($entry) && \is_int($entry['page'] ?? null) && \is_int($entry['quantity'] ?? null) && $entry['quantity'] >= 0) {
                $shares[$entry['page']] = ($shares[$entry['page']] ?? 0) + $entry['quantity'];
            }
        }
        ksort($shares);
        $quantities = array_values($shares);
        $known = $quantities !== [] || $motifMode === 'multiply';
        $count = $quantities !== [] ? \count($quantities) : max(1, $motifs);
        if ($quantities === []) {
            $quantities = array_fill(0, $count, $perMotif);
        }

        $counts = [];
        for ($motif = 1; $motif <= $count; ++$motif) {
            $counts[] = $byMotif[$motif] ?? null;
        }
        $complete = !\in_array(null, $counts, true);
        $all = array_values($byMotif);
        if ($complete && \count(array_unique($counts)) === 1 && (\count($byMotif) <= $count || \count(array_unique($all)) === 1)) {
            return null;
        }
        if (!$complete || !$known || \count($byMotif) > $count || array_sum($quantities) !== $quantity) {
            // weniger Einträge als Motive, count null, mehr Einträge als Motive oder Stück je Motiv unbekannt
            return ['unknown' => true];
        }

        return ['perMotif' => $counts, 'quantities' => $quantities];
    }

    /**
     * Prüft die Eingabe für den gewählten Wert.
     *
     * @param array<string, mixed> $value    Optionswert (holePattern, holeCount)
     * @param array<string, mixed> $settings Holes::settings()
     * @param array<string, mixed> $input    configuration.holes
     * @param int|null             $fileCount Zählung aus der Datei (Payload ldProba.contours.hole.count, nur Warenkorb)
     * @param bool                 $fileAnalysed Proba hat die Datei ausgewertet (count kann trotzdem null sein: nicht sicher gezählt)
     * @param array<string, mixed>|null $motifPlan Holes::motifPlan() (nur Warenkorb mit Datei)
     *
     * `perPiece` der Rückgabe rechnet den Preis: Bohrungen je Stück, bei Zählung je Motiv der Schnitt total / Stück.
     *
     * @return array{holes: array<string, mixed>|null, input: array<string, mixed>|null, perPiece: int|float, errors: list<array<string, mixed>>, hints: list<array<string, mixed>>, blockers: list<array<string, mixed>>}
     */
    public static function evaluate(array $value, array $settings, array $input, int $width, int $height, int $quantity, bool $inCart, ?int $fileCount, Messages $messages, bool $fileAnalysed = false, ?array $motifPlan = null): array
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
        $perMotif = null;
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
                    if (isset($motifPlan['perMotif'])) {
                        // je Motiv verschieden (I8-10 a): perPiece zeigt nur die höchste Zahl, total rechnet je Motiv
                        $perMotif = $motifPlan;
                        $perPiece = max($motifPlan['perMotif']);
                    } elseif (isset($motifPlan['unknown'])) {
                        $out['hints'][] = $messages->message('hole.per_motif_unknown', ['count' => $fileCount], 'holes.count');
                    }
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
                ['min' => self::label($settings['minDiameterMm'], $messages->language())],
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

        $total = $perPiece !== null ? $perPiece * max(1, $quantity) : null;
        $out['perPiece'] = $perPiece ?? 0;
        if ($perMotif !== null) {
            $total = 0;
            foreach ($perMotif['perMotif'] as $i => $count) {
                $total += $count * $perMotif['quantities'][$i];
            }
            $out['perPiece'] = self::number6($total / max(1, $quantity));
        }
        $out['input'] = $normalizedInput;
        $out['holes'] = [
            'pattern' => $pattern,
            'perPiece' => $perPiece,
            'total' => $total,
            'countSource' => $countSource,
            'diameterMm' => $diameter,
            'edgeMm' => $edge,
        ];
        if ($perMotif !== null) {
            $out['holes'] = array_slice($out['holes'], 0, 2, true) + ['perMotif' => $perMotif['perMotif']] + array_slice($out['holes'], 2, null, true);
        }

        return $out;
    }

    private static function positive(mixed $value): ?int
    {
        if ((\is_int($value) || (\is_string($value) && ctype_digit($value)) || (\is_float($value) && floor($value) === $value)) && (int) $value >= 1) {
            return min((int) $value, 100000);
        }

        return null;
    }

    /** Wie number(), auf 6 Stellen (Schnitt je Stück für den Preis). */
    private static function number6(float $value): float|int
    {
        $float = round($value, 6);

        return floor($float) === $float ? (int) $float : $float;
    }

    /** Ganze Zahl als int, sonst float (JSON „5“ statt „5.0“). */
    private static function number(mixed $value): float|int
    {
        $float = round((float) $value, 2);

        return floor($float) === $float ? (int) $float : $float;
    }
}
