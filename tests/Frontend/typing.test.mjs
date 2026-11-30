// Maßeingabe: Tippen mit Pausen darf Wert, Fokus und Cursor nicht verlieren („1200“ wurde zu „0021“), Meldungen zum
// Feld erst nach dem Verlassen, beim Tippen länger entprellt.
import { test } from 'node:test';
import assert from 'node:assert/strict';
import { join } from 'node:path';
import { loadCases, loadConfigurators, makeCtx, NOW, SRC, textOf } from './helpers.mjs';
import { createDocument } from './mini-dom.mjs';

const S = await import(join(SRC, 'state.js'));
const R = await import(join(SRC, 'render.js'));
const { FixtureClient } = await import(join(SRC, 'api-client.js'));
const { MensuraController } = await import(join(SRC, 'controller.js'));
const { redrawKeepingFocus } = await import(join(SRC, 'redraw.js'));

const loaded = loadConfigurators();
const configurators = loaded.map((c) => c.data);
const alu = loaded.find((c) => c.name === 'aluverbund').data;
const cases = loadCases();
const client = () => new FixtureClient({ configurators, cases, now: () => NOW });
const ctx = await makeCtx();

/** Konfigurator im Test-DOM: zeichnet wie mount.js bei jedem Ergebnis neu; tippt Ziffern ins fokussierte Breitenfeld. */
async function typeWidth(digits, { moveBefore, layout = 'compact', keep = true }) {
    const doc = createDocument({ moveBefore });
    const app = doc.createElement('div');
    doc.body.append(app);
    let gotResult = false;
    const c = new MensuraController({ data: alu, client: client(), debounceMs: 0, typingDebounceMs: 0, layout, onChange: (s, a) => { if (a?.type === 'result') gotResult = true; } });
    const draw = () => {
        const html = R.renderConfigurator(ctx, c.state);
        if (keep) redrawKeepingFocus(app, html, { doc, keepValue: Boolean(c.state.editing) });
        else {
            // altes Verhalten (Gegenprobe): alles ersetzen, Fokus per id wieder setzen – Cursor steht im neuen Feld vorn
            const hadFocus = doc.activeElement?.id;
            app.innerHTML = html;
            if (hadFocus) app.getElementById(hadFocus)?.focus();
        }
    };
    if (layout === 'guided') c.dispatch({ type: 'step', key: 'format' }, { render: false });
    await c.calculateNow();
    draw();
    const field = () => app.getElementById(`${ctx.uid}-width`);
    const first = field();
    first.focus();
    first.value = ''; // Feld markiert und überschrieben
    first.caret = 0;
    for (const d of digits) {
        const el = doc.activeElement;
        el.typeChar(d);
        c.dispatch({ type: 'editing', field: 'format.width' }, { render: false });
        if (Number(el.value) >= 1) c.dispatch({ type: 'format', width: el.value }, { render: false, typing: true });
        gotResult = false;
        await c.idle(); // Pause: Berechnung fertig, Ergebnis kommt …
        if (gotResult) draw(); // … und der Konfigurator wird neu gezeichnet (wie mount.js nur bei neuem Ergebnis)
    }
    return { c, doc, app, first, field: field() };
}

for (const moveBefore of [true, false]) {
    for (const layout of ['compact', 'guided']) {
        test(`„1200“ Ziffer für Ziffer mit Ergebnis dazwischen bleibt 1200, Fokus und Cursor bleiben (${layout}, ${moveBefore ? 'moveBefore' : 'ohne moveBefore'})`, async () => {
            const { c, doc, first, field } = await typeWidth('1200', { moveBefore, layout });
            assert.equal(field, first, 'dasselbe Element wie vor dem Tippen');
            assert.equal(doc.activeElement, first, 'Fokus im Feld');
            assert.equal(field.value, '1200');
            assert.equal(field.caret, 4, 'Cursor hinter der letzten Ziffer');
            assert.equal(c.state.config.format.width, 1200);
        });
    }
}

test('Gegenprobe: mit komplettem Ersetzen (altes Verhalten) entsteht „0021“', async () => {
    const { field } = await typeWidth('1200', { moveBefore: false, keep: false });
    assert.equal(field.value, '0021', 'Fehlerbild aus dem Shop nachgestellt');
});

test('während des Tippens: keine Grenzwert-Meldung und kein Fix-Knopf zum Feld, Preis „wird berechnet“; nach dem Verlassen wieder da', async () => {
    const c = new MensuraController({ data: alu, client: client(), debounceMs: 0, typingDebounceMs: 0, layout: 'compact' });
    await c.calculateNow();
    c.dispatch({ type: 'editing', field: 'format.width' }, { render: false });
    c.dispatch({ type: 'format', width: 1 }, { render: false, typing: true });
    await c.idle();
    assert.ok(S.allErrors(c.state).some((e) => e.field === 'format.width'), 'Fehler gibt es');
    assert.equal(S.currentErrors(c.state).some((e) => e.field === 'format.width'), false, 'aber nicht angezeigt');
    let html = R.renderConfigurator(ctx, c.state);
    assert.ok(!html.includes('data-lm-action="fix"'), 'kein Fix-Knopf');
    assert.ok(!/is-invalid/.test(html.match(/<input[^>]*data-lm-field="width"[^>]*>/)[0]), 'Feld nicht rot');
    assert.ok(textOf(R.renderPrice(ctx, c.state)).includes(ctx.t('price.pending')), 'Preis wird berechnet');
    assert.equal(S.canOrder(c.state), false);
    c.dispatch({ type: 'editing', field: null }, { render: false });
    html = R.renderConfigurator(ctx, c.state);
    assert.ok(html.includes('data-lm-action="fix"'), 'Fix-Knopf nach dem Verlassen');
    assert.ok(/is-invalid/.test(html.match(/<input[^>]*data-lm-field="width"[^>]*>/)[0]));
});

test('geführt: „Weiter“ bleibt gesperrt, auch wenn die Meldung beim Tippen zurückgehalten wird', async () => {
    const c = new MensuraController({ data: alu, client: client(), debounceMs: 0, typingDebounceMs: 0, layout: 'guided', step: 'format' });
    await c.calculateNow();
    c.dispatch({ type: 'editing', field: 'format.width' }, { render: false });
    c.dispatch({ type: 'format', width: 1 }, { render: false, typing: true });
    await c.idle();
    const next = R.renderConfigurator(ctx, c.state).match(/<button[^>]*data-lm-action="next"[^>]*>/)[0];
    assert.match(next, /disabled/);
});

test('Entprellung: Tippen wartet länger (typingDebounceMs), calculateNow rechnet sofort', async () => {
    let calls = 0;
    const fc = client();
    const counting = { configurator: (id) => fc.configurator(id), calculate: (cfg, o) => { calls += 1; return fc.calculate(cfg, o); } };
    const c = new MensuraController({ data: alu, client: counting, debounceMs: 5, typingDebounceMs: 80, layout: 'compact' });
    await c.calculateNow();
    calls = 0;
    for (const w of [1, 12, 120, 1200]) c.dispatch({ type: 'format', width: w }, { render: false, typing: true });
    await new Promise((r) => setTimeout(r, 30));
    assert.equal(calls, 0, 'nach 30 ms noch nicht gerechnet');
    await new Promise((r) => setTimeout(r, 90));
    while (c.inflight) await c.inflight.then(() => { c.inflight = null; });
    assert.equal(calls, 1, 'einmal für 1200');
    c.dispatch({ type: 'format', width: 1300 }, { render: false, typing: true });
    await c.calculateNow(); // Feld verlassen / Enter
    assert.equal(calls, 2);
    await new Promise((r) => setTimeout(r, 120));
    assert.equal(calls, 2, 'keine zweite Rechnung durch den abgebrochenen Tipp-Zeitgeber');
});
