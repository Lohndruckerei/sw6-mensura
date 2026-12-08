// Margenschutz im Arbeitsplatz (KONZEPT 3.5a): Ampel, Schwellen, Vorschlag, Stufen, Angleichen, Untergrenze.
// Die Admin-Datei ist ein ES-Modul ohne Imports und wird hier direkt geladen; Sollwerte wie MarginGuardTest.php.
import { test } from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';

const dir = new URL('../../src/Resources/app/administration/src/module/ld-mensura/service/', import.meta.url);
const source = readFileSync(new URL('margin.js', dir), 'utf8');
const lib = await import(`data:text/javascript;base64,${Buffer.from(source).toString('base64')}`);

const global = lib.ruleOf(null);

test('Schwellen: Kalkulation vor Einstellung, leer = global', () => {
    assert.equal(global.marginMin, 25);
    assert.equal(global.marginMax, 30);
    const settings = lib.settingsFromConfig({ 'LdMensura.config.minMargin': 20, 'LdMensura.config.targetMargin': 35, 'LdMensura.config.minMarginFloorActive': true });
    assert.deepEqual(settings, { minMargin: 20, targetMargin: 35, floorActive: true });
    const own = lib.ruleOf({ marginMin: 35, marginMax: 50 }, settings);
    assert.equal(own.marginMin, 35);
    assert.equal(own.minSource, 'calculation');
    const empty = lib.ruleOf({ marginMin: null, marginMax: '' }, settings);
    assert.equal(empty.marginMin, 20);
    assert.equal(empty.marginMax, 35);
    assert.equal(empty.targetSource, 'global');
    assert.equal(empty.floorActive, true);
    assert.deepEqual(lib.settingsFromConfig(null), { minMargin: 25, targetMargin: 30, floorActive: false });
});

test('Ampel: rot < Mindestmarge, gelb < Zielmarge, grün ab Zielmarge', () => {
    assert.equal(lib.marginInfo(27, 36, global).state, 'warn'); // genau 25,0 % = gelb
    assert.equal(lib.marginInfo(27, 35, global).state, 'err'); // 22,9 %
    assert.equal(lib.marginInfo(27, 37, global).state, 'warn'); // 27,0 %
    assert.equal(lib.marginInfo(27, 38.57, global).state, 'ok'); // Vorschlag: 29,997 % = angezeigt 30,0 %
    assert.equal(lib.marginInfo(30, 30, global).state, 'err'); // VK = EK
    assert.equal(lib.marginInfo(null, 30, global), null); // ohne EK keine Ampel
});

test('Ampel: genau Mindestmarge ist gelb', () => {
    assert.equal(lib.marginState(25, global), 'warn');
    assert.equal(lib.marginState(24.96, global), 'warn'); // angezeigt 25,0 %
    assert.equal(lib.marginState(24.94, global), 'err');
});

test('Vorschlag MAX(VK; EK ÷ (1 − Zielmarge)): Sollwerte', () => {
    const free = { ...global, saleRule: 'free' };
    assert.equal(lib.suggestSale(27, free, 20), 38.57); // stadur-5mm
    assert.equal(lib.suggestSale(16.10, free, 10), 23.00); // hart-pvc-070
    assert.equal(lib.suggestSale(15.10, free, 10), 21.57);
    assert.equal(lib.suggestSale(14.10, free, 10), 20.14);
    assert.equal(lib.suggestSale(27, free, 50), 50); // höherer VK bleibt
    assert.equal(lib.suggestSale(null, free, 50), null);
    // ohne VK: VK-Regel zählt mit (Aufschlag 60 % → 43,20 statt 38,57)
    assert.equal(lib.suggestSale(27, { ...global, saleRule: 'markup', saleRuleValue: 60 }, null), 43.2);
    assert.equal(lib.suggestSale(27, { ...global, saleRule: 'margin', saleRuleValue: 25 }, null), 38.57);
    // kleine Beträge: aufrunden, wenn kaufmännisch gerundet die Zielmarge verfehlt würde
    assert.equal(lib.suggestSale(0.10, free, 0.13), 0.15);
    assert.equal(lib.suggestSale(0.25, free, 0.35), 0.36);
    // Rundung der Kalkulation: aufrunden auf 0,10
    assert.equal(lib.suggestSale(27, { ...free, priceRounding: 0.1 }, 20), 38.6);
});

test('Prüfung je Stufe über die Vereinigung der Stufen', () => {
    const tiers = {
        purchase: { basis: 'total_area', steps: [{ from: 0, price: 16.10 }, { from: 5, price: 15.10 }, { from: 20, price: 14.10 }] },
        sale: { basis: 'total_area', steps: [{ from: 0, price: 23 }, { from: 10, price: 20 }] },
    };
    const check = lib.tierCheck(null, null, tiers, global);
    assert.equal(check.basisMismatch, null);
    assert.deepEqual(check.tiers.map((row) => row.from), [0, 5, 10, 20]);
    assert.deepEqual(check.tiers.map((row) => row.state), ['ok', 'ok', 'err', 'warn']);
    assert.deepEqual(check.tiers.map((row) => row.suggestion), [23, 23, 21.57, 20.14]);

    const mismatch = lib.tierCheck(null, null, { purchase: tiers.purchase, sale: { basis: 'quantity', steps: [{ from: 1, price: 30 }] } }, global);
    assert.deepEqual(mismatch.basisMismatch, { purchase: 'total_area', sale: 'quantity' });
    assert.equal(mismatch.tiers.length, 0);

    // Rabattstufen mindern den Grund-VK
    const discount = lib.tierCheck(10, 20, { purchase: { basis: 'none', steps: [] }, sale: { basis: 'quantity', steps: [{ from: 10, discount: 40 }] } }, global);
    assert.deepEqual(discount.tiers.map((row) => [row.from, row.sale, row.state]), [[0, 20, 'ok'], [10, 12, 'err']]);
});

test('VK-Stufen an EK-Stufen angleichen', () => {
    const tiers = {
        purchase: { basis: 'total_area', steps: [{ from: 0, price: 16.10 }, { from: 5, price: 15.10 }, { from: 20, price: 14.10 }] },
        sale: { basis: 'total_area', steps: [{ from: 0, price: 23 }, { from: 10, discount: 5 }] },
    };
    assert.equal(lib.tiersAligned(tiers), false);
    const sale = lib.alignSaleToPurchase(tiers, 25);
    assert.deepEqual(sale, { basis: 'total_area', steps: [{ from: 0, price: 23 }, { from: 5, price: 23 }, { from: 20, discount: 5 }] });
    assert.equal(lib.tiersAligned({ purchase: tiers.purchase, sale }), true);
    // andere Basis: Preise leer
    const other = lib.alignSaleToPurchase({ purchase: tiers.purchase, sale: { basis: 'quantity', steps: [{ from: 1, price: 9 }] } });
    assert.deepEqual(other.steps.map((step) => step.price), [null, null, null]);
    // keine VK-Staffel: Grund-VK in jede Stufe
    assert.deepEqual(lib.alignSaleToPurchase({ purchase: tiers.purchase, sale: null }, 25).steps.map((step) => step.price), [25, 25, 25]);
    assert.equal(lib.alignSaleToPurchase({ purchase: null, sale: tiers.sale }), null);
});

test('Untergrenze Gruppenstaffel: greift, greift nicht, Rabatt auf Basis-VK ohne Untergrenze', () => {
    // stadur-19mm: EK 45,30 → Untergrenze 60,40 bei 25 %; Gewerbe 41,90 liegt darunter
    const check = lib.groupFloorCheck({ priceSale: 41.9, tiers: null }, 45.3, null, global);
    assert.equal(check.lines.length, 1);
    assert.equal(check.lines[0].below, true);
    assert.equal(Math.round(check.lines[0].floor * 100) / 100, 60.4);
    assert.equal(lib.groupFloorCheck({ priceSale: 92.3 }, 45.3, null, global).lines[0].below, false);
    // EK der Stufe
    const purchaseTier = { basis: 'total_area', steps: [{ from: 0, price: 16.10 }, { from: 20, price: 14.10 }] };
    const tiered = lib.groupFloorCheck({ priceSale: null, tiers: { basis: 'total_area', steps: [{ from: 0, price: 21 }, { from: 20, price: 19 }] } }, null, purchaseTier, global);
    assert.deepEqual(tiered.lines.map((line) => [line.from, line.below]), [[0, true], [20, false]]);
    // Rabatt ohne Gruppen-priceSale: kein Gruppensatz
    assert.equal(lib.groupFloorCheck({ priceSale: null, tiers: { basis: 'total_area', steps: [{ from: 0, discount: 50 }] } }, 16.1, purchaseTier, global).lines.length, 0);
    assert.equal(lib.groupFloorCheck({ tiers: { basis: 'quantity', steps: [{ from: 0, price: 1 }] } }, 1, purchaseTier, global).basisMismatch, true);
});

test('Sammelfunktion: nur Preise mit EK, die sich ändern', () => {
    const applied = [];
    const list = lib.collectSuggestions([
        { key: 'a', label: 'stadur-5mm', purchase: 27, sale: 20, apply: (v) => applied.push(v) },
        { key: 'b', label: 'gut', purchase: 10, sale: 50, apply: () => {} },
        { key: 'c', label: 'ohne EK', purchase: null, sale: 5, apply: () => {} },
    ], { ...global, saleRule: 'free' });
    assert.deepEqual(list.map((entry) => [entry.key, entry.old, entry.suggestion, entry.stateOld, entry.stateNew]), [['a', 20, 38.57, 'err', 'ok']]);
    list[0].apply(list[0].suggestion);
    assert.deepEqual(applied, [38.57]);
});
