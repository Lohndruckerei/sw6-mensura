/**
 * Zugriff auf die Mensura-Store-API (docs/contract/store-api.yaml) – und ein Fixture-Client, der dieselbe
 * Schnittstelle gegen docs/contract/fixtures bedient, für Prüfungen ohne Shop
 * (statische Testseite, Node-Tests). Beide Clients haben dieselben Methoden:
 *   configurator(productId) → Konfigurator-Daten
 *   calculate(configuration, {matrix, alternatives, signal}) → Ergebnis (calculation-result.schema.json);
 *     alternatives = Preise je Kachel (nur Darstellung Kacheln), wird nur bei true mitgeschickt
 *   addToCart(configuration) → {ok: true, cart} bzw. {ok: false, result}
 */

import { activeGroupNames, allowedValues, configKey, defaultValue, deliveryGroup, findValue, getGroup, holesInput, inputProblem, inputSpec, inputsInput, localErrors, materialById } from './state.js';

/** Meldungen zu Bohrungen im Beispielmodus (im Shop kommen die Texte vom Backend) */
const FIXTURE_HOLE_TEXT = {
    'hole.count_required': 'Bitte die Anzahl der Bohrungen angeben',
    'hole.count_range': 'Anzahl der Bohrungen außerhalb der erlaubten Spanne',
    'hole.diameter_min': 'Durchmesser zu klein',
    'hole.edge_min': 'Randabstand zu klein für den Durchmesser',
    'hole.edge_too_large': 'Mit diesem Randabstand passen die Bohrungen nicht aufs Format',
    'hole.count_pending': 'Die Anzahl der Bohrungen ermitteln wir aus Ihrer Druckdatei – bis dahin ohne Bohrungen gerechnet',
};

export class StoreApiClient {
    constructor({ baseUrl = '/store-api', accessKey, contextToken = null, fetchImpl = null } = {}) {
        this.baseUrl = baseUrl.replace(/\/$/, '');
        this.accessKey = accessKey;
        this.contextToken = contextToken;
        this.fetch = fetchImpl || ((...args) => globalThis.fetch(...args));
    }

    headers() {
        const h = { Accept: 'application/json', 'Content-Type': 'application/json', 'sw-access-key': this.accessKey };
        if (this.contextToken) h['sw-context-token'] = this.contextToken;
        return h;
    }

    async request(method, path, body, signal) {
        const res = await this.fetch(`${this.baseUrl}${path}`, { method, headers: this.headers(), body: body ? JSON.stringify(body) : undefined, signal, credentials: 'same-origin' });
        const token = res.headers?.get?.('sw-context-token');
        if (token) this.contextToken = token;
        let json = null;
        try { json = await res.json(); } catch (e) { json = null; }
        return { status: res.status, ok: res.ok, json, headers: res.headers };
    }

    async configurator(productId) {
        const r = await this.request('GET', `/ld-mensura/product/${encodeURIComponent(productId)}/configurator`);
        if (!r.ok) throw new Error(`configurator ${r.status}`);
        return r.json;
    }

    async calculate(configuration, { matrix = false, alternatives = false, signal } = {}) {
        const r = await this.request('POST', '/ld-mensura/calculate', calculateBody(configuration, matrix, alternatives), signal);
        if (!r.ok || !r.json) throw new Error(`calculate ${r.status}`);
        return r.json;
    }

    /** Frühere Positionen des angemeldeten Kunden (N3); {status, ok, json} – 401 bei Gast/abgemeldet */
    async repeatPositions(params = {}) {
        return this.request('GET', `/ld-mensura/repeat/positions${repeatQuery(params)}`);
    }

    async addToCart(configuration, { replaceLineItemId } = {}) {
        const r = await this.request('POST', '/ld-mensura/cart/add', cartBody(configuration, replaceLineItemId));
        if (r.status === 400 && r.json) return { ok: false, result: r.json };
        if (!r.ok) throw new Error(`cart ${r.status}`);
        return cartResult(r);
    }
}

/**
 * Im Shop: Storefront-Routen (gleiche Bodies/Antworten wie die Store-API, docs/contract/README.md), die im Kontext der
 * Sitzung laufen – Kundengruppenpreise und derselbe Warenkorb. Shopware 6.7 gibt den Kontext-Token nicht mehr in HTML/JS
 * heraus, daher kein direkter Store-API-Aufruf mit Token.
 * Fehlen die Routen (404), weichen configurator/calculate auf `fallback` (Store-API ohne Token, Gastpreise) aus;
 * In den Warenkorb geht dann nicht (eigener Kontext = fremder Warenkorb).
 */
/** globaler Ablageort der Vorab-Abrufe: `window[PREFETCH_KEY][url] = fetch(url, …)` (Promise<Response>) */
export const PREFETCH_KEY = '__ldMensuraPrefetch';

export class StorefrontClient {
    constructor({ baseUrl = '', fallback = null, fetchImpl = null, prefetch = undefined } = {}) {
        this.baseUrl = baseUrl.replace(/\/$/, '');
        this.fallback = fallback;
        this.useFallback = false;
        this.fetch = fetchImpl || ((...args) => globalThis.fetch(...args));
        // vom Twig schon beim Parsen der Seite gestartete Abrufe (configurator.html.twig, PREFETCH_KEY)
        this.prefetch = prefetch === undefined ? (globalThis[PREFETCH_KEY] || null) : prefetch;
    }

    /** einmal verwendbarer Vorab-Abruf für genau diese URL (sonst null → normaler Abruf) */
    takePrefetch(url) {
        const entry = this.prefetch?.[url];
        if (!entry) return null;
        delete this.prefetch[url];
        return entry;
    }

    async request(method, path, body, signal) {
        const url = `${this.baseUrl}${path}`;
        const early = method === 'GET' ? this.takePrefetch(url) : null;
        let res = early ? await early.catch(() => null) : null;
        if (res) {
            let json = null;
            try { json = await res.json(); } catch (e) { json = null; }
            if (res.ok && json) return { status: res.status, ok: true, json };
            // Vorab-Abruf fehlgeschlagen: wie gewohnt neu holen (Fehlerbehandlung und Ausweichen unten)
        }
        res = await this.fetch(url, {
            method,
            headers: { Accept: 'application/json', 'Content-Type': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
            body: body ? JSON.stringify(body) : undefined,
            signal,
            credentials: 'same-origin',
        });
        let json = null;
        try { json = await res.json(); } catch (e) { json = null; }
        return { status: res.status, ok: res.ok, json, headers: res.headers };
    }

    async configurator(productId) {
        if (!this.useFallback) {
            const r = await this.request('GET', `/ld-mensura/configurator/${encodeURIComponent(productId)}`);
            if (r.ok && r.json) return r.json;
            if (r.status !== 404 || !this.fallback) throw new Error(`configurator ${r.status}`);
            this.useFallback = true;
        }
        return this.fallback.configurator(productId);
    }

    async calculate(configuration, { matrix = false, alternatives = false, signal } = {}) {
        if (!this.useFallback) {
            const r = await this.request('POST', '/ld-mensura/calculate', calculateBody(configuration, matrix, alternatives), signal);
            if (r.ok && r.json) return r.json;
            if (r.status !== 404 || !this.fallback) throw new Error(`calculate ${r.status}`);
            this.useFallback = true;
        }
        return this.fallback.calculate(configuration, { matrix, alternatives, signal });
    }

    /** Frühere Positionen (N3) über die Storefront-Route im Sitzungskontext; nie über die Store-API ohne Token */
    async repeatPositions(params = {}) {
        return this.request('GET', `/ld-mensura/repeat/positions${repeatQuery(params)}`);
    }

    async addToCart(configuration, { replaceLineItemId } = {}) {
        const r = await this.request('POST', '/ld-mensura/cart/add', cartBody(configuration, replaceLineItemId));
        if (r.status === 400 && r.json?.apiVersion) return { ok: false, result: r.json };
        if (!r.ok) throw new Error(`cart ${r.status}`);
        return cartResult(r);
    }
}

/** Body von cart/add; replaceLineItemId (32 hex) = diese Position des eigenen Warenkorbs ersetzen („Position ändern“) */
export function cartBody(configuration, replaceLineItemId) {
    return /^[0-9a-f]{32}$/.test(replaceLineItemId || '') ? { configuration, replaceLineItemId } : { configuration };
}

/**
 * Antwort von cart/add: Warenkorb plus Kopfzeilen des Servers – lineItemId (Position der Konfiguration), mode
 * ('add' | 'update'), bei update replacedLineItemId. Ältere Server ohne Kopfzeilen: mode 'add', lineItemId null.
 */
export function cartResult(r) {
    const h = (name) => r.headers?.get?.(name) || null;
    const mode = h('ld-mensura-cart-mode') === 'update' ? 'update' : 'add';
    const out = { ok: true, cart: r.json, lineItemId: h('ld-mensura-line-item-id'), mode };
    if (mode === 'update') out.replacedLineItemId = h('ld-mensura-replaced-line-item-id');
    return out;
}

/** Query der Positionsliste (store-api.yaml mensuraRepeatPositions): limit, page, orderNumber + position nur zusammen */
export function repeatQuery({ page, limit, orderNumber, position } = {}) {
    const p = new URLSearchParams();
    if (limit) p.set('limit', String(limit));
    if (page) p.set('page', String(page));
    if (orderNumber != null && position != null) { p.set('orderNumber', String(orderNumber)); p.set('position', String(position)); }
    const q = p.toString();
    return q ? `?${q}` : '';
}

/** n Werktage (Mo–Fr) nach `from` als YYYY-MM-DD – nur für den Fixture-Client (Liefertermine rechnet sonst das Backend). */
export function addWorkdays(from, days) {
    const d = new Date(Date.UTC(from.getFullYear(), from.getMonth(), from.getDate()));
    let n = 0;
    while (n < days) {
        d.setUTCDate(d.getUTCDate() + 1);
        const wd = d.getUTCDay();
        if (wd !== 0 && wd !== 6) n++;
    }
    return d.toISOString().slice(0, 10);
}

/** Body für calculate; `alternatives` nur, wenn angefragt – sonst bleibt die Anfrage wie bisher */
const calculateBody = (configuration, matrix, alternatives) => ({ configuration, matrix, ...(alternatives ? { alternatives: true } : {}) });

/**
 * Fixture-Client: beantwortet Anfragen aus den Beispielfällen des Vertrags.
 * - Anfrage gleicht einem Beispielfall (`*.request.json`) → dessen Sollergebnis, unverändert.
 * - sonst: Normalisierung wie vom Backend beschrieben (Gruppen, Grenzen mit `fix`), aber OHNE Preis
 *   (Hinweis `fixture.no_price`) – das Frontend rechnet nie selbst.
 * - Liefertermine und Preismatrix: Termine aus `deliveryDays`, Matrixpreise nur dort, wo ein Beispielfall passt.
 */
export class FixtureClient {
    constructor({ configurators = [], cases = [], now = () => new Date(), delayMs = 0, repeat = null } = {}) {
        this.configurators = configurators;
        // frühere Positionen (N3): {positions: [...]} = angemeldet, null = Gast (401)
        this.repeat = repeat;
        this.repeatCalls = [];
        // ein Beispielfall passt auf seine Anfrage und auf die normalisierte Konfiguration seines Sollergebnisses
        // (Normalisierung ist idempotent: schickt das Frontend schon normalisiert, z. B. mit Vorgabe-Überlappung)
        this.cases = cases.map((c) => ({ ...c, key: configKey(c.request), normalizedKey: c.expected?.configuration ? configKey(c.expected.configuration) : null }));
        this.now = now;
        this.delayMs = delayMs;
        this.calls = [];
        this.cart = [];
    }

    async wait() {
        if (this.delayMs) await new Promise((r) => setTimeout(r, this.delayMs));
    }

    async configurator(productId) {
        await this.wait();
        const data = this.configurators.find((c) => c.productId === productId) || (productId ? null : this.configurators[0]);
        if (!data) throw new Error('configurator 404');
        return structuredClone(data);
    }

    findCase(configuration) {
        const key = configKey(configuration);
        return this.cases.find((c) => c.key === key) || this.cases.find((c) => c.normalizedKey === key) || null;
    }

    async calculate(configuration, { matrix = false, alternatives = false } = {}) {
        this.calls.push({ configuration: structuredClone(configuration), matrix, ...(alternatives ? { alternatives: true } : {}) });
        await this.wait();
        const result = this.respond(configuration);
        if (matrix) result.matrix = this.matrix(result.configuration);
        // wie das Backend: Preise je Kachel nur auf Anfrage (sonst ändert sich die Antwort nicht) und nur bei valid
        if (!alternatives || !result.valid) delete result.alternatives;
        return result;
    }

    respond(configuration) {
        const hit = this.findCase(configuration);
        const data = this.configurators.find((c) => c.productId === configuration.productId);
        if (hit) {
            const result = structuredClone(hit.expected);
            if (data && !result.delivery) result.delivery = this.delivery(data, result.configuration);
            return result;
        }
        if (!data) {
            return { apiVersion: 1, valid: false, errors: [{ code: 'product.not_found', message: 'Produkt unbekannt', field: null }], hints: [], configuration };
        }
        return this.normalize(data, configuration);
    }

    normalize(data, configuration) {
        const material = materialById(data, configuration.materialId) || materialById(data, data.defaults.materialId);
        const hints = [];
        const config = { ...structuredClone(configuration), materialId: material.id, options: {} };
        const active = activeGroupNames(data, { ...configuration, materialId: material.id });
        for (const name of active) {
            const group = getGroup(data, name);
            const wanted = configuration.options?.[name];
            const allowed = allowedValues(group, material);
            if (wanted && allowed.some((v) => v.technicalName === wanted)) { config.options[name] = wanted; continue; }
            const def = defaultValue(data, name, material);
            if (def) config.options[name] = def;
            if (wanted) {
                hints.push({ code: 'option.reset', message: `${group.name} „${findValue(group, wanted)?.name || wanted}“ gibt es bei ${material.calculation.name} nicht – jetzt „${findValue(group, def)?.name || def}“`, field: `options.${name}` });
            }
        }
        for (const name of Object.keys(configuration.options || {})) {
            if (!active.includes(name)) hints.push({ code: 'option.removed', message: `${getGroup(data, name)?.name || name} entfällt bei ${material.calculation.name}`, field: `options.${name}` });
        }
        const dg = deliveryGroup(data);
        if (dg && !findValue(dg, config.deliveryValue)) config.deliveryValue = defaultValue(data, dg.technicalName, material) || dg.values[0]?.technicalName;
        // Bohrungen: bei „automatisch“ steht die Zahl aus der Datei schon in configuration.holes.count
        const analysis = configuration.holes?.source === 'auto' && configuration.holes.count ? { count: configuration.holes.count } : null;
        const errors = localErrors(data, config, analysis).map((e) => {
            if (e.code === 'option.choose') return { code: e.code, message: `Bitte ${getGroup(data, e.group)?.name || e.group} wählen`, field: e.field };
            // freie Eingabe: Text wie im Backend („Sonderfarbe: Bitte „Farbnummer“ angeben“)
            if (e.code === 'option.input_required') return { code: e.code, message: `${e.valueName}: Bitte „${e.label}“ angeben`, field: e.field };
            if (e.code === 'option.input_invalid') return { code: e.code, message: `${e.valueName}: „${e.label}“ ist ungültig`, field: e.field };
            if (e.code.startsWith('hole.')) return { code: e.code, message: FIXTURE_HOLE_TEXT[e.code] || e.code, field: e.field, fix: e.fix };
            const dim = e.field === 'format.width' ? 'Breite' : e.field === 'format.height' ? 'Höhe' : 'Menge';
            const word = e.code.endsWith('_min') ? 'mindestens' : 'höchstens';
            return { code: e.code, message: `${material.name}: ${dim} ${word} ${e.limit.toLocaleString('de-DE')}${e.field.startsWith('format') ? ' mm' : ''}`, field: e.field, fix: e.fix };
        });
        // wie das Backend: nur gültige Eingaben zu Werten mit `input` stehen in der normalisierten Konfiguration
        const inputs = Object.fromEntries(Object.entries(inputsInput(data, config, active) || {}).filter(([name, text]) => !inputProblem(inputSpec(data, config, name), text)));
        if (Object.keys(inputs).length) config.inputs = inputs; else delete config.inputs;
        const holes = holesInput(data, config, analysis, active);
        if (holes?.source === 'auto' && holes.count == null) hints.push({ code: 'hole.count_pending', message: FIXTURE_HOLE_TEXT['hole.count_pending'], field: 'holes.count' });
        const result = { apiVersion: 1, valid: errors.length === 0, errors, hints, configuration: config, activeGroups: active };
        if (result.valid) {
            // gültig, aber kein Beispielfall: Preis gibt es nur vom Backend
            hints.push({ code: 'fixture.no_price', message: 'Beispielmodus: Preis nur für die Beispielfälle des Vertrags', field: null });
            result.valid = false;
            result.errors = [];
        }
        result.delivery = this.delivery(data, config);
        return result;
    }

    delivery(data, config) {
        const dg = deliveryGroup(data);
        if (!dg) return [];
        const material = materialById(data, config.materialId);
        return dg.values.map((v) => ({
            value: v.technicalName,
            available: allowedValues(dg, material).includes(v),
            date: v.deliveryDays != null ? addWorkdays(this.now(), v.deliveryDays) : null,
            reason: null,
        }));
    }

    matrix(config) {
        const data = this.configurators.find((c) => c.productId === config.productId);
        if (!data) return [];
        const dg = deliveryGroup(data);
        const deliveries = dg ? dg.values.map((v) => v.technicalName) : [config.deliveryValue];
        const rows = [];
        for (const q of data.quantitySteps || []) {
            for (const d of deliveries) {
                const probe = { ...config, perMotif: q };
                if (d) probe.deliveryValue = d;
                const hit = this.findCase(probe);
                rows.push({ quantity: q, delivery: d, total: hit?.expected?.price?.total ?? null });
            }
        }
        return rows;
    }

    /** wie GET /ld-mensura/repeat/positions (repeat-positions.schema.json); Filter mit Grund `not_found` */
    async repeatPositions({ page = 1, limit = 10, orderNumber = null, position = null } = {}) {
        this.repeatCalls.push({ page, limit, orderNumber, position });
        await this.wait();
        if (!this.repeat) return { status: 401, ok: false, json: { errors: [{ status: '401', code: 'customer.not_logged_in' }] } };
        const all = this.repeat.positions || [];
        if (orderNumber != null && position != null) {
            const hit = all.filter((p) => String(p.orderNumber) === String(orderNumber) && Number(p.position) === Number(position));
            const reason = hit.length ? undefined : (this.repeat.reasons?.[`${orderNumber}-${position}`] || 'not_found');
            return { status: 200, ok: true, json: { apiVersion: 1, total: hit.length, page: 1, limit, positions: hit, ...(reason ? { reason } : {}) } };
        }
        const start = (page - 1) * limit;
        return { status: 200, ok: true, json: { apiVersion: 1, total: all.length, page, limit, positions: all.slice(start, start + limit) } };
    }

    async addToCart(configuration, { replaceLineItemId } = {}) {
        await this.wait();
        const result = this.respond(configuration);
        if (!result.valid) return { ok: false, result };
        const at = this.cart.findIndex((item) => item.id === replaceLineItemId);
        if (at >= 0) {
            this.cart[at] = { id: replaceLineItemId, configuration: structuredClone(configuration) };
            return { ok: true, cart: { lineItems: this.cart.length }, lineItemId: replaceLineItemId, mode: 'update', replacedLineItemId: replaceLineItemId };
        }
        const id = (this.cart.length + 1).toString(16).padStart(32, '0');
        this.cart.push({ id, configuration: structuredClone(configuration) });
        return { ok: true, cart: { lineItems: this.cart.length }, lineItemId: id, mode: 'add' };
    }
}

/** Fixtures im Browser laden (statische Testseite): Index-Datei listet die Beispielfälle. */
export async function loadFixturesFromUrl(baseUrl, index) {
    const get = async (path) => (await fetch(`${baseUrl}/${path}`)).json();
    const configurators = await Promise.all(index.configurators.map((n) => get(`configurator/${n}.json`)));
    const cases = await Promise.all(index.cases.map(async (n) => ({ name: n, request: await get(`calculate/${n}.request.json`), expected: await get(`calculate/${n}.expected.json`) })));
    return { configurators, cases };
}
