// Ladezeit: Das Twig stößt den Abruf der Konfigurator-Daten schon beim Parsen der Seite an (window.__ldMensuraPrefetch);
// der StorefrontClient nimmt genau diese Antwort einmal, sonst (fehlt, Fehler, abgewiesen) holt er wie gewohnt selbst.
import { test } from 'node:test';
import assert from 'node:assert/strict';
import { join } from 'node:path';
import { readSource, SRC } from './helpers.mjs';

const { StorefrontClient, PREFETCH_KEY } = await import(join(SRC, 'api-client.js'));
const reply = (status, json) => ({ ok: status < 300, status, json: async () => json });
const PID = '0194e1a0000070008000000000000a01';

function client(prefetch, routes = {}) {
    const seen = [];
    const fetchImpl = async (url, init) => { seen.push({ url, init }); return routes[url] ? routes[url]() : reply(200, { apiVersion: 1, from: 'fetch' }); };
    const fallback = { configurator: async () => ({ apiVersion: 1, from: 'store-api' }), calculate: async () => ({ apiVersion: 1, from: 'store-api' }) };
    return { sf: new StorefrontClient({ baseUrl: 'http://shop.test/', fallback, fetchImpl, prefetch }), seen };
}

test('Vorab-Abruf für dieselbe URL wird genau einmal genommen, ohne zweiten Abruf', async () => {
    const url = `http://shop.test/ld-mensura/configurator/${PID}`;
    const store = { [url]: Promise.resolve(reply(200, { apiVersion: 1, from: 'prefetch' })) };
    const { sf, seen } = client(store);
    assert.equal((await sf.configurator(PID)).from, 'prefetch');
    assert.equal(seen.length, 0, 'kein zweiter Abruf');
    assert.ok(!(url in store), 'verbraucht');
    assert.equal((await sf.configurator(PID)).from, 'fetch', 'danach normal');
});

test('Vorab-Abruf scheitert (Netz, 500, 404) → normaler Abruf mit Fehlerbehandlung und Ausweichen', async () => {
    const url = `http://shop.test/ld-mensura/configurator/${PID}`;
    for (const early of [Promise.reject(new Error('net')), Promise.resolve(reply(500, null)), Promise.resolve(reply(404, { errors: [] }))]) {
        const { sf, seen } = client({ [url]: early });
        assert.equal((await sf.configurator(PID)).from, 'fetch');
        assert.equal(seen.length, 1);
    }
    // 404 auch beim normalen Abruf → Store-API wie bisher
    const { sf } = client({ [url]: Promise.resolve(reply(404, {})) }, { [url]: () => reply(404, {}) });
    assert.equal((await sf.configurator(PID)).from, 'store-api');
});

test('anderes Produkt oder POST: Vorab-Abruf bleibt unangetastet', async () => {
    const url = `http://shop.test/ld-mensura/configurator/${PID}`;
    const store = { [url]: Promise.resolve(reply(200, { from: 'prefetch' })) };
    const { sf } = client(store);
    assert.equal((await sf.configurator('andere')).from, 'fetch');
    await sf.calculate({ productId: PID });
    assert.ok(url in store);
});

test('ohne Angabe liest der Client den globalen Ablageort; in Node gibt es keinen', () => {
    assert.equal(PREFETCH_KEY, '__ldMensuraPrefetch');
    assert.equal(new StorefrontClient({ baseUrl: '' }).prefetch, null);
});

test('Twig: Vorab-Abruf mit derselben URL, demselben Ablageort und denselben Kopfzeilen wie der Client', () => {
    const twig = readSource('src/Resources/views/storefront/component/ld-mensura/configurator.html.twig');
    const block = twig.match(/{% block ld_mensura_configurator_prefetch %}([\s\S]*?){% endblock %}/)[1];
    assert.match(block, /lmOptions\.storefrontUrl\|trim\('\/', 'right'\)\) ~ '\/ld-mensura\/configurator\/' ~ product\.id\|url_encode/);
    assert.ok(block.includes(`window.${PREFETCH_KEY}`));
    assert.match(block, /credentials: 'same-origin'/);
    assert.match(block, /'X-Requested-With': 'XMLHttpRequest'/);
    assert.match(block, /JSON_HEX_TAG/, 'kein </script> aus der URL');
    assert.ok(twig.indexOf('ld_mensura_configurator_prefetch') > twig.indexOf('id="lm-configurator"'), 'nach dem Host-Element');
});
