// „Konfiguration ändern“ aus dem Warenkorb: Hash li=, Knöpfe, cart/add mit replaceLineItemId, Ereignis cartAdded
import test from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { cartBody, cartResult } from '../../src/Resources/app/storefront/src/ld-mensura-configurator/api-client.js';
import { cartButtons, renderEditNote } from '../../src/Resources/app/storefront/src/ld-mensura-configurator/render.js';

const ID = '0193f0c1a2b34c5d8e9f0a1b2c3d4e5f';
const t = (k) => k;
const headers = (h) => ({ get: (n) => h[n] ?? null });

test('cartBody: replaceLineItemId nur als 32 hex', () => {
    assert.deepEqual(cartBody({ a: 1 }, ID), { configuration: { a: 1 }, replaceLineItemId: ID });
    assert.deepEqual(cartBody({ a: 1 }, 'kaputt'), { configuration: { a: 1 } });
    assert.deepEqual(cartBody({ a: 1 }, null), { configuration: { a: 1 } });
});

test('cartResult: Kopfzeilen → lineItemId, mode, replacedLineItemId; ohne Kopfzeilen add', () => {
    const up = cartResult({ json: { x: 1 }, headers: headers({ 'ld-mensura-line-item-id': ID, 'ld-mensura-cart-mode': 'update', 'ld-mensura-replaced-line-item-id': ID }) });
    assert.deepEqual(up, { ok: true, cart: { x: 1 }, lineItemId: ID, mode: 'update', replacedLineItemId: ID });
    const add = cartResult({ json: {}, headers: headers({ 'ld-mensura-line-item-id': ID, 'ld-mensura-cart-mode': 'add' }) });
    assert.equal(add.mode, 'add');
    assert.equal('replacedLineItemId' in add, false);
    assert.equal(cartResult({ json: {} }).mode, 'add');
});

test('Knöpfe: normal „In den Warenkorb“, im Änderungsmodus übernehmen + neu + abbrechen', () => {
    const state = { config: {}, result: null };
    const plain = cartButtons({ t }, state, 'cart', 'btn');
    assert.match(plain, /data-lm-action="cart"[^>]*>cart\.add</);
    assert.doesNotMatch(plain, /cart-new/);
    const edit = cartButtons({ t, edit: { lineItemId: ID, cartUrl: '/checkout/cart' } }, state, 'cart', 'btn');
    assert.match(edit, /data-lm-action="cart"[^>]*>cart\.apply</);
    assert.match(edit, /data-lm-action="cart-new"[^>]*>cart\.addNew</);
    assert.match(edit, /href="\/checkout\/cart"[^>]*>cart\.cancel</);
    assert.match(renderEditNote({ t, edit: { lineItemId: ID } }), /cart\.editNote/);
    assert.equal(renderEditNote({ t }), '');
});

test('Hash: li= nur mit 32 hex; Twig setzt li nur im Warenkorb, nie in Bestellungen', async () => {
    const S = await import('../../src/Resources/app/storefront/src/ld-mensura-configurator/state.js');
    const data = { materials: [], groups: [] };
    assert.equal(S.decodeHash(data, `#lm?w=1&li=${ID}`)?.editLineItemId, ID);
    assert.equal(S.decodeHash(data, '#lm?w=1&li=xyz')?.editLineItemId, null);
    const twig = readFileSync(new URL('../../src/Resources/views/storefront/component/line-item/type/product.html.twig', import.meta.url), 'utf8');
    assert.match(twig, /\(displayMode \?\? 'default'\) != 'order' and \(page\.cart\.lineItems \?\? null\) and lineItem\.id %\}\s*\{% set lmHash = lmHash ~ '&li=' ~ lineItem\.id %\}/);
});

test('Texte der Knöpfe stehen in der Twig-Liste und in de/en', () => {
    const twig = readFileSync(new URL('../../src/Resources/views/storefront/component/ld-mensura/configurator.html.twig', import.meta.url), 'utf8');
    for (const loc of ['de-DE', 'en-GB']) {
        const json = JSON.parse(readFileSync(new URL(`../../src/Resources/snippet/storefront.${loc}.json`, import.meta.url), 'utf8'));
        for (const k of ['editNote', 'apply', 'addNew', 'cancel', 'updated', 'missing']) {
            assert.ok(json.ldMensura.configurator.cart[k], `${loc} cart.${k}`);
            assert.ok(twig.includes(`'cart.${k}'`), `Twig cart.${k}`);
        }
    }
});

test('cartAdded: detail.waitUntil, Mensura wartet höchstens die vorgegebene Zeit', async () => {
    const { waitAtMost } = await import('../../src/Resources/app/storefront/src/ld-mensura-configurator/mount.js');
    const t0 = Date.now();
    await waitAtMost(new Promise(() => {}), 50);
    assert.ok(Date.now() - t0 < 1000);
    assert.equal(await waitAtMost(Promise.resolve('fertig'), 1000), 'fertig');
    const src = readFileSync(new URL('../../src/Resources/app/storefront/src/ld-mensura-configurator/mount.js', import.meta.url), 'utf8');
    assert.match(src, /waitUntil: \(promise\) =>/);
    assert.match(src, /options\.waitUntilMs \?\? 3000/);
});

test('Geführt: im Änderungsmodus die Knöpfe auf jedem Schritt, sonst nur am Ende', () => {
    const src = readFileSync(new URL('../../src/Resources/app/storefront/src/ld-mensura-configurator/render.js', import.meta.url), 'utf8');
    assert.match(src, /const editBar = ctx\.edit && !last \? `<div class="lm-g-edit">\$\{cartButtons\(ctx, state, 'guided:edit'/);
});
