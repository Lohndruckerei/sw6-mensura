// Rendering beider Varianten und Ablauf Steuerung → Fixture-Client → Darstellung (ohne Shop, ohne DOM).
import { test } from 'node:test';
import assert from 'node:assert/strict';
import { join } from 'node:path';
import { loadCases, loadConfigurators, loadTestData, makeCtx, NOW, SRC, textOf } from './helpers.mjs';

const S = await import(join(SRC, 'state.js'));
const R = await import(join(SRC, 'render.js'));
const { FixtureClient, StoreApiClient, addWorkdays } = await import(join(SRC, 'api-client.js'));
const { MensuraController } = await import(join(SRC, 'controller.js'));

const configurators = loadConfigurators().map((c) => c.data);
const alu = configurators.find((d) => d.productId === '0194e1a0000070008000000000000a01');
const cases = loadCases();
const byName = Object.fromEntries(cases.map((c) => [c.name, c]));
const ACRYL = '0194e1a0000070008000000000000b02';
const ctx = await makeCtx('de-DE');
const ctxEn = await makeCtx('en-GB');

const ALU = '0194e1a0000070008000000000000b01';
// Sollwerte, Namen und Grenzen kommen aus den Fixtures (docs/contract/fixtures) – keine festen Zahlen, damit eine
// Datenänderung im Sortiment nicht jeden Test bricht. Startzustand der Tests ist der Beispielfall Mindestpreis
// (die Vorbelegung des Konfigurators ist kein Beispielfall und hätte keinen Preis).
const START = byName['alu-mindestpreis'];
const money = (v) => ctx.fmt.money(v).replace(/\u00a0/g, ' ');
const reEsc = (t) => t.replace(/[.*+?^${}()|[\]\\]/g, '\\$&').replace(/\u00a0| /g, '\\s');
const groupOf = (data, name) => data.groups.find((g) => g.technicalName === name);
const valueOf = (data, g, v) => groupOf(data, g).values.find((x) => x.technicalName === v);
const materialOf = (data, id) => data.materials.find((m) => m.id === id);
const qtyOf = (cfg) => cfg.motifs * cfg.perMotif;
const pieceArea = (cfg) => (cfg.format.width * cfg.format.height) / 1e6;
/** Hinweistext ohne führendes „%group%: “ (die Gruppe steht im HTML fett, textOf trennt sie ab) */
const afterGroup = (key, params) => ctx.t(key, { ...params, group: '' }).replace(/^:\s*/, '');
/** Wert einer Gruppe, den es bei `has` gibt, bei `hasNot` aber nicht (availableForMaterials) */
function exclusiveValue(data, g, has, hasNot) {
    const v = groupOf(data, g).values.find((x) => S.isAvailable(x, materialOf(data, has)) && !S.isAvailable(x, materialOf(data, hasNot)));
    assert.ok(v, `Fixture: ${g} braucht einen Wert nur für ${has}`);
    return v;
}
/** Kopie der Daten mit niedrigerer Höchsthöhe für Acryl (im Sortiment haben Alu und Acryl dieselben Grenzen) */
function withAcrylHeightMax(max) {
    const d = structuredClone(alu);
    materialOf(d, ACRYL).limits.heightMax = max;
    return d;
}

const client = (configs = configurators) => new FixtureClient({ configurators: configs, cases, now: () => NOW });
async function controller(opts = {}) {
    const c = new MensuraController({ data: alu, client: opts.client || client(), debounceMs: 0, initial: START.request, ...opts });
    await c.calculateNow();
    return c;
}

test('Fixture-Client: jeder Beispielfall liefert genau sein Sollergebnis', async () => {
    const fc = client();
    for (const c of cases) {
        // Preise je Kachel nur auf Anfrage (alternatives: true), wie im Vertrag
        const res = await fc.calculate(c.request, { alternatives: Boolean(c.expected.alternatives) });
        const { delivery, ...rest } = res;
        assert.deepEqual(rest, c.expected, c.name);
        assert.ok(Array.isArray(delivery));
    }
});

test('Fixture-Client: unbekannte Konfiguration → normalisiert, kein Preis (Frontend rechnet nie)', async () => {
    const res = await client().calculate({ ...START.request, perMotif: START.request.perMotif + 2 });
    assert.equal(res.price, undefined);
    assert.ok(res.hints.some((h) => h.code === 'fixture.no_price'));
    const lim = materialOf(alu, ACRYL).limits;
    const bad = await client().calculate({ ...START.request, materialId: ACRYL, format: { width: lim.widthMin, height: lim.heightMax + 20 } });
    assert.equal(bad.valid, false);
    assert.equal(bad.errors[0].code, 'format.height_max');
    assert.deepEqual(bad.errors[0].fix, { 'format.height': lim.heightMax });
});

test('Liefertermine (Fixture-Client): Werktage ab Samstag, 07.11.2026', () => {
    assert.equal(addWorkdays(NOW, 5), '2026-11-13');
    assert.equal(addWorkdays(NOW, 3), '2026-11-11');
});

test('kompakt: Startzustand (Beispielfall Mindestpreis) zeigt Sollpreis und Hinweise, nummerierte Abschnitte, Hilfe an jedem Feld', async () => {
    const c = await controller();
    const exp = START.expected;
    assert.equal(c.state.result.price.total, exp.price.total);
    const html = R.renderConfigurator(ctx, c.state);
    const text = textOf(html);
    for (const s of ['Material', 'Format & Auflage', 'Druck & Weiterverarbeitung']) assert.ok(text.includes(s), s);
    assert.equal((html.match(/class="lm-sec__no"/g) || []).length, 3, 'drei Abschnitte, Stückzahl beim Format');
    const piece = pieceArea(START.request);
    const qty = qtyOf(START.request);
    assert.ok(text.includes(ctx.t('area.summary', { piece: ctx.fmt.num(piece), count: ctx.fmt.int(qty), total: ctx.fmt.num(piece * qty) }).replace(/ /g, ' ')), 'Gesamtfläche beim Format');
    assert.ok(text.includes(money(exp.price.total)));
    for (const h of exp.hints) assert.ok(text.includes(h.message), `Hinweis ${h.code}`);
    assert.ok(text.includes('netto zzgl. MwSt.'));
    // jedes Feld (Label) hat ein Hilfe-Symbol
    const labels = html.match(/<label /g).length;
    const helps = (html.match(/class="lm-help"/g) || []).length;
    assert.ok(helps >= labels, `Hilfe ${helps} < Felder ${labels}`);
    // Materialliste gruppiert nach Kalkulation, Auswahllisten mit Preis-Hinweis
    for (const name of new Set(alu.materials.map((m) => m.calculation.name))) assert.match(html, new RegExp(`<optgroup label="${reEsc(name)}">`));
    const mat = materialOf(alu, START.request.materialId);
    const hinted = S.optionGroups(alu, c.state).filter((g) => g.displayType === 'select')
        .flatMap((g) => S.allowedValues(g, mat).filter((v) => v.priceHint && v.priceHint !== 'ohne Aufpreis'));
    assert.ok(hinted.length > 0, 'Fixture: Auswahlliste mit Aufpreis');
    for (const v of hinted) assert.ok(text.includes(`${v.name} · ${v.priceHint}`), v.technicalName);
    // gültiger Preis → Warenkorb aktiv
    assert.match(html, /data-lm-action="cart" >/);
    assert.ok(!/data-lm-action="cart" disabled/.test(html));
});

test('kompakt: Weg zum Beispielfall Comdatek – Sollpreis, je Stück, je m², Fläche vom Backend', async () => {
    const k = byName['alu-comdatek-353'];
    const req = k.request;
    const p = k.expected.price;
    const c = await controller();
    c.dispatch({ type: 'format', width: req.format.width, height: req.format.height });
    if (req.motifs !== c.state.config.motifs) c.dispatch({ type: 'motifs', value: req.motifs });
    c.dispatch({ type: 'perMotif', value: req.perMotif });
    for (const [g, v] of Object.entries(req.options)) c.dispatch({ type: 'option', group: g, value: v });
    if (req.deliveryValue) c.dispatch({ type: 'delivery', value: req.deliveryValue });
    await c.idle();
    assert.equal(c.state.result.price.total, p.total);
    const text = textOf(R.renderPrice(ctx, c.state));
    for (const v of [p.total, p.perPiece, p.perSqm]) assert.ok(text.includes(money(v)), money(v));
    assert.ok(text.includes(`${ctx.fmt.num(p.area)} m²`));
    assert.ok(textOf(R.renderCompact(ctx, c.state)).includes(`= ${ctx.fmt.num(p.area)} m² gesamt`), 'Fläche vom Backend');
    // nur die letzte Anfrage zählt, entprellt: höchstens Start + 1 weitere Berechnung
    assert.ok(c.client.calls.length <= 2, `Aufrufe: ${c.client.calls.length}`);
});

test('Materialwechsel mit zu großer Höhe: Hinweis-Box, markiertes Feld, fix-Schaltfläche, kein Warenkorb', async () => {
    const aluMax = materialOf(alu, ALU).limits.heightMax;
    const max = Math.round(aluMax / 2);
    const height = Math.round((aluMax * 3) / 4);
    const data = withAcrylHeightMax(max);
    const only = exclusiveValue(data, 'farbigkeit', ALU, ACRYL);
    const initial = { ...START.request, format: { width: START.request.format.width, height }, options: { ...START.request.options, farbigkeit: only.technicalName } };
    // Gruppen, die bei Acryl wegfallen, mit einem Wert ≠ Standard belegen (nur dann gibt es den Hinweis „entfällt“)
    const aluMat = materialOf(data, ALU);
    const acrylGroups = S.activeGroupNames(data, { ...initial, materialId: ACRYL });
    for (const n of S.activeGroupNames(data, initial).filter((x) => !acrylGroups.includes(x))) {
        const v = S.allowedValues(groupOf(data, n), aluMat).find((x) => x.technicalName !== S.defaultValue(data, n, aluMat));
        if (v) initial.options[n] = v.technicalName;
    }
    const c = await controller({ data, client: client([data]), initial });
    const before = S.activeGroupNames(data, c.state.config);
    c.dispatch({ type: 'material', id: ACRYL });
    await c.idle();
    const after = S.activeGroupNames(data, c.state.config);
    const html = R.renderConfigurator(ctx, c.state);
    const text = textOf(html);
    const mName = materialOf(data, ACRYL).calculation.name;
    assert.ok(text.includes(ctx.t('notice.title')));
    for (const g of before.filter((n) => !after.includes(n) && initial.options[n] && initial.options[n] !== S.defaultValue(data, n, aluMat))) {
        assert.ok(text.includes(ctx.t('notice.removed', { group: groupOf(data, g).name, material: mName, value: valueOf(data, g, initial.options[g]).name })), `entfällt: ${g}`);
    }
    const to = valueOf(data, 'farbigkeit', c.state.config.options.farbigkeit);
    assert.ok(text.includes(afterGroup('notice.reset', { material: mName, from: only.name, to: to.name })), 'Farbigkeit zurückgesetzt');
    assert.ok(text.includes(ctx.t('notice.keep')));
    assert.ok(text.includes(ctx.t('fix.format', { value: ctx.fmt.int(max) })));
    assert.match(html, new RegExp(`data-lm-fix="\\{&quot;format.height&quot;:${max}\\}"`));
    assert.match(html, /aria-invalid="true"/);
    assert.match(html, /data-lm-action="cart" disabled/);
    assert.ok(text.includes('Bitte zuerst die markierten Angaben anpassen'));
    assert.match(html, /lm-pv is-bad/);
    // fix übernehmen → neue Berechnung, Fehler weg
    c.dispatch({ type: 'fix', fix: { 'format.height': max } });
    await c.idle();
    assert.deepEqual(S.currentErrors(c.state), []);
    assert.equal(c.state.config.format.height, max);
});

test('Sollergebnis „Acryl zu hoch“ (Backend-Texte) wird nach code dargestellt', () => {
    const c = byName['acryl-hoehe-zu-gross'];
    const err = c.expected.errors[0];
    let s = S.createState(alu, { initial: c.request });
    s = S.apply(s, { type: 'result', result: structuredClone(c.expected) });
    const html = R.renderConfigurator(ctx, s);
    const text = textOf(html);
    assert.match(html, new RegExp(`data-lm-code="${reEsc(err.code)}"`));
    assert.ok(text.includes(err.message));
    for (const h of c.expected.hints) assert.ok(text.includes(h.message), h.code);
    assert.ok(text.includes(ctx.t('fix.format', { value: ctx.fmt.int(err.fix['format.height']) })));
});

test('Beispielfall Großformat: Sollpreis im Preisblock', async () => {
    const k = byName['alu-grossformat'];
    const c = await controller({ initial: k.request });
    assert.equal(c.state.result.price.total, k.expected.price.total);
    assert.ok(textOf(R.renderPrice(ctx, c.state)).includes(money(k.expected.price.total)));
});

test('geführt: Reiter, Kacheln mit Badges/ab-Preis, automatisch weiter, Ihr Produkt mit Ändern-Links', async () => {
    const c = await controller({ layout: 'guided' });
    const mat = materialOf(alu, START.request.materialId);
    const groups = S.optionGroups(alu, c.state);
    let html = R.renderConfigurator(ctx, c.state);
    assert.match(html, /aria-current="step"/);
    assert.ok(textOf(html).includes('Welches Material soll es sein?'));
    assert.match(html, /class="lm-tile btn btn-outline-secondary text-start active" data-lm-action="material"/);
    assert.match(html, /class="nav nav-tabs"/, 'Reiter im Theme-Stil (Bootstrap nav-tabs)');
    for (const b of mat.badges) assert.ok(textOf(html).includes(b), `Badge ${b}`);
    assert.ok(textOf(html).includes(ctx.t('guided.fromPrice', { price: money(mat.fromPricePerSqm) })), 'ab-Preis');
    assert.match(html, new RegExp(`data-lm-action="step" data-lm-value="group:${reEsc(groups[0].technicalName)}">ändern<`));
    const labels = [...html.matchAll(/<span class="lm-steps__n"[^>]*>[^<]*<\/span>([^<]+)<\/button>/g)].map((m) => m[1].replace(/&amp;/g, '&'));
    assert.deepEqual(labels, ['Material', 'Format & Stückzahl', ...groups.map((g) => g.name), 'Lieferzeit']);
    // Format-Schritt: Schnellwahl nur innerhalb der Grenzen
    c.dispatch({ type: 'step', key: 'format' });
    html = R.renderConfigurator(ctx, c.state);
    assert.ok(textOf(html).includes(`Wie groß soll ${mat.name} sein – und wie viele?`));
    assert.ok(textOf(html).includes('DIN A4'));
    assert.match(html, /data-lm-field="perMotif"/, 'Stückzahl im Format-Schritt');
    assert.ok(textOf(html).includes(`= ${ctx.fmt.num(pieceArea(START.request) * qtyOf(START.request))} m² gesamt`));
    // Optionsschritt: Kacheln mit Preis-Hinweis
    const g = groups.find((x) => S.allowedValues(x, mat).some((v) => v.priceHint && v.priceHint !== 'ohne Aufpreis'));
    c.dispatch({ type: 'step', key: `group:${g.technicalName}` });
    html = R.renderConfigurator(ctx, c.state);
    for (const v of S.allowedValues(g, mat)) {
        assert.ok(textOf(html).includes(v.name), v.name);
        if (v.priceHint) assert.ok(textOf(html).includes(v.priceHint), v.priceHint);
    }
});

test('geführt: Preismatrix Menge × Lieferzeit mit Datum; Klick wählt beides', async () => {
    const c = await controller({ layout: 'guided', step: 'delivery' });
    assert.ok(c.client.calls.at(-1).matrix, 'geführt fragt die Matrix an');
    const mat = materialOf(alu, START.request.materialId);
    const deliveries = S.allowedValues(S.deliveryGroup(alu), mat);
    const current = deliveries.find((d) => d.technicalName === START.request.deliveryValue);
    const other = deliveries.find((d) => d !== current);
    assert.ok(current && other, 'Fixture: mindestens zwei Lieferzeiten');
    let html = R.renderConfigurator(ctx, c.state);
    assert.match(html, /<table class="lm-matrix table table-hover align-middle">/);
    assert.ok(textOf(html).includes('Wann brauchen Sie die Ware?'));
    assert.match(html, new RegExp(`data-lm-action="delivery" data-lm-value="${reEsc(other.technicalName)}" aria-pressed="false"`), 'Lieferzeit als Kachel');
    for (const d of deliveries) {
        assert.ok(textOf(html).includes(d.name), d.name);
        assert.ok(textOf(html).includes(ctx.fmt.date(addWorkdays(NOW, d.deliveryDays))), `Liefertermin ${d.name}`);
    }
    const q = qtyOf(START.request);
    const price = money(START.expected.price.total);
    assert.match(html, new RegExp(`data-lm-quantity="${q}" data-lm-delivery="${reEsc(current.technicalName)}" aria-pressed="true" aria-label="${q} Stk, ${reEsc(current.name)}: ${reEsc(price)}">${reEsc(price)}<`));
    assert.equal((html.match(/data-lm-action="matrix"/g) || []).length, alu.quantitySteps.length * deliveries.length);
    const pick = alu.quantitySteps.find((x) => x !== q);
    c.dispatch({ type: 'matrix', quantity: pick, delivery: other.technicalName });
    await c.idle();
    html = R.renderConfigurator(ctx, c.state);
    assert.match(html, new RegExp(`data-lm-quantity="${pick}" data-lm-delivery="${reEsc(other.technicalName)}" aria-pressed="true"`));
    assert.equal(c.state.config.perMotif, pick);
    assert.equal(c.state.config.deliveryValue, other.technicalName);
    assert.match(html, /data-lm-action="cart"/, 'letzter Schritt bietet den Warenkorb');
});

test('Umschalten kompakt ↔ geführt ohne Verlust der Auswahl (auch im Rendering)', async () => {
    const k = byName['alu-comdatek-353'];
    const req = k.request;
    const c = await controller({ initial: req });
    c.dispatch({ type: 'layout', value: 'guided' });
    await c.idle();
    const text = textOf(R.renderSummary(ctx, c.state));
    assert.ok(text.includes(`${ctx.fmt.int(req.format.width)} × ${ctx.fmt.int(req.format.height)} mm`));
    for (const g of S.optionGroups(alu, c.state)) assert.ok(text.includes(valueOf(alu, g.technicalName, req.options[g.technicalName]).name), g.technicalName);
    assert.ok(text.includes(`${req.motifs} × ${req.perMotif} = ${qtyOf(req)} Stk`));
    assert.equal(c.state.result.price.total, k.expected.price.total);
});

test('Annahmeschluss und Liefertermin im Preisblock', async () => {
    const c = await controller();
    const dv = valueOf(alu, S.deliveryGroup(alu).technicalName, START.request.deliveryValue);
    const text = textOf(R.renderPrice(ctx, c.state));
    assert.ok(text.includes(`${ctx.t('delivery.title')} ${dv.name}: ${ctx.fmt.date(addWorkdays(NOW, dv.deliveryDays))}`));
    // NOW ist ein Samstag: kein Countdown und kein „für heute vorbei“, nur die Regel
    const rule = ctx.t('delivery.cutoff', { time: alu.orderCutoff });
    assert.ok(text.includes(rule));
    assert.ok(!text.includes('noch ') && !text.includes('für heute vorbei'));
    const [h, m] = alu.orderCutoff.split(':').map(Number);
    const left = h * 60 + m - 9 * 60;
    const weekday = { ...ctx, now: () => new Date(2026, 10, 9, 9, 0) };
    assert.ok(textOf(R.renderPrice(weekday, c.state)).includes(`${rule} · ${ctx.t('delivery.cutoffLeft', { hours: Math.floor(left / 60), minutes: left % 60 })}`));
    const late = { ...ctx, now: () => new Date(2026, 10, 9, h + 1, m) };
    assert.ok(textOf(R.renderPrice(late, c.state)).includes(`Annahmeschluss ${alu.orderCutoff} Uhr ist für heute vorbei`));
});

test('brutto umschaltbar, wenn das Backend totalGross liefert; sonst kein Schalter', async () => {
    const c = await controller();
    assert.equal(c.state.result.price.totalGross ?? null, null, 'Fixture ohne Bruttopreis');
    assert.ok(!R.renderPrice(ctx, c.state).includes('data-lm-action="gross"'));
    const r = structuredClone(c.state.result);
    r.price.totalGross = Math.round(r.price.total * 119) / 100;
    let s = S.apply(c.state, { type: 'result', result: r });
    s = S.apply(s, { type: 'gross', value: true });
    const text = textOf(R.renderPrice(ctx, s));
    assert.ok(text.includes(money(r.price.totalGross)));
    assert.ok(text.includes('inkl. MwSt.'));
});

test('abgerechnete Fläche (billedArea/minimumArea) im Live-Preis und beim Format, nur wenn größer als die echte Fläche', async () => {
    const c = await controller();
    const piece = pieceArea(START.request);
    const total = piece * qtyOf(START.request);
    const billed = Math.ceil(total) + 1;
    const r = structuredClone(c.state.result);
    r.price.areas = { piece, total, billed, minArea: billed, rounding: 0.1 };
    const s = S.apply(c.state, { type: 'result', result: r });
    const price = textOf(R.renderPrice(ctx, s));
    assert.ok(price.includes(`abgerechnete Fläche ${ctx.fmt.num(billed)} m² (Mindestfläche ${ctx.fmt.num(billed)} m²)`), price);
    assert.ok(textOf(R.renderCompact(ctx, s)).includes(`= ${ctx.fmt.num(total)} m² gesamt (abgerechnet ${ctx.fmt.num(billed)} m²)`));
    // Sollergebnis ohne Mehrfläche bzw. gleich der Fläche: keine Zeile
    assert.ok(!textOf(R.renderPrice(ctx, c.state)).includes('abgerechnete Fläche'));
});

test('Folie (Vertrags-Beispielfälle): Mindestfläche und Schrittweite – abgerechnete Fläche im Live-Preis', async () => {
    const folie = configurators.find((d) => d.productId === '0194e1a0000070008000000000000a02');
    assert.ok(folie, 'fixtures/configurator/folie.json');
    for (const name of ['folie-mindestflaeche', 'folie-schrittweite']) {
        const k = byName[name];
        const c = new MensuraController({ data: folie, client: client(), debounceMs: 0, initial: k.request });
        await c.calculateNow();
        assert.equal(c.state.result.price.total, k.expected.price.total, name);
        const a = k.expected.price.areas;
        const price = textOf(R.renderPrice(ctx, c.state));
        const area = textOf(R.renderCompact(ctx, c.state));
        if (a.billed > a.total) {
            assert.ok(price.includes(`abgerechnete Fläche ${ctx.fmt.num(a.billed)} m²`), `Preisblock ${name}: ${price}`);
            assert.ok(area.includes(`(abgerechnet ${ctx.fmt.num(a.billed)} m²)`), `Format ${name}`);
        } else {
            assert.ok(!price.includes('abgerechnete Fläche'), name);
        }
        assert.ok(price.includes(ctx.fmt.money(k.expected.price.total).replace('\u00a0', ' ')), `Gesamtpreis ${name}`);
    }
});

test('Anzeige-Schalter: Aufpreise, Fläche, je m²/je Stück, ab-Preis abschaltbar – Gesamtpreis bleibt', async () => {
    const mat = materialOf(alu, START.request.materialId);
    const normal = textOf(R.renderConfigurator(ctx, (await controller()).state));
    const hints = [...new Set(alu.groups.flatMap((g) => S.allowedValues(g, mat).map((v) => v.priceHint)).filter((h) => h && h !== 'ohne Aufpreis' && normal.includes(h)))];
    assert.ok(hints.length > 0, 'Fixture: sichtbare Aufpreise');
    const data = structuredClone(alu);
    data.display = { showPriceHints: false, showArea: false, showPerSqm: false, showPerPiece: false, showFromPrice: false };
    const c = await controller({ data, client: client([data]) });
    const html = R.renderConfigurator(ctx, c.state);
    const text = textOf(html);
    assert.ok(text.includes(money(START.expected.price.total)), 'Gesamtpreis sichtbar');
    for (const hidden of [...hints, 'Fläche gesamt', 'Fläche: ']) assert.ok(!text.includes(hidden), `sichtbar: ${hidden}`);
    // je m²/je Stück im Preisblock (Hilfetexte aus den Daten dürfen „je m²“ enthalten)
    const priceText = textOf(R.renderPrice(ctx, c.state));
    for (const hidden of ['je m²', 'je Stück']) assert.ok(!priceText.includes(hidden), `Preisblock: ${hidden}`);
    const guided = textOf(R.renderGuided(ctx, S.apply(c.state, { type: 'step', key: 'material' })));
    assert.ok(!guided.includes(ctx.t('guided.fromPrice', { price: money(mat.fromPricePerSqm) })));
    // je Gruppe: eine Gruppe ohne Aufpreis-Hinweis, die anderen weiter mit
    const hintsOf = (g) => S.allowedValues(groupOf(alu, g), mat).map((v) => v.priceHint).filter((h) => h && h !== 'ohne Aufpreis');
    const names = S.optionGroups(alu, c.state).map((g) => g.technicalName);
    const own = (g) => hintsOf(g).filter((h) => names.every((o) => o === g || !hintsOf(o).includes(h)));
    const off = names.find((g) => own(g).length > 0);
    const on = names.find((g) => g !== off && own(g).length > 0);
    assert.ok(off && on, 'Fixture: zwei Gruppen mit eigenen Aufpreisen');
    const perGroup = structuredClone(alu);
    groupOf(perGroup, off).showPriceHint = false;
    const compact = textOf(R.renderCompact(ctx, S.createState(perGroup, { initial: START.request })));
    for (const h of own(off)) assert.ok(!compact.includes(h), `${off} ohne Aufpreis: ${h}`);
    for (const h of own(on)) assert.ok(compact.includes(h), `${on} weiter mit Aufpreis: ${h}`);
});

test('Netzfehler: Hinweis mit „Erneut versuchen“, kein Warenkorb', async () => {
    const failing = { calculate: async () => { throw new Error('offline'); }, addToCart: async () => ({ ok: false }) };
    const c = await controller({ client: failing });
    assert.equal(c.state.netError, true);
    const html = R.renderPrice(ctx, c.state);
    assert.match(html, /data-lm-action="retry"/);
    assert.match(html, /data-lm-action="cart" disabled/);
});

test('veraltete Antworten werden verworfen (nur die letzte Anfrage zählt)', async () => {
    const target = byName['alu-grossformat'];
    assert.equal(S.configKey({ ...START.request, format: target.request.format }), S.configKey(target.request), 'Fixture: Großformat = Start mit anderem Format');
    const slow = client();
    const orig = slow.calculate.bind(slow);
    let first = true;
    slow.calculate = async (cfg, o) => {
        if (first) { first = false; await new Promise((r) => setTimeout(r, 30)); }
        return orig(cfg, o);
    };
    const c = new MensuraController({ data: alu, client: slow, debounceMs: 0, initial: START.request });
    const p1 = c.calculateNow();
    c.dispatch({ type: 'format', ...target.request.format });
    await c.idle();
    await p1;
    assert.equal(c.state.result.price.total, target.expected.price.total);
});

test('Warenkorb: gültig → ok; ungültig → Ergebnis mit Fehlern übernommen', async () => {
    const c = await controller();
    assert.equal((await c.addToCart()).ok, true);
    c.dispatch({ type: 'material', id: ACRYL });
    c.dispatch({ type: 'format', height: materialOf(alu, ACRYL).limits.heightMax + 20 });
    const res = await c.addToCart();
    assert.equal(res.ok, false);
    assert.equal(S.currentErrors(c.state)[0].code, 'format.height_max');
});

test('Store-API-Client: Pfade, Header, Kontext-Token', async () => {
    const seen = [];
    const fetchImpl = async (url, init) => {
        seen.push({ url, init });
        return { ok: true, status: 200, headers: { get: (h) => (h === 'sw-context-token' ? 'neu' : null) }, json: async () => ({ apiVersion: 1 }) };
    };
    const api = new StoreApiClient({ baseUrl: '/shop/store-api/', accessKey: 'SWSC123', contextToken: 'alt', fetchImpl });
    await api.configurator(alu.productId);
    await api.calculate(byName['alu-mindestpreis'].request, { matrix: true });
    assert.equal(seen[0].url, `/shop/store-api/ld-mensura/product/${alu.productId}/configurator`);
    assert.equal(seen[0].init.method, 'GET');
    assert.equal(seen[0].init.headers['sw-access-key'], 'SWSC123');
    assert.equal(seen[0].init.headers['sw-context-token'], 'alt');
    assert.equal(seen[1].url, '/shop/store-api/ld-mensura/calculate');
    assert.deepEqual(JSON.parse(seen[1].init.body), { configuration: byName['alu-mindestpreis'].request, matrix: true });
    assert.equal(seen[1].init.headers['sw-context-token'], 'neu', 'neues Token aus der Antwort wird weiterverwendet');
});

test('Storefront-Client: Routen im Sitzungskontext, bei 404 Ausweichen auf die Store-API (nur Lesen), Warenkorb nie ohne Sitzung', async () => {
    const { StorefrontClient } = await import(join(SRC, 'api-client.js'));
    const seen = [];
    const reply = (status, json) => ({ ok: status < 300, status, json: async () => json });
    const routes = { ok: true };
    const fetchImpl = async (url, init) => {
        seen.push({ url, init });
        if (!routes.ok) return reply(404, { errors: [] });
        return reply(200, { apiVersion: 1, url });
    };
    const fallback = { configurator: async () => ({ apiVersion: 1, from: 'store-api' }), calculate: async () => ({ apiVersion: 1, from: 'store-api' }) };
    const sf = new StorefrontClient({ baseUrl: 'http://shop.test/en/', fallback, fetchImpl });
    await sf.configurator(alu.productId);
    await sf.calculate(byName['alu-mindestpreis'].request, { matrix: true });
    assert.equal(seen[0].url, `http://shop.test/en/ld-mensura/configurator/${alu.productId}`);
    assert.equal(seen[1].url, 'http://shop.test/en/ld-mensura/calculate');
    assert.deepEqual(JSON.parse(seen[1].init.body), { configuration: byName['alu-mindestpreis'].request, matrix: true });
    assert.equal(seen[1].init.credentials, 'same-origin');
    assert.ok(!('sw-context-token' in seen[1].init.headers) && !('sw-access-key' in seen[1].init.headers), 'kein Token/Schlüssel nötig');
    assert.equal((await sf.addToCart(byName['alu-mindestpreis'].request)).ok, true);
    // Routen fehlen (404): Lesen über die Store-API, Warenkorb schlägt fehl statt in einen fremden Warenkorb zu legen
    routes.ok = false;
    const sf2 = new StorefrontClient({ baseUrl: '', fallback, fetchImpl });
    assert.equal((await sf2.configurator(alu.productId)).from, 'store-api');
    assert.equal((await sf2.calculate(byName['alu-mindestpreis'].request)).from, 'store-api');
    await assert.rejects(() => sf2.addToCart(byName['alu-mindestpreis'].request), /cart 404/);
});

test('geführt ohne Lieferzeit-Gruppe: letzter Schritt heißt „Bestellen“, keine leere Lieferzeit-Frage', () => {
    const data = structuredClone(alu);
    data.groups = data.groups.filter((g) => g.type !== 'delivery');
    const s = S.createState(data, { layout: 'guided', step: 'delivery' });
    const html = R.renderGuided(ctx, s);
    const text = textOf(html);
    assert.ok(text.includes('Bestellen'), 'Schritt-Name');
    assert.ok(text.includes('Alles richtig? Dann ab in den Warenkorb.'));
    assert.ok(!text.includes('Wann brauchen Sie die Ware?'));
    assert.match(html, /data-lm-action="cart"/);
});

test('Gruppe ohne Vorauswahl (preselect false): „Bitte wählen“, Fehler option.choose am Feld, kein Preis/Warenkorb/Weiter', async () => {
    const data = structuredClone(alu);
    // Pflichtgruppe mit mehreren Werten (nicht Farbigkeit, die kommt unten beim Materialwechsel)
    const name = S.activeGroupNames(data, START.request).find((n) => n !== 'farbigkeit' && groupOf(data, n).required && groupOf(data, n).values.length > 1);
    assert.ok(name, 'Fixture: Pflichtgruppe mit Auswahl');
    const grp = groupOf(data, name);
    grp.preselect = false;
    // laut Vertrag fehlt die Gruppe dann in allen Vorbelegungen
    delete data.defaults.options[name];
    for (const m of data.materials) if (m.defaults) delete m.defaults[name];
    const initial = { ...START.request, options: Object.fromEntries(Object.entries(START.request.options).filter(([g]) => g !== name)) };
    const c = await controller({ data, client: client([data]), initial });
    assert.equal(c.state.config.options[name], undefined, 'nichts vorausgewählt');
    // robust: auch wenn eine Vorbelegung die Gruppe doch nennt, wird sie bei preselect false nicht übernommen
    const leaky = structuredClone(data);
    const some = grp.values.at(-1).technicalName;
    leaky.defaults.options[name] = some;
    for (const m of leaky.materials) m.defaults = { ...(m.defaults || {}), [name]: some };
    assert.equal(S.createState(leaky).config.options[name], undefined);
    const err = S.currentErrors(c.state).find((e) => e.code === 'option.choose');
    assert.equal(err?.field, `options.${name}`);
    assert.equal(S.canOrder(c.state), false);
    const html = R.renderConfigurator(ctx, c.state);
    if (grp.displayType === 'select') assert.match(html, /<option value="" selected disabled>Bitte wählen<\/option>/);
    assert.ok(textOf(html).includes(`Bitte ${grp.name} wählen`), 'Fehler am Feld');
    assert.match(html, /data-lm-action="cart" disabled/);
    assert.ok(!html.includes('lm-total__value'), 'kein Preis');
    const guided = R.renderGuided(ctx, S.apply(S.apply(c.state, { type: 'layout', value: 'guided' }), { type: 'step', key: `group:${name}` }));
    assert.match(guided, /data-lm-action="next" disabled/);
    assert.ok(!new RegExp(`data-lm-group="${name}" data-lm-value="[^"]+" aria-pressed="true"`).test(guided), 'keine Kachel gewählt');
    // Backend-Liste activeGroups ohne die zu wählende Gruppe: Feld trotzdem sichtbar (Gruppe mit Fehler)
    const r = structuredClone(c.state.result);
    r.activeGroups = r.activeGroups.filter((n) => n !== name);
    r.errors = [{ code: 'option.choose', message: `Bitte ${grp.name} wählen`, field: `options.${name}` }];
    const withGap = S.apply(c.state, { type: 'result', result: r });
    assert.ok(S.optionGroups(data, withGap).some((g) => g.technicalName === name));
    assert.match(R.renderCompact(ctx, withGap), new RegExp(`data-lm-group="${name}"`));
    // Wahl treffen → Fehler weg
    c.dispatch({ type: 'option', group: name, value: START.request.options[name] });
    await c.idle();
    assert.ok(!S.currentErrors(c.state).some((e) => e.code === 'option.choose'));
    // Materialwechsel mit nicht erlaubtem Wert in einer Gruppe ohne Vorauswahl: Hinweis „bitte neu wählen“
    groupOf(data, 'farbigkeit').preselect = false;
    const only = exclusiveValue(data, 'farbigkeit', ALU, ACRYL);
    let s = S.createState(data, { initial: { ...START.request, options: { ...START.request.options, farbigkeit: only.technicalName } } });
    s = S.apply(s, { type: 'material', id: ACRYL });
    assert.equal(s.config.options.farbigkeit, undefined);
    assert.ok(textOf(R.renderNotice(ctx, s)).includes(afterGroup('notice.resetChoose', { material: materialOf(data, ACRYL).calculation.name, from: only.name })));
});

test('Twig gibt nie den Kontext-Token aus (Shopware 6.7 wirft sonst HTTP 500)', async () => {
    const { readdirSync, statSync, readFileSync } = await import('node:fs');
    const { ROOT } = await import('./helpers.mjs');
    const walk = (dir) => readdirSync(dir).flatMap((f) => (statSync(join(dir, f)).isDirectory() ? walk(join(dir, f)) : [join(dir, f)]));
    for (const file of walk(join(ROOT, 'src/Resources/views/storefront')).filter((f) => f.endsWith('.twig'))) {
        const code = readFileSync(file, 'utf8').replace(/\{#[\s\S]*?#\}/g, '');
        assert.ok(!/context\.token/.test(code), `context.token in ${file}`);
    }
});

test('englische Texte (en-GB) ohne fehlende Schlüssel', async () => {
    const c = await controller({ layout: 'guided' });
    for (const layout of ['compact', 'guided']) {
        const s = S.apply(c.state, { type: 'layout', value: layout });
        for (const step of S.guidedSteps(alu, s)) {
            const html = R.renderConfigurator(ctxEn, S.apply(s, { type: 'step', key: step.key }));
            assert.ok(!/\b(help|field|section|price|guided|summary|notice|delivery|preview|cart|share|layout|steps)\.[a-zA-Z]+\b/.test(textOf(html)), `fehlender Schlüssel in ${layout}/${step.key}: ${textOf(html).match(/\b(help|field|section|price|guided|summary|notice|delivery|preview|cart|share|layout|steps)\.[a-zA-Z]+\b/)?.[0]}`);
        }
    }
    assert.ok(textOf(R.renderConfigurator(ctxEn, c.state)).includes('Which material would you like?'));
});

test('Folge-Set-Daten: Festformat-Auswahl, split-Menge, optionale Gruppe „keine“', async () => {
    const data = loadTestData('follow-set');
    const fc = new FixtureClient({ configurators: [data], cases: [], now: () => NOW });
    const c = new MensuraController({ data, client: fc, debounceMs: 0, layout: 'compact' });
    await c.calculateNow();
    c.dispatch({ type: 'option', group: 'rand', value: 'saum' });
    c.dispatch({ type: 'step', key: 'group:hohlsaum' });
    await c.idle();
    const html = R.renderGuided(ctx, c.state);
    assert.ok(textOf(html).includes('Hohlsaum'));
    assert.match(html, /data-lm-group="hohlsaum" data-lm-value="" aria-pressed="true"/, '„keine“ vorgewählt, nichts Kostenpflichtiges');
    const fmt = R.renderGuided(ctx, S.apply(c.state, { type: 'step', key: 'format' }));
    assert.match(fmt, /data-lm-field="formatValue" data-lm-group="format"/);
    assert.ok(!fmt.includes('data-lm-action="rotate"'), 'Drehen gesperrt');
    const qty = R.renderGuided(ctx, S.apply(c.state, { type: 'step', key: 'format' }));
    assert.ok(textOf(qty).includes('Gesamtmenge'));
});

// Testbericht 04.12. F3: keine doppelten Texte. Gruppen und Lieferzeiten aus den Fixtures, nicht fest verdrahtet.
test('freiwillige Gruppe mit Standardwert (eigener Nein-Wert): kein zusätzliches „keine“ – kompakt und geführt', async () => {
    const mat = materialOf(alu, START.request.materialId);
    const c = await controller();
    const groups = S.optionGroups(alu, c.state).filter((g) => !g.required && g.mode !== 'fixed');
    const withDefault = groups.filter((g) => S.defaultValue(alu, g.technicalName, mat) && c.state.config.options[g.technicalName]);
    assert.ok(withDefault.length, 'Fixture: freiwillige Gruppe mit Standardwert');
    const compact = R.renderConfigurator(ctx, c.state);
    for (const g of groups) {
        const select = compact.match(new RegExp(`<select[^>]*data-lm-group="${reEsc(g.technicalName)}"[^>]*>([\\s\\S]*?)</select>`))[1];
        assert.equal(select.includes('<option value=""'), !withDefault.includes(g), g.technicalName);
    }
    const guided = await controller({ layout: 'guided' });
    for (const g of withDefault) {
        guided.dispatch({ type: 'step', key: `group:${g.technicalName}` });
        const html = R.renderConfigurator(ctx, guided.state);
        assert.doesNotMatch(html, new RegExp(`data-lm-group="${reEsc(g.technicalName)}" data-lm-value=""`), g.technicalName);
    }
});

test('freiwillige Gruppe ohne Standardwert oder ohne Wahl (alter Link): „keine“ bleibt', () => {
    const data = loadTestData('follow-set');
    const g = data.groups.find((x) => x.technicalName === 'hohlsaum');
    const state = { data, config: { options: {} } };
    assert.equal(R.offersNone(state, g, null), true, 'ohne Standardwert');
    const mat = materialOf(alu, START.request.materialId);
    const og = alu.groups.find((x) => !x.required && S.defaultValue(alu, x.technicalName, mat));
    assert.equal(R.offersNone({ data: alu, config: { options: {} } }, og, mat), true, 'nichts gewählt');
    assert.equal(R.offersNone({ data: alu, config: { options: { [og.technicalName]: S.defaultValue(alu, og.technicalName, mat) } } }, og, mat), false);
    assert.equal(R.offersNone(state, { ...g, required: true }, null), false, 'Pflicht nie');
});

test('Lieferzeit: Tage-Zusatz nur, wenn der Name die Tage nicht schon nennt', async () => {
    const all = configurators.flatMap((d) => d.groups.filter((g) => g.type === 'delivery' || g === S.deliveryGroup(d)).flatMap((g) => g.values));
    const named = all.find((v) => v.deliveryDays != null && /\d/.test(v.name));
    assert.ok(named, 'Fixture: Lieferzeit mit Tagen im Namen');
    assert.equal(R.deliveryDaysText(ctx, named), null, named.name);
    for (const name of ['5 Arbeitstage', '0,5 Arbeitstage (Expressfertigung)', '1 Arbeitstag', '3 Werktage', '3 working days', '2 WT']) {
        assert.equal(R.deliveryDaysText(ctx, { name, deliveryDays: 3 }), null, name);
    }
    assert.equal(R.deliveryDaysText(ctx, { name: 'Standard', deliveryDays: 5 }), ctx.t('delivery.days', { days: 5 }));
    assert.equal(R.deliveryDaysText(ctx, { name: 'Express', deliveryDays: 1 }, 'delivery.daysShort'), ctx.t('delivery.daysShort', { days: 1 }));
    assert.equal(R.deliveryDaysText(ctx, { name: 'Express' }), null, 'ohne Tage');
    // im gerenderten Konfigurator nie „<n> Arbeitstage · <n> Werktage“
    for (const layout of ['compact', 'guided']) {
        const c = await controller({ layout, ...(layout === 'guided' ? { step: 'delivery' } : {}) });
        const text = textOf(R.renderConfigurator(ctx, c.state));
        for (const v of S.allowedValues(S.deliveryGroup(alu), materialOf(alu, START.request.materialId))) {
            if (/\d/.test(v.name)) assert.ok(!text.includes(`${v.name} · ${ctx.t('delivery.days', { days: v.deliveryDays })}`), `${layout}: ${v.name}`);
        }
    }
});
