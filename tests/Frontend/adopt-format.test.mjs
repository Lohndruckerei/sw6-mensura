// „Endformat aus Datei übernehmen“ (docs/INTEGRATION.md 8, Vertrag contract/format-aus-datei): ldProba:adoptFormat →
// Rückfrage mit neuem Preis → genau eine Antwort ldMensura:formatAdoptResult (adopted bzw. reason).
import { test } from 'node:test';
import assert from 'node:assert/strict';
import { join } from 'node:path';
import { loadCases, loadConfigurators, makeCtx, NOW, SRC, textOf } from './helpers.mjs';

const S = await import(join(SRC, 'state.js'));
const R = await import(join(SRC, 'render.js'));
const A = await import(join(SRC, 'adopt-format.js'));
const { FixtureClient } = await import(join(SRC, 'api-client.js'));
const { MensuraController } = await import(join(SRC, 'controller.js'));

const loaded = loadConfigurators();
const cases = loadCases();
const alu = loaded.find((c) => c.name === 'aluverbund').data;
const START = cases.find((c) => c.name === 'alu-mindestpreis');
const PID = alu.productId;

/** Testaufbau: Controller mit Fixture-Preisen, Adopter mit eigenem Rechner für die Vorschau, Ereignisse mitschreiben */
async function setup({ data = alu, preview } = {}) {
    const fixture = new FixtureClient({ configurators: loaded.map((c) => c.data), cases, now: () => NOW });
    const c = new MensuraController({ data, client: fixture, debounceMs: 0, typingDebounceMs: 0, initial: START.request });
    await c.calculateNow();
    const target = new EventTarget();
    const results = [];
    target.addEventListener(A.RESULT_EVENT, (e) => results.push(e.detail));
    const calls = [];
    const client = { calculate: async (configuration) => { calls.push(configuration); return preview ? preview(configuration) : { apiVersion: 1, valid: true, errors: [], hints: [], price: { total: 42.5, totalGross: 50.58 } }; } };
    const adopter = A.createFormatAdopter({ controller: c, client, productId: PID, target });
    const fire = async (detail) => { target.dispatchEvent(new CustomEvent(A.ADOPT_EVENT, { detail })); await new Promise((r) => setTimeout(r, 0)); };
    return { c, adopter, results, calls, fire };
}

test('roundMm und parseAdopt: kaufmännisch auf ganze mm, nur eigenes Produkt', () => {
    assert.equal(A.roundMm(604.5), 605);
    assert.equal(A.roundMm(604.4), 604);
    assert.equal(A.roundMm('210.0'), 210);
    for (const bad of [0, -3, 0.2, NaN, null, 'x', undefined]) assert.equal(A.roundMm(bad), null, String(bad));
    assert.equal(A.parseAdopt({ productId: 'anderes', uploadId: 'u', widthMm: 1, heightMm: 1 }, PID), undefined);
    assert.equal(A.parseAdopt({ uploadId: 'u', widthMm: 1, heightMm: 1 }, PID), undefined);
    assert.deepEqual(A.parseAdopt({ productId: PID, uploadId: 'u1', widthMm: 604.4, heightMm: 403.6 }, PID), { productId: PID, uploadId: 'u1', width: 604, height: 404 });
});

test('Ja: Rückfrage zeigt neues Format und neuen Preis, danach Format gesetzt und adopted true (genau einmal)', async () => {
    const ctx = await makeCtx();
    const { c, adopter, results, calls, fire } = await setup();
    await fire({ productId: PID, uploadId: 'u1', widthMm: 604.4, heightMm: 403.6 });
    assert.deepEqual([calls.at(-1).format.width, calls.at(-1).format.height], [604, 404], 'Preis für das neue Format');
    assert.equal(results.length, 0, 'noch keine Antwort');
    const html = R.renderConfigurator(ctx, c.state);
    assert.match(html, /data-lm-adopt="604x404"/);
    assert.match(textOf(html), /Neues Format: 604 × 404 mm \(bisher \d+ × \d+ mm\)\. Neuer Preis: 42,50\s€/);
    adopter.answer(true);
    await c.idle();
    assert.deepEqual(c.state.config.format, { width: 604, height: 404 });
    assert.equal(c.state.adoptFormat, null);
    assert.deepEqual(results, [{ productId: PID, uploadId: 'u1', adopted: true, widthMm: 604, heightMm: 404 }]);
    adopter.answer(true);
    assert.equal(results.length, 1, 'kein zweites Mal');
});

test('Nein, überholt, gleiches Format, unbrauchbar', async () => {
    const { c, adopter, results, fire } = await setup();
    const before = { ...c.state.config.format };
    await fire({ productId: PID, uploadId: 'u1', widthMm: 500, heightMm: 300 });
    adopter.answer(false);
    assert.deepEqual(c.state.config.format, before);
    assert.deepEqual(results.at(-1), { productId: PID, uploadId: 'u1', adopted: false, reason: 'declined' });
    // zweites Ereignis, während das erste offen ist: erstes wird abgelehnt beantwortet
    await fire({ productId: PID, uploadId: 'u2', widthMm: 500, heightMm: 300 });
    await fire({ productId: PID, uploadId: 'u3', widthMm: 510, heightMm: 300 });
    assert.deepEqual(results.at(-1), { productId: PID, uploadId: 'u2', adopted: false, reason: 'declined' });
    assert.equal(adopter.open.uploadId, 'u3');
    adopter.stop();
    assert.deepEqual(results.at(-1), { productId: PID, uploadId: 'u3', adopted: false, reason: 'declined' });
    // gleiches Format: sofort übernommen, ohne Rückfrage
    const s2 = await setup();
    const f = s2.c.state.config.format;
    await s2.fire({ productId: PID, uploadId: 'u4', widthMm: f.width, heightMm: f.height });
    assert.deepEqual(s2.results, [{ productId: PID, uploadId: 'u4', adopted: true, widthMm: f.width, heightMm: f.height }]);
    await s2.fire({ productId: PID, uploadId: 'u5', widthMm: 'x', heightMm: 300 });
    assert.deepEqual(s2.results.at(-1), { productId: PID, uploadId: 'u5', adopted: false, reason: 'invalid' });
    // fremdes Produkt: keine Antwort
    await s2.fire({ productId: 'fremd', uploadId: 'u6', widthMm: 300, heightMm: 300 });
    assert.equal(s2.results.length, 2);
});

test('Grenzen: außerhalb → outOfRange; nur gedreht erlaubt → übernehmbar; Server meldet Formatfehler → outOfRange, sonst invalid', async () => {
    const { results, fire, adopter } = await setup();
    await fire({ productId: PID, uploadId: 'a', widthMm: 50, heightMm: 300 });
    assert.deepEqual(results.at(-1), { productId: PID, uploadId: 'a', adopted: false, reason: 'outOfRange' });
    // 2000 × 500: Breite über 1500, gedreht 500 × 2000 passt (allowRotation) → Rückfrage
    await fire({ productId: PID, uploadId: 'b', widthMm: 2000, heightMm: 500 });
    assert.equal(adopter.open?.uploadId, 'b');
    adopter.stop();
    const server = await setup({ preview: () => ({ apiVersion: 1, valid: false, errors: [{ code: 'format.width_max' }], hints: [] }) });
    await server.fire({ productId: PID, uploadId: 'c', widthMm: 700, heightMm: 300 });
    assert.deepEqual(server.results.at(-1), { productId: PID, uploadId: 'c', adopted: false, reason: 'outOfRange' });
    assert.equal(server.c.state.adoptFormat, null);
    const broken = await setup({ preview: () => { throw new Error('netz'); } });
    await broken.fire({ productId: PID, uploadId: 'd', widthMm: 700, heightMm: 300 });
    assert.deepEqual(broken.results.at(-1), { productId: PID, uploadId: 'd', adopted: false, reason: 'invalid' });
});

test('Festformate ohne freie Eingabe → fixedFormat, außer ein Wert passt genau (auch gedreht)', async () => {
    const data = structuredClone(alu);
    data.groups.push({ technicalName: 'fmt', name: 'Format', type: 'format', required: true, values: [
        { technicalName: 'a4', name: 'A4', width: 210, height: 297 }, { technicalName: 'a3', name: 'A3', width: 297, height: 420 }] });
    for (const set of Object.values(data.sets || {})) set.push('fmt');
    const state = S.createState(data, { initial: START.request });
    assert.ok(S.formatGroup(data, state), 'Format-Gruppe sichtbar');
    assert.equal(A.adoptCheck(state, 300, 300), 'fixedFormat');
    assert.equal(A.adoptCheck(state, 297, 210), null);
    data.groups.at(-1).values.push({ technicalName: 'frei', name: 'Frei', width: null, height: null });
    assert.equal(A.adoptCheck(S.createState(data, { initial: START.request }), 300, 300), null);
});

test('Texte de-DE und en-GB vorhanden', async () => {
    for (const locale of ['de-DE', 'en-GB']) {
        const ctx = await makeCtx(locale);
        for (const k of ['adopt.title', 'adopt.pending', 'adopt.text', 'adopt.textNoPrice', 'adopt.yes', 'adopt.no']) assert.notEqual(ctx.t(k), k, `${locale} ${k}`);
    }
});
