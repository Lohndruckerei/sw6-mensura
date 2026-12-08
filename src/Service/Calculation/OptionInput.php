<?php

declare(strict_types=1);

namespace Lohndruckerei\Mensura\Service\Calculation;

/**
 * Freie Eingabe am Optionswert (Vertrag `values[].input` / `configuration.inputs`, M31-1 Punkt 3,
 * docs/contract/README.md „Farbfelder und freie Eingabe“). Ohne Shopware-Abhängigkeit (Unit-Test, Import, Validator).
 *
 * - Einstellung am Wert: `input` JSON `{required, maxLength, pattern}`; gesetzt (auch `{}`) = der Wert hat ein Textfeld.
 * - Text: Ränder getrimmt, Steuerzeichen werden nicht angenommen, höchstens `maxLength` (Vorgabe 60, höchstens 200).
 * - `pattern`: regulärer Ausdruck, der den **ganzen** Text treffen muss (wie das HTML-Attribut `pattern`), ohne Flags.
 *   Erlaubt ist nur eine sichere Teilmenge, die in ECMAScript und PCRE gleich wirkt (`patternViolation`): keine
 *   Rückverweise, keine Lookarounds, keine verschachtelten Wiederholungen (z. B. `(a+)+`, `(a|b)*`) – so gibt es kein
 *   katastrophales Zurücksetzen (ReDoS). Zusätzlich prüft `check` erst die Länge und begrenzt das Zurücksetzen von PCRE.
 * - Der Preis hängt nie vom Text ab.
 */
final class OptionInput
{
    public const MAX_LENGTH_DEFAULT = 60;
    public const MAX_LENGTH_LIMIT = 200;
    public const PATTERN_MAX_LENGTH = 200;

    public const ERROR_REQUIRED = 'option.input_required';
    public const ERROR_INVALID = 'option.input_invalid';

    /** Gründe zu ERROR_INVALID (Messages `input.<reason>`) */
    public const REASON_TOO_LONG = 'too_long';
    public const REASON_CHARACTERS = 'characters';
    public const REASON_PATTERN = 'pattern';

    private const BACKTRACK_LIMIT = 100000;
    /** größte Wiederholung in `{n,m}` */
    private const QUANTIFIER_MAX = 200;

    /**
     * Geprüfte Einstellung des Werts oder null (Wert ohne freie Eingabe). Ungültige Teile fallen auf die Vorgabe zurück
     * (beim Schreiben weist OptionInputValidator sie ab).
     *
     * @param array<string, mixed>|null $value Optionswert aus dem Katalog
     *
     * @return array{required: bool, maxLength: int, pattern: string|null}|null
     */
    public static function settings(?array $value): ?array
    {
        $input = $value['input'] ?? null;
        if (!\is_array($input)) {
            return null;
        }
        $maxLength = $input['maxLength'] ?? null;
        $maxLength = \is_int($maxLength) && $maxLength >= 1 ? min($maxLength, self::MAX_LENGTH_LIMIT) : self::MAX_LENGTH_DEFAULT;
        $pattern = $input['pattern'] ?? null;
        $pattern = \is_string($pattern) && trim($pattern) !== '' && self::patternViolation($pattern) === null ? $pattern : null;

        return ['required' => ($input['required'] ?? false) === true, 'maxLength' => $maxLength, 'pattern' => $pattern];
    }

    /**
     * Block `values[].input` für den configurator (Texte in der Sprache des Verkaufskanals). Ohne Beschriftung gilt der
     * Name des Werts (label ist im Vertrag Pflicht).
     *
     * @param array<string, mixed> $value
     *
     * @return array<string, mixed>|null
     */
    public static function configurator(array $value): ?array
    {
        $settings = self::settings($value);
        if ($settings === null) {
            return null;
        }
        $text = static fn (mixed $v): ?string => \is_string($v) && trim($v) !== '' ? trim($v) : null;

        return [
            'label' => $text($value['inputLabel'] ?? null) ?? (string) ($value['name'] ?? $value['technicalName'] ?? ''),
            'placeholder' => $text($value['inputPlaceholder'] ?? null),
            'helpText' => $text($value['inputHelpText'] ?? null),
            'required' => $settings['required'],
            'maxLength' => $settings['maxLength'],
            'pattern' => $settings['pattern'],
        ];
    }

    /**
     * Text des Kunden prüfen.
     *
     * @param array{required: bool, maxLength: int, pattern: string|null} $settings
     *
     * @return array{text: string|null, error: string|null, reason: string|null} text = geprüfter Text (null = leer)
     */
    public static function check(mixed $raw, array $settings): array
    {
        $text = \is_string($raw) || \is_int($raw) || \is_float($raw) ? trim((string) $raw) : '';
        if ($text === '') {
            return ['text' => null, 'error' => $settings['required'] ? self::ERROR_REQUIRED : null, 'reason' => null];
        }
        if (!mb_check_encoding($text, 'UTF-8') || preg_match('/[\p{Cc}\p{Cf}\x{2028}\x{2029}]/u', $text) === 1) {
            return ['text' => null, 'error' => self::ERROR_INVALID, 'reason' => self::REASON_CHARACTERS];
        }
        // Länge vor dem Musterabgleich (ReDoS-Schutz)
        if (mb_strlen($text) > $settings['maxLength']) {
            return ['text' => null, 'error' => self::ERROR_INVALID, 'reason' => self::REASON_TOO_LONG];
        }
        if ($settings['pattern'] !== null && !self::matches($settings['pattern'], $text)) {
            return ['text' => null, 'error' => self::ERROR_INVALID, 'reason' => self::REASON_PATTERN];
        }

        return ['text' => $text, 'error' => null, 'reason' => null];
    }

    /** Ganzer Text passt zum Muster; Fehler von PCRE (z. B. Grenze erreicht) zählen als „passt nicht“. */
    public static function matches(string $pattern, string $text): bool
    {
        $limit = \ini_get('pcre.backtrack_limit');
        \ini_set('pcre.backtrack_limit', (string) self::BACKTRACK_LIMIT);
        try {
            return @preg_match(self::compile($pattern), $text) === 1;
        } finally {
            if ($limit !== false) {
                \ini_set('pcre.backtrack_limit', $limit);
            }
        }
    }

    /**
     * Warum ein Muster nicht erlaubt ist (deutscher Text für Admin und Import), null = in Ordnung.
     */
    public static function patternViolation(string $pattern): ?string
    {
        if (mb_strlen($pattern) > self::PATTERN_MAX_LENGTH) {
            return \sprintf('Muster höchstens %d Zeichen', self::PATTERN_MAX_LENGTH);
        }
        if (!mb_check_encoding($pattern, 'UTF-8') || preg_match('/[\p{Cc}]/u', $pattern) === 1) {
            return 'Muster mit Steuerzeichen';
        }
        $chars = mb_str_split($pattern);
        $count = \count($chars);
        // je offene Gruppe: enthält Wiederholung bzw. Alternative
        $stack = [['quantified' => false, 'alternation' => false]];
        // letztes Atom: null = keins (Anfang, nach „(“, „|“ oder Wiederholung), sonst ['group' => Frame|null]
        $atom = null;
        for ($i = 0; $i < $count; ++$i) {
            $c = $chars[$i];
            switch ($c) {
                case '\\':
                    $escape = self::escape($chars, $i, false);
                    if ($escape === null) {
                        return \sprintf('Muster: „\\%s“ ist nicht erlaubt (nur \\d \\w \\s, ihre Gegenteile, \\b und maskierte Zeichen wie \\.)', $chars[$i + 1] ?? '');
                    }
                    $i = $escape;
                    $atom = ['group' => null];
                    break;
                case '[':
                    $end = self::characterClass($chars, $i);
                    if ($end === null) {
                        return 'Muster: Zeichenklasse […] ungültig oder nicht geschlossen';
                    }
                    $i = $end;
                    $atom = ['group' => null];
                    break;
                case '(':
                    if (($chars[$i + 1] ?? '') === '?') {
                        if (($chars[$i + 2] ?? '') !== ':') {
                            return 'Muster: nur Gruppen (…) und (?:…), keine Lookarounds oder benannten Gruppen';
                        }
                        $i += 2;
                    }
                    $stack[] = ['quantified' => false, 'alternation' => false];
                    $atom = null;
                    break;
                case ')':
                    if (\count($stack) < 2) {
                        return 'Muster: Klammer „)“ ohne „(“';
                    }
                    $frame = array_pop($stack);
                    $parent = array_key_last($stack);
                    $stack[$parent]['quantified'] = $stack[$parent]['quantified'] || $frame['quantified'];
                    $stack[$parent]['alternation'] = $stack[$parent]['alternation'] || $frame['alternation'];
                    $atom = ['group' => $frame];
                    break;
                case '|':
                    $stack[array_key_last($stack)]['alternation'] = true;
                    $atom = null;
                    break;
                case '*':
                case '+':
                case '?':
                case '{':
                    if ($atom === null) {
                        return \sprintf('Muster: „%s“ ohne etwas davor', $c);
                    }
                    $max = 1;
                    if ($c === '{') {
                        $end = self::braces($chars, $i);
                        if ($end === null) {
                            return \sprintf('Muster: Wiederholung {n}, {n,} oder {n,m} mit Zahlen bis %d (geschweifte Klammer sonst als \\{ schreiben)', self::QUANTIFIER_MAX);
                        }
                        $max = $end['max'];
                        $i = $end['end'];
                    } elseif ($c !== '?') {
                        $max = \PHP_INT_MAX;
                    }
                    $next = $chars[$i + 1] ?? '';
                    if ($next === '+') {
                        return 'Muster: „++“, „*+“ usw. gibt es nur in PCRE';
                    }
                    if ($next === '?') {
                        ++$i; // genügsam, in beiden gleich
                    }
                    $group = $atom['group'];
                    if ($max > 1 && $group !== null && ($group['quantified'] || $group['alternation'])) {
                        return 'Muster: wiederholte Gruppe mit Wiederholung oder Alternative darin (z. B. (a+)+ oder (a|b)*) ist nicht erlaubt';
                    }
                    $stack[array_key_last($stack)]['quantified'] = true;
                    $atom = null;
                    break;
                case '}':
                case ']':
                    return \sprintf('Muster: „%s“ bitte als \\%s schreiben', $c, $c);
                default:
                    // . ^ $ und gewöhnliche Zeichen
                    $atom = \in_array($c, ['^', '$'], true) ? null : ['group' => null];
            }
        }
        if (\count($stack) !== 1) {
            return 'Muster: Klammer „(“ nicht geschlossen';
        }
        if (@preg_match(self::compile($pattern), '') === false) {
            return 'Muster ist kein gültiger regulärer Ausdruck';
        }

        return null;
    }

    private static function compile(string $pattern): string
    {
        // Trennzeichen \x01 kommt im Muster nicht vor (Steuerzeichen abgewiesen)
        return "\x01^(?:" . $pattern . ")$\x01u";
    }

    /**
     * Escape ab Position $i („\“). Rückgabe: Index des letzten Zeichens oder null (nicht erlaubt).
     *
     * @param list<string> $chars
     */
    private static function escape(array $chars, int $i, bool $inClass): ?int
    {
        $next = $chars[$i + 1] ?? null;
        if ($next === null) {
            return null;
        }
        if (\in_array($next, ['d', 'D', 'w', 'W', 's', 'S', 't', 'n', 'r', 'f', 'v'], true) || (!$inClass && \in_array($next, ['b', 'B'], true))) {
            return $i + 1;
        }
        if ($next === 'x') {
            $hex = ($chars[$i + 2] ?? '') . ($chars[$i + 3] ?? '');

            return preg_match('/^[0-9a-fA-F]{2}$/', $hex) === 1 ? $i + 3 : null;
        }
        // maskierte Satz- und Sonderzeichen (\. \- \/ \( …); Buchstaben und Ziffern haben eigene Bedeutungen
        if (preg_match('/^[\p{L}\p{N}_]$/u', $next) === 1 || trim($next) === '') {
            return null;
        }

        return $i + 1;
    }

    /**
     * Zeichenklasse ab „[“: Index von „]“ oder null.
     *
     * @param list<string> $chars
     */
    private static function characterClass(array $chars, int $i): ?int
    {
        $j = $i + 1;
        if (($chars[$j] ?? '') === '^') {
            ++$j;
        }
        $members = 0;
        for ($n = \count($chars); $j < $n; ++$j) {
            $c = $chars[$j];
            if ($c === ']') {
                // leere Klasse wirkt in ECMAScript und PCRE verschieden
                return $members > 0 ? $j : null;
            }
            if ($c === '[') {
                return null; // POSIX-Klassen [:alpha:] nur in PCRE
            }
            if ($c === '\\') {
                $end = self::escape($chars, $j, true);
                if ($end === null) {
                    return null;
                }
                $j = $end;
            }
            ++$members;
        }

        return null;
    }

    /**
     * Wiederholung {n}, {n,} oder {n,m} ab „{“.
     *
     * @param list<string> $chars
     *
     * @return array{end: int, max: int}|null
     */
    private static function braces(array $chars, int $i): ?array
    {
        $rest = implode('', \array_slice($chars, $i, 12));
        if (preg_match('/^\{(\d{1,3})(,(\d{1,3})?)?\}/', $rest, $m) !== 1) {
            return null;
        }
        $min = (int) $m[1];
        $hasComma = isset($m[2]) && $m[2] !== '';
        $max = $hasComma ? (isset($m[3]) && $m[3] !== '' ? (int) $m[3] : \PHP_INT_MAX) : $min;
        if ($min > self::QUANTIFIER_MAX || ($max !== \PHP_INT_MAX && ($max > self::QUANTIFIER_MAX || $max < $min))) {
            return null;
        }

        return ['end' => $i + \strlen($m[0]) - 1, 'max' => $max];
    }

    /**
     * Fehler der Einstellung `input` (Admin, Import), deutsch; null = in Ordnung.
     *
     * @param mixed $input dekodiertes JSON
     */
    public static function settingsViolation(mixed $input): ?string
    {
        if ($input === null) {
            return null;
        }
        if (!\is_array($input) || ($input !== [] && array_is_list($input))) {
            return 'Eingabe: Einstellung muss ein Objekt sein';
        }
        $unknown = array_diff(array_keys($input), ['required', 'maxLength', 'pattern']);
        if ($unknown !== []) {
            return 'Eingabe: unbekannte Angabe ' . implode(', ', $unknown) . ' (erlaubt: required, maxLength, pattern; Texte übersetzbar am Wert)';
        }
        if (\array_key_exists('required', $input) && !\is_bool($input['required'])) {
            return 'Eingabe: Pflicht ist ja oder nein';
        }
        if (isset($input['maxLength']) && (!\is_int($input['maxLength']) || $input['maxLength'] < 1 || $input['maxLength'] > self::MAX_LENGTH_LIMIT)) {
            return \sprintf('Eingabe: höchstens 1 bis %d Zeichen', self::MAX_LENGTH_LIMIT);
        }
        if (isset($input['pattern'])) {
            if (!\is_string($input['pattern'])) {
                return 'Eingabe: Muster ist ein Text';
            }
            if (trim($input['pattern']) !== '') {
                return self::patternViolation($input['pattern']);
            }
        }

        return null;
    }

    public static function colorViolation(mixed $color): ?string
    {
        if ($color === null || $color === '') {
            return null;
        }

        return \is_string($color) && preg_match('/^#[0-9a-fA-F]{6}$/', $color) === 1 ? null : 'Farbe als #rrggbb, z. B. #d4202c';
    }
}
