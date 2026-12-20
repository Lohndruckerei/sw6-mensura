// „Gleiche Einstellungen wie Best.-Nr. …“ (N3, docs/INTEGRATION.md 1 „repeatOf“): Eingabe von Hand, Link rp=,
// Body mit repeatOf, nur angemeldet (Gast/401 blendet aus), Hinweis repeat.dropped, alle drei Darstellungen.
// Liste aus docs/contract/fixtures/repeat (repeat-positions.schema.json).
import { test } from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { join } from 'node:path';
import { loadCases, loadConfigurators, makeCtx, NOW, readSource, ROOT, SRC, textOf } from './helpers.mjs';
import { createDocument, parse } from './mini-dom.mjs';

const S = await import(join(SRC, 'state.js'));
const R = await import(join(SRC, 'render.js'));
const P = await import(join(SRC, 'repeat.js'));
const RR = await import(join(SRC, 'render-repeat.js'));
const { FixtureClient, repeatQuery } = await import(join(SRC, 'api-client.js'));
const { MensuraController } = await import(join(SRC, 'controller.js'));
const { isFocusable, focusKeyOf } = await import(join(SRC, 'redraw.js'));

const loaded = loadConfigurators();
const configurators = loaded.map((c) => c.data);
const alu = loaded.find((c) => c.name === 'aluverbund').data;
const cases = loadCases();
const START = cases.find((c) => c.name === 'alu-mindestpreis');
const ctx = await makeCtx();
const fixture = (name) => JSON.parse(readFileSync(join(ROOT, 'docs/contract/fixtures/repeat', name), 'utf8'));
const LIST = fixture('positions.example.json');
const FIRST = LIST.positions[0];

/** n weitere Positionen nach dem Muster der Fixture (für das Paging) */
const morePositions = (n) => Array.from({ length: n }, (_, i) => ({
    ...structuredClone(FIRST),
    lineItemId: (i + 1).toString(16).padStart(32, 'a'),
    orderNumber: String(10300 - i),
    position: 2,
    label: `${10300 - i} - 2`,
}));

const client = (repeat = { positions: LIST.positions, reasons: { '20001-1': 'foreign', '20002-1': 'not_configurable' } }) => new FixtureClient({ configurators, cases, now: () => NOW, repeat });

async function controller({ repeat, layout = 'compact', initial = START.request, step = null } = {}) {
    const cl = client(repeat);
    const c = new MensuraController({ data: alu, client: cl, debounceMs: 0, typingDebounceMs: 0, layout, initial, step });
    await c.calculateNow();
    return { c, cl };
}

/* ---------- Eingabe von Hand ---------- */

test('Eingabe von Hand: tolerant gegenüber Leerzeichen und Trennern, Bestellnummer mit Bindestrich', () => {
    const ok = {
        '10362 - 1': ['10362', 1], '10362-1': ['10362', 1], '  10362   -   12 ': ['10362', 12], '10362 – 3': ['10362', 3],
        '10362/4': ['10362', 4], '10362 5': ['10362', 5], '2026-10362 - 1': ['2026-10362', 1], 'AB-7 - 2': ['AB-7', 2],
    };
    for (const [text, [orderNumber, position]] of Object.entries(ok)) assert.deepEqual(P.parseRepeatInput(text), { orderNumber, position }, text);
    for (const text of ['', '   ', '10362', '10362 -', '- 1', '10362 - 0', '10362 - x', '10362 - 1a', '10362 - 1.5', null, undefined, `${'9'.repeat(65)} - 1`]) {
        assert.equal(P.parseRepeatInput(text), null, String(text));
    }
    assert.equal(P.repeatLabel({ orderNumber: '10362', position: 1 }), '10362 - 1');
    assert.equal(P.repeatHashValue({ orderNumber: '10362', position: 1 }), '10362-1');
});

test('Query der Positionsliste: Filter nur mit Bestellnummer und Position zusammen', () => {
    assert.equal(repeatQuery({ page: 2, limit: 10 }), '?limit=10&page=2');
    assert.equal(repeatQuery({ page: 1, limit: 1, orderNumber: '10362', position: 1 }), '?limit=1&page=1&orderNumber=10362&position=1');
    assert.equal(repeatQuery({ orderNumber: '10362' }), '');
});

/* ---------- Link rp= ---------- */

test('Hash: rp= belegt den Bezug vor, encodeHash nimmt ihn mit („Link zu dieser Konfiguration“)', () => {
    const parsed = S.decodeHash(alu, '#lm?m=alu-3mm&w=500&h=300&mo=1&pm=10&rp=10362-1');
    assert.deepEqual(parsed.config.repeatOf, { orderNumber: '10362', position: 1 });
    const state = S.createState(alu, { initial: parsed.config });
    assert.deepEqual(state.config.repeatOf, { orderNumber: '10362', position: 1 });
    const hash = S.encodeHash(state);
    assert.match(hash, /[?&]rp=10362-1(&|$)/);
    // Rundweg und Schreibweise mit Leerzeichen
    assert.deepEqual(S.decodeHash(alu, hash).config.repeatOf, { orderNumber: '10362', position: 1 });
    assert.deepEqual(S.decodeHash(alu, '#lm?m=alu-3mm&rp=10362%20-%201').config.repeatOf, { orderNumber: '10362', position: 1 });
    // ungültig oder fehlend → kein Bezug, kein rp im Link
    for (const h of ['#lm?m=alu-3mm&rp=10362', '#lm?m=alu-3mm&rp=', '#lm?m=alu-3mm']) {
        const s = S.createState(alu, { initial: S.decodeHash(alu, h).config });
        assert.equal(s.config.repeatOf, null, h);
        assert.doesNotMatch(S.encodeHash(s), /rp=/, h);
    }
});

test('Twig: Position im Warenkorb zeigt den Bezug und nimmt rp= in den Link „Konfiguration ändern“ mit', () => {
    const twig = readSource('src/Resources/views/storefront/component/line-item/type/product.html.twig');
    assert.match(twig, /'ldMensura\.lineItem\.repeatOf'\|trans/);
    assert.match(twig, /lmHash ~ '&rp=' ~ \(lm\.repeatOf\.orderNumber ~ '-' ~ lm\.repeatOf\.position\)\|url_encode/);
    // gleiche Konfiguration mit anderem Bezug ist keine doppelte Position
    assert.match(readSource('src/Resources/views/storefront/component/ld-mensura/line-item-key.html.twig'), /lm\.repeatOf\.lineItemId \?\? ''/);
});

/* ---------- Body ---------- */

test('Body von calculate und cart/add: repeatOf mit source configurator; Auswahl mit lineItemId, Eingabe ohne', async () => {
    const { c, cl } = await controller();
    assert.equal(cl.calls.at(-1).configuration.repeatOf, undefined, 'ohne Bezug kein Feld');
    await P.startRepeat(c, cl, { loggedIn: true });
    const before = S.toConfiguration(c.state);
    P.pickRepeat(c, FIRST.lineItemId);
    await c.idle();
    assert.deepEqual(cl.calls.at(-1).configuration.repeatOf, { source: 'configurator', lineItemId: FIRST.lineItemId, orderNumber: '10362', position: 1, filesReused: true });
    // F-5: Format, Motive, Stückzahl und Schnitt werden übernommen; Folienmaterial und Druck „1 Motiv“ gibt es bei Alu nicht
    const after = S.toConfiguration(c.state);
    assert.deepEqual(after.format.width, FIRST.format.width);
    assert.deepEqual(after.format.height, FIRST.format.height);
    assert.equal(after.motifs, FIRST.motifs);
    assert.equal(after.perMotif, FIRST.perMotif);
    for (const k of ['materialId', 'deliveryValue']) assert.deepEqual(after[k], before[k], k);
    assert.deepEqual(c.state.repeat.skipped, [FIRST.material.name, 'Druck: 1 Motiv']);
    assert.equal(c.state.config.options.schnitt, 'kontur');
    // Druckdaten abwählen → filesReused fehlt
    P.setRepeatFiles(c, false);
    await c.idle();
    assert.deepEqual(cl.calls.at(-1).configuration.repeatOf, { source: 'configurator', lineItemId: FIRST.lineItemId, orderNumber: '10362', position: 1 });
    // Eingabe von Hand: ohne lineItemId (der Server ermittelt sie), wieder mit Druckdaten
    await P.checkRepeatInput(c, cl, ' 10362 -1 ');
    await c.idle();
    assert.deepEqual(cl.calls.at(-1).configuration.repeatOf, { source: 'configurator', orderNumber: '10362', position: 1, filesReused: true });
    await c.addToCart();
    assert.deepEqual(cl.cart.at(-1)?.repeatOf ?? S.toConfiguration(c.state).repeatOf, { source: 'configurator', orderNumber: '10362', position: 1, filesReused: true });
    // abwählen
    P.pickRepeat(c, '');
    await c.idle();
    assert.equal(cl.calls.at(-1).configuration.repeatOf, undefined);
    assert.doesNotMatch(S.encodeHash(c.state), /rp=/);
});

/* ---------- nur angemeldet ---------- */

test('F-5: Auswahl übernimmt Material, Format, Motive, Stückzahl, Optionen und freie Eingabe; Lieferzeit und Referenz bleiben', async () => {
    const { c, cl } = await controller();
    await P.startRepeat(c, cl, { loggedIn: true });
    const material = alu.materials.at(-1);
    const group = alu.groups.find((g) => g.type !== 'delivery' && !g.visibleWhen && g.values.some((v) => (!v.availableForMaterials?.length || v.availableForMaterials.includes(material.technicalName))));
    const value = group.values.filter((v) => !v.availableForMaterials?.length || v.availableForMaterials.includes(material.technicalName)).at(-1);
    const entry = { ...structuredClone(FIRST), lineItemId: 'b'.repeat(32), orderNumber: '10400', position: 2, label: '10400 - 2',
        material: { id: null, key: material.technicalName, name: material.name }, format: { width: 640, height: 480, unit: 'mm' }, motifs: 2, perMotif: 7,
        options: [{ group: group.technicalName, groupName: group.name, value: value.technicalName, valueName: value.name, input: 'RAL 9010' },
            { group: 'gibt-es-nicht', groupName: 'Weiß', value: 'x', valueName: 'unter Farbe' }] };
    c.dispatch({ type: 'repeat', patch: { positions: [entry, ...c.state.repeat.positions] } }, { render: false });
    c.dispatch({ type: 'reference', value: 'Kostenstelle 4' });
    const delivery = c.state.config.deliveryValue;
    P.pickRepeat(c, entry.lineItemId);
    await c.idle();
    const conf = S.toConfiguration(c.state);
    assert.equal(conf.materialId, material.id, 'Material über den technischen Namen');
    assert.deepEqual([conf.format.width, conf.format.height, conf.motifs, conf.perMotif], [640, 480, 2, 7]);
    assert.equal(c.state.config.options[group.technicalName], value.technicalName);
    assert.equal(c.state.config.inputs[group.technicalName], 'RAL 9010');
    assert.equal(c.state.config.deliveryValue, delivery);
    assert.equal(conf.reference, 'Kostenstelle 4');
    assert.deepEqual(c.state.repeat.skipped, ['Weiß: unter Farbe']);
    const html = R.renderConfigurator(ctx, c.state);
    assert.match(html, /data-lm-field="repeatFiles"[^>]* checked/);
    assert.match(html, new RegExp(ctx.t('repeat.skipped', { list: 'Weiß: unter Farbe' })));
    // dieselbe Position erneut wählen überschreibt eigene Änderungen nicht
    c.dispatch({ type: 'perMotif', value: 9 });
    P.pickRepeat(c, entry.lineItemId);
    assert.equal(c.state.config.perMotif, 9);
});

test('F-5: Link rp= übernimmt keine Einstellungen (der Link bringt seine eigene Konfiguration mit)', async () => {
    const { c, cl } = await controller({ initial: { ...START.request, repeatOf: { orderNumber: '10362', position: 1 } } });
    const before = S.toConfiguration(c.state);
    await P.startRepeat(c, cl, { loggedIn: true });
    await c.idle();
    const after = S.toConfiguration(c.state);
    for (const k of ['materialId', 'format', 'motifs', 'perMotif', 'options']) assert.deepEqual(after[k], before[k], k);
    assert.equal(after.repeatOf.filesReused, undefined);
});

test('Gast: kein Abruf, kein Feld; 401 der Liste blendet das Feld still aus', async () => {
    const { c, cl } = await controller();
    await P.startRepeat(c, cl, { loggedIn: false });
    assert.equal(cl.repeatCalls.length, 0, 'Gast fragt nicht');
    assert.equal(c.state.repeat.enabled, false);
    for (const layout of S.LAYOUTS) assert.doesNotMatch(R.renderConfigurator(ctx, { ...c.state, layout, step: 'delivery' }), /data-lm-repeat|lm-repeat/, layout);

    const guest = await controller({ repeat: null });
    await P.startRepeat(guest.c, guest.cl, { loggedIn: true });
    assert.equal(guest.cl.repeatCalls.length, 1);
    assert.equal(guest.c.state.repeat.enabled, false, '401 → aus');
    assert.doesNotMatch(R.renderConfigurator(ctx, guest.c.state), /data-lm-repeat/);
    assert.doesNotMatch(R.renderConfigurator(ctx, guest.c.state), /role="alert"/, 'still, ohne Meldung');
});

test('Twig: loggedIn nur für angemeldete Kunden ohne Gastkonto; Plugin-Vorgabe aus', () => {
    const twig = readSource('src/Resources/views/storefront/component/ld-mensura/configurator.html.twig');
    assert.match(twig, /loggedIn: context\.customer is not null and not context\.customer\.guest/);
    // Twig-Kommentare {# #} sind innerhalb eines Ausdrucks keine Kommentare (Shop-Test 06.12.: 500 auf allen Produktseiten)
    for (const expr of twig.match(/{%[\s\S]*?%}/g)) assert.ok(!expr.includes('{#'), `Kommentar im Ausdruck: ${expr.slice(0, 60)}`);
    assert.match(readSource('src/Resources/app/storefront/src/ld-mensura-configurator/configurator.plugin.js'), /loggedIn: false/);
    assert.match(readSource('src/Resources/app/storefront/src/ld-mensura-configurator/mount.js'), /startRepeat\(controller, client, \{ loggedIn: options\.loggedIn === true \}\)/);
});

/* ---------- Auswahl, Eingabe, Anzeige ---------- */

test('angemeldet: Liste mit Best.-Nr. - Pos., Datum, Produkt, Material, Format; Hilfetext mit Beispiel', async () => {
    const { c, cl } = await controller();
    await P.startRepeat(c, cl, { loggedIn: true });
    assert.deepEqual(cl.repeatCalls[0], { page: 1, limit: P.REPEAT_PAGE_SIZE, orderNumber: null, position: null });
    const html = R.renderConfigurator(ctx, c.state);
    const field = html.match(/<div class="lm-field lm-field--wide lm-repeat[\s\S]*?<\/ul>|<div class="lm-field lm-field--wide lm-repeat[\s\S]*?lm-repeat__manual[\s\S]*?<\/div>\s*<\/div>/)[0];
    assert.match(field, new RegExp(`<label class="form-label" for="lmT-rp">${ctx.t('repeat.title')}`));
    assert.ok(textOf(field).includes('10362 - 1 · 20.11.2026 · Weiße Folie mit Druck · Orajet 3551 weiß glänzend · 1.000 × 500 mm'), textOf(field));
    assert.match(field, /<option value=""[^>]*selected>Nein – neue Einstellungen</);
    assert.match(field, /<input id="lmT-rp-in" type="text"[^>]*data-lm-field="repeatInput"/);
    assert.match(field, /placeholder="z\. B\. 10362 - 1"/);
    assert.match(ctx.t('help.repeat'), /z\. B\. 10362 - 1/);
    assert.ok(html.includes(ctx.t('help.repeat').replace(/"/g, '&quot;')) || textOf(html).includes(ctx.t('help.repeat')), 'Hilfetext am Feld');
});

test('Auswahl: Einstellungen der Position werden gezeigt, abwählbar; Zusammenfassung nennt den Bezug', async () => {
    const { c, cl } = await controller();
    await P.startRepeat(c, cl, { loggedIn: true });
    P.pickRepeat(c, FIRST.lineItemId);
    await c.idle();
    const html = R.renderConfigurator(ctx, c.state);
    assert.match(html, new RegExp(`<option value="${FIRST.lineItemId}" selected>`));
    const chosen = html.match(/<div class="lm-repeat__chosen[\s\S]*?data-lm-action="repeatClear"[^>]*>[^<]*<\/button>/)[0];
    const text = textOf(chosen);
    for (const s of ['Gleiche Einstellungen wie 10362 - 1', 'Bestellt am 20.11.2026', 'Orajet 3551 weiß glänzend', '1.000 × 500 mm', 'Druck 1 Motiv', 'Schnitt Konturschnitt', 'Bezug entfernen']) assert.ok(text.includes(s), `${s} in ${text}`);
    assert.match(html, /<select id="lmT-rp"[^>]*aria-describedby="lmT-rp-chosen"/);
    assert.ok(textOf(R.renderSummary(ctx, c.state)).includes('Einstellungen wie 10362 - 1'));
    assert.equal(RR.repeatAnnouncement(ctx, c.state), 'Gleiche Einstellungen wie 10362 - 1');
    P.pickRepeat(c, '');
    assert.equal(c.state.config.repeatOf, null);
    assert.equal(RR.repeatAnnouncement(ctx, c.state), ctx.t('repeat.cleared'));
    assert.doesNotMatch(R.renderConfigurator(ctx, c.state), /lm-repeat__chosen/);
});

test('Eingabe von Hand: Treffer zeigt die Einstellungen, sonst der Grund als Text am Feld (Fehlertext, aria-invalid)', async () => {
    const { c, cl } = await controller();
    await P.startRepeat(c, cl, { loggedIn: true });
    // Treffer
    await P.checkRepeatInput(c, cl, '10362 - 1');
    assert.deepEqual(cl.repeatCalls.at(-1), { page: 1, limit: 1, orderNumber: '10362', position: 1 });
    assert.deepEqual(c.state.config.repeatOf, { orderNumber: '10362', position: 1, filesReused: true });
    assert.ok(textOf(R.renderConfigurator(ctx, c.state)).includes('Gleiche Einstellungen wie 10362 - 1'));
    // Gründe
    const expect = { '20001 - 1': 'reasonForeign', '20002 - 1': 'reasonNotConfigurable', '99999 - 9': 'reasonNotFound' };
    for (const [input, key] of Object.entries(expect)) {
        P.pickRepeat(c, '');
        await P.checkRepeatInput(c, cl, input);
        assert.equal(c.state.config.repeatOf, null, `${input}: kein Bezug`);
        const html = R.renderConfigurator(ctx, c.state);
        const msg = ctx.t(`repeat.${key}`, { label: input });
        assert.ok(textOf(html).includes(msg), `${input}: ${msg}`);
        assert.match(html, /<input id="lmT-rp-in"[^>]*aria-describedby="lmT-rp-msg" aria-invalid="true"/);
        assert.match(html, /<ul class="lm-msgs lm-msgs--error[^"]*" id="lmT-rp-msg">/);
        assert.equal(RR.repeatAnnouncement(ctx, c.state), msg, 'Live-Region');
    }
    // nicht lesbar: kein Abruf
    const calls = cl.repeatCalls.length;
    await P.checkRepeatInput(c, cl, '10362');
    assert.equal(cl.repeatCalls.length, calls);
    assert.ok(textOf(R.renderConfigurator(ctx, c.state)).includes(ctx.t('repeat.invalid')));
    // Netzfehler: eigener Text, kein Bezug
    const broken = { repeatPositions: async () => { throw new Error('net'); } };
    await P.checkRepeatInput(c, broken, '10362 - 1');
    assert.equal(c.state.config.repeatOf, null);
    assert.ok(textOf(R.renderConfigurator(ctx, c.state)).includes(ctx.t('repeat.error')));
});

test('Link rp=: angemeldet wird geprüft – Treffer zeigt Einstellungen, Fehlschlag entfernt den Bezug und nennt den Grund', async () => {
    const ok = await controller({ initial: { ...START.request, repeatOf: { orderNumber: '10362', position: 1 } } });
    await P.startRepeat(ok.c, ok.cl, { loggedIn: true });
    assert.deepEqual(ok.c.state.config.repeatOf, { orderNumber: '10362', position: 1 });
    assert.ok(textOf(R.renderConfigurator(ctx, ok.c.state)).includes('Bestellt am 20.11.2026'));

    const bad = await controller({ initial: { ...START.request, repeatOf: { orderNumber: '20001', position: 1 } } });
    await P.startRepeat(bad.c, bad.cl, { loggedIn: true });
    assert.equal(bad.c.state.config.repeatOf, null);
    assert.equal(bad.c.state.repeat.input, '20001 - 1', 'Eingabe bleibt zum Korrigieren');
    assert.ok(textOf(R.renderConfigurator(ctx, bad.c.state)).includes(ctx.t('repeat.reasonForeign', { label: '20001 - 1' })));

    // Gast: Bezug aus dem Link geht mit, der Server verwirft ihn (Hinweis)
    const guest = await controller({ initial: { ...START.request, repeatOf: { orderNumber: '10362', position: 1 } } });
    await P.startRepeat(guest.c, guest.cl, { loggedIn: false });
    assert.deepEqual(S.toConfiguration(guest.c.state).repeatOf, { source: 'configurator', orderNumber: '10362', position: 1 });
});

test('Paging: „Weitere laden“ holt die nächste Seite, bis alle da sind', async () => {
    const positions = [...LIST.positions, ...morePositions(11)];
    const { c, cl } = await controller({ repeat: { positions } });
    await P.startRepeat(c, cl, { loggedIn: true });
    assert.equal(c.state.repeat.positions.length, 10);
    let html = R.renderConfigurator(ctx, c.state);
    assert.match(html, /data-lm-action="repeatMore"[^>]*>Weitere laden \(10 von 12\)</);
    await P.loadRepeatPositions(c, cl, { page: 2 });
    assert.equal(c.state.repeat.positions.length, 12);
    html = R.renderConfigurator(ctx, c.state);
    assert.doesNotMatch(html, /repeatMore/);
    const select = html.match(/<select id="lmT-rp"[\s\S]*?<\/select>/)[0];
    assert.equal((select.match(/<option value="[0-9a-f]{32}"/g) || []).length, 12);
});

test('leere Liste oder Fehler der Liste: Feld bleibt, Eingabe von Hand geht', async () => {
    const empty = await controller({ repeat: { positions: [] } });
    await P.startRepeat(empty.c, empty.cl, { loggedIn: true });
    assert.ok(textOf(R.renderConfigurator(ctx, empty.c.state)).includes(ctx.t('repeat.empty')));
    const { c } = await controller();
    await P.startRepeat(c, { repeatPositions: async () => ({ status: 500, ok: false, json: null }) }, { loggedIn: true });
    assert.equal(c.state.repeat.enabled, true);
    const html = R.renderConfigurator(ctx, c.state);
    assert.ok(textOf(html).includes(ctx.t('repeat.listError')));
    assert.match(html, /data-lm-field="repeatInput"/);
});

/* ---------- drei Darstellungen ---------- */

test('Darstellungen: kompakt im Abschnitt Optionen, geführt im letzten Schritt, einfach als zuklappbarer Zusatz am Ende', async () => {
    const { c, cl } = await controller();
    await P.startRepeat(c, cl, { loggedIn: true });
    const compact = R.renderConfigurator(ctx, { ...c.state, layout: 'compact' });
    assert.match(compact, /data-lm-section="options"|lm-repeat/);
    assert.match(compact, /data-lm-repeat/);

    const guidedFirst = R.renderConfigurator(ctx, { ...c.state, layout: 'guided', step: 'material' });
    assert.doesNotMatch(guidedFirst, /data-lm-repeat/);
    const guidedLast = R.renderConfigurator(ctx, { ...c.state, layout: 'guided', step: 'delivery' });
    assert.match(guidedLast, /data-lm-repeat/);

    const simple = R.renderConfigurator(ctx, { ...c.state, layout: 'simple' });
    const details = simple.match(/<details class="lm-more lm-repeat-more" data-lm-details="repeat"( open)?>[\s\S]*<\/details>\s*<\/div>/);
    assert.ok(details, 'einfach: <details>');
    assert.equal(details[1], undefined, 'zugeklappt ohne Bezug');
    assert.ok(simple.lastIndexOf('data-lm-section="options"') < simple.indexOf('lm-repeat-more'), 'am Ende');
    assert.match(details[0], /class="lm-info-btn/, 'Hilfe hinter „i“');
    P.pickRepeat(c, FIRST.lineItemId);
    const open = R.renderConfigurator(ctx, { ...c.state, layout: 'simple' });
    assert.match(open, /data-lm-details="repeat" open><summary[^>]*>Gleiche Einstellungen wie eine frühere Bestellung <span class="lm-repeat__badge">10362 - 1<\/span>/);
});

test('jedes fokussierbare Element des Wahlfelds hat eine eindeutige Kennung (alle Darstellungen, mit Auswahl und Meldung)', async () => {
    const positions = [...LIST.positions, ...morePositions(11)];
    const { c, cl } = await controller({ repeat: { positions } });
    await P.startRepeat(c, cl, { loggedIn: true });
    P.pickRepeat(c, FIRST.lineItemId);
    await P.checkRepeatInput(c, cl, 'x');
    for (const layout of S.LAYOUTS) {
        // Kacheln: Wahlfeld in der Übersicht am Ende (Schritt done)
        const html = R.renderConfigurator(ctx, { ...c.state, layout, step: layout === 'tiles' ? 'done' : 'delivery' });
        const seen = new Set();
        for (const el of parse(createDocument(), html).querySelectorAll('*').filter(isFocusable)) {
            const key = focusKeyOf(el);
            assert.ok(key, `${layout}: <${el.tagName.toLowerCase()} data-lm-action="${el.getAttribute('data-lm-action') || ''}"> ohne Kennung`);
            assert.ok(!seen.has(key), `${layout}: doppelt ${key}`);
            seen.add(key);
        }
        for (const k of ['repeat:clear', 'repeat:more', 'repeat:check', 'lmT-rp', 'lmT-rp-in']) assert.ok(seen.has(k), `${layout}: ${k}`);
    }
});

/* ---------- Hinweis repeat.dropped ---------- */

test('Hinweis repeat.dropped: am Feld (kompakt, geführt letzter Schritt), sonst in der Preisbox; Gast sieht ihn in der Preisbox', async () => {
    const message = '„Einstellungen wie Best.-Nr. 10362 - 1“ geht nur mit eigenen Bestellungen und angemeldet – der Bezug entfällt';
    const withHint = (state) => {
        const result = structuredClone(START.expected);
        result.hints = [...(result.hints || []), { code: 'repeat.dropped', field: 'repeatOf', reason: 'foreign', message }];
        return S.apply(state, { type: 'result', result });
    };
    const { c, cl } = await controller();
    await P.startRepeat(c, cl, { loggedIn: true });
    P.pickRepeat(c, FIRST.lineItemId);
    const state = withHint(c.state);
    assert.ok(S.isFresh(state));
    const field = (html) => html.match(/<div class="lm-repeat__chosen[\s\S]*?repeatClear/)?.[0] || '';
    const price = (html) => html.match(/<div class="lm-card card card-body lm-price">[\s\S]*?data-lm-action="share"/)[0];

    const compact = R.renderConfigurator(ctx, { ...state, layout: 'compact' });
    assert.match(field(compact), /class="lm-repeat__chosen is-bad"/);
    assert.ok(textOf(field(compact)).includes(message), 'am Feld');
    assert.doesNotMatch(price(compact), /repeat\.dropped/, 'nicht doppelt');

    const guidedLast = R.renderConfigurator(ctx, { ...state, layout: 'guided', step: 'delivery' });
    assert.ok(textOf(field(guidedLast)).includes(message));
    const guidedFirst = R.renderConfigurator(ctx, { ...state, layout: 'guided', step: 'material' });
    assert.match(price(guidedFirst), /data-lm-code="repeat\.dropped"/, 'geführt, anderer Schritt: Preisbox');
    assert.ok(textOf(price(guidedFirst)).includes(message));

    const simple = R.renderConfigurator(ctx, { ...state, layout: 'simple' });
    assert.ok(textOf(price(simple)).includes(message), 'einfach: Preisbox (Zusatz kann zugeklappt sein)');

    // Gast: Feld aus, Bezug aus dem Link → Hinweis in der Preisbox
    const guest = await controller({ initial: { ...START.request, repeatOf: { orderNumber: '10362', position: 1 } } });
    const g = withHint(guest.c.state);
    const gHtml = R.renderConfigurator(ctx, g);
    assert.doesNotMatch(gHtml, /data-lm-repeat/);
    assert.ok(textOf(price(gHtml)).includes(message));
    // Ansage über die Live-Region bleibt die des Preises, der Hinweis steht sichtbar
    assert.ok(R.announcementFor(ctx, g));
});

test('neue Texte in de-DE und en-GB (Beispiel im Hilfetext, gleiche Platzhalter)', async () => {
    const en = await makeCtx('en-GB');
    for (const k of ['repeat.title', 'repeat.chosen', 'repeat.reasonForeign', 'help.repeat', 'summary.repeat', 'repeat.files', 'repeat.filesHelp', 'repeat.skipped']) {
        assert.ok(ctx.t.has(k) && en.t.has(k), k);
    }
    assert.match(en.t('help.repeat'), /e\.g\. 10362 - 1/);
});
