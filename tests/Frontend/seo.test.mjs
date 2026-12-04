// SEO (KONZEPT 3c): serverseitige Zusammenfassung und strukturierte Daten. Gerendert wird in Twig; geprüft am
// 04.12. mit Shopwares Twig im Container (Fixture aluverbund): Materialien, Gruppen, AggregateOffer lowPrice 46 je m².
import { test } from 'node:test';
import assert from 'node:assert/strict';
import { loadConfigurators, loadSnippets, readSource } from './helpers.mjs';

const summary = readSource('src/Resources/views/storefront/component/ld-mensura/seo-summary.html.twig');
const jsonLd = readSource('src/Resources/views/storefront/layout/structured-data/json-ld-product.html.twig');
const configurator = readSource('src/Resources/views/storefront/component/ld-mensura/configurator.html.twig');

test('Zusammenfassung: eingeklappt, Text im HTML, h2/h3 unter der h1 des Produkts, nur mit Daten', () => {
    assert.match(summary, /{% if lmData and lmData\.materials is defined and lmData\.materials\|length > 0 %}/);
    assert.match(summary, /<details class="lm-seo__details">\s*<summary[^>]*><h2 /);
    assert.doesNotMatch(summary, /<h1/);
    assert.match(summary, /{% for material in lmData\.materials %}[\s\S]*material\.name[\s\S]*material\.description[\s\S]*material\.limits[\s\S]*material\.fromPricePerSqm/);
    assert.match(summary, /lmData\.display\.showFromPrice \?\? true/, '„ab“-Preis abschaltbar wie im Konfigurator');
    assert.match(summary, /{% for group in lmData\.groups %}[\s\S]*not \(group\.visibleWhen \?\? false\)[\s\S]*group\.helpText[\s\S]*{% for value in group\.values %}/);
    assert.doesNotMatch(summary, /priceHint|purchase|cost/i, 'keine Aufpreise, nie Einkaufspreise');
});

test('Zusammenfassung: Fixture-Daten haben alles, was das Template liest', () => {
    for (const { name, data } of loadConfigurators()) {
        for (const m of data.materials) assert.ok(m.name && 'limits' in m && 'fromPricePerSqm' in m, `${name}: ${m.technicalName}`);
        for (const g of data.groups) assert.ok(g.name && Array.isArray(g.values), `${name}: ${g.technicalName}`);
    }
});

test('Zusammenfassung: im Konfigurator-Template nach dem Host-Element, Daten aus page.extensions.ldMensuraConfigurator', () => {
    const block = configurator.match(/{% block ld_mensura_configurator_seo %}([\s\S]*?){% endblock %}/)[1];
    assert.match(block, /seo-summary\.html\.twig' with \{ lmData: page\.extensions\.ldMensuraConfigurator \?\? null, product: product \}/);
    assert.ok(configurator.indexOf('ld_mensura_configurator_seo') > configurator.indexOf('id="lm-configurator"'), 'nicht im Host (innerHTML)');
});

test('Snippets für die Zusammenfassung in de-DE und en-GB', () => {
    for (const locale of ['de-DE', 'en-GB']) {
        const seo = loadSnippets(locale).ldMensura.seo;
        for (const k of ['title', 'materials', 'format', 'fromPrice', 'net']) assert.ok(seo?.[k], `${locale}: ${k}`);
        assert.ok(seo.title.includes('%product%') && seo.format.includes('%width%') && seo.fromPrice.includes('%price%'), locale);
    }
});

test('JSON-LD: nur das Angebot wird ersetzt (AggregateOffer, lowPrice je m² netto), sonst Shopware unverändert', () => {
    assert.match(jsonLd, /{% sw_extends '@Storefront\/storefront\/layout\/structured-data\/json-ld-product\.html\.twig' %}/);
    const block = jsonLd.match(/{% block page_product_detail_json_ld_script %}([\s\S]*?){% endblock %}/)[1];
    assert.match(block, /page\.product\.extensions\.ldMensura\.active \?\? false/);
    assert.match(block, /'@type': 'AggregateOffer'/);
    assert.match(block, /lowPrice: min\(lmPrices\)/);
    assert.match(block, /valueAddedTaxIncluded: false/);
    assert.match(block, /unitCode: 'MTK'/);
    assert.match(block, /{{ parent\(\) }}\s*$/, 'Ausgabe bleibt bei Shopware');
    assert.doesNotMatch(block, /<script/, 'kein zweites Product-JSON-LD');
});

test('Microdata (ohne JSON_LD_DATA, Shopware 6.7): Offer im Buy-Widget wird AggregateOffer mit lowPrice je m², kein zweites Product', () => {
    const bw = readSource('src/Resources/views/storefront/component/buy-widget/buy-widget.html.twig');
    const container = bw.match(/{% block buy_widget_buy_container %}([\s\S]*?){% endblock %}/)[1];
    assert.match(container, /not feature\('JSON_LD_DATA'\)/);
    assert.match(container, /<div itemprop="offers" itemscope itemtype="https:\/\/schema\.org\/AggregateOffer">/);
    for (const b of ['buy_widget_data', 'buy_widget_configurator_include', 'buy_widget_buy_form']) assert.ok(container.includes(`block('${b}')`), b);
    assert.match(container, /{{ parent\(\) }}/, 'ohne Daten Shopware');
    const range = bw.match(/{% block buy_widget_data_rich_snippet_price_range %}([\s\S]*?){% endblock %}/)[1];
    for (const p of ['lowPrice', 'offerCount', 'availability', 'priceSpecification', 'valueAddedTaxIncluded', 'unitCode']) assert.ok(range.includes(`itemprop="${p}"`), p);
    assert.match(range, /content="MTK"/);
    assert.doesNotMatch(bw, /itemtype="https:\/\/schema\.org\/Product"/);
    assert.match(bw, /{% macro lowPrice\(product, lmData\) -%}[\s\S]*fromPricePerSqm[\s\S]*number_format\(2, '\.', ''\)/);
});
