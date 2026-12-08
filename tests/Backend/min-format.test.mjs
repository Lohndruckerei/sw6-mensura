// Mindestformat im Arbeitsplatz (Vertrag minFormat, KONZEPT 3.3): Vereinheitlichen, Vorrang der Zuordnung, Drehen,
// Kurztext und der Hinweis „nie wählbar“ wie der Import-Probelauf (SortimentImport::unreachableMinFormats).
import { test } from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';

const dir = new URL('../../src/Resources/app/administration/src/module/ld-mensura/service/', import.meta.url);
const source = readFileSync(new URL('min-format.js', dir), 'utf8');
const lib = await import(`data:text/javascript;base64,${Buffer.from(source).toString('base64')}`);

const tc = (key, choice, params) => `${key.split('.').pop()}:${JSON.stringify(params)}`;

test('Vereinheitlichen: leer, < 1 und ungültig = keine Grenze; ein Maß bleibt', () => {
    assert.equal(lib.minFormatOf(null), null);
    assert.equal(lib.minFormatOf({ width: null, height: 0 }), null);
    assert.equal(lib.minFormatOf([100, 100]), null);
    assert.deepEqual(lib.minFormatOf({ width: '100', height: 100.7 }), { width: 100, height: 100 });
    assert.deepEqual(lib.minFormatOf({ width: 200 }), { width: 200, height: null });
});

test('Eingabe: Maß setzen und leeren, beide leer = null', () => {
    const one = lib.setMinFormat(null, 'width', 100);
    assert.deepEqual(one, { width: 100, height: null });
    assert.deepEqual(lib.setMinFormat(one, 'height', 80), { width: 100, height: 80 });
    assert.equal(lib.setMinFormat(one, 'width', null), null);
});

test('Zuordnung ersetzt die Grenze am Wert, leer = Wert gilt', () => {
    const value = { minFormat: { width: 100, height: 100 } };
    assert.deepEqual(lib.effectiveMinFormat({ minFormat: { width: 150, height: 150 } }, value), { width: 150, height: 150 });
    assert.deepEqual(lib.effectiveMinFormat({ minFormat: null }, value), { width: 100, height: 100 });
    assert.equal(lib.effectiveMinFormat({}, {}), null);
});

test('Drehen: 80 × 120 erfüllt 100 × 80 nur gedreht (Vertrag)', () => {
    const min = { width: 100, height: 80 };
    assert.equal(lib.fitsMinFormat(min, 80, 120, true), true);
    assert.equal(lib.fitsMinFormat(min, 80, 120, false), false);
});

test('Kurztext: beide Maße oder nur eins', () => {
    assert.equal(lib.minFormatText({ width: 100, height: 100 }, tc), 'chipBoth:{"width":100,"height":100}');
    assert.equal(lib.minFormatText({ width: 200, height: null }, tc), 'chipWidth:{"width":200}');
    assert.equal(lib.minFormatText({ width: null, height: 200 }, tc), 'chipHeight:{"height":200}');
    assert.equal(lib.minFormatText(null, tc), '');
});

test('Hinweis: kleinere Obergrenze von Kalkulation und Material, ohne Material alle Materialien der Kalkulation', () => {
    const calculations = { c: { widthMax: 1500, heightMax: 3000, allowRotation: true, materialIds: ['alu', 'klein'] } };
    const materials = { alu: { widthMax: 1500, heightMax: 3000 }, klein: { widthMax: 120, heightMax: 120 } };
    const values = { kontur: { minFormat: { width: 150, height: 150 } } };
    const run = (assignments, calcs = calculations) => lib.unreachableMinFormats({
        assignments,
        calculation: (id) => calcs[id] ?? null,
        material: (id) => materials[id] ?? null,
        value: (id) => values[id] ?? null,
    });

    const general = run([{ calculationId: 'c', materialId: null, optionValueId: 'kontur', minFormat: null }]);
    assert.equal(general.length, 1);
    assert.equal(general[0].materialId, 'klein');
    assert.equal(general[0].maxWidth, 120);

    // Zeile je Material mit eigener, erreichbarer Grenze: kein Hinweis
    assert.equal(run([{ calculationId: 'c', materialId: 'klein', optionValueId: 'kontur', minFormat: { width: 100, height: 100 } }]).length, 0);

    // ohne Obergrenze (Höhe leer) ist jede Grenze erreichbar
    assert.equal(run([{ calculationId: 'x', materialId: null, optionValueId: 'kontur' }], { x: { widthMax: 100, heightMax: null, materialIds: [] } }).length, 0);

    // gedreht: Breite 200 bei höchstens 150 × 3000 passt nur mit Drehen
    const narrow = { y: { widthMax: 150, heightMax: 3000, allowRotation: false, materialIds: [] } };
    const wide = [{ calculationId: 'y', materialId: null, optionValueId: 'v', minFormat: { width: 200, height: null } }];
    assert.equal(run(wide, narrow).length, 1);
    assert.equal(run(wide, { y: { ...narrow.y, allowRotation: null } }).length, 0);
});
