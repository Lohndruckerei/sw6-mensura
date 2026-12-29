// Abholung (LdVectura, Testbericht 04.12. F7): Bei Abholung gibt Mensura den Liefertermin-Block an parent() ab, damit
// Vectura „Abholbereit ab …“ zeigt – egal, in welcher Reihenfolge die Plugins installiert sind. Lose gekoppelt: nur
// Erweiterung bzw. Zusatzfeld lesen; ohne Vectura bleibt der Mensura-Termin. (Twig-Verhalten im Container geprüft:
// Warenkorb/Bestellung, mit/ohne Abholung, ohne page, strict_variables.)
import { test } from 'node:test';
import assert from 'node:assert/strict';
import { readSource } from './helpers.mjs';

const product = readSource('src/Resources/views/storefront/component/line-item/type/product.html.twig');
const block = product.match(/{% block component_line_item_type_product_delivery_date %}([\s\S]*?){% endblock %}/)[1];

test('Abholung erkannt im Warenkorb (lvShipping.status) und an der Bestellung (ld_vectura_pickup), null-sicher', () => {
    assert.match(block, /\(page\.cart\.extensions\.lvShipping\.status \?\? null\) == 'pickup'/);
    assert.match(block, /{% set lmOrder = page\.order \?\? order \?\? null %}/);
    assert.match(block, /\(lmOrder\.customFields\.ld_vectura_pickup \?\? null\) is not empty/);
});

test('Mensura-Termin nur ohne Abholung, sonst parent()', () => {
    assert.match(block, /{% if \(lineItem\.payload\.ldDeliveryDate \?\? false\) and not lmPickup %}/);
    const [own, other] = block.split(/\n    {% else %}/);
    assert.match(own, /ldMensura\.lineItem\.deliveryDate/);
    assert.doesNotMatch(own, /parent\(\)/);
    assert.match(other, /{{ parent\(\) }}/);
});

test('keine harte Abhängigkeit von Vectura (keine Klassen, Services oder Vorlagen)', () => {
    assert.doesNotMatch(block, /LdVectura|@LdVectura|Lohndruckerei\\\\Vectura|sw_include/);
});

// N22 (29.12.2026): Bestellung ganz versandt oder storniert → kein geplanter Versandtag mehr; Teilversand zeigt ihn weiter
test('versandte oder stornierte Bestellung zeigt keinen geplanten Termin, Warenkorb und Teilversand unverändert', () => {
    assert.match(block, /{% if \(displayMode \?\? 'default'\) == 'order' and lmOrder %}/);
    assert.match(block, /\(lmOrder\.stateMachineState\.technicalName \?\? null\) == 'cancelled'/);
    assert.match(block, /not in \['shipped', 'returned', 'returned_partially', 'cancelled'\]\)\|length == 0/);
    assert.doesNotMatch(block, /shipped_partially/);
    assert.match(block, /{% if not lmDone %}\s*<div class="line-item-delivery-date lm-line-delivery">/);
});
