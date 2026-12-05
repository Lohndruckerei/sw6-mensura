// Bohrungen (I8, Vertrag docs/contract/README.md „Bohrungen“): Lage als Kacheln, Felder nach Lage, configuration.holes,
// sofortige Prüfung, maßstäbliche Skizze, Zahl aus der Druckdatei (ldProba:analysis). Eigene Testdaten nach dem Vertrag,
// solange der Kern (kern/bohrungen) noch keine Fixture liefert: Aluverbund mit einer Gruppe vom Typ holes.
import { test } from 'node:test';
import assert from 'node:assert/strict';
import { join } from 'node:path';
import { loadCases, loadConfigurators, makeCtx, readSource, SRC, textOf } from './helpers.mjs';

const S = await import(join(SRC, 'state.js'));
const R = await import(join(SRC, 'render.js'));
const H = await import(join(SRC, 'render-holes.js'));
const A = await import(join(SRC, 'artwork.js'));
const P = await import(join(SRC, 'pictograms.js'));
const { FixtureClient } = await import(join(SRC, 'api-client.js'));

const ctx = await makeCtx('de-DE');
const alu = loadConfigurators().find((c) => c.name === 'aluverbund').data;
const START = loadCases().find((c) => c.name === 'alu-mindestpreis').request;

/** Aluverbund mit Bohrungen nach Vertrag (type holes, holePattern/holeCount, Einstellungen unter holes) */
function withHoles(over = {}) {
    const data = structuredClone(alu);
    const g = data.groups.find((x) => x.technicalName === 'bohrung');
    Object.assign(g, {
        name: 'Bohrungen', type: 'holes', displayType: 'select', helpText: 'Lage der Bohrungen, z. B. 4 Ecken.',
        holes: {
            diameters: [4, 5, 6, 8, 10].map((mm) => ({ mm, label: `Ø ${mm} mm` })),
            defaultDiameterMm: 5, minDiameterMm: 4, freeDiameter: true, edgeMm: 10, edgeMinFactor: 2, evenCount: { min: 2, max: 40 }, autoRequiresFile: true,
            ...over,
        },
        values: [
            { technicalName: 'keine', name: 'keine', holePattern: 'none', holeCount: 0 },
            { technicalName: 'ecken-4', name: '4 Ecken', holePattern: 'corners', holeCount: 4 },
            { technicalName: 'gleichmaessig', name: 'x gleichmäßig', holePattern: 'even', holeCount: null },
            { technicalName: 'oben-2', name: '2 oben', holePattern: 'top', holeCount: 2 },
            { technicalName: 'unten-2', name: '2 unten', holePattern: 'bottom', holeCount: 2 },
            { technicalName: 'kontur', name: 'nach Bohrkontur', holePattern: 'contour', holeCount: null },
        ],
    });
    return data;
}
const data = withHoles();
const at = (value, extra = {}, layout = 'compact') => {
    let s = S.createState(data, { initial: { ...START, format: { width: 1000, height: 500 }, options: { ...START.options, bohrung: value } }, layout });
    if (Object.keys(extra).length) s = S.apply(s, { type: 'holes', patch: extra });
    return s;
};
const codes = (s) => S.allErrors(s).map((e) => e.code);

test('configuration.holes: feste Lage mit Vorgaben, even/contour mit Anzahl, keine bzw. alte Werte ohne holes', () => {
    assert.equal(S.toConfiguration(at('keine')).holes, undefined);
    // Randabstand nur bei Eingabe (Vertrag 51d8865), sonst rechnet das Backend mit max(Vorgabe, Faktor × Ø)
    assert.deepEqual(S.toConfiguration(at('ecken-4')).holes, { diameterMm: 5 });
    assert.deepEqual(S.toConfiguration(at('ecken-4', { diameterMm: '8' })).holes, { diameterMm: 8 });
    assert.deepEqual(S.toConfiguration(at('oben-2', { diameterMm: '8', edgeMm: '20' })).holes, { diameterMm: 8, edgeMm: 20 });
    assert.deepEqual(S.toConfiguration(at('gleichmaessig', { count: '6' })).holes, { count: 6, diameterMm: 5 });
    // Bohrkontur: Standard automatisch, ohne Randabstand; Zahl erst aus der Datei
    assert.deepEqual(S.toConfiguration(at('kontur')).holes, { source: 'auto', diameterMm: 5 });
    const withFile = S.apply(at('kontur'), { type: 'holeAnalysis', value: { uploadId: 'u1', count: 3 } });
    assert.deepEqual(S.toConfiguration(withFile).holes, { source: 'auto', count: 3, diameterMm: 5 });
    assert.deepEqual(S.toConfiguration(at('kontur', { source: 'manual', count: 7 })).holes, { source: 'manual', count: 7, diameterMm: 5 });
    // eigene Eingabe zählt bei automatisch nicht (Datei hat Vorrang)
    assert.equal(S.toConfiguration(at('kontur', { count: 7 })).holes.count, undefined);
    // alte Fixture ohne type holes: unverändert
    assert.equal(S.toConfiguration(S.createState(alu, { initial: { ...START, options: { ...START.options, bohrung: 'ja' } } })).holes, undefined);
    assert.ok(S.CONFIG_ACTIONS.has('holes') && S.CONFIG_ACTIONS.has('holeAnalysis'), 'beides rechnet neu');
});

test('sofortige Prüfung wie im Vertrag: count_required, count_range, diameter_min, edge_min, edge_too_large', () => {
    assert.deepEqual(codes(at('gleichmaessig')), ['hole.count_required']);
    assert.deepEqual(codes(at('kontur', { source: 'manual' })), ['hole.count_required']);
    assert.deepEqual(codes(at('kontur')), [], 'automatisch ohne Datei: nur Hinweis, kein Fehler');
    const range = S.allErrors(at('gleichmaessig', { count: 50 }))[0];
    assert.equal(range.code, 'hole.count_range');
    assert.deepEqual(range.fix, { 'holes.count': 40 });
    assert.deepEqual(codes(at('ecken-4', { diameterMm: 3 })), ['hole.diameter_min']);
    assert.deepEqual(codes(withFree(false, 4.5)), ['hole.diameter_min'], 'freier Durchmesser nicht erlaubt');
    assert.deepEqual(codes(withFree(true, 4.5)), [], 'frei erlaubt ab 4 mm');
    const edge = S.allErrors(at('ecken-4', { diameterMm: 8, edgeMm: 10 }))[0];
    assert.equal(edge.code, 'hole.edge_min');
    assert.deepEqual(edge.fix, { 'holes.edgeMm': 16 });
    assert.deepEqual(codes(at('ecken-4', { edgeMm: 300 })), ['hole.edge_too_large'], '2 × 300 mm passt nicht in 500 mm Höhe');
    assert.deepEqual(codes(at('oben-2', { edgeMm: 300 })), [], 'oben: nur Breite und eine Kante zählen');
    // Fix-Knopf setzt den Wert
    assert.equal(S.apply(at('ecken-4', { diameterMm: 8, edgeMm: 10 }), { type: 'fix', fix: edge.fix }).config.holes.edgeMm, 16);
});
function withFree(free, d) {
    const s = S.createState(withHoles({ freeDiameter: free }), { initial: { ...START, options: { ...START.options, bohrung: 'ecken-4' } } });
    return S.apply(s, { type: 'holes', patch: { diameterMm: d } });
}

test('Lage als Kacheln mit eigenem Piktogramm, auch bei displayType select; in allen drei Darstellungen', () => {
    for (const v of data.groups.find((g) => g.technicalName === 'bohrung').values) {
        const pic = P.pictogramFor({ type: 'holes' }, v);
        assert.ok(pic.exact, v.technicalName);
        assert.equal(pic.svg, P.pictogramFor({ type: 'holes' }, { holePattern: v.holePattern }).svg);
    }
    assert.notEqual(P.pictogramFor({ type: 'holes' }, { holePattern: 'top' }).svg, P.pictogramFor({ type: 'holes' }, { holePattern: 'bottom' }).svg);
    const simple = R.renderSimple(ctx, S.apply(at('ecken-4', {}, 'simple'), { type: 'step', key: 'options' }));
    const fs = simple.match(/<fieldset class="lm-tilegroup[^"]*"[^>]*data-lm-group-field="bohrung"[\s\S]*?<\/fieldset>/);
    assert.ok(fs, 'Kachelgruppe');
    assert.equal((fs[0].match(/class="lm-tile /g) || []).length, 6);
    assert.match(simple, /data-lm-holes="corners"/);
    const guided = R.renderGuided(ctx, S.apply(at('ecken-4', {}, 'guided'), { type: 'step', key: 'group:bohrung' }));
    assert.match(guided, /data-lm-holes="corners"/);
    assert.match(R.renderCompact(ctx, at('ecken-4')), /data-lm-holes="corners"/);
    assert.doesNotMatch(R.renderCompact(ctx, at('keine')), /data-lm-holes/);
});

test('Felder nur nach Bedarf: Anzahl bei even, Schalter bei contour, Durchmesser aus der Liste, Randabstand mit Vorgabe', () => {
    const corners = H.holesFields(ctx, at('ecken-4'), { errorText: () => '', fixButton: () => '' });
    assert.doesNotMatch(corners, /data-lm-field="holeCount"/);
    assert.match(corners, /data-lm-field="holeEdge"[^>]*|placeholder="10"/);
    assert.match(corners, /<option value="5" selected>Ø 5 mm<\/option>/);
    assert.match(corners, /<option value="custom" >anderer Durchmesser …<\/option>/);
    const even = R.renderCompact(ctx, at('gleichmaessig'));
    assert.match(even, /data-lm-field="holeCount"[^>]*aria-invalid="true"/);
    assert.ok(textOf(even).includes('Bitte die Anzahl der Bohrungen angeben.'));
    const contour = R.renderCompact(ctx, at('kontur'));
    assert.match(contour, /data-lm-action="holeSource" data-lm-value="auto" aria-pressed="true"/);
    assert.doesNotMatch(contour, /data-lm-field="holeEdge"/, 'kein Randabstand bei Bohrkontur');
    assert.doesNotMatch(contour, /data-lm-field="holeCount"/);
    assert.match(contour, /data-lm-hole-status="pending"/);
    const file = R.renderCompact(ctx, S.apply(at('kontur'), { type: 'holeAnalysis', value: { uploadId: 'u', count: 3 } }));
    assert.ok(textOf(file).includes('3 Bohrungen aus Ihrer Druckdatei'));
    assert.match(R.renderCompact(ctx, at('kontur', { source: 'manual' })), /data-lm-field="holeCount"/);
    // eigener Durchmesser: Zahlenfeld erscheint, Liste steht auf „anderer“
    const custom = R.renderCompact(ctx, at('ecken-4', { customDiameter: true, diameterMm: 7 }));
    assert.match(custom, /<option value="custom" selected>/);
    assert.match(custom, /data-lm-field="holeDiameterFree"[^>]*|value="7"/);
    assert.equal(S.toConfiguration(at('ecken-4', { customDiameter: true, diameterMm: 7 })).holes.diameterMm, 7);
    // ohne freien Durchmesser keine Option „anderer“
    assert.doesNotMatch(H.holesFields(ctx, withFree(false, 5), { errorText: () => '', fixButton: () => '' }), /value="custom"/);
    // einfach: Hilfe hinter „i“ statt Tooltip
    const simple = R.renderSimple(ctx, S.apply(at('gleichmaessig', {}, 'simple'), { type: 'step', key: 'options' }));
    assert.match(simple, /data-lm-info="[^"]*-hcount-h"/);
    assert.doesNotMatch(simple.match(/<div class="lm-holes"[\s\S]*?<\/div><\/div>/)[0], /lm-help__tip/);
});

test('Skizze: Bohrungen maßstäblich mit Randabstand; even verteilt nach Kantenlänge; contour/keine ohne Punkte', () => {
    const pts = H.holePointsMm('even', 6, 1000, 500, 10);
    assert.equal(pts.length, 6);
    assert.deepEqual(pts.slice(0, 4), [[10, 10], [990, 10], [10, 490], [990, 490]]);
    assert.deepEqual(pts.slice(4), [[500, 10], [500, 490]], 'zusätzliche auf den langen Seiten');
    assert.equal(H.holePointsMm('even', 10, 1000, 500, 10).length, 10);
    assert.deepEqual(H.holePointsMm('top', null, 600, 400, 20), [[20, 20], [580, 20]]);
    assert.deepEqual(H.holePointsMm('bottom', null, 600, 400, 20), [[20, 380], [580, 380]]);
    const circles = (s) => (R.renderPreview(ctx, s).match(/class="lm-pv__hole"/g) || []).length;
    assert.equal(circles(at('ecken-4')), 4);
    assert.equal(circles(at('gleichmaessig', { count: 6 })), 6);
    assert.equal(circles(at('oben-2')), 2);
    assert.equal(circles(at('kontur')), 0);
    assert.equal(circles(at('keine')), 0);
    // maßstäblich: 1000 mm → 250 px, Randabstand 40 mm → 10 px, Ø 10 mm → Radius 1,25 → mindestens 1,6 px
    const svg = R.renderPreview(ctx, at('oben-2', { edgeMm: 40, diameterMm: 10 }));
    const [cx] = [...svg.matchAll(/<circle cx="([\d.]+)" cy="([\d.]+)" r="([\d.]+)" class="lm-pv__hole"/g)].map((m) => m.slice(1).map(Number));
    assert.equal(cx[0], 35 + 10, 'x = Blattrand 35 px + 40 mm × 0,25');
    assert.equal(cx[2], 1.6);
    // alte Werte („bohrung: ja“) wie bisher als Andeutung in den Ecken
    assert.equal((R.renderPreview(ctx, S.createState(alu, { initial: { ...START, options: { ...START.options, bohrung: 'ja' } } })).match(/lm-pv__hole/g) || []).length, 4);
});

test('Proba: ldProba:analysis übernimmt contours.hole.count, fragt mit ldMensura:analysisRequest nach', () => {
    const pid = data.productId;
    assert.deepEqual(A.analysisFromEvent({ productId: pid.toUpperCase(), uploadId: 'u1', contours: { hole: { count: 5 } } }, pid), { uploadId: 'u1', count: 5, perMotif: [] });
    assert.deepEqual(A.analysisFromEvent({ productId: pid, uploadId: 'u1', contours: {} }, pid), { uploadId: 'u1', count: null, perMotif: [] });
    assert.equal(A.analysisFromEvent({ productId: pid, uploadId: null }, pid), null, 'Datei entfernt');
    assert.equal(A.analysisFromEvent({ productId: 'fremd', uploadId: 'u', contours: { hole: { count: 2 } } }, pid), undefined);
    assert.equal(A.analysisFromEvent({ productId: pid, lineItemId: 'li', uploadId: 'u', contours: { hole: { count: 2 } } }, pid), undefined, 'Warenkorb-Position');
    const doc = new EventTarget();
    const requests = [];
    const got = [];
    doc.addEventListener(A.ANALYSIS_REQUEST_EVENT, (e) => {
        requests.push(e.detail);
        doc.dispatchEvent(new CustomEvent(A.ANALYSIS_EVENT, { detail: { productId: pid, lineItemId: null, uploadId: 'u9', contours: { hole: { count: 4 } } } }));
    });
    const stop = A.listenForAnalysis(doc, pid, (v) => got.push(v));
    assert.deepEqual(requests, [{ productId: pid }]);
    assert.deepEqual(got, [{ uploadId: 'u9', count: 4, perMotif: [] }]);
    stop();
    doc.dispatchEvent(new CustomEvent(A.ANALYSIS_EVENT, { detail: { productId: pid, uploadId: 'u10', contours: { hole: { count: 1 } } } }));
    assert.equal(got.length, 1, 'abgemeldet');
});

test('Hinweis hole.count_pending im Beispielmodus; Codes hole.* mit Text; Link behält die Eingaben', async () => {
    const client = new FixtureClient({ configurators: [data], cases: [] });
    const pending = await client.calculate(S.toConfiguration(at('kontur')));
    assert.ok(pending.hints.some((h) => h.code === 'hole.count_pending'));
    const counted = await client.calculate(S.toConfiguration(S.apply(at('kontur'), { type: 'holeAnalysis', value: { uploadId: 'u', count: 3 } })));
    assert.ok(!counted.hints.some((h) => h.code === 'hole.count_pending'));
    assert.ok((await client.calculate(S.toConfiguration(at('gleichmaessig')))).errors.some((e) => e.code === 'hole.count_required'));
    // Texte aus den Snippets, Platzhalter ersetzt
    const html = R.renderCompact(ctx, at('ecken-4', { diameterMm: 8, edgeMm: 10 }));
    assert.ok(textOf(html).includes('Randabstand mindestens 16 mm.'));
    assert.match(html, /data-lm-action="fix" data-lm-fix="\{&quot;holes\.edgeMm&quot;:16\}"/);
    // URL-Hash: Eingaben hin und zurück
    const s = at('kontur', { source: 'manual', count: 7, diameterMm: 8 });
    const back = S.decodeHash(data, S.encodeHash(s));
    assert.deepEqual(S.toConfiguration(S.createState(data, { initial: back.config })).holes, { source: 'manual', count: 7, diameterMm: 8 });
    assert.doesNotMatch(S.encodeHash(at('ecken-4')), /[?&]h[csde]=/, 'Vorgaben nicht im Link');
    const twig = readSource('src/Resources/views/storefront/component/line-item/type/product.html.twig');
    for (const k of ['hs=manual', "'&hc='", "'&hd='", "'&he='"]) assert.ok(twig.includes(k), k);
});

// Proba-Antwort 05.12.: count null = nicht sicher gezählt; pages[] je Seite, bei verschiedenen Motiven die höchste Zahl.
// Ereignis simuliert nach Proba-Fixture docs/contract/fixtures/upload/pdf-bohrungen-4.json (Repo sw6-proba).
const PROBA_HOLE_4 = { count: 4, color: 'Bohrung', closed: 4, open: 0, pages: [{ page: 1, count: 4 }], diameters: [5, 5, 5, 5.2].map((d) => ({ diameterMm: d, round: true, page: 1 })), warnings: [] };

test('Proba-Fixture (4 Bohrungen): Zahl übernommen, Status „aus der Datei“, configuration.holes.count = 4', () => {
    const value = A.analysisFromEvent({ productId: data.productId, lineItemId: null, uploadId: '0190a1b2c3d4e5f60718293a4b5c6d80', contours: { hole: PROBA_HOLE_4, cut: null } }, data.productId);
    assert.deepEqual(value, { uploadId: '0190a1b2c3d4e5f60718293a4b5c6d80', count: 4, perMotif: [4] });
    const s = S.apply(at('kontur'), { type: 'holeAnalysis', value });
    assert.equal(S.toConfiguration(s).holes.count, 4);
    assert.match(R.renderCompact(ctx, s), /data-lm-hole-status="file"/);
});

test('nicht sicher gezählt (count null): Hinweis und Knopf „selbst eingeben“; verschiedene Motive: höchste Zahl, Anzeige je Motiv', () => {
    const pid = data.productId;
    const unsure = A.analysisFromEvent({ productId: pid, uploadId: 'u', contours: { hole: { ...PROBA_HOLE_4, count: null } } }, pid);
    assert.equal(unsure.count, null);
    const s = S.apply(at('kontur'), { type: 'holeAnalysis', value: unsure });
    assert.equal(S.toConfiguration(s).holes.count, undefined);
    const html = R.renderCompact(ctx, s);
    assert.match(html, /data-lm-hole-status="uncertain"/);
    assert.match(html, /data-lm-action="holeSource" data-lm-value="manual">Anzahl selbst eingeben<\/button>/);
    assert.deepEqual(S.toConfiguration(S.apply(s, { type: 'holes', patch: { source: 'manual', count: 5 } })).holes, { source: 'manual', count: 5, diameterMm: 5 });
    // ohne count, Seiten verschieden → höchste Zahl, Hinweis
    const mixed = A.analysisFromEvent({ productId: pid, uploadId: 'u', contours: { hole: { pages: [{ page: 1, count: 4 }, { page: 2, count: 6 }] } } }, pid);
    assert.deepEqual(mixed, { uploadId: 'u', count: 6, perMotif: [4, 6] });
    const sm = S.apply(at('kontur'), { type: 'holeAnalysis', value: mixed });
    assert.equal(S.toConfiguration(sm).holes.count, 6);
    assert.ok(textOf(R.renderCompact(ctx, sm)).includes('Aus Ihrer Druckdatei – Motiv 1: 4, Motiv 2: 6 Bohrungen je Stück'));
    // Proba-count hat Vorrang vor pages
    assert.equal(A.analysisFromEvent({ productId: pid, uploadId: 'u', contours: { hole: { count: 5, pages: [{ page: 1, count: 4 }, { page: 2, count: 6 }] } } }, pid).count, 5);
});

// Shop-Test 05.12.: Bohrkontur rundet die Skizze nicht; Zählungs-Hinweis nur unter dem Schalter; Snippet Bestellsperre
test('„nach Bohrkontur“ bei rechteckigem Schnitt: Platte mit eckigen Ecken; Konturschnitt weiter gerundet', () => {
    const rx = (s) => Number(R.renderPreview(ctx, s).match(/class="lm-pv__sheet"/) && R.renderPreview(ctx, s).match(/<rect [^>]*rx="([\d.]+)" class="lm-pv__sheet"/)[1]);
    assert.equal(rx(at('kontur')), 1.5);
    const cut = S.apply(at('kontur'), { type: 'option', group: 'schnitt', value: 'kontur' });
    assert.ok(rx(cut) > 10, 'Konturschnitt');
});

test('Hinweis hole.count_pending steht unter dem Schalter, nicht noch einmal in der Preisbox', () => {
    const s = S.apply(at('kontur'), { type: 'result', result: { apiVersion: 1, valid: true, errors: [], price: { total: 10, net: true }, hints: [{ code: 'hole.count_pending', message: 'Anzahl kommt aus der Datei.' }, { code: 'hole.count_from_file', message: 'Zahl aus der Datei gilt.' }], configuration: S.toConfiguration(at('kontur')) } });
    const price = R.renderPrice(ctx, s);
    assert.doesNotMatch(price, /data-lm-code="hole\.count_pending"/);
    assert.match(price, /data-lm-code="hole\.count_from_file"/, 'andere Hinweise bleiben');
    assert.match(R.renderCompact(ctx, s), /data-lm-hole-status="pending"/);
});

test('Snippet für die Bestellsperre (MensuraCartBlockedError, hole.file_required) mit %name% und %reason%', async () => {
    const { loadSnippets } = await import('./helpers.mjs');
    for (const locale of ['de-DE', 'en-GB']) {
        const text = loadSnippets(locale).checkout['ld-mensura-position-blocked'];
        assert.ok(text.includes('%name%') && text.includes('%reason%'), locale);
    }
});

// Vertrag 51d8865: Rand ohne Eingabe = max(Vorgabe, edgeMinFactor × Ø); edge_min nur bei Eingabe; Link nur mit Eingabe
test('Randabstand wächst ohne Eingabe mit dem Durchmesser: Platzhalter, Prüfung, Skizze, Link', () => {
    assert.equal(S.effectiveEdgeMm({ edgeMm: 10, edgeMinFactor: 2 }, 8), 16);
    assert.equal(S.effectiveEdgeMm({ edgeMm: 10, edgeMinFactor: 2 }, 4), 10);
    assert.equal(S.effectiveEdgeMm({ edgeMm: 10, edgeMinFactor: 2 }, 8, { edgeMm: 12 }), 12);
    const d8 = at('ecken-4', { diameterMm: 8 });
    assert.deepEqual(codes(d8), [], 'Ø 8 ohne Rand-Eingabe: kein edge_min');
    assert.match(R.renderCompact(ctx, d8), /placeholder="16" data-lm-field="holeEdge"/);
    assert.match(R.renderCompact(ctx, at('ecken-4')), /placeholder="10" data-lm-field="holeEdge"/);
    assert.deepEqual(codes(at('ecken-4', { diameterMm: 8, edgeMm: 12 })), ['hole.edge_min'], 'eigene Eingabe wird geprüft');
    // ohne Eingabe zählt der gewachsene Rand für „passt nicht“: Ø 40 → 80 mm, Format 150 mm hoch
    const small = S.apply(at('ecken-4', { diameterMm: 40 }), { type: 'format', height: 150 });
    assert.deepEqual(codes(small), ['hole.edge_too_large']);
    // Skizze: 1000 mm → 250 px, Rand 16 mm → 4 px vom Blattrand
    const [first] = [...R.renderPreview(ctx, at('oben-2', { diameterMm: 8 })).matchAll(/<circle cx="([\d.]+)"[^>]*class="lm-pv__hole"/g)].map((m) => Number(m[1]));
    assert.equal(first, 35 + 4);
    // Link: he= nur mit Eingabe, auch wenn sie der Vorgabe entspricht
    assert.doesNotMatch(S.encodeHash(d8), /[?&]he=/);
    assert.match(S.encodeHash(at('ecken-4', { edgeMm: 10 })), /[?&]he=10/);
    assert.equal(S.toConfiguration(S.createState(data, { initial: S.decodeHash(data, S.encodeHash(d8)).config })).holes.edgeMm, undefined);
});

// Runde 14: I8-10 a je Motiv genau (Anzeige je Motiv, Server maßgeblich); I8-12 a Schraube mit Lochmaß, Dezimalwerte
test('je Motiv: Zuordnung nach motif, Anzeige nur bei verschiedenen Zahlen, Server (holes.perMotif) vor Datei', () => {
    const pid = data.productId;
    const v = A.analysisFromEvent({ productId: pid, uploadId: 'u', contours: { hole: { count: 4, pages: [{ page: 2, motif: 2, count: 2 }, { page: 1, motif: 1, count: 4 }, { page: 3, motif: 3, count: null }] } } }, pid);
    assert.deepEqual(v.perMotif, [4, 2, null]);
    assert.equal(v.count, 4, 'count bleibt die höchste Zahl bzw. Proba-count');
    const s = S.apply(at('kontur'), { type: 'holeAnalysis', value: v });
    assert.equal(S.toConfiguration(s).holes.count, 4);
    assert.equal(H.perMotifText(ctx, s), 'Aus Ihrer Druckdatei – Motiv 1: 4, Motiv 2: 2, Motiv 3: ? Bohrungen je Stück');
    // gleiche Zahlen: keine Liste, nur „4 Bohrungen aus Ihrer Druckdatei“
    const same = S.apply(at('kontur'), { type: 'holeAnalysis', value: { uploadId: 'u', count: 4, perMotif: [4, 4] } });
    assert.equal(H.perMotifText(ctx, same), '');
    assert.ok(textOf(R.renderCompact(ctx, same)).includes('4 Bohrungen aus Ihrer Druckdatei'));
    // Antwort des Servers ist maßgeblich
    const withResult = { ...s, result: { ...(s.result || {}), holes: { pattern: 'contour', perPiece: 5, perMotif: [5, 3], total: 16, countSource: 'file', diameterMm: 5.5 } } };
    assert.equal(H.perMotifText(ctx, withResult), 'Aus Ihrer Druckdatei – Motiv 1: 5, Motiv 2: 3 Bohrungen je Stück');
    assert.doesNotMatch(R.renderCompact(ctx, s), /vorläufig/);
});

test('Durchmesser mit Dezimalwerten (ISO 273: 4,5 · 5,5 · 6,6 · 9 · 11): Auswahl, freies Feld, Link, Skizze', () => {
    const iso = withHoles({ diameters: [['M4', 4.5], ['M5', 5.5], ['M6', 6.6], ['M8', 9], ['M10', 11]].map(([m, mm]) => ({ mm, label: `für ${m} (Ø ${String(mm).replace('.', ',')} mm)` })), defaultDiameterMm: 5.5 });
    const st = (patch) => S.apply(S.createState(iso, { initial: { ...START, format: { width: 1000, height: 500 }, options: { ...START.options, bohrung: 'oben-2' } } }), { type: 'holes', patch });
    const fields = (s) => H.holesFields(ctx, s, { errorText: () => '', fixButton: () => '' });
    // Auswahl: Wert aus dem Select als Zeichenkette (wie mount.js: holeDiameter → diameterMm)
    const s66 = st({ diameterMm: '6.6', customDiameter: false });
    assert.equal(S.toConfiguration(s66).holes.diameterMm, 6.6);
    assert.match(fields(s66), /<option value="6.6" selected>für M6 \(Ø 6,6 mm\)<\/option>/);
    assert.match(fields(st({})), /<option value="5.5" selected>für M5 \(Ø 5,5 mm\)<\/option>/, 'Standard 5,5');
    assert.deepEqual(codes(s66), [], 'Rand wächst auf 13,2 mm, kein edge_min');
    assert.match(fields(s66), /placeholder="13,2" data-lm-field="holeEdge"/);
    // freies Feld nimmt Dezimalwerte (Schritt 0,1)
    const free = st({ customDiameter: true, diameterMm: '7.3' });
    assert.equal(S.toConfiguration(free).holes.diameterMm, 7.3);
    assert.match(fields(free), /step="0.1"[^>]*value="7.3"[^>]*data-lm-field="holeDiameterFree"/);
    // Link: hd= mit Punkt, zurück ohne Verlust; Standard 5,5 nicht im Link
    assert.match(S.encodeHash(s66), /[?&]hd=6\.6(&|$)/);
    assert.equal(S.toConfiguration(S.createState(iso, { initial: S.decodeHash(iso, S.encodeHash(s66)).config })).holes.diameterMm, 6.6);
    assert.doesNotMatch(S.encodeHash(st({})), /[?&]hd=/);
    // Skizze: Radius = 6,6 / 2 × 0,25 px/mm = 0,825 → mindestens 1,6 px; Ø 11 bei großem Maßstab maßstäblich
    const r = (s) => Number(R.renderPreview(ctx, s).match(/r="([\d.]+)" class="lm-pv__hole"/)[1]);
    assert.equal(r(s66), 1.6);
    const small = S.apply(st({ diameterMm: '11' }), { type: 'format', width: 100 });
    const s100 = S.apply(small, { type: 'format', height: 100 });
    assert.equal(r(s100), 8.8, '160 px / 100 mm × 5,5 mm');
    // Vorgaben im Frontend wie im Vertrag
    assert.equal(S.HOLE_DEFAULTS.defaultDiameterMm, 5.5);
    assert.deepEqual(S.HOLE_DEFAULTS.diameters.map((d) => d.mm), [4.5, 5.5, 6.6, 9, 11]);
    assert.equal(S.HOLE_DEFAULTS.diameters[1].label, 'für M5 (Ø 5,5 mm)');
});

// Proba 0.8.2: pages[] = {page, motif, count}; motif null = Rückseite (4/4) weglassen; ohne motif Reihenfolge; 0 ist echt
test('Proba 0.8.2: Zuordnung nach motif, Rückseiten weglassen, 0 Bohrungen als Zahl', () => {
    const pid = data.productId;
    const ev = (pages, count) => A.analysisFromEvent({ productId: pid, uploadId: 'u', contours: { hole: { ...(count !== undefined ? { count } : {}), pages } } }, pid);
    // 4/4: Vorder- und Rückseiten, Rückseiten (motif null) zählen nicht
    const v = ev([{ page: 1, motif: 1, count: 4 }, { page: 2, motif: null, count: 4 }, { page: 3, motif: 2, count: 0 }, { page: 4, motif: null, count: 0 }], 4);
    assert.deepEqual(v.perMotif, [4, 0]);
    const s = S.apply(at('kontur'), { type: 'holeAnalysis', value: v });
    assert.equal(H.perMotifText(ctx, s), 'Aus Ihrer Druckdatei – Motiv 1: 4, Motiv 2: 0 Bohrungen je Stück');
    // nach motif, nicht nach page bzw. Reihenfolge
    assert.deepEqual(ev([{ page: 1, motif: 2, count: 2 }, { page: 2, motif: 1, count: 6 }]).perMotif, [6, 2]);
    // ohne motif: Reihenfolge im Array (nicht nach page sortiert)
    assert.deepEqual(ev([{ page: 2, count: 2 }, { page: 1, count: 6 }]).perMotif, [2, 6]);
    // höchste Zahl ohne count; nur Nullen → keine Zahl (unsicher bzw. ohne Bohrungen entscheidet der Server)
    assert.equal(ev([{ page: 1, motif: 1, count: 3 }, { page: 2, motif: 2, count: 5 }]).count, 5);
    assert.equal(ev([{ page: 1, motif: 1, count: 0 }]).count, null);
    // nicht gezählt bleibt „?“
    assert.match(H.perMotifText(ctx, S.apply(at('kontur'), { type: 'holeAnalysis', value: ev([{ page: 1, motif: 1, count: 4 }, { page: 2, motif: 2, count: null }]) })), /Motiv 2: \?/);
});
