// Darstellung „einfach“ (KONZEPT 3c, Wunsch 04.12.2026) und Darstellung je Material (materials[].layout).
// Fixtures aus docs/contract/fixtures; Layout je Material simuliert, solange der Kern es noch nicht liefert.
import { test } from 'node:test';
import assert from 'node:assert/strict';
import { join } from 'node:path';
import { loadCases, loadConfigurators, makeCtx, NOW, readSource, textOf } from './helpers.mjs';
import { SRC } from './helpers.mjs';

const S = await import(join(SRC, 'state.js'));
const R = await import(join(SRC, 'render.js'));
const A = await import(join(SRC, 'artwork.js'));
const { resolveLayout } = await import(join(SRC, 'layout-test.js'));
const { FixtureClient } = await import(join(SRC, 'api-client.js'));
const { MensuraController } = await import(join(SRC, 'controller.js'));

const alu = loadConfigurators().find((c) => c.name === 'aluverbund').data;
const cases = loadCases();
const START = cases.find((c) => c.name === 'alu-mindestpreis').request;
const ctx = await makeCtx('de-DE');
const ACRYL = alu.materials.find((m) => m.technicalName === 'acryl-5mm').id;
const ALU = alu.materials.find((m) => m.technicalName === 'alu-3mm').id;
const simple = (over = {}) => S.createState(alu, { initial: START, layout: 'simple', ...over });
const sectionOf = (html, key) => html.match(new RegExp(`<section class="lm-s[^"]*" data-lm-section="${key}"[\\s\\S]*?</section>`))[0];

test('einfach: drei Schritte, aktueller offen und hervorgehoben, die anderen eine Zeile mit „ändern“', () => {
    const html = R.renderConfigurator(ctx, simple());
    assert.match(html, /class="lm-cfg lm-cfg--simple"/);
    const mat = sectionOf(html, 'material');
    assert.match(mat, /class="lm-s is-open is-current"/);
    assert.match(mat, /aria-current="step"/);
    assert.match(mat, /data-lm-step-title="1"/);
    assert.match(mat, /data-lm-action="simpleStep" data-lm-value="format"/, 'Weiter → Format');
    for (const key of ['format', 'options']) {
        const sec = sectionOf(html, key);
        assert.match(sec, /class="lm-s is-done"/, key);
        assert.match(sec, new RegExp(`data-lm-action="simpleStep" data-lm-value="${key}"[^>]*>ändern<`), key);
        assert.doesNotMatch(sec, /<select|<input/, `${key}: zusammengefasst, keine Felder`);
    }
    assert.ok(textOf(sectionOf(html, 'format')).includes(`${START.format.width} × ${START.format.height} mm`));
    // weiter: Format offen, Material wird zur Zeile mit dem Namen
    const fmt = R.renderConfigurator(ctx, S.apply(simple(), { type: 'step', key: 'format' }));
    assert.match(sectionOf(fmt, 'format'), /is-current/);
    assert.ok(textOf(sectionOf(fmt, 'material')).includes(alu.materials.find((m) => m.id === START.materialId).name));
    const opts = R.renderConfigurator(ctx, S.apply(simple(), { type: 'step', key: 'options' }));
    assert.match(sectionOf(opts, 'options'), /data-lm-value="done"[^>]*>Fertig/);
    const done = R.renderConfigurator(ctx, S.apply(simple(), { type: 'step', key: 'done' }));
    assert.equal((done.match(/class="lm-s is-done"/g) || []).length, 3, 'fertig: alles zusammengefasst');
});

test('einfach: Schritte der geführten Darstellung werden zugeordnet', () => {
    assert.equal(S.simpleStep('group:veredelung'), 'options');
    assert.equal(S.simpleStep('delivery'), 'options');
    assert.equal(S.simpleStep('quantity'), 'options');
    assert.equal(S.simpleStep('finish'), 'done');
    assert.equal(S.simpleStep('unbekannt'), 'material');
    assert.equal(S.simpleStep('format'), 'format');
});

test('einfach: Fehler halten ihren Schritt offen (Meldung am Feld), auch wenn ein anderer Schritt aktuell ist', () => {
    const lim = alu.materials.find((m) => m.id === START.materialId).limits;
    const state = S.apply(simple(), { type: 'format', width: lim.widthMax + 500 });
    const html = R.renderConfigurator(ctx, state);
    const sec = sectionOf(html, 'format');
    assert.match(sec, /class="lm-s is-open is-bad"/);
    assert.match(sec, /data-lm-field="width"/);
    assert.match(sec, /lm-msgs--error/);
});

test('einfach: Erklärungen hinter „i“ – Knopf außerhalb des Labels, aria-expanded/-controls, Text im HTML (versteckt)', () => {
    const html = R.renderConfigurator(ctx, S.apply(simple(), { type: 'step', key: 'format' }));
    assert.doesNotMatch(html, /<!--lm-info/, 'keine Platzhalter übrig');
    assert.doesNotMatch(html, /class="lm-help"/, 'keine Tooltips im einfachen Hauptteil');
    for (const label of html.match(/<label[^>]*>[\s\S]*?<\/label>/g)) assert.doesNotMatch(label, /<button|data-lm-info/, label);
    const buttons = [...html.matchAll(/<button[^>]*data-lm-info="([^"]+)" aria-expanded="false" aria-controls="([^"]+)" aria-label="Mehr erfahren: ([^"]+)"/g)];
    assert.ok(buttons.length >= 4, 'Breite, Höhe, Motive, Stück');
    for (const [, id, controls, about] of buttons) {
        assert.equal(id, controls);
        assert.ok(about.trim(), 'Name des Feldes im Knopf');
        assert.match(html, new RegExp(`<div class="lm-info" id="${id}" hidden>[^<]+</div>`), id);
    }
    // „möglich bei …“ steht in der Erklärung zu Breite/Höhe statt als Zusatzzeile
    const widthInfo = html.match(/<div class="lm-info" id="[^"]*width-h" hidden>([^<]+)</)[1];
    assert.ok(widthInfo.includes(ctx.t('help.width')));
    assert.ok(/\d/.test(widthInfo), 'Grenzen in der Erklärung');
});

test('einfach: keine Zusatzzeilen unter Feldern, Preis nur in der Preisbox, Warenkorb dort, kein „Ihr Produkt“', async () => {
    const fc = new FixtureClient({ configurators: [alu], cases, now: () => NOW });
    const c = new MensuraController({ data: alu, client: fc, debounceMs: 0, initial: START, layout: 'simple' });
    await c.calculateNow();
    c.dispatch({ type: 'step', key: 'format' });
    const html = R.renderConfigurator(ctx, c.state);
    const main = html.slice(html.indexOf('lm-cfg__main'), html.indexOf('lm-cfg__aside'));
    for (const cls of ['lm-limit', 'lm-area', 'lm-sum', 'lm-tile__price']) assert.ok(!main.includes(`class="${cls}`), cls);
    const price = cases.find((x) => x.name === 'alu-mindestpreis').expected.price.total;
    assert.equal(main.includes(ctx.fmt.money(price)), false, 'kein Preis im Hauptteil');
    assert.ok(html.includes(ctx.fmt.money(price)), 'Preis in der Preisbox');
    assert.match(html.slice(html.indexOf('lm-cfg__aside')), /data-lm-action="cart"/);
    assert.doesNotMatch(html, /lm-summary/);
});

test('Aufpreise aus (display.showPriceHints false): in keiner Darstellung ein Aufpreis an einer Option', () => {
    const data = structuredClone(alu);
    data.display = { ...data.display, showPriceHints: false };
    const hints = [...new Set(data.groups.flatMap((g) => g.values.map((v) => v.priceHint)).filter((h) => h && /\d|€/.test(h)))];
    assert.ok(hints.length, 'Fixture: Aufpreise vorhanden');
    const views = [];
    for (const layout of ['compact', 'simple']) views.push([layout, S.apply(S.createState(data, { initial: START, layout }), { type: 'step', key: 'options' })]);
    for (const step of S.guidedSteps(data, S.createState(data, { initial: START, layout: 'guided' })).map((s) => s.key)) {
        views.push([`guided:${step}`, S.createState(data, { initial: START, layout: 'guided', step })]);
    }
    for (const [name, state] of views) {
        const main = R.renderConfigurator(ctx, state).split('lm-cfg__aside')[0];
        for (const h of hints) assert.ok(!main.includes(h), `${name}: ${h}`);
    }
});

test('Umschalter: alle drei Darstellungen, aktuelle gedrückt', () => {
    const html = R.renderConfigurator(ctx, simple());
    for (const l of ['compact', 'guided', 'simple']) assert.match(html, new RegExp(`data-lm-action="layout" data-lm-value="${l}" aria-pressed="${l === 'simple'}">${ctx.t(`layout.${l}`)}<`));
});

test('Darstellung je Material: wechselt mit dem Material, Konfiguration bleibt; eigene Wahl gewinnt; Unbekanntes → kompakt', () => {
    const data = structuredClone(alu);
    data.layout = 'compact';
    data.materials.find((m) => m.id === ACRYL).layout = 'simple';
    data.materials.find((m) => m.id === ALU).layout = null;
    let s = S.createState(data, { initial: { ...START, materialId: ALU }, layoutChosen: false });
    assert.equal(s.layout, 'compact');
    assert.equal(s.layoutChosen, false);
    s = S.apply(s, { type: 'material', id: ACRYL });
    assert.equal(s.layout, 'simple', 'Material mit eigener Darstellung');
    assert.equal(s.config.format.width, START.format.width, 'Konfiguration bleibt');
    assert.ok(!S.encodeHash(s).includes('v='), 'Standard des Materials gehört nicht in den Link');
    assert.equal(S.apply(s, { type: 'material', id: ALU }).layout, 'compact', 'zurück: Profil/Plugin');
    // Start mit einem Material, das eine eigene Darstellung hat
    assert.equal(S.createState(data, { initial: { ...START, materialId: ACRYL }, layout: 'compact', layoutChosen: false }).layout, 'simple');
    // eigene Wahl gewinnt
    const chosen = S.apply(s, { type: 'layout', value: 'guided' });
    assert.equal(chosen.layoutChosen, true);
    assert.equal(S.apply(chosen, { type: 'material', id: ALU }).layout, 'guided');
    assert.match(S.encodeHash(S.apply(chosen, { type: 'material', id: ALU })), /v=guided/);
    // ohne Umschalter: nur der Standard des Materials ist erlaubt
    const locked = { ...data, allowLayoutSwitch: false };
    const ls = S.createState(locked, { initial: { ...START, materialId: ALU }, layoutChosen: false });
    assert.equal(S.apply(ls, { type: 'layout', value: 'simple' }).layout, 'compact');
    assert.equal(S.apply(S.apply(ls, { type: 'material', id: ACRYL }), { type: 'layout', value: 'simple' }).layout, 'simple');
    // unbekannte Werte
    data.materials.find((m) => m.id === ACRYL).layout = 'fancy';
    assert.equal(S.materialLayout(data, ACRYL), 'compact');
    assert.equal(S.standardLayout({ ...data, layout: 'fancy' }, ALU), 'compact');
    assert.equal(S.normalizeLayout('simple'), 'simple');
});

test('profileLayout: Start mit Material-Darstellung, Wechsel auf Material ohne eigene Darstellung nimmt das Profil', () => {
    const data = structuredClone(alu);
    // Kern liefert layout schon mit Startmaterial (ACRYL = einfach), profileLayout ohne Material (geführt)
    data.layout = 'simple';
    data.profileLayout = 'guided';
    data.materials.find((m) => m.id === ACRYL).layout = 'simple';
    data.materials.find((m) => m.id === ALU).layout = null;
    let s = S.createState(data, { initial: { ...START, materialId: ACRYL }, layoutChosen: false });
    assert.equal(s.layout, 'simple');
    s = S.apply(s, { type: 'material', id: ALU });
    assert.equal(s.layout, 'guided', 'Material ohne eigene Darstellung: profileLayout, nicht layout');
    assert.ok(!S.encodeHash(s).includes('v='), 'Standard gehört nicht in den Link');
    assert.equal(S.apply(s, { type: 'material', id: ACRYL }).layout, 'simple');
    // ohne profileLayout (älterer Kern): wie bisher layout
    delete data.profileLayout;
    assert.equal(S.standardLayout(data, ALU), 'simple');
    assert.equal(S.standardLayout({ ...data, profileLayout: 'fancy' }, ALU), 'compact', 'Unbekanntes → kompakt');
});

test('Start ohne eigene Wahl folgt dem Material; Link mit v= und gemerkte Wahl gelten als gewählt (mount.js)', () => {
    const mount = readSource('src/Resources/app/storefront/src/ld-mensura-configurator/mount.js');
    assert.match(mount, /layoutChosen: chosen\.source !== 'default'/);
    const storage = { v: {}, get(k) { return this.v[k] ?? null; }, set(k, x) { this.v[k] = x; } };
    assert.equal(resolveLayout({ ...alu, layout: 'simple' }, { storage }).layout, 'simple');
    assert.equal(resolveLayout({ ...alu, layout: 'simple' }, { storage, linkLayout: 'guided' }).source, 'link');
    storage.set('ldMensuraLayout', 'simple');
    assert.equal(resolveLayout(alu, { storage }).layout, 'simple', 'gemerkte Wahl „einfach“');
});

test('einfach: Druckdatei-Vorschau, Bohrungen und breite Ansicht gelten auch hier', () => {
    const art = A.artworkFromEvent({ uploadId: 'u', productId: alu.productId, imageUrl: '/m/a.jpg', trimMm: { width: 600, height: 400 }, bleedMm: 2 }, alu.productId);
    const html = R.renderConfigurator(ctx, S.apply(simple(), { type: 'artwork', value: art }));
    assert.match(html, /<image href="\/m\/a\.jpg"/);
    const css = readSource('src/Resources/app/storefront/src/scss/base.scss');
    assert.match(css, /\.lm-cfg--simple :is\(h2, h3, h4, \.lm-cfg__title, \.lm-total__value\) \{ font-size: 1\.25rem;/);
    assert.match(css, /\.lm-cfg--simple \{ font-size: 1rem; \}/);
});

test('Preisbox niedrig (Theme, 765 px Fensterhöhe): Preis, dann Warenkorb, Details eingeklappt; „Ihr Produkt“ einklappbar', async () => {
    const fc = new FixtureClient({ configurators: [alu], cases, now: () => NOW });
    for (const layout of ['simple', 'compact']) {
        const c = new MensuraController({ data: alu, client: fc, debounceMs: 0, initial: START, layout });
        await c.calculateNow();
        const price = R.renderPrice(ctx, c.state);
        const at = (n) => price.indexOf(n);
        assert.ok(at('lm-total__value') < at('data-lm-action="cart"') && at('data-lm-action="cart"') < at('class="lm-kv"'), `${layout}: Warenkorb direkt unter dem Preis`);
        assert.ok(at('data-lm-action="cart"') < at('class="lm-delivery"'), `${layout}: vor der Lieferung`);
        assert.equal(/<details class="lm-price__details" data-lm-details="price">/.test(price), layout === 'simple', `${layout}: Details nur bei einfach eingeklappt`);
    }
    const guided = R.renderConfigurator(ctx, S.createState(alu, { initial: START, layout: 'guided' }));
    assert.match(guided, /<details class="lm-card card card-body lm-summary" data-lm-details="summary" open>/);
    const css = readSource('src/Resources/app/storefront/src/scss/base.scss');
    assert.match(css, /\.lm-cfg__aside \.lm-pv \{ max-height: 30vh; \}/);
    assert.match(css, /\.lm-cfg--simple \.lm-cfg__aside \.lm-pv \{ max-height: 22vh; \}/);
    assert.match(readSource('src/Resources/app/storefront/src/ld-mensura-configurator/mount.js'), /addEventListener\('toggle'[\s\S]*?, true\)/, 'Zustand über das Neuzeichnen');
});
