// Barrierefreiheit: Ansagen über eine feste Live-Region statt Alarm-Bereichen, die bei jedem Neuzeichnen neu vorgelesen
// würden; Meldungen am Feld per aria-describedby; Matrixzellen mit Menge und Lieferzeit im Namen.
import { test } from 'node:test';
import assert from 'node:assert/strict';
import { join } from 'node:path';
import { loadCases, loadConfigurators, makeCtx, NOW, SRC } from './helpers.mjs';

const S = await import(join(SRC, 'state.js'));
const R = await import(join(SRC, 'render.js'));
const { FixtureClient } = await import(join(SRC, 'api-client.js'));
const { MensuraController } = await import(join(SRC, 'controller.js'));

const loaded = loadConfigurators();
const configurators = loaded.map((c) => c.data);
const alu = loaded.find((c) => c.name === 'aluverbund').data;
const cases = loadCases();
const client = () => new FixtureClient({ configurators, cases, now: () => NOW });
const ctx = await makeCtx();

async function controller(opts = {}) {
    const c = new MensuraController({ data: alu, client: client(), debounceMs: 0, typingDebounceMs: 0, layout: 'compact', ...opts });
    await c.calculateNow();
    return c;
}

test('Ansage: frischer Preis, Grund bei Fehler, nichts während Rechnen/Tippen', async () => {
    const c = await controller();
    const said = R.announcementFor(ctx, c.state);
    assert.match(said, /^Preis: 12,50\s€ netto für 1 Stück$/);
    c.dispatch({ type: 'format', width: 1 }, { render: false });
    assert.equal(R.announcementFor(ctx, c.state), null, 'Ergebnis nicht frisch → nichts');
    await c.idle();
    assert.match(R.announcementFor(ctx, c.state), /^Noch kein Preis: /);
    c.dispatch({ type: 'editing', field: 'format.width' }, { render: false });
    assert.doesNotMatch(R.announcementFor(ctx, c.state) || '', /Breite/, 'Meldung zum Feld erst nach dem Verlassen');
    assert.equal(R.announcementFor(ctx, { ...c.state, netError: true }), ctx.t('price.netError'));
});

test('keine Alarm-/Live-Bereiche im neu gezeichneten Inhalt (sonst bei jedem Neuzeichnen vorgelesen)', async () => {
    const c = await controller({ initial: { format: { width: 1, height: 400 } } });
    for (const layout of ['compact', 'guided']) {
        for (const step of layout === 'guided' ? S.guidedSteps(alu, c.state).map((s) => s.key) : [null]) {
            const html = R.renderConfigurator(ctx, { ...c.state, layout, step: step || c.state.step });
            assert.doesNotMatch(html, /role="(alert|status)"|aria-live=/, `${layout} ${step || ''}`);
        }
    }
    const material = R.renderConfigurator(ctx, { ...c.state, changes: [{ code: 'option.removed', group: 'veredelung', from: 'keine' }] });
    assert.match(material, /data-lm-notice/);
    assert.doesNotMatch(material, /role="status"/);
});

test('Maßfelder: aria-describedby zeigt auf Meldung bzw. „möglich bei …“, bei Fehler aria-invalid', async () => {
    const ok = R.renderConfigurator(ctx, (await controller()).state);
    const msgId = `${ctx.uid}-format-msg`;
    assert.match(ok, new RegExp(`id="${msgId}"`));
    for (const f of ['width', 'height']) {
        const input = ok.match(new RegExp(`<input[^>]*data-lm-field="${f}"[^>]*>`))[0];
        assert.match(input, new RegExp(`aria-describedby="${msgId}"`), f);
        assert.doesNotMatch(input, /aria-invalid/);
    }
    const bad = R.renderConfigurator(ctx, (await controller({ initial: { format: { width: 1, height: 400 } } })).state);
    const width = bad.match(/<input[^>]*data-lm-field="width"[^>]*>/)[0];
    assert.match(width, /aria-invalid="true"/);
    assert.match(bad, new RegExp(`<ul class="lm-msgs[^"]*" id="${msgId}">`));
});

test('Matrixzellen: Name mit Menge, Lieferzeit und Preis', async () => {
    const c = await controller({ layout: 'guided', step: 'delivery' });
    const html = R.renderConfigurator(ctx, { ...c.state, step: 'delivery' });
    const cells = [...html.matchAll(/<button[^>]*data-lm-action="matrix"[^>]*>/g)].map((m) => m[0]);
    assert.ok(cells.length > 0);
    for (const cell of cells) assert.match(cell, /aria-label="\d[^"]* Stk, [^"]+: [^"]+"/);
});
