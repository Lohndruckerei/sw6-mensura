// Produktkachel (Listing, Suche, Cross-Selling, Slider): Produkte mit aktivem Mensura-Profil bekommen „Konfigurieren“
// statt „In den Warenkorb“. Mensura übernimmt die Kachel; `btn-buy` bleibt dran, damit das Theme sie wie den Kauf-Knopf färbt
// (Absprache mit Theme, Testbericht 04.12. F1).
import { test } from 'node:test';
import assert from 'node:assert/strict';
import { loadSnippets, readSource } from './helpers.mjs';

const action = readSource('src/Resources/views/storefront/component/product/card/action.html.twig');

test('Kachel: Link zur Produktseite mit btn-buy und lm-configure, nur bei aktivem Profil', () => {
    const block = action.match(/{% block component_product_box_action_buttons %}([\s\S]*?){% endblock %}/)[1];
    assert.match(block, /product\.extensions\.ldMensura\.active \?\? false/);
    const link = block.match(/<a [^>]*>/)[0];
    assert.match(link, /seoUrl\('frontend\.detail\.page', \{productId: product\.id\}\)/);
    for (const cls of ['btn', 'btn-buy', 'lm-configure']) assert.match(link, new RegExp(`class="[^"]*\\b${cls}\\b`), cls);
    assert.match(block, /{{ parent\(\) }}/, 'sonst Shopware-Knopf');
    for (const locale of ['de-DE', 'en-GB']) assert.ok(loadSnippets(locale).ldMensura.listing.configure, locale);
});
