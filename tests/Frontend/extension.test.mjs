// Erweiterungspunkte für andere Plugins (docs/INTEGRATION.md, Storefront): Twig-Block und Ereignis ldMensura:configurationChange.
import { test } from 'node:test';
import assert from 'node:assert/strict';
import { join } from 'node:path';
import { loadCases, loadConfigurators, NOW, readSource, SRC } from './helpers.mjs';

const S = await import(join(SRC, 'state.js'));
const { FixtureClient } = await import(join(SRC, 'api-client.js'));
const { MensuraController } = await import(join(SRC, 'controller.js'));
const { createConfigurationWatcher } = await import(join(SRC, 'mount.js'));

const loaded = loadConfigurators();
const configurators = loaded.map((c) => c.data);
const alu = loaded.find((c) => c.name === 'aluverbund').data;
const cases = loadCases();

/** Controller wie in mount.js: Wächter nur bei fertiger Berechnung (Aktion „result“). */
function setup() {
    const events = [];
    const sent = [];
    const fixture = new FixtureClient({ configurators, cases, now: () => NOW });
    const client = {
        configurator: (id) => fixture.configurator(id),
        calculate: (configuration, opts) => { sent.push(configuration); return fixture.calculate(configuration, opts); },
        addToCart: (configuration) => fixture.addToCart(configuration),
    };
    const watch = createConfigurationWatcher((configuration) => events.push(configuration));
    const c = new MensuraController({
        data: alu, client, debounceMs: 0, layout: 'compact',
        onChange: (state, action) => { if (action?.type === 'result') watch(state); },
    });
    return { c, events, sent };
}

test('configurationChange: einmal nach der ersten Berechnung, Body = Anfrage an calculate', async () => {
    const { c, events, sent } = setup();
    await c.calculateNow();
    assert.equal(events.length, 1);
    assert.deepEqual(events[0], sent.at(-1));
    assert.deepEqual(events[0], S.toConfiguration(c.state));
    assert.equal(events[0].productId, alu.productId);
});

test('configurationChange: Wiederholung ohne Änderung meldet nichts (erneut rechnen, Darstellung wechseln)', async () => {
    const { c, events } = setup();
    await c.calculateNow();
    c.lastRequestKey = null; // wie „Erneut versuchen“
    await c.calculateNow();
    c.dispatch({ type: 'layout', value: 'guided' }); // neue Berechnung mit Matrix, gleiche Konfiguration
    await c.idle();
    assert.equal(events.length, 1);
});

test('configurationChange: Änderung meldet neu, Rückkehr zur alten Konfiguration ebenfalls', async () => {
    const { c, events } = setup();
    await c.calculateNow();
    const first = events[0];
    c.dispatch({ type: 'format', width: first.format.width + 100 });
    await c.idle();
    assert.equal(events.length, 2);
    assert.equal(events[1].format.width, first.format.width + 100);
    c.dispatch({ type: 'format', width: first.format.width });
    await c.idle();
    assert.equal(events.length, 3);
    assert.deepEqual(events[2], first);
});

test('configurationChange: veraltetes Ergebnis (Auswahl inzwischen geändert) meldet nichts', () => {
    const events = [];
    const watch = createConfigurationWatcher((cfg) => events.push(cfg));
    const state = S.createState(alu, {});
    assert.equal(watch(state), false, 'ohne Ergebnis');
    assert.equal(watch({ ...state, result: { price: null }, resultKey: 'anders' }), false, 'Ergebnis passt nicht zur Auswahl');
    assert.equal(events.length, 0);
});

test('configurationChange: holes aus dem Ergebnis mitgeben (festes Bohrbild), ohne Bohrung null', () => {
    const calls = [];
    const watch = createConfigurationWatcher((cfg, holes) => calls.push({ cfg, holes }));
    const state = S.createState(alu, {});
    const key = S.configKey(S.toConfiguration(state));
    const holes = { pattern: 'corners', perPiece: 4, total: 40, countSource: 'fixed', diameterMm: 5.5, edgeMm: 11 };
    assert.equal(watch({ ...state, result: { price: null, holes }, resultKey: key }), true);
    assert.deepEqual(calls[0].holes, holes);
    assert.deepEqual(calls[0].cfg, S.toConfiguration(state));
    const other = { ...state, config: { ...state.config, perMotif: state.config.perMotif + 1 } };
    const otherKey = S.configKey(S.toConfiguration(other));
    assert.equal(watch({ ...other, result: { price: null }, resultKey: otherKey }), true);
    assert.equal(calls[1].holes, null);
});

test('mount.js: Ereignis ldMensura:configurationChange trägt detail.holes', () => {
    const src = readSource('src/Resources/app/storefront/src/ld-mensura-configurator/mount.js');
    assert.match(src, /detail: \{ productId: [^}]*configuration, holes(, \.\.\.editExtra\(\))? \}/);
});

test('Twig: Block ld_mensura_configurator_artwork steht leer nach #lm-configurator, innerhalb des Konfigurator-Blocks', () => {
    const twig = readSource('src/Resources/views/storefront/component/ld-mensura/configurator.html.twig');
    const host = twig.indexOf('id="lm-configurator"');
    const hostEnd = twig.indexOf('</div>\n', twig.indexOf('</div>', host) + 1);
    const block = twig.indexOf('{% block ld_mensura_configurator_artwork %}{% endblock %}');
    const outerEnd = twig.lastIndexOf('{% endblock %}');
    assert.ok(host > 0 && block > 0, 'Block vorhanden');
    assert.ok(block > hostEnd, 'nach dem schließenden </div> des Hosts (mount.js ersetzt dessen Inhalt)');
    assert.ok(block < outerEnd, 'innerhalb von ld_mensura_configurator');
});

test('PT-1: configurationChange trägt die calculationId aus der calculate-Antwort, nie eine selbst bestimmte', async () => {
    const CID = 'c'.repeat(32);
    const events = [];
    const fixture = new FixtureClient({ configurators, cases, now: () => NOW });
    let withId = true;
    const client = {
        calculate: async (configuration, opts) => {
            assert.equal(configuration.calculationId, undefined, 'der Konfigurator schickt keine calculationId');
            const res = await fixture.calculate(configuration, opts);
            return withId ? { ...res, configuration: { ...res.configuration, calculationId: CID } } : res;
        },
    };
    const watch = createConfigurationWatcher((configuration) => events.push(configuration));
    const c = new MensuraController({ data: alu, client, debounceMs: 0, onChange: (state, action) => { if (action?.type === 'result') watch(state); } });
    await c.calculateNow();
    assert.equal(events.at(-1).calculationId, CID);
    assert.deepEqual({ ...events.at(-1), calculationId: undefined }, { ...S.toConfiguration(c.state), calculationId: undefined });
    // älteres Backend ohne Feld: Ereignis ohne calculationId
    withId = false;
    c.dispatch({ type: 'perMotif', value: 7 });
    await c.idle();
    assert.equal('calculationId' in events.at(-1), false);
});
