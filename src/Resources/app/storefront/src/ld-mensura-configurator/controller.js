/**
 * Steuerung ohne DOM: hält den Zustand, nimmt Aktionen entgegen und holt Preise entprellt von der Store-API.
 * Das Shopware-JS-Plugin (configurator.plugin.js) übersetzt nur DOM-Ereignisse in Aktionen und zeichnet neu.
 */

import { apply, CONFIG_ACTIONS, createState, toConfiguration, configKey } from './state.js';
import { debounce } from './util.js';

export class MensuraController {
    constructor({ data, client, onChange = () => {}, debounceMs = 250, typingDebounceMs = 700, initial = null, layout = null, step = null, layoutForced = false, clock = () => Date.now() }) {
        this.client = client;
        // Uhr des Browsers nur für die verstrichene Zeit seit der Antwort (Restzeit bis Annahmeschluss, F3)
        this.clock = clock;
        this.onChange = onChange;
        this.state = createState(data, { initial, layout, step, layoutForced });
        this.seq = 0;
        this.inflight = null;
        this.abort = null;
        this.lastRequestKey = null;
        this.scheduled = debounce(() => this.calculate(), debounceMs);
        // Tippen in Zahlen-/Textfeldern: länger warten, damit nicht nach jeder Ziffer gerechnet wird
        this.scheduledTyping = debounce(() => this.calculate(), typingDebounceMs);
    }

    /** `typing: true` = Eingabe während des Tippens (länger entprellt); Feld verlassen/Enter → calculateNow() */
    dispatch(action, { render = true, typing = false } = {}) {
        const before = this.state;
        this.state = apply(this.state, action);
        // auch beim Materialwechsel, wenn das Material geführt bzw. als Kacheln darstellt (materials[].layout):
        // geführt braucht die Matrix, Kacheln die Preise je Kachel (alternatives)
        const layoutNeedsMatrix = before.layout !== this.state.layout && (this.state.layout === 'guided' || this.state.layout === 'tiles');
        if (CONFIG_ACTIONS.has(action.type) || layoutNeedsMatrix) {
            if (typing) { this.scheduled.cancel(); this.scheduledTyping(); } else { this.scheduledTyping.cancel(); this.scheduled(); }
        }
        if (render) this.onChange(this.state, action);
        return this.state;
    }

    /** sofort rechnen (z. B. beim Start, Feld verlassen, Enter), ohne Entprellung */
    calculateNow() {
        this.scheduled.cancel();
        this.scheduledTyping.cancel();
        return this.calculate();
    }

    /** Neu rechnen, auch wenn sich die Konfiguration nicht geändert hat (z. B. Annahmeschluss abgelaufen, F3) */
    refresh() {
        this.lastRequestKey = null;
        return this.calculateNow();
    }

    async calculate() {
        const configuration = toConfiguration(this.state);
        const matrix = this.state.layout === 'guided';
        // Preise je Kachel nur in der Darstellung Kacheln anfragen (Vertrag „Kacheln“ – alternatives)
        const alternatives = this.state.layout === 'tiles';
        const key = configKey(configuration) + (matrix ? '|m' : '') + (alternatives ? '|a' : '');
        if (key === this.lastRequestKey && this.state.result && !this.state.netError) return this.state;
        this.lastRequestKey = key;
        const seq = ++this.seq;
        if (this.abort) this.abort.abort();
        this.abort = typeof AbortController !== 'undefined' ? new AbortController() : null;
        this.state = apply(this.state, { type: 'pending' });
        this.onChange(this.state, { type: 'pending' });
        const run = (async () => {
            try {
                const result = await this.client.calculate(configuration, { matrix, alternatives, signal: this.abort?.signal });
                if (seq !== this.seq) return;
                this.state = apply(this.state, { type: 'result', result, at: this.clock() });
                this.onChange(this.state, { type: 'result' });
            } catch (e) {
                if (seq !== this.seq || e?.name === 'AbortError') return;
                this.lastRequestKey = null;
                this.state = apply(this.state, { type: 'netError' });
                this.onChange(this.state, { type: 'netError' });
            }
        })();
        this.inflight = run;
        await run;
        return this.state;
    }

    /** für Tests: wartet, bis keine Berechnung mehr ansteht */
    async idle() {
        this.scheduledTyping.cancel();
        this.scheduled.flush();
        while (this.inflight) {
            const p = this.inflight;
            await p;
            if (p === this.inflight) this.inflight = null;
        }
        return this.state;
    }

    /** `replaceLineItemId`: diese Warenkorbposition ersetzen („Position ändern“), sonst neu hinzufügen */
    async addToCart({ replaceLineItemId } = {}) {
        const configuration = toConfiguration(this.state);
        const res = await this.client.addToCart(configuration, replaceLineItemId ? { replaceLineItemId } : {});
        if (!res.ok && res.result) {
            this.state = apply(this.state, { type: 'result', result: res.result });
            this.onChange(this.state, { type: 'result' });
        }
        return res;
    }
}
