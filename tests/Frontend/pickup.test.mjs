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
    assert.match(block, /\(\(page\.order \?\? order \?\? null\)\.customFields\.ld_vectura_pickup \?\? null\) is not empty/);
});

test('Mensura-Termin nur ohne Abholung, sonst parent()', () => {
    assert.match(block, /{% if \(lineItem\.payload\.ldDeliveryDate \?\? false\) and not lmPickup %}/);
    const [own, other] = block.split('{% else %}');
    assert.match(own, /ldMensura\.lineItem\.deliveryDate/);
    assert.doesNotMatch(own, /parent\(\)/);
    assert.match(other, /{{ parent\(\) }}/);
});

test('keine harte Abhängigkeit von Vectura (keine Klassen, Services oder Vorlagen)', () => {
    assert.doesNotMatch(block, /LdVectura|@LdVectura|Lohndruckerei\\\\Vectura|sw_include/);
});
