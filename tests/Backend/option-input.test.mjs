// Farbfeld und freie Eingabe im Arbeitsplatz (Vertrag swatches/input, M31-1 Punkt 3): Prüfung wie im Kern.
// Die Admin-Datei ist ein ES-Modul ohne Imports und wird hier direkt geladen; Musterlisten wie OptionInputTest.php.
import { test } from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';

const dir = new URL('../../src/Resources/app/administration/src/module/ld-mensura/service/', import.meta.url);
const source = readFileSync(new URL('option-input.js', dir), 'utf8');
const lib = await import(`data:text/javascript;base64,${Buffer.from(source).toString('base64')}`);

const SAFE = [
    '[0-9]{3}-[0-9]{3}', '751-\\d{3}', 'RAL ?[0-9]{4}', '(RAL|ral) ?\\d{4}', '([A-Z]{2}-)?[0-9]+', '[A-Za-z0-9 .\\-/]{1,30}',
    '(?:Pantone|PMS) \\d{3,4} ?C', '\\w+', '.*', '[^<>]+', 'x\\.y', 'a{2,}',
];

const UNSAFE = [
    '(a+)+', '(a|aa)*', '(\\d+)*x', '((ab)*)+', '(a|b){2,}', '(.*a){20}',
    '(a)\\1', '(?=a)a', '(?<n>a)', '(?i)abc', 'a++', '[[:alpha:]]', '[]a]', '\\p{L}', '\\x{41}', '\\Aabc',
    '(abc', 'abc)', '*a', 'a{1001}', 'a{3,1}', '{', 'a]', 'a'.repeat(201), 'a\nb',
];

test('sichere Muster wie im Kern erlaubt', () => {
    SAFE.forEach((pattern) => assert.equal(lib.patternViolation(pattern), null, pattern));
});

test('unsichere oder abweichende Muster wie im Kern abgelehnt', () => {
    UNSAFE.forEach((pattern) => assert.notEqual(lib.patternViolation(pattern), null, pattern));
    assert.equal(lib.patternViolation('(a+)+').key, 'patternNested');
    assert.equal(lib.patternViolation('(?=a)a').key, 'patternGroup');
    const tooLong = lib.patternViolation('a'.repeat(201));
    assert.equal(tooLong.key, 'patternTooLong');
    assert.equal(tooLong.params.max, 200);
    assert.equal(tooLong.params.example1, '751-\\d{3}', 'Beispiele für die Snippets immer dabei');
});

test('Einstellung: Pflicht, max. Zeichen 1–200, Muster', () => {
    assert.equal(lib.settingsViolation(null), null);
    assert.equal(lib.settingsViolation({}), null);
    assert.equal(lib.settingsViolation({ required: true, maxLength: 30, pattern: '' }), null);
    assert.equal(lib.settingsViolation({ maxLength: 0 }).key, 'maxLength');
    assert.equal(lib.settingsViolation({ maxLength: 201 }).key, 'maxLength');
    assert.equal(lib.settingsViolation({ maxLength: 200 }), null);
    assert.equal(lib.settingsViolation({ pattern: '(a+)+' }).key, 'patternNested');
    assert.equal(lib.settingsViolation([]), null, 'leeres {} kommt aus der API als [] zurück');
    assert.equal(lib.settingsViolation(['x']).key, 'settingsObject');
    assert.deepEqual(lib.cleanSettings([]), {});
});

test('Aufräumen: nur bekannte Angaben, {} = Textfeld ohne Grenzen', () => {
    assert.deepEqual(lib.cleanSettings({ required: false, maxLength: null, pattern: ' ' }), {});
    assert.deepEqual(lib.cleanSettings({ required: true, maxLength: 30, pattern: '751-\\d{3}', label: 'x' }), { required: true, maxLength: 30, pattern: '751-\\d{3}' });
    assert.equal(lib.cleanSettings(null), null);
});

test('Farbe #rrggbb und Vereinheitlichung', () => {
    assert.equal(lib.colorViolation('#d4202c'), null);
    assert.equal(lib.colorViolation(''), null);
    assert.deepEqual(lib.colorViolation('#d4202'), lib.colorViolation('rot'));
    assert.equal(lib.colorViolation('rot').key, 'color');
    assert.equal(lib.normalizeColor('D4202C'), '#d4202c');
    assert.equal(lib.normalizeColor('#FFF'), '#ffffff');
    assert.equal(lib.normalizeColor('  '), null);
    assert.equal(lib.normalizeColor('rot'), 'rot');
});

test('Beispieltext prüfen wie OptionInput::check', () => {
    const settings = { required: true, maxLength: 10, pattern: '[0-9]{3}-[0-9]{3}' };
    assert.equal(lib.checkText('  751-031 ', settings), null);
    assert.equal(lib.checkText('   ', settings), 'required');
    assert.equal(lib.checkText('', {}), null);
    assert.equal(lib.checkText('751-31', settings), 'pattern');
    assert.equal(lib.checkText('x751-031', settings), 'pattern');
    assert.equal(lib.checkText('751-031-999', settings), 'tooLong');
    assert.equal(lib.checkText('751\n031', settings), 'characters');
    assert.equal(lib.checkText('751​031', settings), 'characters');
    assert.equal(lib.checkText('Größe 3', { maxLength: 7 }), null);
    assert.equal(lib.checkText('x'.repeat(61), {}), 'tooLong');
});
