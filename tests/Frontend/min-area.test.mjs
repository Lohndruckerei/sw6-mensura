// F-1 (Testtag 20.12.2026): Hinweis auf die Mindestfläche schon im Konfigurator, nicht erst im Warenkorb.
// Werte aus calculate (price.area, price.areas.minArea), Beispielfall folie-mindestflaeche (0,5 m², berechnet 1 m²).
import { test } from 'node:test';
import assert from 'node:assert/strict';
import { join } from 'node:path';
import { loadCases, loadConfigurators, makeCtx, NOW, SRC, textOf } from './helpers.mjs';

const S = await import(join(SRC, 'state.js'));
const R = await import(join(SRC, 'render.js'));
const { FixtureClient } = await import(join(SRC, 'api-client.js'));
const { MensuraController } = await import(join(SRC, 'controller.js'));

const loaded = loadConfigurators();
const cases = loadCases();
const CASE = cases.find((c) => c.name === 'folie-mindestflaeche');
const folie = loaded.find((c) => c.name === 'folie').data;

test('minAreaHint: nur unter der Mindestfläche, mit Mindest- und eigener Fläche (de-DE, en-GB)', async () => {
    const de = await makeCtx('de-DE');
    const en = await makeCtx('en-GB');
    const price = { area: 0.72, areas: { piece: 0.24, total: 0.72, billed: 1, minArea: 1 } };
    assert.equal(textOf(R.minAreaHint(de, price)).trim(), 'Berechnet wird mindestens 1 m² je Position. Ihre Fläche: 0,72 m².');
    assert.equal(textOf(R.minAreaHint(en, price)).trim(), 'At least 1 m² per item is charged. Your area: 0.72 m².');
    assert.equal(R.minAreaHint(de, { area: 1, areas: { minArea: 1, billed: 1 } }), '', 'genau die Mindestfläche: kein Hinweis');
    assert.equal(R.minAreaHint(de, { area: 2.5, areas: { minArea: 1, billed: 2.5 } }), '');
    assert.equal(R.minAreaHint(de, { area: 0.3, areas: { minArea: null, billed: 0.3 } }), '', 'ohne Mindestfläche');
    assert.equal(R.minAreaHint(de, { area: 0.3 }), '', 'ohne areas');
});

test('Preisbox zeigt den Hinweis in allen Darstellungen, auch ohne „Fläche anzeigen“', async () => {
    const ctx = await makeCtx();
    assert.ok(CASE, 'Beispielfall vorhanden');
    const client = new FixtureClient({ configurators: loaded.map((c) => c.data), cases, now: () => NOW });
    for (const layout of S.LAYOUTS) {
        const c = new MensuraController({ data: folie, client, debounceMs: 0, typingDebounceMs: 0, layout, initial: CASE.request });
        await c.calculateNow();
        assert.equal(c.state.result.price.areas.minArea, 1, layout);
        const state = { ...c.state, data: { ...c.state.data, display: { ...(c.state.data.display || {}), showArea: false } } };
        const html = R.renderConfigurator(ctx, state);
        assert.match(html, /data-lm-min-area="1"/, layout);
        assert.match(textOf(html), /Berechnet wird mindestens 1 m² je Position\. Ihre Fläche: 0,5 m²\./, layout);
    }
});
