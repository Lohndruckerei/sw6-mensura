// Fokus beim Neuzeichnen: jedes fokussierbare Element hat eine stabile Kennung (id oder data-lm-focus-key); nach einem
// Ergebnis liegt der Fokus am selben logischen Element, ein verschwundenes Element fällt nie auf BODY zurück.
import { test } from 'node:test';
import assert from 'node:assert/strict';
import { join } from 'node:path';
import { loadCases, loadConfigurators, makeCtx, NOW, SRC } from './helpers.mjs';
import { createDocument, parse } from './mini-dom.mjs';

const S = await import(join(SRC, 'state.js'));
const R = await import(join(SRC, 'render.js'));
const { FixtureClient } = await import(join(SRC, 'api-client.js'));
const { MensuraController } = await import(join(SRC, 'controller.js'));
const { redrawKeepingFocus, isFocusable, focusKeyOf } = await import(join(SRC, 'redraw.js'));

const loaded = loadConfigurators();
const configurators = loaded.map((c) => c.data);
const alu = loaded.find((c) => c.name === 'aluverbund').data;
const cases = loadCases();
const client = () => new FixtureClient({ configurators, cases, now: () => NOW });
const ctx = await makeCtx();

/** fokussierbare Elemente eines HTML-Stücks: [Element, Kennung] */
function focusables(html) {
    const doc = createDocument();
    return parse(doc, html).querySelectorAll('*').filter(isFocusable);
}

function assertKeys(html, label) {
    const seen = new Map();
    for (const el of focusables(html)) {
        const key = focusKeyOf(el);
        assert.ok(key, `${label}: <${el.tagName.toLowerCase()} class="${el.getAttribute('class') || ''}" data-lm-action="${el.getAttribute('data-lm-action') || ''}"> ohne id/data-lm-focus-key`);
        assert.ok(!seen.has(key), `${label}: Kennung doppelt: ${key}`);
        seen.set(key, el);
    }
    return seen;
}

test('jedes fokussierbare Element hat eine eindeutige Kennung – alle Fixtures, beide Darstellungen, alle Schritte, mit Fehlern und Hinweisen', async () => {
    let checked = 0;
    for (const data of configurators) {
        for (const layout of ['compact', 'guided']) {
            const c = new MensuraController({ data, client: client(), debounceMs: 0, typingDebounceMs: 0, layout, layoutForced: true });
            await c.calculateNow();
            const states = [];
            if (layout === 'guided') for (const s of S.guidedSteps(data, c.state)) states.push({ ...c.state, step: s.key });
            else states.push(c.state);
            // Fehler mit Fix-Knopf am Feld und im Preis
            c.dispatch({ type: 'format', width: 1 }, { render: false });
            await c.idle();
            if (layout === 'guided') states.push({ ...c.state, step: 'format' }); else states.push(c.state);
            // Hinweis-Box (Materialwechsel)
            const other = data.materials.find((m) => m.id !== c.state.config.materialId);
            if (other) { c.dispatch({ type: 'material', id: other.id }, { render: false }); await c.idle(); states.push(c.state); }
            for (const st of states) {
                const keys = assertKeys(R.renderConfigurator(ctx, st), `${data.productId} ${layout} ${st.step}`);
                checked += keys.size;
            }
        }
    }
    assert.ok(checked > 100, `geprüft: ${checked}`);
});

/** Konfigurator im Test-DOM (wie mount.js); `focus(app)` setzt den Fokus, `act(c)` ändert den Zustand, dann Ergebnis + Neuzeichnen */
async function scenario({ layout = 'compact', step = null, focus, act, initial = null }) {
    const doc = createDocument({ moveBefore: true });
    const app = doc.createElement('div');
    doc.body.append(app);
    const c = new MensuraController({ data: alu, client: client(), debounceMs: 0, typingDebounceMs: 0, layout, step, initial });
    await c.calculateNow();
    const draw = () => redrawKeepingFocus(app, R.renderConfigurator(ctx, c.state), { doc, keepValue: Boolean(c.state.editing) });
    draw();
    const before = focus(app);
    assert.ok(before, 'Startelement gefunden');
    before.focus();
    assert.equal(doc.activeElement, before);
    const key = focusKeyOf(before);
    if (act) act(c);
    c.lastRequestKey = null; // immer neu rechnen → Ergebnis → Neuzeichnen
    await c.idle();
    draw();
    return { doc, app, c, key, before, after: doc.activeElement };
}

const byKey = (key) => (app) => app.querySelectorAll('*').find((el) => focusKeyOf(el) === key);
const byAction = (action, value) => (app) => app.querySelectorAll('*').find((el) => el.getAttribute('data-lm-action') === action && (value == null || el.getAttribute('data-lm-value') === value));

test('Hilfesymbol neben „Breite“ (Tab aus der Breite): nach Ergebnis + Neuzeichnen liegt der Fokus wieder dort', async () => {
    const { doc, key, before, after } = await scenario({ focus: byKey(`help:${ctx.uid}-width-h`), act: (c) => c.dispatch({ type: 'format', height: 500 }, { render: false }) });
    assert.notEqual(after, doc.body);
    assert.notEqual(after, before, 'neues Element (neu gezeichnet) …');
    assert.equal(focusKeyOf(after), key, '… aber dasselbe logische Element');
    assert.equal(after.getAttribute('role'), 'button');
    assert.equal(after.getAttribute('tabindex'), '0');
});

for (const [name, opts] of [
    ['Umschalter Darstellung', { focus: byKey('layout:compact') }],
    ['„Ändern“-Link in „Ihr Produkt“', { focus: (app) => app.querySelectorAll('*').find((el) => /^summary:/.test(el.getAttribute('data-lm-focus-key') || '')) }],
    ['Drehen-Knopf', { focus: byAction('rotate'), act: (c) => c.dispatch({ type: 'rotate' }, { render: false }) }],
    ['Auswahl Material', { focus: (app) => app.getElementById(`${ctx.uid}-material`) }],
    ['geführt: Schritt-Navigation', { layout: 'guided', step: 'format', focus: byKey('nav:material') }],
    ['geführt: Kachel', { layout: 'guided', step: 'material', focus: (app) => app.querySelectorAll('*').find((el) => el.getAttribute('data-lm-action') === 'material') }],
    ['geführt: Matrixzelle', { layout: 'guided', step: 'delivery', focus: (app) => app.querySelectorAll('*').find((el) => el.getAttribute('data-lm-action') === 'matrix') }],
    ['geführt: Zurück', { layout: 'guided', step: 'format', focus: byKey('guided:back') }],
]) {
    test(`Fokus bleibt am selben logischen Element: ${name}`, async () => {
        const { doc, key, after } = await scenario(opts);
        assert.notEqual(after, doc.body);
        assert.equal(focusKeyOf(after), key);
    });
}

test('Fix-Knopf verschwindet nach dem Klick → Fokus aufs zugehörige Feld, nicht BODY', async () => {
    const { doc, app, after, c } = await scenario({
        initial: { format: { width: 1, height: 400 } },
        focus: (a) => a.querySelectorAll('*').find((el) => el.getAttribute('data-lm-action') === 'fix' && /fix:field:format\.width_min/.test(el.getAttribute('data-lm-focus-key') || '')),
        act: (ctl) => ctl.dispatch({ type: 'fix', fix: { 'format.width': 100 } }, { render: false }),
    });
    assert.equal(c.state.config.format.width, 100);
    assert.ok(!app.querySelectorAll('*').some((el) => el.getAttribute('data-lm-action') === 'fix'), 'kein Fix-Knopf mehr');
    assert.notEqual(after, doc.body);
    assert.equal(after.id, `${ctx.uid}-width`, 'Fokus im Feld Breite');
});

test('Element verschwindet ohne Ablageort (z. B. „Weiter“ wird gesperrt) → Nachbar in Tab-Reihenfolge, nie BODY', async () => {
    const { doc, after, key } = await scenario({
        layout: 'guided', step: 'format',
        focus: byKey('guided:next'),
        act: (c) => c.dispatch({ type: 'format', width: 1 }, { render: false }),
    });
    assert.equal(key, 'guided:next');
    assert.notEqual(after, doc.body);
    assert.ok(isFocusable(after), `fokussierbares Element: ${focusKeyOf(after)}`);
});

test('geführt, automatisch weiter nach Kachelwahl: Fokus auf der Überschrift des neuen Schritts (tabindex -1, Ansage „Schritt n von m“), bleibt dort beim nächsten Ergebnis', async () => {
    const { focusStepTitle } = await import(join(SRC, 'redraw.js'));
    const doc = createDocument({ moveBefore: true });
    const app = doc.createElement('div');
    doc.body.append(app);
    const c = new MensuraController({ data: alu, client: client(), debounceMs: 0, typingDebounceMs: 0, layout: 'guided', step: 'material' });
    await c.calculateNow();
    const draw = () => redrawKeepingFocus(app, R.renderConfigurator(ctx, c.state), { doc });
    draw();
    const tile = app.querySelectorAll('*').find((el) => el.getAttribute('data-lm-action') === 'material');
    tile.focus();
    // wie mount.js: Kachel gewählt → nächster Schritt → Neuzeichnen → Überschrift fokussieren
    c.dispatch({ type: 'material', id: tile.getAttribute('data-lm-value') }, { render: false });
    c.dispatch({ type: 'step', key: S.nextStepKey(alu, c.state) }, { render: false });
    draw();
    const title = focusStepTitle(app, doc);
    assert.ok(title, 'Überschrift gefunden und fokussiert');
    assert.equal(doc.activeElement, title);
    assert.equal(title.tagName, 'H3');
    assert.equal(title.getAttribute('tabindex'), '-1', 'nicht in der Tab-Reihenfolge');
    assert.equal(title.getAttribute('data-lm-step-title'), 'format');
    const steps = S.guidedSteps(alu, c.state);
    assert.match(title.textContent, new RegExp(`^Schritt 2 von ${steps.length}: `), 'Ansage für Screenreader');
    assert.ok(!isFocusable(title), 'kein Tab-Stopp');
    // nächstes Ergebnis zeichnet neu: Fokus bleibt auf der Überschrift
    c.lastRequestKey = null;
    await c.idle();
    draw();
    assert.equal(doc.activeElement.getAttribute('data-lm-step-title'), 'format');
    // jede Schritt-Überschrift trägt die Ansage
    for (const s of steps) {
        const html = R.renderConfigurator(ctx, { ...c.state, step: s.key });
        assert.match(html, new RegExp(`<h3 class="lm-g-title" id="${ctx.uid}-step-title" tabindex="-1" data-lm-step-title="[^"]+"><span class="lm-sr">Schritt \\d+ von ${steps.length}: </span>`), s.key);
    }
});

test('nichts Passendes mehr da → Fokus auf den Konfigurator selbst (tabindex -1), nicht BODY', async () => {
    const doc = createDocument();
    const app = doc.createElement('div');
    doc.body.append(app);
    redrawKeepingFocus(app, '<button type="button" data-lm-focus-key="a">A</button>', { doc });
    app.querySelectorAll('*')[0].focus();
    redrawKeepingFocus(app, '<p>leer</p>', { doc });
    assert.equal(doc.activeElement, app);
    assert.equal(app.getAttribute('tabindex'), '-1');
});
