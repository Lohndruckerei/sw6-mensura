// Zustandslogik gegen die Vertrags-Fixtures (KONZEPT 3.7: Materialwechsel, Optionssets, Grenzen) – ohne Shop.
import { test } from 'node:test';
import assert from 'node:assert/strict';
import { join } from 'node:path';
import { loadCases, loadConfigurators, loadTestData, SRC } from './helpers.mjs';

const S = await import(join(SRC, 'state.js'));
const configurators = loadConfigurators().map((c) => c.data);
const alu = loadConfigurators().find((c) => c.name === 'aluverbund').data;
const dataFor = (productId) => configurators.find((d) => d.productId === productId);
const cases = Object.fromEntries(loadCases().map((c) => [c.name, c]));
const ACRYL = '0194e1a0000070008000000000000b02';
const ALU = '0194e1a0000070008000000000000b01';
// Sollwerte, Namen und Grenzen aus den Fixtures – keine festen Zahlen (Sortimentsdaten ändern sich)
const START = cases['alu-mindestpreis'];
const groupOf = (data, name) => data.groups.find((g) => g.technicalName === name);
/** Wert einer Gruppe, den es bei `has` gibt, bei `hasNot` aber nicht (availableForMaterials) */
function exclusiveValue(data, g, has, hasNot) {
    const v = groupOf(data, g).values.find((x) => S.isAvailable(x, S.materialById(data, has)) && !S.isAvailable(x, S.materialById(data, hasNot)));
    assert.ok(v, `Fixture: ${g} braucht einen Wert nur für ${has}`);
    return v;
}

function checkConfigurationShape(cfg) {
    // configuration.schema.json: Pflichtfelder, Typen, keine Zusatzfelder
    const allowed = ['schema', 'productId', 'materialId', 'format', 'motifs', 'perMotif', 'options', 'deliveryValue', 'reference', 'artwork'];
    for (const k of ['schema', 'productId', 'materialId', 'format', 'motifs', 'perMotif', 'options']) assert.ok(k in cfg, `Pflichtfeld ${k}`);
    for (const k of Object.keys(cfg)) assert.ok(allowed.includes(k), `unerlaubtes Feld ${k}`);
    assert.equal(cfg.schema, 1);
    assert.match(cfg.productId, /^[0-9a-f]{32}$/);
    assert.match(cfg.materialId, /^[0-9a-f]{32}$/);
    assert.deepEqual(Object.keys(cfg.format).filter((k) => !['width', 'height', 'formatValueId'].includes(k)), []);
    for (const k of ['motifs', 'perMotif']) assert.ok(Number.isInteger(cfg[k]) && cfg[k] >= 1);
    assert.ok(Number.isInteger(cfg.format.width) && cfg.format.width >= 1);
    for (const v of Object.values(cfg.options)) assert.ok(typeof v === 'string' && v.length > 0);
}

test('jede Konfigurator-Fixture: Startzustand ergibt eine gültige Konfiguration', () => {
    for (const { name, data } of loadConfigurators()) {
        const cfg = S.toConfiguration(S.createState(data));
        checkConfigurationShape(cfg);
        assert.equal(cfg.productId, data.productId, name);
    }
});

test('Vorbelegung: Startzustand aus defaults (Material, Format, Menge, Lieferzeit), jede aktive Gruppe mit ihrem Standardwert', () => {
    const s = S.createState(alu);
    const cfg = S.toConfiguration(s);
    const d = alu.defaults;
    assert.equal(cfg.materialId, d.materialId);
    assert.deepEqual(cfg.format, d.format);
    assert.equal(cfg.motifs, d.motifs);
    assert.equal(cfg.perMotif, d.perMotif);
    assert.equal(cfg.deliveryValue, d.deliveryValue);
    const mat = S.materialById(alu, cfg.materialId);
    const active = S.activeGroupNames(alu, s.config);
    for (const name of active) {
        assert.equal(cfg.options[name] ?? null, S.defaultValue(alu, name, mat), name);
        if (S.getGroup(alu, name).required) assert.ok(cfg.options[name], `Pflichtgruppe ${name} belegt`);
    }
    assert.deepEqual(Object.keys(cfg.options).filter((n) => !active.includes(n)), [], 'keine Optionen inaktiver Gruppen');
});

test('jeder Beispielfall: lokale Normalisierung trifft die normalisierte Konfiguration des Backends', () => {
    for (const c of Object.values(cases)) {
        const data = dataFor(c.request.productId);
        assert.ok(data, `kein Konfigurator für ${c.request.productId} (${c.name})`);
        const state = S.createState(data, { initial: c.request });
        assert.equal(S.configKey(S.toConfiguration(state)), S.configKey(c.expected.configuration), c.name);
        if (c.expected.activeGroups) assert.deepEqual(S.activeGroupNames(data, state.config), c.expected.activeGroups, c.name);
    }
});

test('Materialwechsel Alu → Acryl: Format/Menge bleiben, Änderungen werden gemeldet, Rückweg stellt frühere Wahl her', () => {
    const req = cases['alu-comdatek-353'].request;
    const acryl = S.materialById(alu, ACRYL);
    let s = S.createState(alu, { initial: req });
    const before = S.activeGroupNames(alu, s.config);
    s = S.apply(s, { type: 'material', id: ACRYL });
    const after = S.activeGroupNames(alu, s.config);
    assert.deepEqual(s.config.format, req.format);
    assert.equal(s.config.perMotif, req.perMotif);
    assert.equal(s.config.motifs, req.motifs);
    const allowedFor = (name, v) => S.allowedValues(S.getGroup(alu, name), acryl).some((x) => x.technicalName === v);
    const common = before.filter((n) => after.includes(n));
    const reset = common.filter((n) => req.options[n] && !allowedFor(n, req.options[n]));
    // „entfällt“ nur, wenn der bisherige Wert nicht der Standard war; gemerkt wird er immer
    const aluMat = S.materialById(alu, ALU);
    const dropped = before.filter((n) => !after.includes(n) && req.options[n]);
    const removed = dropped.filter((n) => req.options[n] !== S.defaultValue(alu, n, aluMat));
    const added = after.filter((n) => !before.includes(n) && S.defaultValue(alu, n, acryl));
    assert.ok(reset.length + removed.length > 0, 'Fixture: Beispielfall mit einer Wahl, die es bei Acryl nicht gibt');
    const codes = s.changes.map((c) => `${c.code}:${c.group || ''}`).sort();
    assert.deepEqual(codes, [...removed.map((n) => `option.removed:${n}`), ...added.map((n) => `option.added:${n}`), ...reset.map((n) => `option.reset:${n}`)].sort());
    for (const n of common.filter((x) => !reset.includes(x))) assert.equal(s.config.options[n], req.options[n], `gemeinsame Gruppe ${n} behält ihren Wert`);
    for (const n of reset) assert.equal(s.config.options[n], S.defaultValue(alu, n, acryl), `${n}: Standard von Acryl`);
    for (const n of added) assert.equal(s.config.options[n], S.defaultValue(alu, n, acryl), `neue Gruppe ${n}: Standard`);
    for (const n of dropped) assert.equal(s.config.options[n], undefined);
    assert.deepEqual(Object.keys(S.toConfiguration(s).options).sort(), after.filter((n) => s.config.options[n]).sort());

    const atAcryl = { ...s.config.options };
    s = S.apply(s, { type: 'material', id: ALU });
    for (const n of dropped) assert.equal(s.config.options[n], req.options[n], `Rückkehr stellt ${n} wieder her`);
    for (const n of removed) assert.ok(s.changes.some((c) => c.code === 'option.restored' && c.group === n), `Hinweis: ${n} wiederhergestellt`);
    for (const n of reset) assert.equal(s.config.options[n], atAcryl[n], `${n}: erlaubter Wert bleibt, kein stilles Zurückspringen`);
});

test('Grenzen des neuen Materials: Wert wird nicht still geändert, Fehler mit fix, fix übernimmt die Höchsthöhe', () => {
    // im Sortiment haben Alu und Acryl dieselben Grenzen → Acryl in einer Kopie niedriger setzen
    const data = structuredClone(alu);
    const aluMax = S.materialById(data, ALU).limits.heightMax;
    const max = Math.round(aluMax / 2);
    const height = Math.round((aluMax * 3) / 4);
    S.materialById(data, ACRYL).limits.heightMax = max;
    let s = S.createState(data, { initial: { ...START.request, format: { width: START.request.format.width, height } } });
    assert.deepEqual(S.localErrors(data, s.config), []);
    s = S.apply(s, { type: 'material', id: ACRYL });
    assert.equal(s.config.format.height, height, 'nicht still verändert');
    const err = S.currentErrors(s);
    assert.equal(err.length, 1);
    assert.equal(err[0].code, 'format.height_max');
    assert.deepEqual(err[0].fix, { 'format.height': max });
    assert.ok(s.changes.some((c) => c.code === 'format.check'));
    assert.equal(S.canOrder(s), false);
    s = S.apply(s, { type: 'fix', fix: err[0].fix });
    assert.equal(s.config.format.height, max);
    assert.deepEqual(S.currentErrors(s), []);
    assert.ok(!s.changes.some((c) => c.code === 'format.check'), 'Format-Hinweis verschwindet nach dem Übernehmen');
});

test('Ergebnis des Backends: nur frisch zählt; normalisierte Optionen werden übernommen, Format nie', () => {
    let s = S.createState(alu, { initial: START.request });
    s = S.apply(s, { type: 'result', result: structuredClone(START.expected) });
    assert.ok(S.isFresh(s));
    assert.ok(S.canOrder(s));
    s = S.apply(s, { type: 'perMotif', value: START.request.perMotif + 1 });
    assert.ok(!S.isFresh(s), 'nach Änderung ist der alte Preis nicht mehr gültig');
    assert.equal(S.canOrder(s), false);
    // Sollergebnis mit Fehler: Format bleibt wie angefragt, Backend-Text wird gezeigt, Options-Hinweise werden übernommen
    const k = cases['acryl-hoehe-zu-gross'];
    let t = S.createState(alu, { initial: k.request });
    t = S.apply(t, { type: 'result', result: structuredClone(k.expected) });
    assert.ok(S.isFresh(t));
    assert.equal(t.config.format.height, k.request.format.height);
    assert.equal(S.currentErrors(t)[0].message, k.expected.errors[0].message);
    for (const h of k.expected.hints.filter((x) => /^option\./.test(x.code))) assert.ok(t.changes.some((c) => c.backend && c.code === h.code), h.code);
    for (const [g, v] of Object.entries(k.expected.configuration.options)) assert.equal(t.config.options[g], v, `normalisiert: ${g}`);
});

test('Preismatrix-Klick wählt Menge und Lieferzeit; Lieferzeit nur aus der Gruppe', () => {
    let s = S.createState(alu);
    const mat = S.materialById(alu, s.config.materialId);
    const other = S.allowedValues(S.deliveryGroup(alu), mat).find((v) => v.technicalName !== s.config.deliveryValue);
    const q = alu.quantitySteps.find((x) => x !== s.config.perMotif);
    s = S.apply(s, { type: 'matrix', quantity: q, delivery: other.technicalName });
    assert.equal(s.config.perMotif, q);
    assert.equal(s.config.deliveryValue, other.technicalName);
    assert.equal(S.apply(s, { type: 'delivery', value: 'gibts-nicht' }), s);
});

test('Darstellung umschalten behält die Auswahl', () => {
    let s = S.createState(alu, { initial: cases['alu-comdatek-353'].request });
    const before = S.configKey(S.toConfiguration(s));
    s = S.apply(s, { type: 'layout', value: 'guided' });
    assert.equal(s.layout, 'guided');
    assert.equal(S.configKey(S.toConfiguration(s)), before);
    s = S.apply(s, { type: 'layout', value: 'compact' });
    assert.equal(S.configKey(S.toConfiguration(s)), before);
});

test('Umschalten gesperrt, wenn allowLayoutSwitch=false', () => {
    const data = loadTestData('follow-set');
    let s = S.createState(data, { layout: 'compact' });
    assert.equal(s.layout, 'guided');
    s = S.apply(s, { type: 'layout', value: 'compact' });
    assert.equal(s.layout, 'guided');
});

test('URL-Hash: Konfiguration teilen und wiederherstellen', () => {
    let s = S.createState(alu, { initial: cases['alu-comdatek-353'].request });
    s = S.apply(s, { type: 'layout', value: 'guided' });
    s = S.apply(s, { type: 'step', key: 'quantity' });
    const hash = S.encodeHash(s);
    const req = cases['alu-comdatek-353'].request;
    const m = S.materialById(alu, req.materialId).technicalName;
    assert.ok(hash.startsWith(`#lm?m=${m}&w=${req.format.width}&h=${req.format.height}&mo=${req.motifs}&pm=${req.perMotif}`), hash);
    const parsed = S.decodeHash(alu, hash);
    const back = S.createState(alu, { initial: parsed.config, layout: parsed.layout, step: parsed.step });
    assert.equal(S.configKey(S.toConfiguration(back)), S.configKey(S.toConfiguration(s)));
    assert.equal(back.layout, 'guided');
    assert.equal(back.step, 'delivery', 'alter Hash-Schritt quantity wird zu delivery');
    assert.equal(S.decodeHash(alu, '#reviews'), null, 'fremde Anker bleiben unberührt');
    const junk = S.decodeHash(alu, '#lm?m=unbekannt&w=abc&o.farbigkeit=xx');
    const junkState = S.createState(alu, { initial: junk.config });
    assert.equal(junkState.config.materialId, alu.defaults.materialId);
    assert.equal(junkState.config.format.width, alu.defaults.format.width);
    assert.equal(junkState.config.options.farbigkeit, S.defaultValue(alu, 'farbigkeit', S.materialById(alu, alu.defaults.materialId)));
});

test('Geführte Schritte folgen den aktiven Gruppen (Optionssets)', () => {
    const keys = (s) => S.guidedSteps(alu, s).map((x) => x.key);
    const expected = (s) => ['material', 'format', ...S.optionGroups(alu, s).map((g) => `group:${g.technicalName}`), 'delivery'];
    let s = S.createState(alu);
    assert.deepEqual(keys(s), expected(s));
    s = S.apply(s, { type: 'material', id: ACRYL });
    assert.deepEqual(keys(s), expected(s));
    assert.equal(S.nextStepKey(alu, { ...s, step: 'material' }), 'format');
    assert.equal(S.nextStepKey(alu, { ...s, step: 'quantity' }), 'delivery', 'alter Schlüssel quantity = Lieferzeit-Schritt');
    assert.equal(S.nextStepKey(alu, { ...s, step: 'format' }), `group:${S.optionGroups(alu, s)[0].technicalName}`, 'nach Format & Stückzahl kommen die Optionen');
});

test('Folge-Sets von Werten, Start-Set, ausgeblendete und optionale Gruppen, Festformat', () => {
    const data = loadTestData('follow-set');
    let s = S.createState(data);
    assert.deepEqual(S.activeGroupNames(data, s.config), ['format', 'qualitaet', 'rand']);
    assert.deepEqual(S.optionGroups(data, s).map((g) => g.technicalName), ['rand'], 'hidden und Format nicht bei den Optionen');
    assert.equal(S.formatGroup(data, s).technicalName, 'format');
    assert.equal(S.toConfiguration(s).options.qualitaet, 'standard', 'hidden-Wert geht mit');
    s = S.apply(s, { type: 'option', group: 'rand', value: 'saum' });
    assert.deepEqual(S.activeGroupNames(data, s.config), ['format', 'qualitaet', 'rand', 'oesen', 'hohlsaum']);
    assert.equal(s.config.options.oesen, 'keine');
    assert.equal(s.config.options.hohlsaum, undefined, 'optionale kostenpflichtige Gruppe nicht vorausgewählt');
    s = S.apply(s, { type: 'option', group: 'oesen', value: '50cm' });
    s = S.apply(s, { type: 'option', group: 'rand', value: 'schnitt' });
    assert.equal(s.config.options.oesen, undefined);
    s = S.apply(s, { type: 'option', group: 'rand', value: 'saum' });
    assert.equal(s.config.options.oesen, '50cm', 'frühere Wahl im Folge-Set wiederhergestellt');
    // Festformat ↔ freie Eingabe
    s = S.apply(s, { type: 'formatValue', group: 'format', value: '2000x1000' });
    assert.deepEqual(s.config.format, { width: 2000, height: 1000 });
    assert.equal(S.toConfiguration(s).format.formatValueId, '0194e1a00000700080000000000f0f02', 'Festformat mit id → formatValueId');
    s = S.apply(s, { type: 'format', width: 1234 });
    assert.equal(s.config.options.format, 'frei');
    assert.equal(S.toConfiguration(s).format.formatValueId, undefined, 'freies Format ohne formatValueId');
    s = S.apply(s, { type: 'format', width: 1000, height: 500 });
    assert.equal(s.config.options.format, '1000x500');
    // Drehen gesperrt (allowRotation=false), Mengengrenzen mit fix
    assert.equal(S.apply(s, { type: 'rotate' }), s);
    s = S.apply(s, { type: 'motifs', value: 9 });
    const motErr = S.currentErrors(s).find((e) => e.code === 'quantity.motifs_max');
    assert.deepEqual(motErr.fix, { motifs: 5 });
});

test('Vorbelegung je Material (günstigster Wert, materials[].defaults) gilt beim Materialwechsel vor defaults.options', () => {
    const data = structuredClone(alu);
    const acryl = S.materialById(data, ACRYL);
    const aluM = S.materialById(data, ALU);
    const far = S.getGroup(data, 'farbigkeit');
    const only = exclusiveValue(data, 'farbigkeit', ALU, ACRYL);
    // Acryl: ein erlaubter Wert, der nicht die allgemeine Vorbelegung ist
    const acrylPick = S.allowedValues(far, acryl).map((v) => v.technicalName).find((v) => v !== data.defaults.options.farbigkeit);
    acryl.defaults = { ...(acryl.defaults || {}), farbigkeit: acrylPick };
    // Alu: eine Gruppe, deren Vorbelegung des Materials von der allgemeinen abweicht
    const aluGroup = S.activeGroupNames(data, { ...START.request, options: {} }).find((n) => n !== 'farbigkeit' && S.allowedValues(S.getGroup(data, n), aluM).length > 1);
    const aluPick = S.allowedValues(S.getGroup(data, aluGroup), aluM).map((v) => v.technicalName).find((v) => v !== data.defaults.options[aluGroup]);
    aluM.defaults = { ...(aluM.defaults || {}), [aluGroup]: aluPick };
    let s = S.createState(data, { initial: { ...START.request, options: { ...START.request.options, farbigkeit: only.technicalName } } });
    s = S.apply(s, { type: 'material', id: ACRYL });
    assert.equal(s.config.options.farbigkeit, acrylPick, `${only.technicalName} bei Acryl nicht erlaubt → Vorbelegung des Materials`);
    // neue Gruppen bei Acryl bekommen die Vorbelegung des Materials
    const added = S.activeGroupNames(data, s.config).filter((n) => !S.activeGroupNames(data, { ...s.config, materialId: ALU }).includes(n));
    for (const n of added) assert.equal(s.config.options[n] ?? null, S.defaultValue(data, n, acryl), `neue Gruppe ${n}`);
    // ungültiger Eintrag in materials[].defaults wird ignoriert
    acryl.defaults = { farbigkeit: only.technicalName };
    const general = data.defaults.options.farbigkeit;
    const fallback = S.allowedValues(far, acryl).some((v) => v.technicalName === general) ? general : S.allowedValues(far, acryl)[0].technicalName;
    assert.equal(S.defaultValue(data, 'farbigkeit', acryl), fallback, 'nicht erlaubter Wert → allgemeine Vorbelegung');
    // Startzustand: gesetzte Werte bleiben, fehlende bekommen die Vorbelegung des Materials
    const fresh = S.createState(data, { initial: { ...START.request, options: {} } });
    assert.equal(fresh.config.options[aluGroup], aluPick);
    // Link ohne Angabe einer Gruppe: ebenfalls Vorbelegung des Materials
    const f = START.request.format;
    const parsed = S.decodeHash(data, `#lm?m=${aluM.technicalName}&w=${f.width}&h=${f.height}&mo=1&pm=1&o.farbigkeit=${only.technicalName}`);
    const fromLink = S.createState(data, { initial: parsed.config });
    assert.equal(fromLink.config.options[aluGroup], aluPick);
    assert.equal(fromLink.config.options.farbigkeit, only.technicalName, 'Angabe im Link bleibt');
});

test('Standardwerte: optionale Gruppen ohne Vorbelegung bleiben leer; ungültige Eingaben werden zu ganzen Zahlen ≥ 1', () => {
    const data = loadTestData('follow-set');
    const material = data.materials[0];
    assert.equal(S.defaultValue(data, 'hohlsaum', material), null);
    let s = S.createState(alu);
    s = S.apply(s, { type: 'format', width: '-5', height: 'abc' });
    assert.deepEqual(s.config.format, { width: 1, height: 1 });
    s = S.apply(s, { type: 'perMotif', value: '12.6' });
    assert.equal(s.config.perMotif, 13);
});

test('Start-Set je Material: materials[].calculation.optionSet vor startSet; Material mit eigenem Set und Kalkulation mit Set', () => {
    const data = {
        productId: '0194e1a00000700080000000000000a9',
        startSet: 'alt',
        defaults: { options: {} },
        sets: { alt: ['a'], kalkX: ['k'], kalkY: ['y'], matSet: ['m'] },
        groups: ['a', 'k', 'y', 'm'].map((n) => ({ technicalName: n, name: n, type: 'standard', required: true, values: [{ technicalName: `${n}1`, name: `${n}1` }] })),
        materials: [
            { id: 'x', technicalName: 'x', calculation: { technicalName: 'X', optionSet: 'kalkX' }, optionSet: 'matSet' },
            { id: 'y', technicalName: 'y', calculation: { technicalName: 'Y', optionSet: 'kalkY' }, optionSet: null },
            { id: 'n', technicalName: 'n', calculation: { technicalName: 'N', optionSet: null }, optionSet: 'matSet' },
            { id: 'o', technicalName: 'o', calculation: { technicalName: 'O' }, optionSet: 'matSet' },
        ],
    };
    const groups = (id) => S.activeGroupNames(data, { materialId: id, options: {} });
    assert.deepEqual(groups('x'), ['k', 'm'], 'Kalkulations-Set, dann eigenes Set des Materials – nicht das globale startSet');
    assert.deepEqual(groups('y'), ['y'], 'andere Kalkulation, anderes Start-Set');
    assert.deepEqual(groups('n'), ['m'], 'ausdrücklich null: kein Start-Set, auch nicht startSet');
    assert.deepEqual(groups('o'), ['a', 'm'], 'Feld fehlt (ältere Antwort) → startSet');
});
