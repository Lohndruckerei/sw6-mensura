// Wunsch 04.12.: Konfigurator breit (Container Query ab 900 px) und Bohrungen in der Skizze nie in der Rundung.
import { test } from 'node:test';
import assert from 'node:assert/strict';
import { join } from 'node:path';
import { loadCases, loadConfigurators, makeCtx, readSource, SRC } from './helpers.mjs';

const R = await import(join(SRC, 'render.js'));
const S = await import(join(SRC, 'state.js'));
const css = readSource('src/Resources/app/storefront/src/scss/base.scss');
const ctx = await makeCtx('de-DE');

/** Inhalt eines @container-Blocks (eine Ebene geschweifter Klammern) */
function containerBlock(cond) {
    const start = css.indexOf(`@container (${cond})`);
    assert.ok(start >= 0, `@container (${cond})`);
    let depth = 0;
    for (let i = css.indexOf('{', start); i < css.length; i++) {
        if (css[i] === '{') depth++;
        if (css[i] === '}' && --depth === 0) return css.slice(start, i);
    }
    return '';
}

test('breit: Container Query am Host (nicht am Fenster), zwei Spalten, rechte Spalte mitlaufend und in sich scrollbar', () => {
    assert.match(css, /\.lm-host \{ container-type: inline-size; \}/);
    assert.doesNotMatch(css, /@media[^{]*min-width/, 'keine Fenster-Breakpoints');
    const wide = containerBlock('min-width: 900px');
    assert.match(wide, /\.lm-cfg__grid \{ grid-template-columns: minmax\(0, 1fr\) \d+px;/);
    assert.match(wide, /\.lm-cfg__aside \{[^}]*max-height: calc\(100vh[^}]*overflow-y: auto/);
    assert.match(wide, /var\(--lm-sticky-top, \.75rem\)/, 'Abstand für feste Kopfleisten');
    assert.match(wide, /\.lm-opts \{ grid-template-columns: repeat\(auto-fill, minmax\(max\(220px, calc\(\(100% - 2rem\) \/ 3\)\), 1fr\)\); \}/, 'höchstens drei Spalten');
    assert.match(wide, /\.lm-cfg--compact \.lm-cfg__aside \.lm-summary \{ display: none; \}/);
    assert.doesNotMatch(wide, /\border:/, 'keine umsortierte Reihenfolge per CSS (Tastatur)');
    // schmal wie bisher: einspaltig, nicht sticky
    const narrow = containerBlock('max-width: 820px');
    assert.match(narrow, /\.lm-cfg__grid \{ grid-template-columns: minmax\(0, 1fr\); \}/);
    assert.match(narrow, /\.lm-cfg__aside \{ position: static; \}/);
});

test('DOM-Reihenfolge = Tab-Reihenfolge: Hinweise → Felder → Preis mit Warenkorb → Ihr Produkt → Skizze', () => {
    const data = loadConfigurators()[0].data;
    const start = loadCases()[0].request;
    const state = S.createState(data, { initial: start, layout: 'compact' });
    const html = R.renderConfigurator(ctx, state);
    const at = (needle) => { const i = html.indexOf(needle); assert.ok(i >= 0, needle); return i; };
    const order = ['lm-cfg__main', 'data-lm-section="options"', 'lm-cfg__aside', 'data-lm-action="cart"', 'lm-summary', 'lm-preview'].map(at);
    assert.deepEqual([...order].sort((a, b) => a - b), order);
});

test('Bohrungen: ohne Rundung wie bisher, bei Rundung auf der Winkelhalbierenden mit Abstand zur Rundung', () => {
    const [x, y, w, h, d] = [10, 20, 200, 100, 6];
    assert.deepEqual(R.holePositions(x, y, w, h, 1.5, d), [[16, 26], [204, 26], [16, 114], [204, 114]]);
    for (const r of [8, 18, 36, 80]) {
        const holes = R.holePositions(x, y, w, h, r, d);
        const rr = Math.min(r, w / 2, h / 2);
        const corners = [[x + rr, y + rr], [x + w - rr, y + rr], [x + rr, y + h - rr], [x + w - rr, y + h - rr]];
        holes.forEach(([hx, hy], i) => {
            const [cx, cy] = corners[i];
            // Abstand zur Rundung = Radius − Abstand zum Kreismittelpunkt; nie kleiner als d
            const toArc = rr - Math.hypot(hx - cx, hy - cy);
            assert.ok(toArc >= d - 1e-9, `r=${r} Ecke ${i}: ${toArc}`);
            assert.ok(hx - x >= d && x + w - hx >= d && hy - y >= d && y + h - hy >= d, `r=${r} Ecke ${i}: im Blatt`);
        });
    }
});

test('Skizze: Kontur/Freiform mit Bohrung – alle Löcher liegen in der gerundeten Fläche', () => {
    const data = structuredClone(loadConfigurators()[0].data);
    const state = S.createState(data, { initial: loadCases()[0].request, layout: 'compact' });
    for (const [wd, ht] of [[600, 400], [300, 300], [1000, 120], [50, 50]]) {
        const st = { ...state, config: { ...state.config, format: { width: wd, height: ht }, options: { zuschnitt: 'freiform', bohrung: 'ecken' } } };
        const svg = R.renderPreview(ctx, st);
        const sheet = svg.match(/<rect x="([\d.]+)" y="([\d.]+)" width="([\d.]+)" height="([\d.]+)" rx="([\d.]+)" class="lm-pv__sheet"/).slice(1).map(Number);
        const [x, y, w, h, rx] = sheet;
        const r = Math.min(rx, w / 2, h / 2);
        const holes = [...svg.matchAll(/<circle cx="([\d.]+)" cy="([\d.]+)" r="([\d.]+)" class="lm-pv__hole"/g)].map((m) => m.slice(1).map(Number));
        assert.equal(holes.length, 4, `${wd}×${ht}`);
        for (const [hx, hy, hr] of holes) {
            const cx = Math.min(Math.max(hx, x + r), x + w - r);
            const cy = Math.min(Math.max(hy, y + r), y + h - r);
            const inCorner = (hx < x + r || hx > x + w - r) && (hy < y + r || hy > y + h - r);
            const edge = inCorner ? r - Math.hypot(hx - cx, hy - cy) : Math.min(hx - x, x + w - hx, hy - y, y + h - hy);
            assert.ok(edge >= hr, `${wd}×${ht}: Loch (${hx}|${hy}) ragt über den Rand (${edge})`);
        }
    }
});
