// Piktogramme für Kacheln (Wunsch 04.12.2026): jede Gruppe und jeder Wert bekommt ein Bild, nie eine leere Kachel.
// Testkatalog: tests/Frontend/data/testkatalog.json (Auszug LD-DEV, nur technische Namen) und die Vertrags-Fixtures.
import { test } from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { join, dirname } from 'node:path';
import { fileURLToPath } from 'node:url';
import { loadCases, loadConfigurators, makeCtx, SRC } from './helpers.mjs';

const P = await import(join(SRC, 'pictograms.js'));
const S = await import(join(SRC, 'state.js'));
const R = await import(join(SRC, 'render.js'));

const katalog = JSON.parse(readFileSync(join(dirname(fileURLToPath(import.meta.url)), 'data', 'testkatalog.json'), 'utf8'));
const configurators = loadConfigurators();
const alu = configurators.find((c) => c.name === 'aluverbund').data;
const START = loadCases().find((c) => c.name === 'alu-mindestpreis').request;
const ctx = await makeCtx('de-DE');
const isSvg = (s) => /^<svg class="lm-pic" viewBox="0 0 48 48" aria-hidden="true" focusable="false">[\s\S]+<\/svg>$/.test(s);

test('Testkatalog: jede Gruppe hat eine eigene Art, jeder Wert ein eigenes Motiv', () => {
    for (const g of katalog.groups) {
        assert.notEqual(P.groupKind(g), 'generic', `Gruppe ${g.technicalName} ohne eigene Art`);
        for (const v of g.values) {
            const pic = P.pictogramFor(g, { technicalName: v, name: v });
            assert.ok(isSvg(pic.svg), `${g.technicalName}/${v}`);
            assert.ok(pic.exact, `${g.technicalName}/${v} nur neutrales Symbol`);
        }
        assert.ok(isSvg(P.nonePictogram(g)), `„keine“ bei ${g.technicalName}`);
    }
});

test('Testkatalog: jedes Material bekommt eine Klasse und ein Bild', () => {
    for (const m of katalog.materials) {
        assert.ok(['magnet', 'label', 'paper', 'display', 'textile', 'banner', 'foil', 'plate'].includes(P.materialClass({ technicalName: m })), m);
        assert.ok(isSvg(P.materialPictogram({ technicalName: m })), m);
    }
    assert.equal(P.materialClass({ technicalName: 'magnetfolie-0-9' }), 'magnet');
    assert.equal(P.materialClass({ technicalName: 'frontlit-510' }), 'banner');
    assert.equal(P.materialClass({ technicalName: 'acryl-5mm' }), 'plate');
});

test('Vertrags-Fixtures: jede Gruppe und jeder Wert mit Bild', () => {
    for (const { name, data } of configurators) {
        for (const g of data.groups) {
            for (const v of g.values) assert.ok(isSvg(P.pictogramFor(g, v).svg), `${name}: ${g.technicalName}/${v.technicalName}`);
        }
        for (const m of data.materials) assert.ok(isSvg(P.materialPictogram(m)), `${name}: ${m.technicalName}`);
    }
});

test('unbekannter Wert: neutrales Symbol seiner Gruppe; unbekannte Gruppe: allgemeines Symbol', () => {
    const g = { technicalName: 'bohrung', name: 'Bohrungen' };
    const a = P.pictogramFor(g, { technicalName: 'xyz-unbekannt', name: 'Etwas Neues' });
    const b = P.pictogramFor(g, { technicalName: 'qq-anders', name: 'Noch was' });
    assert.equal(a.exact, false);
    assert.ok(isSvg(a.svg));
    assert.equal(a.svg, b.svg, 'gleiches Gruppensymbol');
    const fremd = P.pictogramFor({ technicalName: 'zzz', name: 'Unbekannt' }, { technicalName: 'a' });
    assert.ok(isSvg(fremd.svg));
    for (const kind of P.GROUP_KINDS) assert.ok(typeof kind === 'string');
});

test('Lieferzeit und Format zeichnen den Wert: Arbeitstage bzw. Seitenverhältnis', () => {
    const d = P.pictogramFor({ type: 'delivery', technicalName: 'lieferzeit' }, { technicalName: 'at-5', name: '5 Arbeitstage' });
    assert.ok(d.exact);
    assert.match(d.svg, />5</);
    const f = P.pictogramFor({ type: 'format', technicalName: 'format' }, { technicalName: 'a4' });
    assert.match(f.svg, /A4/);
});

const guidedAt = (group, over = {}) => S.apply(S.createState(alu, { initial: START, layout: 'guided', ...over }), { type: 'step', key: `group:${group}` });

test('geführt: Kachel mit Bild oben, Name darunter, Haken nur bei Auswahl, aria-pressed', () => {
    const s = guidedAt('farbigkeit');
    const html = R.renderGuided(ctx, s);
    const tiles = html.match(/<button[^>]*class="lm-tile [\s\S]*?<\/button>/g);
    assert.ok(tiles.length >= 2);
    for (const t of tiles) {
        assert.match(t, /<span class="lm-tile__media"><svg class="lm-pic"[^>]*aria-hidden="true"/, 'jede Kachel hat ein Bild');
        assert.ok(t.indexOf('lm-tile__media') < t.indexOf('lm-tile__name'), 'Bild vor dem Namen');
        const pressed = /aria-pressed="true"/.test(t);
        assert.equal(/lm-tile__check/.test(t), pressed, 'Haken genau bei Auswahl');
    }
    assert.equal(tiles.filter((t) => /aria-pressed="true"/.test(t)).length, 1);
});

test('geführt: gepflegtes Bild hat Vorrang (alt=""), Beschreibung hinter „i“ außerhalb des Knopfs', () => {
    const data = structuredClone(alu);
    const g = data.groups.find((x) => x.technicalName === 'farbigkeit');
    g.values[0].image = 'https://example.org/4-0.png';
    g.values[0].description = 'Vorderseite farbig';
    const s = S.apply(S.createState(data, { initial: START, layout: 'guided' }), { type: 'step', key: 'group:farbigkeit' });
    const html = R.renderGuided(ctx, s);
    const wrap = html.match(/<div class="lm-tile-wrap has-info">[\s\S]*?<\/button>[\s\S]*?(?=<div class="lm-tile-wrap|<\/div><\/div>|$)/)[0];
    const button = wrap.match(/<button[\s\S]*?<\/button>/)[0];
    assert.match(button, /<img class="lm-tile__img" src="https:\/\/example\.org\/4-0\.png" alt="" loading="lazy">/);
    assert.ok(!/<svg class="lm-pic"/.test(button), 'kein Piktogramm neben gepflegtem Bild');
    assert.ok(!/Vorderseite farbig/.test(button), 'Beschreibung nicht im Knopf');
    assert.match(html, /Vorderseite farbig/);
});

test('einfach: Gruppen mit Kacheln/Radio als Kachelgruppe mit Bildern; kompakt bleibt bei Auswahllisten', () => {
    const simple = R.renderConfigurator(ctx, S.apply(S.createState(alu, { initial: START, layout: 'simple' }), { type: 'step', key: 'options' }));
    const radio = alu.groups.filter((g) => g.displayType === 'radio' && g.type !== 'delivery');
    assert.ok(radio.length > 0);
    for (const g of radio) {
        const fs = simple.match(new RegExp(`<fieldset class="lm-tilegroup[^"]*"[^>]*data-lm-group-field="${g.technicalName}"[\\s\\S]*?</fieldset>`));
        assert.ok(fs, `Kachelgruppe ${g.technicalName}`);
        assert.match(fs[0], /<legend class="form-label">/);
        assert.match(fs[0], /class="lm-tile__media"/);
    }
    const compact = R.renderConfigurator(ctx, S.createState(alu, { initial: START, layout: 'compact' }));
    assert.ok(!/class="lm-pic"/.test(compact), 'kompakt ohne Piktogramme');
    assert.match(compact, /<select/);
});

// Shop-Test 04.12. (Schritt 3 „einfach“): einheitlich Kacheln, bei vielen Werten Liste; Reihenfolge wie in den Daten;
// Legende so groß wie Feldlabels, „i“ daneben; Auswahl hell mit Akzentrahmen
const groupsOf = (html) => [...html.matchAll(/data-lm-group-field="([^"]+)"/g)].map((m) => m[1]);

test('einfach: jede Gruppe bis SIMPLE_TILE_MAX Werte als Kacheln, darüber Auswahlliste, Reihenfolge wie in den Daten', () => {
    for (const { name, data } of configurators) {
        const s = S.apply(S.createState(data, { layout: 'simple' }), { type: 'step', key: 'options' });
        const html = R.renderSimple(ctx, s);
        const material = data.materials.find((m) => m.id === s.config.materialId);
        const groups = S.optionGroups(data, s);
        for (const g of groups) {
            const allowed = (g.values || []).filter((v) => !material || !(v.materialIds?.length) || v.materialIds.includes(material.id));
            const tiles = new RegExp(`<fieldset class="lm-tilegroup[^"]*"[^>]*data-lm-group-field="${g.technicalName}"`).test(html);
            const select = new RegExp(`<select[^>]*data-lm-group="${g.technicalName}"`).test(html);
            // Farbfelder (displayType swatches) haben eine eigene Darstellung – geprüft in swatches.test.mjs
            if (g.mode === 'fixed' || S.isSwatchGroup(g)) continue;
            if (allowed.length > R.SIMPLE_TILE_MAX) assert.ok(select && !tiles, `${name}/${g.technicalName}: viele Werte → Liste`);
            else if (allowed.length + 1 <= R.SIMPLE_TILE_MAX) assert.ok(tiles && !select, `${name}/${g.technicalName}: Kacheln`);
        }
        const order = groupsOf(html).filter((t) => groups.some((g) => g.technicalName === t));
        assert.deepEqual(order, groups.map((g) => g.technicalName).filter((t) => order.includes(t)), `${name}: Reihenfolge`);
    }
    const muster = configurators.find((c) => c.name === 'folie-muster').data;
    assert.ok(muster.groups.find((g) => g.technicalName === 'veredelung').values.length > R.SIMPLE_TILE_MAX, 'Fixture hat eine Gruppe mit vielen Werten');
});

test('Stile: Legende wie Feldlabel mit „i“ daneben, Auswahl hell mit Akzentrahmen, lange Namen umbrechen', () => {
    const scss = readFileSync(join(SRC, '..', 'scss', 'base.scss'), 'utf8');
    const legend = scss.match(/\.lm-tilegroup > legend \{([^}]*)\}/)[1];
    const label = scss.match(/\.lm-field \.form-label \{([^}]*)\}/)[1];
    for (const prop of ['font-size', 'font-weight']) assert.equal(legend.match(new RegExp(`${prop}: ([^;]+)`))[1], label.match(new RegExp(`${prop}: ([^;]+)`))[1], prop);
    assert.match(scss, /\.lm-cfg--simple :is\([^)]*\.lm-field \.form-label, \.lm-tilegroup > legend[^)]*\) \{ font-size: 1rem; \}/);
    assert.match(scss, /\.lm-tilegroup > legend \+ \.lm-info-btn \{[^}]*clear: none/);
    assert.match(scss, /--bs-btn-active-color: var\(--bs-body-color\)/);
    assert.match(scss, /--bs-btn-active-border-color: var\(--bs-primary\)/);
    assert.match(scss, /\.lm-tile__name \{[^}]*overflow-wrap: anywhere/);
});
