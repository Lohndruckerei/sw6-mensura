/**
 * Farbfeld und freie Eingabe am Optionswert (Vertrag swatches/input, M31-1 Punkt 3) – Prüfung im Arbeitsplatz.
 * Nachbau von OptionInput::colorViolation, ::settingsViolation und ::patternViolation (src/Service/Calculation/OptionInput.php),
 * damit der Fehler schon vor dem Speichern am Feld steht. Der Kern prüft beim Schreiben noch einmal (OptionInputValidator).
 *
 * Fehler kommen als { key, params } zurück; key ist ein Snippet unter `ld-mensura.optionInput.errors`. null = in Ordnung.
 * Ohne Imports, damit tests/Backend/option-input.test.mjs die Datei direkt laden kann.
 */
export const MAX_LENGTH_DEFAULT = 60;
export const MAX_LENGTH_LIMIT = 200;
export const PATTERN_MAX_LENGTH = 200;
const QUANTIFIER_MAX = 200;

/**
 * Beispiele für die Snippets (Hilfe und Fehler zum Muster). Als Parameter, weil `{`, `}` und `|` in vue-i18n Sonderzeichen sind.
 */
export const PATTERN_TEXT_PARAMS = {
    example1: '751-\\d{3}',
    example2: '(RAL|ral) ?\\d{4}',
    nested: '(a+)+',
    examples: '(a+)+, (a|b)*',
    forms: '{n}, {n,}, {n,m}',
    example: '\\d{3}',
    brace: '\\{',
};

const fail = (key, params = {}) => ({ key, params: { ...PATTERN_TEXT_PARAMS, ...params } });

/** Farbe als #rrggbb; leer ist erlaubt (kein Farbfeld) */
export function colorViolation(color) {
    if (color === null || color === undefined || color === '') {
        return null;
    }

    return typeof color === 'string' && /^#[0-9a-fA-F]{6}$/.test(color) ? null : fail('color');
}

/** Hex-Eingabe vereinheitlichen: „D4202C“ → „#d4202c“, „#abc“ → „#aabbcc“; Unbekanntes bleibt, wie es ist (Fehler am Feld) */
export function normalizeColor(raw) {
    const text = String(raw ?? '').trim();
    if (text === '') {
        return null;
    }
    const hex = text.startsWith('#') ? text.slice(1) : text;
    if (/^[0-9a-fA-F]{3}$/.test(hex)) {
        return `#${hex.split('').map((c) => c + c).join('')}`.toLowerCase();
    }
    if (/^[0-9a-fA-F]{6}$/.test(hex)) {
        return `#${hex}`.toLowerCase();
    }

    return text;
}

const isLetterOrDigit = (c) => /^[\p{L}\p{N}_]$/u.test(c);
const isBlank = (c) => /^[ \t\n\r\0\x0B]$/.test(c);

/** Escape ab Position i („\“): Index des letzten Zeichens oder null (nicht erlaubt) */
function escape(chars, i, inClass) {
    const next = chars[i + 1];
    if (next === undefined) {
        return null;
    }
    if (['d', 'D', 'w', 'W', 's', 'S', 't', 'n', 'r', 'f', 'v'].includes(next) || (!inClass && ['b', 'B'].includes(next))) {
        return i + 1;
    }
    if (next === 'x') {
        return /^[0-9a-fA-F]{2}$/.test((chars[i + 2] ?? '') + (chars[i + 3] ?? '')) ? i + 3 : null;
    }
    if (isLetterOrDigit(next) || isBlank(next)) {
        return null;
    }

    return i + 1;
}

/** Zeichenklasse ab „[“: Index von „]“ oder null */
function characterClass(chars, i) {
    let j = i + 1;
    if (chars[j] === '^') {
        j += 1;
    }
    let members = 0;
    for (; j < chars.length; j += 1) {
        const c = chars[j];
        if (c === ']') {
            return members > 0 ? j : null;
        }
        if (c === '[') {
            return null;
        }
        if (c === '\\') {
            const end = escape(chars, j, true);
            if (end === null) {
                return null;
            }
            j = end;
        }
        members += 1;
    }

    return null;
}

/** Wiederholung {n}, {n,} oder {n,m} ab „{“: { end, max } oder null */
function braces(chars, i) {
    const rest = chars.slice(i, i + 12).join('');
    const m = /^\{(\d{1,3})(,(\d{1,3})?)?\}/.exec(rest);
    if (!m) {
        return null;
    }
    const min = Number(m[1]);
    const hasComma = m[2] !== undefined && m[2] !== '';
    const max = hasComma ? (m[3] !== undefined && m[3] !== '' ? Number(m[3]) : Infinity) : min;
    if (min > QUANTIFIER_MAX || (max !== Infinity && (max > QUANTIFIER_MAX || max < min))) {
        return null;
    }

    return { end: i + m[0].length - 1, max };
}

/**
 * Warum ein Muster nicht erlaubt ist, null = in Ordnung. Gleiche Regeln wie im Kern: sichere Teilmenge, die in ECMAScript und
 * PCRE gleich wirkt, keine Rückverweise, Lookarounds oder verschachtelten Wiederholungen (ReDoS).
 */
export function patternViolation(pattern) {
    const chars = Array.from(String(pattern));
    if (chars.length > PATTERN_MAX_LENGTH) {
        return fail('patternTooLong', { max: PATTERN_MAX_LENGTH });
    }
    if (/\p{Cc}/u.test(pattern)) {
        return fail('patternControl');
    }
    const stack = [{ quantified: false, alternation: false }];
    let atom = null;
    for (let i = 0; i < chars.length; i += 1) {
        const c = chars[i];
        switch (c) {
            case '\\': {
                const end = escape(chars, i, false);
                if (end === null) {
                    return fail('patternEscape', { char: chars[i + 1] ?? '' });
                }
                i = end;
                atom = { group: null };
                break;
            }
            case '[': {
                const end = characterClass(chars, i);
                if (end === null) {
                    return fail('patternClass');
                }
                i = end;
                atom = { group: null };
                break;
            }
            case '(':
                if (chars[i + 1] === '?') {
                    if (chars[i + 2] !== ':') {
                        return fail('patternGroup');
                    }
                    i += 2;
                }
                stack.push({ quantified: false, alternation: false });
                atom = null;
                break;
            case ')': {
                if (stack.length < 2) {
                    return fail('patternUnopened');
                }
                const frame = stack.pop();
                const parent = stack[stack.length - 1];
                parent.quantified = parent.quantified || frame.quantified;
                parent.alternation = parent.alternation || frame.alternation;
                atom = { group: frame };
                break;
            }
            case '|':
                stack[stack.length - 1].alternation = true;
                atom = null;
                break;
            case '*':
            case '+':
            case '?':
            case '{': {
                if (atom === null) {
                    return fail('patternNothingBefore', { char: c });
                }
                let max = 1;
                if (c === '{') {
                    const end = braces(chars, i);
                    if (end === null) {
                        return fail('patternBraces', { max: QUANTIFIER_MAX });
                    }
                    max = end.max;
                    i = end.end;
                } else if (c !== '?') {
                    max = Infinity;
                }
                const next = chars[i + 1] ?? '';
                if (next === '+') {
                    return fail('patternPossessive');
                }
                if (next === '?') {
                    i += 1;
                }
                const { group } = atom;
                if (max > 1 && group !== null && (group.quantified || group.alternation)) {
                    return fail('patternNested');
                }
                stack[stack.length - 1].quantified = true;
                atom = null;
                break;
            }
            case '}':
            case ']':
                return fail('patternLiteral', { char: c });
            default:
                atom = c === '^' || c === '$' ? null : { group: null };
        }
    }
    if (stack.length !== 1) {
        return fail('patternUnclosed');
    }
    try {
        // so prüft auch der Konfigurator im Shop (ohne Flags)
        // eslint-disable-next-line no-new
        new RegExp(`^(?:${pattern})$`);
    } catch {
        return fail('patternInvalid');
    }

    return null;
}

/** Einstellung `input` des Werts ({required, maxLength, pattern}) prüfen, null = in Ordnung bzw. keine Eingabe */
export function settingsViolation(input) {
    if (input === null || input === undefined) {
        return null;
    }
    // leeres Objekt kommt aus der API als [] zurück (PHP-JSON), wie im Kern erlaubt
    if (typeof input !== 'object' || (Array.isArray(input) && input.length > 0)) {
        return fail('settingsObject');
    }
    if (Object.prototype.hasOwnProperty.call(input, 'required') && input.required !== null && typeof input.required !== 'boolean') {
        return fail('settingsRequired');
    }
    const { maxLength, pattern } = input;
    if (maxLength !== null && maxLength !== undefined && (!Number.isInteger(maxLength) || maxLength < 1 || maxLength > MAX_LENGTH_LIMIT)) {
        return fail('maxLength', { max: MAX_LENGTH_LIMIT });
    }
    if (pattern !== null && pattern !== undefined) {
        if (typeof pattern !== 'string') {
            return fail('patternInvalid');
        }
        if (pattern.trim() !== '') {
            return patternViolation(pattern);
        }
    }

    return null;
}

/**
 * Einstellung aufräumen, wie sie gespeichert wird: nur bekannte Angaben, leere weglassen.
 * `{}` heißt „Textfeld ohne Grenzen“ (Vorgabe 60 Zeichen) und ist etwas anderes als null (keine Eingabe).
 */
export function cleanSettings(input) {
    if (!input || typeof input !== 'object') {
        return null;
    }
    const out = {};
    if (input.required === true) {
        out.required = true;
    }
    if (Number.isInteger(input.maxLength)) {
        out.maxLength = input.maxLength;
    }
    if (typeof input.pattern === 'string' && input.pattern.trim() !== '') {
        out.pattern = input.pattern;
    }

    return out;
}

/**
 * Beispieltext gegen die Einstellung prüfen wie OptionInput::check (Vorschau im Arbeitsplatz).
 * Rückgabe: null = passt bzw. leer und keine Pflicht, sonst Schlüssel `required` | `tooLong` | `characters` | `pattern`.
 */
export function checkText(raw, input) {
    const settings = input ?? {};
    const text = String(raw ?? '').trim();
    if (text === '') {
        return settings.required ? 'required' : null;
    }
    // eslint-disable-next-line no-control-regex
    if (/[\p{Cc}\p{Cf}\u2028\u2029]/u.test(text)) {
        return 'characters';
    }
    const max = Number.isInteger(settings.maxLength) && settings.maxLength >= 1 ? Math.min(settings.maxLength, MAX_LENGTH_LIMIT) : MAX_LENGTH_DEFAULT;
    if (Array.from(text).length > max) {
        return 'tooLong';
    }
    const pattern = typeof settings.pattern === 'string' && settings.pattern.trim() !== '' ? settings.pattern : null;
    if (pattern && patternViolation(pattern) === null && !new RegExp(`^(?:${pattern})$`).test(text)) {
        return 'pattern';
    }

    return null;
}
