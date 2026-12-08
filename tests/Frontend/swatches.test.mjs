// Farbfelder und freie Eingabe (Vertrag 08.12.2026, README „Farbfelder und freie Eingabe – swatches, input“, M31-1 Punkt 3):
// Farbfelder als Radiogruppe mit Name und Nummer, Suche bei vielen Farben, Textfeld zum gewählten Wert (Sonderfarbe),
// configuration.inputs, Fehler option.input_required/option.input_invalid am Feld, Zusammenfassung, Link, Warenkorb.
// Gegen die Beispielfälle folienplott-sonderfarbe-ohne-eingabe / -mit-eingabe und fixtures/configurator/folienplott.json.
import { test } from 'node:test';
import assert from 'node:assert/strict';
import { join } from 'node:path';
import { loadCases, loadConfigurators, makeCtx, NOW, readSource, SRC, textOf } from './helpers.mjs';
import { createDocument } from './mini-dom.mjs';

const S = await import(join(SRC, 'state.js'));
const R = await import(join(SRC, 'render.js'));
const { FixtureClient } = await import(join(SRC, 'api-client.js'));
const { MensuraController } = await import(join(SRC, 'controller.js'));
const { redrawKeepingFocus } = await import(join(SRC, 'redraw.js'));
const { tilesAutoNext } = await import(join(SRC, 'mount.js'));
const { repeatField } = await import(join(SRC, 'render-repeat.js'));

const plott = loadConfigurators().find((c) => c.name === 'folienplott').data;
const cases = loadCases();
const OHNE = cases.find((c) => c.name === 'folienplott-sonderfarbe-ohne-eingabe');
const MIT = cases.find((c) => c.name === 'folienplott-sonderfarbe-mit-eingabe');
const ctx = await makeCtx('de-DE');
const ctxEn = await makeCtx('en-GB');
const G = 'folienfarbe';
const STEPS = { compact: 'material', simple: 'options', guided: `group:${G}`, tiles: `group:${G}` };
const inputId = `${ctx.uid}-in-${G}`;
const inputTag = (html) => html.match(new RegExp(`<input id="${inputId}"[^>]*>`))?.[0] || '';
const radios = (html) => [...html.matchAll(/<input type="radio" class="lm-sw__input"[^>]*>/g)].map((m) => m[0]);

async function controller(initial, layout = 'compact', data = plott) {
    const client = new FixtureClient({ configurators: [data], cases, now: () => NOW });
    const c = new MensuraController({ data, client, debounceMs: 0, typingDebounceMs: 0, initial, layout, layoutForced: true });
    await c.calculateNow();
    return { c, client };
}

/** Folienplott mit vielen Farben (wie Oracal 751C), damit die Suche erscheint */
function manyColors() {
    const data = structuredClone(plott);
    const g = data.groups.find((x) => x.technicalName === G);
    const extra = Array.from({ length: 12 }, (_, i) => ({ technicalName: `farbe-${i}`, name: `Farbe ${i}`, color: '#336699', code: `751-${String(100 + i)}` }));
    g.values = [...g.values.slice(0, -1), ...extra, g.values[g.values.length - 1]];
    return data;
}

test('Vertrag: Beispielfälle und Konfigurator Folienplott mit Farbfeldern und Eingabe an „Sonderfarbe“', () => {
    assert.ok(OHNE && MIT, 'Beispielfälle');
    const g = S.getGroup(plott, G);
    assert.equal(g.displayType, 'swatches');
    assert.ok(S.isSwatchGroup(g));
    assert.equal(S.findValue(g, 'weiss').color, '#ffffff');
    assert.equal(S.findValue(g, 'weiss').code, '751-010');
    const sonder = S.findValue(g, 'sonderfarbe');
    assert.equal(sonder.input.label, 'Farbnummer');
    assert.equal(sonder.input.required, true);
    assert.equal(MIT.expected.price.total, 51);
});

test('Zustand: inputs nur zum gewählten Wert mit input, getrimmt, ohne leere; Wechsel des Werts behält den Text', () => {
    let s = S.createState(plott, { initial: MIT.request });
    assert.deepEqual(S.toConfiguration(s).inputs, { [G]: '751-031' });
    s = S.apply(s, { type: 'input', group: G, value: '  RAL 3020  ' });
    assert.deepEqual(S.toConfiguration(s).inputs, { [G]: 'RAL 3020' }, 'Rand entfernt wie im Backend');
    s = S.apply(s, { type: 'option', group: G, value: 'weiss' });
    assert.equal(S.toConfiguration(s).inputs, undefined, 'Weiß hat keine Eingabe → inputs fehlt');
    assert.equal(S.inputSpec(plott, s.config, G), null);
    s = S.apply(s, { type: 'option', group: G, value: 'sonderfarbe' });
    assert.deepEqual(S.toConfiguration(s).inputs, { [G]: 'RAL 3020' }, 'zurück: Text wieder da');
    s = S.apply(s, { type: 'input', group: G, value: '   ' });
    assert.equal(S.toConfiguration(s).inputs, undefined, 'nur Leerzeichen = leer');
    assert.equal(S.apply(s, { type: 'input', group: 'gibtsnicht', value: 'x' }), s, 'unbekannte Gruppe ignoriert');
    assert.ok(S.CONFIG_ACTIONS.has('input'), 'Eingabe wird (entprellt) geprüft');
    // unbekannte Gruppen in einer Teil-Konfiguration fallen still weg (wie im Backend)
    const fremd = S.createState(plott, { initial: { ...MIT.request, inputs: { [G]: '751-031', fremd: 'x', kaputt: { a: 1 } } } });
    assert.deepEqual(S.toConfiguration(fremd).inputs, { [G]: '751-031' });
});

test('Prüfung lokal wie im Backend: Pflicht, Länge (Zeichen), Muster (ganzer Text), Steuerzeichen', () => {
    const spec = { required: true, maxLength: 5, pattern: '[0-9]{3}-[0-9]{3}' };
    assert.equal(S.inputProblem(spec, ''), 'option.input_required');
    assert.equal(S.inputProblem({ required: false }, ''), null);
    assert.equal(S.inputProblem({ maxLength: 3 }, 'äöü'), null, 'Zeichen, nicht Bytes');
    assert.equal(S.inputProblem({ maxLength: 3 }, 'äöüß'), 'option.input_invalid');
    assert.equal(S.inputProblem({ pattern: '[0-9]{3}-[0-9]{3}' }, '751-031'), null);
    assert.equal(S.inputProblem({ pattern: '[0-9]{3}-[0-9]{3}' }, 'x751-031'), 'option.input_invalid', 'ganzer Text');
    assert.equal(S.inputProblem({ pattern: '[0-9]{3}' }, '1234'), 'option.input_invalid');
    assert.equal(S.inputProblem({}, 'a\tb'), 'option.input_invalid');
    assert.equal(S.inputProblem({ pattern: '(' }, 'x'), null, 'unbekanntes Muster: Backend entscheidet');
    const errs = S.localErrors(plott, S.createState(plott, { initial: OHNE.request }).config);
    assert.deepEqual(errs.map((e) => [e.code, e.field]), [['option.input_required', `inputs.${G}`]]);
});

test('Beispielfälle: ohne Eingabe Fehler am Feld und kein Warenkorb, mit Eingabe gültig zum gleichen Preis', async () => {
    const { c } = await controller(OHNE.request);
    assert.equal(S.isFresh(c.state), true);
    assert.deepEqual(S.currentErrors(c.state).map((e) => e.field), [`inputs.${G}`]);
    assert.equal(S.canOrder(c.state), false);
    let html = R.renderConfigurator(ctx, c.state);
    const field = html.match(new RegExp(`<div class="lm-field lm-field--input[^"]*" data-lm-input="${G}">[\\s\\S]*?</div>`))?.[0] || '';
    assert.match(field, /is-bad/);
    assert.match(textOf(field), /Sonderfarbe: Bitte „Farbnummer“ angeben/, 'Text des Backends am Feld');
    assert.match(inputTag(html), /aria-invalid="true"/);
    assert.match(inputTag(html), new RegExp(`aria-describedby="${inputId}-msg"`));
    assert.match(html, new RegExp(`<ul class="lm-msgs lm-msgs--error[^"]*" id="${inputId}-msg">`));
    assert.match(html, /data-lm-action="cart" disabled/);

    // Tippen: Meldung erst nach dem Verlassen, dann gültig und gleicher Preis wie ohne Eingabe (Preis hängt nie vom Text ab)
    c.dispatch({ type: 'editing', field: `inputs.${G}` }, { render: false });
    c.dispatch({ type: 'input', group: G, value: '751-031' }, { typing: true });
    assert.equal(S.currentErrors(c.state).some((e) => e.field === `inputs.${G}`), false, 'beim Tippen keine Meldung am Feld');
    c.dispatch({ type: 'editing', field: null });
    await c.calculateNow();
    assert.equal(S.canOrder(c.state), true);
    assert.equal(c.state.result.price.total, MIT.expected.price.total);
    html = R.renderConfigurator(ctx, c.state);
    assert.doesNotMatch(inputTag(html), /aria-invalid/);
    assert.match(inputTag(html), /value="751-031"/);
    const res = await c.addToCart();
    assert.equal(res.ok, true);
});

test('Testmodus-Client: ungültige Eingabe → option.input_invalid, nicht in der normalisierten Konfiguration', async () => {
    const data = structuredClone(plott);
    S.findValue(data.groups.find((g) => g.technicalName === G), 'sonderfarbe').input.pattern = '[0-9]{3}-[0-9]{3}';
    const client = new FixtureClient({ configurators: [data], cases, now: () => NOW });
    const bad = await client.calculate({ ...MIT.request, inputs: { [G]: 'RAL 3020' } });
    assert.deepEqual(bad.errors.map((e) => [e.code, e.field]), [['option.input_invalid', `inputs.${G}`]]);
    assert.equal(bad.configuration.inputs, undefined);
    const good = await client.calculate({ ...MIT.request, inputs: { [G]: '123-456' } });
    assert.deepEqual(good.configuration.inputs, { [G]: '123-456' });
    assert.equal(good.errors.length, 0);
});

test('Farbfelder in allen Darstellungen: Radiogruppe mit Name und Nummer, Auswahl gesetzt, Eingabe nur bei Sonderfarbe', async () => {
    for (const layout of S.LAYOUTS) {
        const { c } = await controller(MIT.request, layout);
        const state = { ...c.state, step: STEPS[layout] };
        const html = R.renderConfigurator(ctx, state);
        const list = radios(html);
        assert.equal(list.length, 5, `${layout}: 5 Farbfelder`);
        const names = new Set(list.map((r) => r.match(/name="([^"]+)"/)[1]));
        assert.equal(names.size, 1, `${layout}: eine Radiogruppe`);
        assert.ok(list.every((r) => /data-lm-field="option"/.test(r) && new RegExp(`data-lm-group="${G}"`).test(r)), layout);
        assert.equal(list.filter((r) => / checked/.test(r)).length, 1, `${layout}: genau eins gewählt`);
        assert.match(list.find((r) => / checked/.test(r)), /value="sonderfarbe"/);
        // Name und Nummer stehen im Label (zugänglicher Name, nicht nur Farbe)
        const weiss = html.match(/<label class="lm-sw[^"]*" for="[^"]*-weiss">[\s\S]*?<\/label>/)?.[0] || '';
        assert.match(textOf(weiss), /Weiß\s+751-010/, `${layout}: Name und Nummer`);
        assert.match(weiss, /style="--lm-sw: #ffffff"/);
        assert.match(weiss, /aria-hidden="true"/, 'Farbfläche ist Schmuck');
        assert.doesNotMatch(html, new RegExp(`<select[^>]*data-lm-group="${G}"`), `${layout}: keine Auswahlliste`);
        // Name der Gruppe: Legende (kompakt, einfach) bzw. role=radiogroup mit aria-label (geführt, Kacheln)
        if (layout === 'guided' || layout === 'tiles') assert.match(html, /<div class="lm-swatches" data-lm-swatches="folienfarbe" role="radiogroup" aria-label="Folienfarbe">/, layout);
        else assert.match(html, /<fieldset class="lm-field lm-field--swatches[^"]*"[^>]*><legend class="form-label">Folienfarbe/, layout);
        // Eingabefeld zum gewählten Wert
        const tag = inputTag(html);
        assert.ok(tag, `${layout}: Eingabefeld`);
        assert.match(tag, /data-lm-field="optionInput"/);
        assert.match(tag, /maxlength="30"/);
        assert.match(tag, /placeholder="z\. B\. 751-031 oder RAL 3020"/);
        assert.match(tag, /aria-required="true"/);
        assert.match(html, new RegExp(`<label class="form-label" for="${inputId}">Farbnummer`), `${layout}: Beschriftung`);
        // Weiß gewählt: keine Eingabe
        const weissState = S.apply(state, { type: 'option', group: G, value: 'weiss' });
        assert.equal(inputTag(R.renderConfigurator(ctx, weissState)), '', `${layout}: ohne input kein Feld`);
    }
});

test('Darstellungen: Fehler zur Eingabe sperren „Weiter“ (geführt, Kacheln) und halten den Schritt offen (einfach, Kacheln)', async () => {
    const { c } = await controller(OHNE.request, 'guided');
    const guided = R.renderGuided(ctx, { ...c.state, step: `group:${G}` });
    assert.match(guided, /data-lm-action="next" disabled/);
    const tiles = R.renderTiles(ctx, { ...c.state, layout: 'tiles', step: 'done' });
    assert.match(tiles, new RegExp(`<section class="lm-t is-open[^"]*is-bad[^"]*" data-lm-section="group:${G}"`), 'Kacheln: Schritt mit Fehler offen');
    const tilesStep = R.renderTiles(ctx, { ...c.state, layout: 'tiles', step: `group:${G}` });
    assert.match(tilesStep, new RegExp(`data-lm-action="tilesNext" disabled`));
    const simple = R.renderSimple(ctx, { ...c.state, layout: 'simple', step: 'done' });
    assert.match(simple, /<section class="lm-s is-open[^"]*is-bad[^"]*" data-lm-section="options"/);
    // nach Wahl eines Werts mit Eingabe nicht automatisch weiter (Textfeld folgt)
    assert.equal(tilesAutoNext(plott, G, 'sonderfarbe'), false);
    assert.equal(tilesAutoNext(plott, G, 'weiss'), true);
    assert.match(readSource('src/Resources/app/storefront/src/ld-mensura-configurator/mount.js'), /goNext\(\{ auto: true \}\)/);
    // eine Gruppe mit nur einem Wert mit Eingabe wird gefragt, nicht übersprungen
    const one = structuredClone(plott);
    const g = one.groups.find((x) => x.technicalName === G);
    g.values = g.values.filter((v) => v.technicalName === 'sonderfarbe');
    assert.equal(S.tilesAutoGroup(one, S.createState(one), g), false);
});

test('Zusammenfassung, einfach und Kacheln zeigen Farbe mit Nummer bzw. die Eingabe', async () => {
    const { c } = await controller(MIT.request);
    assert.match(textOf(R.renderSummary(ctx, c.state)), /Folienfarbe\s+Sonderfarbe · Farbnummer: 751-031/);
    const simple = R.renderSimple(ctx, { ...c.state, layout: 'simple', step: 'done' });
    assert.match(textOf(simple), /Sonderfarbe · Farbnummer: 751-031/);
    const tiles = R.renderTiles(ctx, { ...c.state, layout: 'tiles', step: 'done' });
    assert.match(textOf(tiles), /Folienfarbe: Sonderfarbe · Farbnummer: 751-031/);
    const weiss = S.apply(c.state, { type: 'option', group: G, value: 'weiss' });
    assert.match(textOf(R.renderSummary(ctx, weiss)), /Folienfarbe\s+Weiß \(751-010\)/);
});

test('Suche bei vielen Farben: Name oder Nummer (ohne Bindestrich), gewählte Farbe bleibt, leerer Treffer mit Hinweis', () => {
    const data = manyColors();
    let s = S.createState(data, { initial: { ...MIT.request, options: { [G]: 'schwarz' } } });
    let html = R.renderCompact(ctx, s);
    assert.match(html, /data-lm-field="swatchSearch"/);
    assert.match(html, /class="lm-swatches is-long"/);
    assert.equal(radios(html).length, 17);
    assert.match(textOf(html), /17 von 17 Farben/);
    s = S.apply(s, { type: 'swatchSearch', group: G, value: '751 105' });
    assert.equal(S.CONFIG_ACTIONS.has('swatchSearch'), false, 'Suche rechnet nicht');
    html = R.renderCompact(ctx, s);
    const values = radios(html).map((r) => r.match(/value="([^"]*)"/)[1]);
    assert.deepEqual(values, ['schwarz', 'farbe-5'], 'Treffer plus gewählte Farbe');
    assert.match(html, /value="751 105"/, 'Suchtext steht im Feld');
    s = S.apply(s, { type: 'swatchSearch', group: G, value: 'gibt es nicht' });
    html = R.renderCompact(ctx, s);
    assert.deepEqual(radios(html).map((r) => r.match(/value="([^"]*)"/)[1]), ['schwarz']);
    assert.match(textOf(html), /Keine Farbe gefunden/);
    assert.match(textOf(html), /1 von 17 Farben/);
    assert.equal(R.swatchMatches({ name: 'Signalrot', code: '751-031' }, 'signal'), true);
    assert.equal(R.swatchMatches({ name: 'Signalrot', code: '751-031' }, '751031'), true);
    // wenige Farben (Fixture): keine Suche
    assert.doesNotMatch(R.renderCompact(ctx, S.createState(plott)), /data-lm-field="swatchSearch"/);
});

test('Tippen in die Eingabe: Feld, Wert und Cursor bleiben beim Neuzeichnen erhalten', async () => {
    const doc = createDocument({ moveBefore: true });
    const app = doc.createElement('div');
    doc.body.append(app);
    const { c } = await controller(OHNE.request);
    app.innerHTML = R.renderConfigurator(ctx, c.state);
    const el = app.getElementById(inputId);
    el.focus();
    el.value = '751-0';
    c.dispatch({ type: 'editing', field: S.fieldPathOf('optionInput', G) }, { render: false });
    c.dispatch({ type: 'input', group: G, value: el.value }, { typing: true });
    await c.idle();
    const kept = redrawKeepingFocus(app, R.renderConfigurator(ctx, c.state), { doc, keepValue: true });
    assert.equal(kept, el, 'dasselbe Element');
    assert.equal(doc.activeElement, el);
    assert.equal(el.value, '751-0');
    assert.equal(S.fieldPathOf('optionInput', G), `inputs.${G}`);
    assert.equal(R.fieldIdForPath(ctx, `inputs.${G}`), inputId, 'Fix-/Fokus-Ziel zum Fehlerfeld');
});

test('Link (URL-Hash) trägt die Eingabe: i.<gruppe>=…; Wiederherstellen setzt sie wieder', () => {
    const s = S.createState(plott, { initial: MIT.request });
    const hash = S.encodeHash(s);
    assert.match(hash, /i\.folienfarbe=751-031/);
    const back = S.decodeHash(plott, hash);
    const restored = S.apply(S.createState(plott), { type: 'restore', config: back.config });
    assert.deepEqual(S.toConfiguration(restored).inputs, { [G]: '751-031' });
    const weiss = S.apply(s, { type: 'option', group: G, value: 'weiss' });
    assert.doesNotMatch(S.encodeHash(weiss), /i\./, 'ohne Eingabefeld nichts im Link');
});

test('Texte de-DE/en-GB für lokale Meldungen, Suche und Pflicht-Kennzeichen', async () => {
    const s = S.createState(plott, { initial: OHNE.request });
    const de = R.renderCompact(ctx, s);
    assert.match(textOf(de), /Sonderfarbe: Bitte „Farbnummer“ angeben\./);
    assert.match(textOf(de), /\(Pflichtfeld\)/);
    const en = R.renderCompact(ctxEn, s);
    assert.match(textOf(en), /Sonderfarbe: Please enter “Farbnummer”\./);
    assert.match(textOf(en), /\(required\)/);
    const tooLong = S.apply(s, { type: 'input', group: G, value: 'x'.repeat(31) });
    assert.match(textOf(R.renderCompact(ctx, tooLong)), /höchstens 30 Zeichen/);
    assert.match(textOf(R.renderCompact(ctxEn, S.apply(S.createState(manyColors()), { type: 'swatchSearch', group: G, value: '' }))), /17 of 17 colours/);
});

test('Wiederholauftrag: Einstellungen der früheren Position zeigen die Eingabe', () => {
    const entry = { lineItemId: '0193f0c1a2b34c5d8e9f0a1b2c3d4e5f', orderNumber: '10400', position: 1, orderDate: '2026-12-01', productName: 'Folienplott', material: { name: 'Oracal 751C' }, format: { width: 1000, height: 500 },
        options: [{ group: G, groupName: 'Folienfarbe', value: 'sonderfarbe', valueName: 'Sonderfarbe', input: '751-031' }] };
    const s = S.createState(plott, { initial: { ...MIT.request, repeatOf: { lineItemId: entry.lineItemId, orderNumber: '10400', position: 1 } } });
    const state = { ...s, repeat: { ...s.repeat, enabled: true, positions: [entry], total: 1, page: 1 } };
    assert.match(textOf(repeatField(ctx, state, { help: R.helpIcon })), /Folienfarbe Sonderfarbe: 751-031/);
});

test('Warenkorb (Twig): Eingabe an der Position, im Vergleichsschlüssel und im Link zum Bearbeiten', () => {
    const product = readSource('src/Resources/views/storefront/component/line-item/type/product.html.twig');
    assert.match(product, /\{\{ option\.valueName \}\}\{% if option\.input \?\? false %\}: <span class="lm-line-input">\{\{ option\.input \}\}<\/span>\{% endif %\}/);
    assert.match(product, /\{% for group, text in lmCfg\.inputs \?\? \{\} %\}\s*\{% set lmHash = lmHash ~ '&i\.' ~ group\|url_encode ~ '=' ~ text\|url_encode %\}/);
    const key = readSource('src/Resources/views/storefront/component/ld-mensura/line-item-key.html.twig');
    assert.match(key, /cfg\.inputs/);
    assert.match(key, /'i\.' ~ k/);
});

test('Stile: Farbfelder mobil zweispaltig, Fokusrahmen am Feld, gewählt nicht nur über Farbe', () => {
    const scss = readSource('src/Resources/app/storefront/src/scss/base.scss');
    assert.match(scss, /\.lm-sw:has\(\.lm-sw__input:focus-visible\) \{ outline/);
    assert.match(scss, /\.lm-sw\.is-on \{[^}]*border-color/);
    assert.match(scss, /\.lm-sw\.is-on \.lm-sw__chip::after/);
    assert.match(scss, /@container \(max-width: 480px\) \{\s*\.lm-swatches \{ grid-template-columns: repeat\(2, minmax\(0, 1fr\)\); \}/);
});
