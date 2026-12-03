// Warenkorb: Liegt dieselbe Mensura-Konfiguration mehrfach im Warenkorb, zeigt die Position einen ruhigen Hinweis
// (Mensura fasst nicht zusammen). Die Erkennung steckt in Twig (line-item-key.html.twig); hier wird die Verdrahtung geprüft.
import { test } from 'node:test';
import assert from 'node:assert/strict';
import { loadSnippets, readSource } from './helpers.mjs';

const product = readSource('src/Resources/views/storefront/component/line-item/type/product.html.twig');
const macros = readSource('src/Resources/views/storefront/component/ld-mensura/line-item-key.html.twig');

test('Hinweis-Snippet in de-DE und en-GB, mit %count%', () => {
    for (const locale of ['de-DE', 'en-GB']) {
        const text = loadSnippets(locale).ldMensura.lineItem.duplicate;
        assert.ok(text && text.includes('%count%'), locale);
    }
});

test('Position: Hinweis nur im Warenkorb (page.cart), nie in Bestellungen, eigener Block zum Überschreiben', () => {
    const block = product.match(/{% block ld_mensura_line_item_duplicate %}([\s\S]*?){% endblock %}/);
    assert.ok(block, 'Block ld_mensura_line_item_duplicate');
    assert.match(block[1], /displayMode \?\? 'default'\) != 'order'/);
    assert.match(block[1], /lmLine\.count\(lineItem, page\.cart\.lineItems\)/);
    // Makros liefern Twig\Markup, auch nach |trim; ohne ~ '' und + 0 ist `lmCount > 1` immer falsch (Shop-Test ea8dd6b)
    assert.match(block[1], /\(lmLine\.count\(lineItem, page\.cart\.lineItems\)\|trim ~ ''\) \+ 0/);
    assert.match(block[1], /'ldMensura\.lineItem\.duplicate'\|trans\(\{ '%count%': lmCount \}\)/);
    assert.doesNotMatch(block[1], /role="(alert|status)"|aria-live/, 'kein Alarm: steht fest an der Position');
});

test('Schlüssel: Produkt, Konfiguration und Referenz; Optionen und Teilung sortiert; ohne Preise', () => {
    const key = macros.match(/{% macro key\(lineItem\) -%}([\s\S]*?){%- endmacro %}/)[1];
    for (const f of ['referencedId', 'materialId', 'format.width', 'format.height', 'formatValueId', 'motifs', 'perMotif', 'deliveryValue', 'lm.reference']) {
        assert.ok(key.includes(f), f);
    }
    assert.match(key, /options\|keys\|sort/);
    assert.match(key, /pan\|keys\|sort/);
    assert.doesNotMatch(key, /price|unitPrice|totalPrice/i);
    const count = macros.match(/{% macro count\(lineItem, lineItems\) -%}([\s\S]*?){%- endmacro %}/)[1];
    assert.match(count, /_self\.key\(lineItem\)\|trim ~ ''/, 'Schlüssel als Zeichenkette vergleichen');
    assert.match(count, /\(_self\.key\(other\)\|trim ~ ''\) == own/);
});
