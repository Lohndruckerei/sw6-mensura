// Listenpreis (KONZEPT 3g, Runde 12 F2): Der Shopware-Preis eines Mensura-Produkts ist der Preis der Startkonfiguration.
// In Kachel (Listen, Slider, Cross-Selling, Suche) und Suggest: „ab“ davor, nicht doppelt zu Shopwares „ab“, ohne
// Grundpreis-Zeile. Das Rendern mit Shopwares Twig wurde im Container mit echten Produkten geprüft (Mensura, ohne
// Profil, mit Staffel, mit Grundpreis); hier wird die Verdrahtung festgehalten.
import { test } from 'node:test';
import assert from 'node:assert/strict';
import { loadSnippets, readSource } from './helpers.mjs';

const card = readSource('src/Resources/views/storefront/component/product/card/price-unit.html.twig');
const suggest = readSource('src/Resources/views/storefront/layout/header/search-suggest.html.twig');
const block = (src, name) => src.match(new RegExp(`{% block ${name} %}([\\s\\S]*?)\\n{% endblock %}`))[1];
const ACTIVE = "product.extensions.ldMensura.active ?? false";

test('Snippet „ab“ in de-DE und en-GB', () => {
    assert.equal(loadSnippets('de-DE').ldMensura.listing.fromPrice, 'ab');
    assert.equal(loadSnippets('en-GB').ldMensura.listing.fromPrice, 'from');
});

test('Kachel: „ab“ nur bei aktivem Profil und nur, wenn Shopware selbst kein „ab“ zeigt; danach parent()', () => {
    assert.match(card, /{% sw_extends '@Storefront\/storefront\/component\/product\/card\/price-unit\.html\.twig' %}/);
    const from = block(card, 'component_product_box_from_price');
    // dieselbe Bedingung wie Shopware (price-unit.html.twig, component_product_box_from_price)
    assert.ok(from.includes('displayFrom or (displayParent and hasDifferentPrice and hasRange and totalVariants|length > 1)'));
    assert.ok(from.includes(`(${ACTIVE}) and not lmShopwareFrom`));
    assert.match(from, /'ldMensura\.listing\.fromPrice'\|trans\|sw_sanitize/);
    assert.match(from, /{{ parent\(\) }}\s*$/);
});

test('Kachel: Grundpreis-Zeile bei aktivem Profil leer (Höhe bleibt), sonst Shopware', () => {
    const unit = block(card, 'component_product_box_price_unit');
    assert.ok(unit.includes(`{% if ${ACTIVE} %}`));
    const [own, other] = unit.split('{% else %}');
    assert.match(own, /<p class="product-price-unit lm-price-unit"><\/p>/);
    assert.doesNotMatch(own, /referencePrice/);
    assert.match(other, /{{ parent\(\) }}/);
});

test('Suggest: gleiche Preiswahl wie Shopware, „ab“ nicht doppelt, kein Grundpreis; ohne Profil parent()', () => {
    const b = block(suggest, 'layout_search_suggest_result_price');
    const [own, other] = b.split(/\n {4}{% else %}/);
    assert.ok(own.includes(`{% if ${ACTIVE} %}`));
    assert.match(own, /product\.calculatedPrices\.last/);
    assert.match(own, /product\.calculatedCheapestPrice/);
    assert.match(own, /{% if product\.calculatedPrices\.count > 1 or displayFromVariants %}\s*{{ 'listing\.listingTextFrom'\|trans\|sw_sanitize }}\s*{% else %}\s*<span class="lm-price-from">{{ 'ldMensura\.listing\.fromPrice'\|trans\|sw_sanitize }}<\/span>/);
    assert.doesNotMatch(own, /referencePrice/);
    assert.match(other, /{{ parent\(\) }}/);
});
