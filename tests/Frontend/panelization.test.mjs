// Modul Teilung im Konfigurator (docs/FOLIEN.md E-F4/E-F5, F5, F17) gegen die Beispielfälle folie-muster-* – ohne Shop.
import { test } from 'node:test';
import assert from 'node:assert/strict';
import { join } from 'node:path';
import { loadCases, loadConfigurators, makeCtx, NOW, SRC, textOf } from './helpers.mjs';

const S = await import(join(SRC, 'state.js'));
const R = await import(join(SRC, 'render.js'));
const { FixtureClient } = await import(join(SRC, 'api-client.js'));
const { MensuraController } = await import(join(SRC, 'controller.js'));

const configurators = loadConfigurators().map((c) => c.data);
const folie = configurators.find((d) => d.productId === '0194e1a0000070008000000000000a10');
const cases = loadCases();
const byName = Object.fromEntries(cases.map((c) => [c.name, c]));
const ctx = await makeCtx('de-DE');
const ctxEn = await makeCtx('en-GB');

async function start(name, opts = {}) {
    const c = new MensuraController({ data: folie, client: new FixtureClient({ configurators, cases, now: () => NOW }), debounceMs: 0, initial: byName[name].request, ...opts });
    await c.calculateNow();
    return c;
}

test('Musterprodukt vorhanden; Teilungsgruppe ist bedingt (visibleWhen oversize) und hat Teilungsarten', () => {
    assert.ok(folie, 'fixtures/configurator/folie-muster.json');
    assert.deepEqual(S.conditionalGroupNames(folie), ['teilung']);
    const teilung = S.getGroup(folie, 'teilung');
    assert.deepEqual(teilung.values.map((v) => v.panelMode), ['auto', 'custom', 'individual']);
});

test('ohne Übergröße: keine Teilungsgruppe (auch nicht aus der Material-Vorbelegung), keine Eingaben, normale Vorschau', async () => {
    const c = await start('folie-muster-ohne-teilung');
    assert.equal(c.state.result.price.total, 15.7);
    assert.equal(c.state.config.options.teilung, undefined);
    assert.equal(S.toConfiguration(c.state).panelization, undefined);
    const html = R.renderConfigurator(ctx, c.state);
    assert.ok(!html.includes('data-lm-panel='), 'keine Teilungs-Eingaben');
    assert.ok(!html.includes('data-lm-group="teilung"'));
    assert.ok(!html.includes('data-lm-pieces'), 'keine Bahnen in der Vorschau');
    assert.ok(textOf(html).includes('Verfügbare Breiten: 1.370 mm / 1.520 mm'), 'Hinweis auf die Breiten');
    assert.ok(textOf(html).includes('ungeteilt bedruckbar bis 1.490 mm Breite'));
});

test('automatische Teilung 3.000 × 2.000 mm mit Durchschneiden: 101,68 €, Richtung + Überlappung, Plan als Skizze', async () => {
    const c = await start('folie-muster-teilung-automatisch');
    assert.equal(c.state.result.price.total, 101.68);
    assert.deepEqual(S.toConfiguration(c.state).panelization, { direction: 'auto', overlap: 15 });
    const html = R.renderConfigurator(ctx, c.state);
    const text = textOf(html);
    assert.match(html, /data-lm-panel="auto"/);
    assert.match(html, /data-lm-field="panelDirection"/);
    assert.match(html, /data-lm-field="panelOverlap"[^>]*|placeholder="15"/);
    assert.ok(!html.includes('data-lm-field="panelPanels"'), 'Bahnen nur bei Kundenwunsch');
    assert.ok(!html.includes('data-lm-field="panelComment"'));
    assert.ok(text.includes('2 Bahnen, waagerechte Nähte, je höchstens 1.270 mm breit, 15 mm Überlappung'));
    assert.ok(text.includes('Größer als das Material: wird in 2 Teilen gedruckt'), 'Hinweis panelization.applied');
    assert.ok(text.includes('101,68 €'));
    // Vorschau: 2 Bahnen, Überlappung schraffiert, Lineal mit Gesamtmaßen
    assert.match(html, /data-lm-pieces="2"/);
    assert.equal((html.match(/class="lm-pv__piece"/g) || []).length, 2);
    assert.equal((html.match(/class="lm-pv__overlap"/g) || []).length, 1);
    assert.ok(text.includes('3.000 mm') && text.includes('2.000 mm'));
    assert.match(html, /data-lm-key="panels" checked/);
    assert.match(html, /data-lm-key="ruler" checked/);
});

test('Vorschau-Schalter: Bahnen bzw. Lineal ausblenden (nur Anzeige, keine neue Berechnung)', async () => {
    const c = await start('folie-muster-teilung-automatisch');
    const calls = c.client.calls.length;
    c.dispatch({ type: 'preview', key: 'panels', value: false });
    c.dispatch({ type: 'preview', key: 'ruler', value: false });
    await c.idle();
    assert.equal(c.client.calls.length, calls, 'keine Preisberechnung für Anzeige-Schalter');
    const html = R.renderPreview(ctx, c.state);
    assert.ok(!html.includes('lm-pv__piece'));
    assert.ok(!html.includes('lm-pv__rule'));
    assert.match(html, /data-lm-key="panels" >|data-lm-key="panels"\s*>/);
});

test('Kundenwunsch 3 Bahnen senkrecht: 106,68 €, Feld Anzahl Bahnen, 3 Teile in der Skizze', async () => {
    const c = await start('folie-muster-teilung-kundenwunsch');
    assert.equal(c.state.result.price.total, 106.68);
    const html = R.renderConfigurator(ctx, c.state);
    assert.match(html, /data-lm-panel="custom"/);
    assert.match(html, /data-lm-field="panelPanels" class="form-control"/);
    assert.match(html, /id="lmT-ppan"[^>]*value="3"/);
    assert.match(html, /<option value="vertical" selected>/);
    assert.match(html, /data-lm-pieces="3"/);
    assert.equal((html.match(/class="lm-pv__overlap"/g) || []).length, 2);
});

test('Kundenwunsch 2 Bahnen → Fehler mit Vorschlag 3; Vorschlag übernehmen → gültig, 106,68 €', async () => {
    const c = await start('folie-muster-zu-wenige-bahnen');
    assert.equal(c.state.result.valid, false);
    const err = S.currentErrors(c.state).find((e) => e.code === 'panelization.too_few_panels');
    assert.deepEqual(err.fix, { 'panelization.panels': 3 });
    const html = R.renderConfigurator(ctx, c.state);
    assert.ok(textOf(html).includes('Mit 2 Bahnen wird jede Bahn breiter als 1.420 mm – mindestens 3 Bahnen'));
    assert.ok(textOf(html).includes('Auf 3 Bahnen setzen'));
    assert.match(html, /data-lm-action="cart" disabled/);
    assert.match(html, /id="lmT-ppan"[^>]*class="form-control is-invalid"/);
    const guided = R.renderGuided(ctx, S.apply(S.apply(c.state, { type: 'layout', value: 'guided' }), { type: 'step', key: 'group:teilung' }));
    assert.match(guided, /data-lm-action="next" disabled/, 'geführt: Weiter gesperrt, solange die Teilung fehlerhaft ist');
    c.dispatch({ type: 'fix', fix: err.fix });
    await c.idle();
    assert.equal(c.state.config.panelization.panels, 3);
    assert.equal(c.state.result.valid, true);
    assert.equal(c.state.result.price.total, 106.68);
});

test('Lochfolie (Teilung nicht erlaubt): Fehler am Format mit Vorschlag 1.490 mm, keine Teilungsgruppe', async () => {
    const c = await start('folie-muster-lochfolie-ohne-teilung');
    assert.deepEqual(S.toConfiguration(c.state).options, { veredelung: 'keine', schnitt: 'auf-rolle', datencheck: 'kein' });
    const html = R.renderConfigurator(ctx, c.state);
    assert.ok(textOf(html).includes('Auf 1.490 mm setzen'));
    assert.ok(textOf(html).includes('dieses Material kann nicht geteilt werden'));
    assert.ok(!html.includes('data-lm-panel='));
});

test('individuelle Teilung: nur Kommentar (Pflicht, Fehler am Feld), Hinweis auf Prüfung durch Mitarbeiter', async () => {
    const c = await start('folie-muster-teilung-automatisch');
    let s = S.apply(c.state, { type: 'option', group: 'teilung', value: 'individuell' });
    const r = structuredClone(c.state.result);
    r.configuration.options.teilung = 'individuell';
    r.configuration.panelization = { overlap: 15 };
    r.valid = false; delete r.price; r.hints = [];
    r.errors = [{ code: 'panelization.comment_required', message: 'Bitte beschreiben Sie die gewünschte Teilung', field: 'panelization.comment' }];
    r.panelization = { ...r.panelization, mode: 'individual', review: true, plan: null };
    s = S.apply(s, { type: 'result', result: r });
    assert.deepEqual(S.toConfiguration(s).panelization, { overlap: 15 }, 'keine Richtung bei individueller Teilung');
    const html = R.renderCompact(ctx, s);
    assert.match(html, /data-lm-panel="individual"/);
    assert.match(html, /<textarea id="lmT-pcom"[^>]*required/);
    assert.ok(!html.includes('data-lm-field="panelDirection"'));
    assert.ok(textOf(html).includes('Bitte beschreiben Sie die gewünschte Teilung'));
    assert.ok(textOf(html).includes('Ein Mitarbeiter prüft Ihre Teilung vor dem Druck'));
    s = S.apply(s, { type: 'panelization', patch: { comment: '  Naht bei 1.200 mm  ' } });
    assert.equal(S.toConfiguration(s).panelization.comment, 'Naht bei 1.200 mm');
});

test('Format wieder klein: Backend meldet keine Teilungsgruppe mehr → Gruppe und Teilungs-Angaben entfallen', async () => {
    const c = await start('folie-muster-teilung-automatisch');
    let s = S.apply(c.state, { type: 'format', width: 1000, height: 1000 });
    const r = structuredClone(byName['folie-muster-ohne-teilung'].expected);
    s = S.apply(s, { type: 'result', result: r });
    assert.equal(s.config.options.teilung, undefined);
    assert.equal(S.toConfiguration(s).panelization, undefined);
    assert.ok(S.isFresh(s));
    assert.ok(!R.renderConfigurator(ctx, s).includes('data-lm-panel='));
});

test('Format größer: Backend nimmt die Teilung auf (automatisch) – das Frontend übernimmt Gruppe und Angaben', async () => {
    const c = await start('folie-muster-ohne-teilung');
    let s = S.apply(c.state, { type: 'format', width: 3000, height: 2000 });
    s = S.apply(s, { type: 'option', group: 'schnitt', value: 'durchschneiden' });
    s = S.apply(s, { type: 'result', result: structuredClone(byName['folie-muster-teilung-automatisch'].expected) });
    assert.equal(s.config.options.teilung, 'automatisch');
    assert.deepEqual(S.toConfiguration(s).panelization, { direction: 'auto', overlap: 15 });
    assert.ok(S.isFresh(s), 'Ergebnis passt zur übernommenen Konfiguration');
});

test('Eingaben: Richtung, Bahnen, Überlappung werden begrenzt und normalisiert; Link enthält sie (ohne Kommentar)', async () => {
    const c = await start('folie-muster-teilung-kundenwunsch');
    let s = S.apply(c.state, { type: 'panelization', patch: { panels: '99', overlap: '-4', direction: 'quer' } });
    assert.deepEqual(S.toConfiguration(s).panelization, { direction: 'auto', panels: 50, overlap: 0 });
    s = S.apply(s, { type: 'panelization', patch: { overlap: '', direction: 'horizontal', panels: 4, comment: 'geheim' } });
    assert.deepEqual(S.toConfiguration(s).panelization, { direction: 'horizontal', panels: 4, overlap: 15, comment: 'geheim' });
    const hash = S.encodeHash(s);
    assert.match(hash, /pd=horizontal/);
    assert.match(hash, /pn=4/);
    assert.ok(!hash.includes('geheim'));
    const back = S.createState(folie, { initial: S.decodeHash(folie, hash).config });
    assert.deepEqual(S.toConfiguration(back).panelization, { direction: 'horizontal', panels: 4, overlap: 15 });
});

test('Hinweis delivery.below_recommended (Laminat + kurze Produktionszeit) wird normal angezeigt', async () => {
    const c = await start('folie-muster-teilung-automatisch');
    const r = structuredClone(c.state.result);
    r.hints = [...r.hints, { code: 'delivery.below_recommended', message: 'Die empfohlene Auslüftzeit wird unterschritten – auf eigenes Risiko.', field: 'deliveryValue' }];
    const s = S.apply(c.state, { type: 'result', result: r });
    const html = R.renderPrice(ctx, s);
    assert.match(html, /data-lm-code="delivery.below_recommended"/);
    assert.ok(textOf(html).includes('auf eigenes Risiko'));
});

test('englische Texte der Teilung ohne fehlende Schlüssel', async () => {
    const c = await start('folie-muster-zu-wenige-bahnen');
    const text = textOf(R.renderConfigurator(ctxEn, c.state));
    assert.ok(text.includes('Splitting into panels'));
    assert.ok(text.includes('Set to 3 panels'));
    assert.ok(!/\b(panel|preview|help|fix)\.[a-zA-Z]+\b/.test(text), text.match(/\b(panel|preview|help|fix)\.[a-zA-Z]+\b/)?.[0]);
});
