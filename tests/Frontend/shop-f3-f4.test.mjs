// F3 (Restzeit bis Annahmeschluss, Betriebsferien) und F4 (Preisaufbau) – Vertrag 20.12.2026: calculate liefert
// orderDeadline, delivery[].closedDays und priceComposition (docs/contract/README.md „Annahmeschluss mit Restzeit …“).
import { test } from 'node:test';
import assert from 'node:assert/strict';
import { join } from 'node:path';
import { loadCases, loadConfigurators, makeCtx, NOW, SRC, textOf } from './helpers.mjs';

const S = await import(join(SRC, 'state.js'));
const R = await import(join(SRC, 'render.js'));
const U = await import(join(SRC, 'util.js'));
const { FixtureClient } = await import(join(SRC, 'api-client.js'));
const { MensuraController } = await import(join(SRC, 'controller.js'));

const loaded = loadConfigurators();
const cases = loadCases();
const alu = loaded.find((c) => c.name === 'aluverbund').data;
const DC = cases.find((c) => c.name === 'alu-mindestpreis-datencheck');
const OD = { timezone: 'Europe/Berlin', now: '2026-12-21T09:15:00+01:00', cutoff: '11:30', deadline: '2026-12-21T11:30:59+01:00', day: 'today' };

test('deadlineStatus: Restzeit aus Server-Zeitpunkten, Browser-Uhr zählt nur die verstrichene Zeit', () => {
    assert.deepEqual(U.deadlineStatus(OD, null, null), { minutesLeft: 135, passed: false, day: 'today', cutoff: '11:30', date: '2026-12-21' });
    // Browser-Uhr geht falsch (Jahre daneben) – zählt nicht, nur die 15 Minuten seit der Antwort
    const at = Date.UTC(2031, 0, 1);
    assert.equal(U.deadlineStatus(OD, at, at + 15 * 60000).minutesLeft, 120);
    assert.equal(U.deadlineStatus(OD, at, at + 3 * 3600000).passed, true);
    assert.equal(U.deadlineStatus({ ...OD, deadline: null }, null, null), null);
    assert.equal(U.deadlineStatus(undefined, null, null), null);
});

test('closedRanges: Werktage über ein Wochenende hinweg werden ein Zeitraum', () => {
    assert.deepEqual(U.closedRanges(['2026-12-24', '2026-12-25', '2026-12-28', '2026-12-29', '2026-12-30', '2026-12-31', '2027-01-01']), [{ from: '2026-12-24', to: '2027-01-01' }]);
    assert.deepEqual(U.closedRanges(['2026-12-31', '2026-12-24']), [{ from: '2026-12-24', to: '2026-12-24' }, { from: '2026-12-31', to: '2026-12-31' }]);
    assert.deepEqual(U.closedRanges(undefined), []);
});

test('deadlineText und closedText: Texte de-DE und en-GB, nächster Tag, abgelaufen', async () => {
    const de = await makeCtx('de-DE');
    const en = await makeCtx('en-GB');
    const state = { data: { orderCutoff: '11:30' }, result: { orderDeadline: OD }, resultAt: null };
    const info = { value: 'at-5', date: '2026-12-24', closedDays: ['2026-12-24', '2026-12-25', '2026-12-28'] };
    assert.equal(textOf(R.deadlineText(de, state, info)).trim(), 'Noch 2 Std. 15 Min. bestellen – Versand am Do., 24.12. (Zustellung je nach Versanddienstleister 1–3 Werktage später)');
    assert.equal(textOf(R.deadlineText(en, state, info)).trim(), 'Order within 2 h 15 min – dispatch on Thu 24/12 (delivery 1–3 working days later, depending on the carrier)');
    const later = { ...state, result: { orderDeadline: { ...OD, deadline: '2026-12-22T11:30:59+01:00', day: 'tomorrow' } } };
    assert.equal(textOf(R.deadlineText(de, later, info)).trim(), 'Annahmeschluss Di., 22.12., 11:30 Uhr – Versand am Do., 24.12. (Zustellung je nach Versanddienstleister 1–3 Werktage später)');
    const passed = { ...state, resultAt: 0 };
    const ctxLate = { ...de, now: () => new Date(4 * 3600000) };
    assert.match(R.deadlineText(ctxLate, passed, info), /data-lm-countdown="passed"/);
    assert.equal(textOf(R.closedText(de, info)).trim(), 'Betriebsferien bzw. Feiertage: Do., 24.12. – Mo., 28.12. – der Versandtermin berücksichtigt das schon.');
    assert.equal(R.closedText(de, { date: '2026-12-22' }), '');
});

test('Preisbox: Restzeit und Betriebsferien aus calculate, Controller merkt sich den Zeitpunkt der Antwort', async () => {
    const ctx = await makeCtx();
    const base = new FixtureClient({ configurators: loaded.map((c) => c.data), cases, now: () => NOW });
    const client = { ...base, calculate: async (configuration, opts) => {
        const res = await base.calculate(configuration, opts);
        return { ...res, orderDeadline: OD, delivery: (res.delivery || []).map((d) => (d.value === configuration.deliveryValue ? { ...d, closedDays: ['2026-12-24'] } : d)) };
    } };
    const c = new MensuraController({ data: alu, client, debounceMs: 0, typingDebounceMs: 0, initial: DC.request, clock: () => ctx.now().getTime() });
    await c.calculateNow();
    assert.equal(c.state.resultAt, ctx.now().getTime());
    const html = R.renderConfigurator(ctx, c.state);
    assert.match(html, /data-lm-countdown="\d+"/);
    assert.match(textOf(html), /Noch \d+ Std\. \d+ Min\. bestellen/);
    assert.match(html, /data-lm-closed="2026-12-24"/);
    // refresh rechnet auch ohne Änderung neu
    const calls = [];
    const counting = { ...client, calculate: async (...a) => { calls.push(a); return client.calculate(...a); } };
    c.client = counting;
    await c.calculateNow();
    assert.equal(calls.length, 0, 'gleiche Konfiguration: kein neuer Abruf');
    await c.refresh();
    assert.equal(calls.length, 1);
});

test('F4 Preisaufbau: Ware mit „Mindestpreis greift“ und Daten-Check als eigene Zeile, Summe = Preis', async () => {
    const ctx = await makeCtx();
    const result = DC.expected;
    const html = R.priceComposition(ctx, result);
    const text = textOf(html);
    assert.match(text, /Ware \(Mindestpreis greift\)\s*12,50\s€/);
    assert.match(text, /Daten-Check\s*4,90\s€/);
    assert.ok(Math.abs(result.priceComposition.goods + result.priceComposition.flats.reduce((a, f) => a + f.amount, 0) - result.price.total) < 0.001);
    // brutto
    assert.match(textOf(R.priceComposition(ctx, result, 1.19)), /5,83\s€/);
    // Mindestfläche
    const area = { price: { total: 20, area: 0.5, areas: { minArea: 1, billed: 1 }, minimumApplied: false }, priceComposition: { goods: 20, flats: [] } };
    assert.match(textOf(R.priceComposition(ctx, area)), /Ware \(Mindestfläche 1 m² berechnet\)/);
    // nichts zu erklären → nichts zeigen; ohne Feld (älteres Backend) ebenso
    assert.equal(R.priceComposition(ctx, { price: { total: 20, area: 2, minimumApplied: false }, priceComposition: { goods: 20, flats: [] } }), '');
    assert.equal(R.priceComposition(ctx, { price: DC.expected.price }), '');
    // allgemeine Pauschale ohne Namen
    assert.match(textOf(R.priceComposition(ctx, { price: DC.expected.price, priceComposition: { goods: 12.5, flats: [{ group: null, value: null, label: null, amount: 4.9 }] } })), /Pauschale je Position/);
    // in der Preisbox
    const c = new MensuraController({ data: alu, client: new FixtureClient({ configurators: loaded.map((x) => x.data), cases, now: () => NOW }), debounceMs: 0, typingDebounceMs: 0, initial: DC.request });
    await c.calculateNow();
    assert.match(R.renderConfigurator(ctx, c.state), /data-lm-composition/);
});
