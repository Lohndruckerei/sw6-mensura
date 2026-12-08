// Mindestformat je Option (Vertrag 08.12.2026, README „Mindestformat je Option – minFormat“): Anzeige am Wert in allen
// Darstellungen, Fehler option.format_min an der Gruppe mit Fix-Knopf (nur die Maße aus fix), Kacheln „ab … mm“ statt Preis.
// Gegen die Beispielfälle alu-kontur-mindestformat (120 × 120) und alu-kontur-mindestformat-hoehe (200 × 120).
import { test } from 'node:test';
import assert from 'node:assert/strict';
import { join } from 'node:path';
import { loadCases, loadConfigurators, makeCtx, NOW, textOf, SRC } from './helpers.mjs';
import { createDocument } from './mini-dom.mjs';

const S = await import(join(SRC, 'state.js'));
const R = await import(join(SRC, 'render.js'));
const { FixtureClient } = await import(join(SRC, 'api-client.js'));
const { MensuraController } = await import(join(SRC, 'controller.js'));
const { redrawKeepingFocus, focusKeyOf } = await import(join(SRC, 'redraw.js'));

const alu = loadConfigurators().find((c) => c.name === 'aluverbund').data;
const cases = loadCases();
const BEIDE = cases.find((c) => c.name === 'alu-kontur-mindestformat');
const HOEHE = cases.find((c) => c.name === 'alu-kontur-mindestformat-hoehe');
const KACHELN = cases.find((c) => c.name === 'alu-kacheln-alternativen');
const ctx = await makeCtx('de-DE');
const ctxEn = await makeCtx('en-GB');
const STEPS = { compact: 'material', simple: 'options', guided: 'group:schnitt', tiles: 'group:schnitt' };
const tileOf = (html, attrs) => html.match(new RegExp(`<button[^>]*class="lm-tile[^"]*"[^>]*${attrs}[\\s\\S]*?</button>`))?.[0] || '';
const groupErrors = (html) => [...html.matchAll(/<ul class="lm-msgs lm-msgs--error[^>]*>[\s\S]*?<\/ul>/g)].map((m) => m[0]).filter((ul) => /data-lm-code="option\.format_min"/.test(ul));

async function controller(kase, layout = 'compact', data = alu) {
    const client = new FixtureClient({ configurators: [data], cases, now: () => NOW });
    const c = new MensuraController({ data, client, debounceMs: 0, typingDebounceMs: 0, initial: kase.request, layout, layoutForced: true });
    await c.calculateNow();
    return c;
}

test('Beispielfälle aus dem Vertrag vorhanden; configurator kennt minFormat an kontur', () => {
    assert.ok(BEIDE && HOEHE, 'Beispielfälle');
    const kontur = S.findValue(S.getGroup(alu, 'schnitt'), 'kontur');
    assert.deepEqual(kontur.minFormat, { width: 150, height: 150 });
});

test('minFormatText: beide Maße, nur Höhe, nur Breite, ohne Grenze (de/en)', () => {
    assert.equal(R.minFormatText(ctx, { minFormat: { width: 150, height: 150 } }), 'ab 150 × 150 mm');
    assert.equal(R.minFormatText(ctx, { minFormat: { width: null, height: 150 } }), 'ab 150 mm Höhe');
    assert.equal(R.minFormatText(ctx, { minFormat: { width: 1200, height: null } }), 'ab 1.200 mm Breite');
    assert.equal(R.minFormatText(ctx, { minFormat: null }), null);
    assert.equal(R.minFormatText(ctx, {}), null);
    assert.equal(R.minFormatText(ctx, { minFormat: { width: null, height: null } }), null);
    assert.equal(R.minFormatText(ctxEn, { minFormat: { width: 150, height: 150 } }), 'from 150 × 150 mm');
    assert.equal(R.minFormatText(ctxEn, { minFormat: { height: 150 } }), 'from 150 mm high');
});

test('Anzeige am Wert in allen Darstellungen (Kompakt, Geführt, Einfach, Kacheln)', async () => {
    const c = await controller(KACHELN);
    for (const layout of S.LAYOUTS) {
        const html = R.renderConfigurator(ctx, { ...c.state, layout, step: STEPS[layout] });
        if (layout === 'compact') {
            const opt = html.match(/<option value="kontur"[^>]*>([^<]*)<\/option>/);
            assert.ok(opt, 'compact: Auswahlliste');
            assert.match(opt[1], /^Konturschnitt \/ Freiform · (.+ · )?ab 150 × 150 mm$/, opt[1]);
            const recht = html.match(/<option value="recht"[^>]*>([^<]*)<\/option>/)[1];
            assert.doesNotMatch(recht, /ab \d/, 'ohne Grenze kein Zusatz');
        } else {
            const t = tileOf(html, 'data-lm-group="schnitt" data-lm-value="kontur"');
            assert.ok(t, `${layout}: Kachel kontur`);
            assert.ok(textOf(t).includes('ab 150 × 150 mm'), `${layout}: ${textOf(t)}`);
            assert.doesNotMatch(tileOf(html, 'data-lm-group="schnitt" data-lm-value="recht"'), /lm-tile__min/, `${layout}: recht ohne Grenze`);
        }
    }
    // nur ein Maß
    const data = structuredClone(alu);
    S.findValue(S.getGroup(data, 'schnitt'), 'kontur').minFormat = { width: null, height: 150 };
    const html = R.renderConfigurator(ctx, { ...S.createState(data, { initial: KACHELN.request }), layout: 'compact' });
    assert.match(html, /<option value="kontur"[^>]*>Konturschnitt \/ Freiform · (.+ · )?ab 150 mm Höhe</);
});

test('Fehler option.format_min (120 × 120): Meldung des Backends an der Gruppe in allen Darstellungen, Fix-Knopf „Format auf 150 × 150 mm setzen“', async () => {
    const c = await controller(BEIDE);
    const err = BEIDE.expected.errors[0];
    assert.equal(c.state.result.valid, false);
    assert.equal(c.state.config.options.schnitt, 'kontur', 'kein stilles Umschalten');
    assert.equal(S.canOrder(c.state), false, 'kein Warenkorb');
    for (const layout of S.LAYOUTS) {
        const html = R.renderConfigurator(ctx, { ...c.state, layout, step: STEPS[layout] });
        const lists = groupErrors(html);
        assert.ok(lists.length >= 1, `${layout}: Fehler an der Gruppe`);
        const atGroup = lists[0];
        assert.ok(textOf(atGroup).includes(err.message), `${layout}: message aus dem Backend`);
        assert.match(atGroup, /data-lm-action="fix"/, `${layout}: Fix-Knopf`);
        assert.ok(textOf(atGroup).includes('Format auf 150 × 150 mm setzen'), `${layout}: ${textOf(atGroup)}`);
        const fix = JSON.parse(atGroup.match(/data-lm-fix="([^"]*)"/)[1].replace(/&quot;/g, '"'));
        assert.deepEqual(fix, err.fix, `${layout}: nur die Maße aus fix`);
        // Wert bleibt wählbar
        if (layout === 'compact') assert.match(html, /<option value="kontur" selected>/);
        else assert.doesNotMatch(tileOf(html, 'data-lm-group="schnitt" data-lm-value="kontur"'), / disabled/, layout);
    }
    // Live-Region: sagt den Grund mit der Meldung an
    assert.ok(R.announcementFor(ctx, c.state).includes(err.message));
    // geführt/Kacheln: „Weiter“ gesperrt, solange der Fehler besteht
    assert.match(R.renderGuided(ctx, { ...c.state, step: 'group:schnitt' }), /data-lm-action="next" disabled/);
});

test('Fehler option.format_min (200 × 120): Fix nur für die Höhe – „Höhe auf 150 mm setzen“', async () => {
    const c = await controller(HOEHE);
    const html = R.renderConfigurator(ctx, c.state);
    const atGroup = groupErrors(html)[0];
    assert.ok(textOf(atGroup).includes(HOEHE.expected.errors[0].message));
    assert.ok(textOf(atGroup).includes('Höhe auf 150 mm setzen'), textOf(atGroup));
    const en = groupErrors(R.renderConfigurator(ctxEn, c.state))[0];
    assert.ok(textOf(en).includes('Set height to 150 mm'), textOf(en));
});

test('Fix-Knopf setzt nur die Maße aus fix; Wert, Menge und übrige Optionen bleiben', async () => {
    for (const kase of [BEIDE, HOEHE]) {
        const c = await controller(kase);
        const before = structuredClone(c.state.config);
        c.dispatch({ type: 'fix', fix: kase.expected.errors[0].fix }, { render: false });
        const after = c.state.config;
        const want = { width: kase.expected.errors[0].fix['format.width'] ?? before.format.width, height: kase.expected.errors[0].fix['format.height'] ?? before.format.height };
        assert.deepEqual({ width: after.format.width, height: after.format.height }, want, kase.name);
        assert.deepEqual(after.options, before.options, `${kase.name}: Optionen unverändert`);
        assert.equal(after.perMotif, before.perMotif);
        assert.equal(after.motifs, before.motifs);
        assert.equal(after.materialId, before.materialId);
        await c.idle();
    }
});

test('Tastatur: nach dem Fix-Knopf liegt der Fokus an der Gruppe, nicht auf BODY (kompakt und Kacheln)', async () => {
    for (const [layout, step, expectKey] of [['compact', null, `${ctx.uid}-g-schnitt`], ['guided', 'group:schnitt', 'tile:option:schnitt:kontur'], ['tiles', 'group:schnitt', 'tile:option:schnitt:kontur']]) {
        const doc = createDocument({ moveBefore: true });
        const app = doc.createElement('div');
        doc.body.append(app);
        const client = new FixtureClient({ configurators: [alu], cases, now: () => NOW });
        const c = new MensuraController({ data: alu, client, debounceMs: 0, typingDebounceMs: 0, initial: BEIDE.request, layout, layoutForced: true, step });
        await c.calculateNow();
        if (step) c.state = { ...c.state, step };
        const draw = () => redrawKeepingFocus(app, R.renderConfigurator(ctx, c.state), { doc, keepValue: false });
        draw();
        const btn = app.querySelectorAll('*').find((el) => el.getAttribute('data-lm-action') === 'fix' && /^fix:field:option\.format_min:/.test(el.getAttribute('data-lm-focus-key') || ''));
        assert.ok(btn, `${layout}: Fix-Knopf an der Gruppe`);
        btn.focus();
        c.dispatch({ type: 'fix', fix: BEIDE.expected.errors[0].fix }, { render: false });
        if (step) c.state = { ...c.state, step };
        c.lastRequestKey = null;
        await c.idle();
        if (step) c.state = { ...c.state, step };
        draw();
        assert.ok(!app.querySelectorAll('*').some((el) => /^fix:field:option\.format_min:/.test(el.getAttribute('data-lm-focus-key') || '')), `${layout}: Fehler behoben`);
        assert.notEqual(doc.activeElement, doc.body, layout);
        assert.equal(focusKeyOf(doc.activeElement), expectKey, layout);
    }
});

test('Kacheln: alternatives mit delta null und reason option.format_min → „ab 150 × 150 mm“ statt Preis, Kachel wählbar', async () => {
    const client = new FixtureClient({ configurators: [alu], cases, now: () => NOW });
    const c = new MensuraController({ data: alu, client, debounceMs: 0, initial: KACHELN.request, layout: 'tiles' });
    await c.calculateNow();
    const result = structuredClone(c.state.result);
    result.alternatives.options ||= {};
    result.alternatives.options.schnitt = [{ value: 'recht', delta: 0 }, { value: 'kontur', delta: null, reason: 'option.format_min' }];
    const s = { ...c.state, result, config: { ...c.state.config, options: { ...c.state.config.options, schnitt: 'recht' } }, step: 'group:schnitt' };
    const html = R.renderTiles(ctx, s);
    const kontur = tileOf(html, 'data-lm-group="schnitt" data-lm-value="kontur"');
    assert.match(kontur, /data-lm-reason="option.format_min"/);
    assert.ok(textOf(kontur).includes('ab 150 × 150 mm'));
    assert.equal(textOf(kontur).match(/ab 150 × 150 mm/g).length, 1, 'nicht doppelt');
    assert.doesNotMatch(kontur, /lm-tile__price/, 'kein Preis');
    assert.doesNotMatch(kontur, / disabled/);
    // ohne minFormat am Wert: kurzer Grund „Bei diesem Format nicht möglich“
    const data = structuredClone(alu);
    delete S.findValue(S.getGroup(data, 'schnitt'), 'kontur').minFormat;
    const plain = tileOf(R.renderTiles(ctx, { ...s, data }), 'data-lm-group="schnitt" data-lm-value="kontur"');
    assert.ok(textOf(plain).includes(ctx.t('tiles.reasonFormat')));
    assert.equal(R.tileReasonText(ctx, 'option.format_min'), ctx.t('tiles.reasonFormat'));
});
