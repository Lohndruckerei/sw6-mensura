// Darstellung „Kacheln“ (Vertrag 07.12.2026, README „Darstellung „Kacheln“ – tiles“) und Hinweis option.replaced
// (README „Ersetzte Option“). Gegen die Beispielfälle alu-kacheln-alternativen und alu-option-ersetzt.
import { test } from 'node:test';
import assert from 'node:assert/strict';
import { join } from 'node:path';
import { loadCases, loadConfigurators, makeCtx, NOW, textOf, SRC } from './helpers.mjs';

const S = await import(join(SRC, 'state.js'));
const R = await import(join(SRC, 'render.js'));
const M = await import(join(SRC, 'mount.js'));
const { FixtureClient } = await import(join(SRC, 'api-client.js'));
const { MensuraController } = await import(join(SRC, 'controller.js'));

const alu = loadConfigurators().find((c) => c.name === 'aluverbund').data;
const cases = loadCases();
const KACHELN = cases.find((c) => c.name === 'alu-kacheln-alternativen');
const ERSETZT = cases.find((c) => c.name === 'alu-option-ersetzt');
const ctx = await makeCtx('de-DE');
const ctxEn = await makeCtx('en-GB');
const ALU = alu.materials.find((m) => m.technicalName === 'alu-3mm').id;
const ACRYL = alu.materials.find((m) => m.technicalName === 'acryl-5mm').id;
const sectionOf = (html, key) => html.match(new RegExp(`<section class="lm-t[^"]*" data-lm-section="${key}"[\\s\\S]*?</section>`))?.[0] || '';
// textOf macht aus dem geschützten Leerzeichen ein normales – Beträge zum Vergleich ebenso
const money = (v) => ctx.fmt.money(v).replace(/\u00a0/g, ' ');
const tileOf = (html, attrs) => html.match(new RegExp(`<button[^>]*class="lm-tile[^"]*"[^>]*${attrs}[\\s\\S]*?</button>`))?.[0] || '';

async function tilesController(initial = KACHELN.request, data = alu) {
    const client = new FixtureClient({ configurators: [data], cases, now: () => NOW });
    const c = new MensuraController({ data, client, debounceMs: 0, initial, layout: 'tiles' });
    await c.calculateNow();
    return { c, client };
}

test('Kacheln: vierte Darstellung, Standard bleibt wie geliefert; unbekannte Werte weiter wie kompakt', () => {
    assert.deepEqual(S.LAYOUTS, ['compact', 'guided', 'simple', 'tiles']);
    assert.equal(S.normalizeLayout('tiles'), 'tiles');
    assert.equal(S.normalizeLayout('karussell'), 'compact');
    assert.equal(S.createState(alu).layout, 'compact', 'Beispiel-Profil: compact');
    const data = { ...structuredClone(alu), layout: 'tiles', profileLayout: 'tiles' };
    assert.equal(S.createState(data).layout, 'tiles');
    // materials[].layout gewinnt vor dem Produktprofil
    const perMaterial = structuredClone(alu);
    perMaterial.materials.find((m) => m.id === ACRYL).layout = 'tiles';
    const s = S.apply(S.createState(perMaterial, { initial: KACHELN.request }), { type: 'material', id: ACRYL });
    assert.equal(s.layout, 'tiles');
    // Umschalter zeigt „Kacheln“
    const html = R.renderConfigurator(ctx, S.createState(alu, { initial: KACHELN.request }));
    assert.match(html, /data-lm-action="layout" data-lm-value="tiles" aria-pressed="false">Kacheln</);
});

test('Kacheln: Maße zuerst, dann Material, je Gruppe eine Frage, Lieferzeit, Übersicht', () => {
    const s = S.createState(alu, { initial: KACHELN.request, layout: 'tiles' });
    assert.equal(s.step, 'format', 'beginnt mit den Maßen');
    const keys = S.tilesSteps(alu, s).map((x) => x.key);
    assert.deepEqual(keys, ['format', 'material', ...S.optionGroups(alu, s).map((g) => `group:${g.technicalName}`), 'delivery', 'done']);
    assert.equal(S.tilesNextKey(alu, s), 'material');
    const last = S.apply(s, { type: 'step', key: 'delivery' });
    assert.equal(S.tilesNextKey(alu, last), 'done');
    // Hash merkt den Schritt (außer dem ersten)
    assert.doesNotMatch(S.encodeHash(s), /[?&]s=/);
    const hash = S.encodeHash(S.apply(s, { type: 'step', key: 'group:veredelung' }));
    assert.match(hash, /s=group%3Averedelung/);
    assert.equal(S.decodeHash(alu, hash).step, 'group:veredelung');
});

test('Kacheln: nur eine Möglichkeit → automatisch gewählt, nur Zeile, beim Weitergehen übersprungen', () => {
    const data = structuredClone(alu);
    const g = data.groups.find((x) => x.technicalName === 'schnitt');
    g.values = g.values.filter((v) => v.technicalName === 'recht');
    const s = S.apply(S.createState(data, { initial: KACHELN.request, layout: 'tiles' }), { type: 'step', key: 'group:farbigkeit' });
    const steps = S.tilesSteps(data, s);
    const order = steps.map((x) => x.key);
    assert.equal(steps.find((x) => x.key === 'group:schnitt').auto, true);
    const afterFarbigkeit = order[order.indexOf('group:farbigkeit') + 1];
    const expected = afterFarbigkeit === 'group:schnitt' ? order[order.indexOf('group:schnitt') + 1] : afterFarbigkeit;
    assert.equal(S.tilesNextKey(data, s), expected);
    // Sprung direkt auf den automatischen Schritt (alter Link) → nächste Frage
    assert.notEqual(S.tilesCurrent(data, S.apply(s, { type: 'step', key: 'group:schnitt' })).step.key, 'group:schnitt');
    const html = R.renderTiles(ctx, s);
    const row = sectionOf(html, 'group:schnitt');
    assert.match(row, /is-row is-done/);
    assert.ok(textOf(row).includes('einzige Möglichkeit'));
    assert.doesNotMatch(row, /data-lm-action="tilesStep"/, 'kein „ändern“');
});

test('Kacheln: fertige Schritte als Zeile „Material: … ✓ ändern“, aktueller offen, spätere als Zeile', () => {
    const s = S.apply(S.createState(alu, { initial: KACHELN.request, layout: 'tiles' }), { type: 'step', key: 'group:farbigkeit' });
    const html = R.renderTiles(ctx, s);
    const fmt = sectionOf(html, 'format');
    assert.match(fmt, /class="lm-t is-row is-done"/);
    assert.ok(textOf(fmt).includes('1.000 × 500 mm · 10 Stk'), 'Zeile mit dem Wert, auch bei Zahlenfeldern');
    const mat = sectionOf(html, 'material');
    assert.ok(textOf(mat).includes('Material: Aluverbund 3 mm'));
    assert.match(mat, /✓/);
    assert.match(mat, /data-lm-action="tilesStep" data-lm-value="material"[^>]*>ändern</);
    const cur = sectionOf(html, 'group:farbigkeit');
    assert.match(cur, /class="lm-t is-open is-current"/);
    assert.match(cur, /aria-current="step"/);
    assert.match(cur, /data-lm-step-title="group:farbigkeit"/);
    assert.match(cur, /data-lm-action="tilesNext"/);
    assert.match(sectionOf(html, 'delivery'), /is-row is-later/);
    // genau eine Schritt-Überschrift (Ziel für den Fokus nach dem automatischen Weiter)
    assert.equal(html.match(/data-lm-step-title=/g).length, 1);
});

test('Kacheln: calculate nur hier mit alternatives: true; andere Darstellungen unverändert', async () => {
    const { c, client } = await tilesController();
    assert.equal(client.calls.at(-1).alternatives, true);
    assert.ok(c.state.result.alternatives, 'Preise je Kachel im Ergebnis');
    for (const layout of ['compact', 'guided', 'simple']) {
        const fc = new FixtureClient({ configurators: [alu], cases, now: () => NOW });
        const other = new MensuraController({ data: alu, client: fc, debounceMs: 0, initial: KACHELN.request, layout });
        await other.calculateNow();
        assert.equal('alternatives' in fc.calls.at(-1), false, layout);
        assert.equal(other.state.result.alternatives, undefined, layout);
    }
    // Umschalten auf Kacheln rechnet neu (mit alternatives)
    const fc = new FixtureClient({ configurators: [alu], cases, now: () => NOW });
    const sw = new MensuraController({ data: alu, client: fc, debounceMs: 0, initial: KACHELN.request, layout: 'compact' });
    await sw.calculateNow();
    sw.dispatch({ type: 'layout', value: 'tiles' });
    await sw.idle();
    assert.equal(fc.calls.at(-1).alternatives, true);
});

test('Store-API-Client: Body mit alternatives nur auf Anfrage', async () => {
    const { StoreApiClient } = await import(join(SRC, 'api-client.js'));
    const bodies = [];
    const fetchImpl = async (url, init) => { bodies.push(JSON.parse(init.body)); return { ok: true, status: 200, json: async () => ({ apiVersion: 1 }) }; };
    const api = new StoreApiClient({ baseUrl: 'http://x/store-api', accessKey: 'k', fetch: fetchImpl, fetchImpl });
    await api.calculate({ a: 1 }, { matrix: false });
    await api.calculate({ a: 1 }, { alternatives: true });
    assert.deepEqual(bodies[0], { configuration: { a: 1 }, matrix: false });
    assert.deepEqual(bodies[1], { configuration: { a: 1 }, matrix: false, alternatives: true });
});

test('Kacheln: Gesamtpreis je Material und Aufpreis je Wert aus alternatives (nie selbst gerechnet)', async () => {
    const { c } = await tilesController();
    const alt = KACHELN.expected.alternatives;
    const mat = R.renderTiles(ctx, S.apply(c.state, { type: 'step', key: 'material' }));
    for (const m of alt.materials) {
        const t = tileOf(mat, `data-lm-value="${m.id}"`);
        assert.ok(textOf(t).includes(`${money(m.total)} gesamt`), m.id);
    }
    const aluTile = tileOf(mat, `data-lm-value="${ALU}"`);
    assert.ok(textOf(aluTile).includes('Der Klassiker'), 'Kurztext in der Kachel');
    assert.ok(textOf(aluTile).includes('Bestseller'), 'Plakette');
    assert.ok(textOf(aluTile).includes(`ab ${money(46)}/m²`), 'ab-Preis je m²');
    const html = R.renderTiles(ctx, S.apply(c.state, { type: 'step', key: 'group:farbigkeit' }));
    const t = (v) => textOf(tileOf(html, `data-lm-group="farbigkeit" data-lm-value="${v}"`));
    assert.ok(t('4-0').includes('Ihre Wahl'));
    assert.ok(t('4-4').includes(`+ ${money(51)}`));
    assert.ok(t('0-0').includes('ohne Aufpreis'));
    assert.ok(t('4-0w-partiell').includes(`+ ${money(33.35)}`));
    // statische Aufpreis-Hinweise (priceHint) erscheinen in den Kacheln nicht
    assert.equal(t('4-4').includes('/m²'), false);
    const dc = R.renderTiles(ctx, S.apply(c.state, { type: 'step', key: 'group:datencheck' }));
    assert.ok(textOf(tileOf(dc, 'data-lm-value="kein"')).includes(`− ${money(4.9)}`), 'günstiger');
    assert.match(tileOf(dc, 'data-lm-value="kein"'), /is-cheaper/);
});

test('Kacheln: null mit reason → „nicht bestellbar“ als Text, Kachel bleibt wählbar', async () => {
    const { c } = await tilesController();
    const html = R.renderTiles(ctx, S.apply(c.state, { type: 'step', key: 'group:bohrung' }));
    const even = tileOf(html, 'data-lm-value="gleichmaessig"');
    assert.match(even, /data-lm-reason="hole.count_required"/);
    assert.ok(textOf(even).includes(ctx.t('tiles.reasonHoles')));
    assert.doesNotMatch(even, / disabled/);
    // Material mit total null (z. B. Format zu groß)
    const result = structuredClone(c.state.result);
    result.alternatives.materials[1] = { id: ACRYL, total: null, reason: 'format.width_max' };
    const s = { ...c.state, result, step: 'material' };
    assert.ok(textOf(tileOf(R.renderTiles(ctx, s), `data-lm-value="${ACRYL}"`)).includes('Bei diesem Format nicht möglich'));
    assert.equal(R.tileReasonText(ctx, 'quantity.max'), ctx.t('tiles.reasonQuantity'));
    assert.equal(R.tileReasonText(ctx, 'irgendwas.anderes'), ctx.t('tiles.reasonOther'));
});

test('Kacheln: Gruppe ohne Eintrag in alternatives (showPriceHint aus) zeigt keine Aufpreise; ohne frisches Ergebnis keine Preise', async () => {
    const { c } = await tilesController();
    const result = structuredClone(c.state.result);
    delete result.alternatives.options.veredelung;
    const html = R.renderTiles(ctx, { ...c.state, result, step: 'group:veredelung' });
    const sec = sectionOf(html, 'group:veredelung');
    assert.doesNotMatch(sec, /class="lm-tile__price|class="lm-tile__na"/);
    // veraltet (Konfiguration geändert, noch nicht neu gerechnet) → keine Preise je Kachel
    const stale = S.apply(c.state, { type: 'perMotif', value: 11 });
    assert.equal(R.tilesAlternatives(stale), null);
    assert.doesNotMatch(R.renderTiles(ctx, { ...stale, step: 'material' }), /lm-tile__total/);
});

test('Kacheln: Ansicht Liste/Karten umschaltbar (Zustand, Anzeige), Kacheln per Tastatur (Knöpfe mit aria-pressed)', async () => {
    const { c } = await tilesController();
    const s = S.apply(c.state, { type: 'step', key: 'material' });
    assert.match(R.renderTiles(ctx, s), /lm-tv--cards/);
    const list = S.apply(s, { type: 'tilesView', value: 'list' });
    const html = R.renderTiles(ctx, list);
    assert.match(html, /lm-tv--list/);
    assert.match(html, /data-lm-action="tilesView" data-lm-value="list" aria-pressed="true"/);
    assert.equal(S.apply(s, { type: 'tilesView', value: 'quatsch' }).tilesView, null);
    assert.equal(M.TILES_VIEW_KEY, 'ldMensuraTilesView');
    const chosen = tileOf(html, `data-lm-value="${ALU}"`);
    assert.match(chosen, /^<button[^>]*type="button"[^>]*aria-pressed="true"/);
    assert.match(chosen, /lm-tile__check/, 'gewählt: Haken, nicht nur Farbe');
});

test('Kacheln: automatisch weiter nach der Wahl, außer Teilung und Bohrungen mit Lage', () => {
    assert.equal(M.tilesAutoNext(alu, 'farbigkeit', '4-4'), true);
    assert.equal(M.tilesAutoNext(alu, 'bohrung', 'nein'), true);
    assert.equal(M.tilesAutoNext(alu, 'bohrung', 'ecken-4'), false);
    assert.equal(M.tilesAutoNext(alu, 'unbekannt', 'x'), false);
});

test('Kacheln: Übersicht mit Summe, Warenkorb, „ändern“ je Zeile; Preisbox ohne „Ihr Produkt“', async () => {
    const { c } = await tilesController();
    const s = S.apply(c.state, { type: 'step', key: 'done' });
    const html = R.renderConfigurator(ctx, s);
    const main = html.slice(html.indexOf('lm-cfg__main'), html.indexOf('lm-cfg__aside'));
    assert.match(main, /data-lm-section="done"/);
    assert.ok(textOf(main).includes(`Summe: ${money(KACHELN.expected.price.total)}`));
    assert.match(main, /data-lm-focus-key="tiles:cart"[^>]*data-lm-action="cart"/);
    const changes = main.match(/data-lm-action="tilesStep"/g).length;
    assert.equal(changes, S.tilesSteps(alu, s).filter((x) => !x.auto && x.kind !== 'done').length, '„ändern“ je Zeile');
    assert.doesNotMatch(html, /lm-summary/);
    assert.match(html, /data-lm-focus-key="cart"/, 'Warenkorb auch in der Preisbox');
});

test('Kacheln: jedes fokussierbare Element hat eine eindeutige Kennung (alle Schritte)', async () => {
    const { c } = await tilesController();
    for (const st of S.tilesSteps(alu, c.state)) {
        const html = R.renderConfigurator(ctx, S.apply(c.state, { type: 'step', key: st.key }));
        const keys = [...html.matchAll(/<(button|input|select|textarea|summary)\b[^>]*>/g)].map((m) => (m[0].match(/data-lm-focus-key="([^"]+)"/) || m[0].match(/\bid="([^"]+)"/) || [])[1]);
        assert.ok(keys.every(Boolean), `${st.key}: Element ohne Kennung`);
        assert.equal(new Set(keys).size, keys.length, `${st.key}: doppelte Kennung`);
    }
});

test('option.replaced: Hinweis an der Gruppe in allen Darstellungen und in der Hinweis-Box', async () => {
    const fc = new FixtureClient({ configurators: [alu], cases, now: () => NOW });
    const c = new MensuraController({ data: alu, client: fc, debounceMs: 0, initial: ERSETZT.request, layout: 'compact' });
    await c.calculateNow();
    const hint = ERSETZT.expected.hints.find((h) => h.code === 'option.replaced');
    assert.equal(c.state.config.options.farbigkeit, hint.taken, 'genommener Wert übernommen');
    assert.ok(S.isFresh(c.state));
    const steps = { compact: 'material', simple: 'options', guided: 'group:farbigkeit', tiles: 'group:farbigkeit' };
    for (const layout of S.LAYOUTS) {
        const html = R.renderConfigurator(ctx, { ...c.state, layout, step: steps[layout] });
        const atGroup = html.match(/<ul class="lm-msgs lm-msgs--hint lm-msgs--replaced[^"]*" data-lm-replaced="farbigkeit">[\s\S]*?<\/ul>/);
        assert.ok(atGroup, `${layout}: an der Gruppe`);
        assert.ok(textOf(atGroup[0]).includes(hint.message), layout);
        assert.ok(textOf(R.renderNotice(ctx, { ...c.state, layout })).includes(hint.message), `${layout}: Hinweis-Box`);
    }
    // nicht im Preis doppelt
    assert.doesNotMatch(R.renderPrice(ctx, c.state), /option\.replaced/);
});

test('option.replaced ohne message: Text aus requested/taken, taken null = bitte neu wählen (de/en)', () => {
    const s = S.createState(alu, { initial: ERSETZT.request });
    const h = { code: 'option.replaced', field: 'options.farbigkeit', requested: '5-5-partiell', taken: '4-0' };
    const taken = S.findValue(S.getGroup(alu, 'farbigkeit'), '4-0').name;
    assert.equal(R.replacedText(ctx, s, h), `Farbigkeit: „5-5-partiell“ gibt es bei diesem Produkt nicht – jetzt „${taken}“.`);
    assert.ok(R.replacedText(ctx, s, { ...h, taken: null }).endsWith('bitte neu wählen.'));
    assert.ok(R.replacedText(ctxEn, s, { ...h, taken: null }).endsWith('please choose again.'));
    // Hinweis-Box: aus dem Ergebnis gemerkt (from/to), auch ohne message lesbar
    const res = { ...structuredClone(ERSETZT.expected), hints: [h] };
    const after = S.apply(s, { type: 'result', result: res });
    const change = after.changes.find((x) => x.code === 'option.replaced');
    assert.deepEqual([change.from, change.to], ['5-5-partiell', '4-0']);
    assert.ok(textOf(R.renderNotice(ctx, after)).includes('gibt es bei diesem Produkt nicht'));
});
