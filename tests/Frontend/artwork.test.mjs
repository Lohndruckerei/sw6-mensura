// Druckdatei statt Skizze (docs/INTEGRATION.md 8): LdProba meldet ldProba:preview an document, Mensura fragt nach dem
// Start mit ldMensura:previewRequest nach. Hier mit einem EventTarget als document und simuliertem Proba.
import { test } from 'node:test';
import assert from 'node:assert/strict';
import { join } from 'node:path';
import { loadCases, loadConfigurators, makeCtx, readSource, SRC } from './helpers.mjs';

const A = await import(join(SRC, 'artwork.js'));
const S = await import(join(SRC, 'state.js'));
const R = await import(join(SRC, 'render.js'));
const ctx = await makeCtx('de-DE');
const alu = loadConfigurators().find((c) => c.name === 'aluverbund').data;
const START = loadCases().find((c) => c.name === 'alu-mindestpreis').request;
const PID = alu.productId;

const detail = (over = {}) => ({
    uploadId: 'u1', productId: PID, lineItemId: null, page: 1, pages: 1, imageUrl: '/media/proba/u1-p1.jpg',
    trimMm: { width: 600, height: 400 }, bleedMm: { top: 5, right: 5, bottom: 5, left: 5 }, mediaMm: { width: 610, height: 410 }, safetyMm: 3,
    ...over,
});

/** simuliertes Proba: antwortet auf previewRequest sofort mit dem letzten Stand dieses Produkts */
function fakeProba(doc, last) {
    const requests = [];
    doc.addEventListener(A.REQUEST_EVENT, (e) => {
        requests.push(e.detail);
        if (last && e.detail.productId === last.productId) doc.dispatchEvent(new CustomEvent(A.PREVIEW_EVENT, { detail: last }));
    });
    return { requests, send: (d) => doc.dispatchEvent(new CustomEvent(A.PREVIEW_EVENT, { detail: d })) };
}

test('Nachfrage beim Start, sofortige Antwort, letztes Ereignis gilt (PDF: Platzhalter, dann Canvas-Bild), Entfernen → Skizze', () => {
    const doc = new EventTarget();
    const proba = fakeProba(doc, detail());
    const seen = [];
    const stop = A.listenForArtwork(doc, PID, (v) => seen.push(v));
    assert.deepEqual(proba.requests, [{ productId: PID }]);
    assert.equal(seen.length, 1, 'Antwort auf die Nachfrage kommt an');
    assert.equal(seen[0].imageUrl, '/media/proba/u1-p1.jpg');
    proba.send(detail({ uploadId: 'u2', imageUrl: '/media/proba/u2-placeholder.png' }));
    proba.send(detail({ uploadId: 'u2', imageUrl: 'data:image/png;base64,iVBORw0KGgo=', imageSource: 'pdf' }));
    assert.equal(seen.at(-1).imageSource, 'pdf');
    assert.equal(seen.at(-1).imageUrl, 'data:image/png;base64,iVBORw0KGgo=');
    proba.send(detail({ productId: '0194e1a0000070008000000000000fff' }));
    proba.send(detail({ page: 2 }));
    proba.send(detail({ imageUrl: 'javascript:alert(1)' }));
    assert.equal(seen.length, 3, 'fremdes Produkt, Seite 2 und unsichere URL ignoriert');
    proba.send(detail({ uploadId: null, imageUrl: null }));
    assert.equal(seen.at(-1), null, 'entfernt');
    stop();
    proba.send(detail());
    assert.equal(seen.length, 4, 'abgemeldet');
});

test('Ereignis → Zustand: Maße in mm, Beschnitt je Seite, Sicherheitsabstand als Zahl oder je Seite, mediaMm ergänzt', () => {
    const a = A.artworkFromEvent(detail({ mediaMm: undefined, bleedMm: { top: 2, left: 3 }, safetyMm: { top: 4 } }), PID.toUpperCase());
    assert.deepEqual(a.trim, { width: 600, height: 400 });
    assert.deepEqual(a.bleed, { top: 2, right: 0, bottom: 0, left: 3 });
    assert.deepEqual(a.media, { width: 603, height: 402 });
    assert.deepEqual(a.safety, { top: 4, right: 0, bottom: 0, left: 0 });
    assert.equal(A.artworkFromEvent(detail({ trimMm: { width: 0, height: 10 } }), PID), undefined);
    assert.equal(A.artworkFromEvent(null, PID), undefined);
    for (const ok of ['https://cdn.test/a.png', '/media/a.jpg', 'media/a.jpg', 'blob:https://shop/1', 'data:image/jpeg;base64,AAA=']) assert.equal(A.safeImageUrl(ok), ok);
    for (const bad of ['javascript:alert(1)', 'data:text/html;base64,AAA=', 'data:image/svg+xml,<svg/>', 'vbscript:x', '']) assert.equal(A.safeImageUrl(bad), null, bad);
});

test('Darstellung: Bild deckt mediaMm, Endformat um bleedMm eingerückt, Overlays bleiben; ohne Datei die Skizze', () => {
    let state = S.createState(alu, { initial: START, layout: 'compact' });
    state = { ...state, config: { ...state.config, options: { ...state.config.options, zuschnitt: 'freiform', bohrung: 'ecken' } } };
    const sketch = R.renderPreview(ctx, state);
    assert.ok(!sketch.includes('<image'), 'ohne Datei: Skizze');
    const withArt = S.apply(state, { type: 'artwork', value: A.artworkFromEvent(detail(), PID) });
    const html = R.renderPreview(ctx, withArt);
    const num = (re) => html.match(re).slice(1).map(Number);
    const [ix, iy, iw, ih] = num(/<image href="\/media\/proba\/u1-p1\.jpg" x="([\d.]+)" y="([\d.]+)" width="([\d.]+)" height="([\d.]+)"/);
    const [tx, ty, tw, th, rx] = num(/<rect x="([\d.]+)" y="([\d.]+)" width="([\d.]+)" height="([\d.]+)" rx="([\d.]+)" class="lm-pv__trim"/);
    const s = iw / 610;
    assert.ok(Math.abs(ih / s - 410) < 0.1, 'Bild maßstäblich = mediaMm');
    assert.ok(Math.abs((tx - ix) / s - 5) < 0.1 && Math.abs((ty - iy) / s - 5) < 0.1, 'Endformat um Beschnitt eingerückt');
    assert.ok(Math.abs(tw / s - 600) < 0.1 && Math.abs(th / s - 400) < 0.1, 'Endformat = trimMm');
    assert.ok(rx > 1.5, 'Freiform: Kontur gerundet');
    assert.equal((html.match(/class="lm-pv__hole"/g) || []).length, 4, 'Bohrungen');
    assert.equal((html.match(/class="lm-pv__crop"/g) || []).length, 4, 'Schnittmarken');
    assert.match(html, /class="lm-pv__safe"/);
    assert.match(html, /mask="url\(#[\w-]+-pv-bleed\)" class="lm-pv__bleed"/);
    assert.ok(html.includes(ctx.t('preview.artworkLabel', { width: '600', height: '400' })));
    // Entfernen → wieder Skizze; Neuladen der Auswahl (restore) behält die Datei
    assert.ok(!R.renderPreview(ctx, S.apply(withArt, { type: 'artwork', value: null })).includes('<image'));
    assert.ok(S.apply(withArt, { type: 'restore', config: START }).artwork, 'restore behält die Datei');
    assert.ok(!S.CONFIG_ACTIONS.has('artwork'), 'löst keine Berechnung aus');
});

test('mount.js: hört auf document und fragt nach dem ersten Zeichnen nach', () => {
    const mount = readSource('src/Resources/app/storefront/src/ld-mensura-configurator/mount.js');
    assert.match(mount, /listenForArtwork\(document, artworkProductId, \(value\) => controller\.dispatch\(\{ type: 'artwork', value \}\), editExtra\(\)\)/);
    assert.ok(mount.indexOf('listenForArtwork(document') > mount.lastIndexOf('    draw();'), 'nach dem ersten Zeichnen');
});
