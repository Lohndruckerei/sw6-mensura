/**
 * „Endformat aus Datei übernehmen“ (docs/INTEGRATION.md Abschnitt 8, Vertrag contract/format-aus-datei, 20.12.2026).
 *
 * LdProba meldet auf `document` `ldProba:adoptFormat` mit `detail = { productId, uploadId, widthMm, heightMm }` (Endformat
 * der Datei ohne Beschnitt, 0,1 mm genau). Mensura rundet kaufmännisch auf ganze mm, berechnet den Preis für das neue
 * Format und zeigt ihn vor der Übernahme. Bei Ja setzt Mensura Breite und Höhe (danach wie immer
 * `ldMensura:configurationChange`). Auf jedes Ereignis dieses Produkts antwortet Mensura **genau einmal** mit
 * `ldMensura:formatAdoptResult` `{ productId, uploadId, adopted, reason?, widthMm?, heightMm? }`;
 * `reason` = declined | fixedFormat | outOfRange | invalid.
 *
 * Ohne DOM testbar: `target` ist ein EventTarget (im Shop `document`).
 */

import { allowedValues, apply, formatGroup, localErrors, materialById, toConfiguration } from './state.js';

export const ADOPT_EVENT = 'ldProba:adoptFormat';
export const RESULT_EVENT = 'ldMensura:formatAdoptResult';
export const ADOPT_REASONS = ['declined', 'fixedFormat', 'outOfRange', 'invalid'];

/** kaufmännisch auf ganze mm (0,5 aufwärts); null bei unbrauchbarem Wert */
export function roundMm(value) {
    const n = typeof value === 'string' && value.trim() !== '' ? Number(value) : value;
    if (typeof n !== 'number' || !Number.isFinite(n) || n <= 0) return null;
    const mm = Math.floor(n + 0.5 + 1e-9);
    return mm >= 1 ? mm : null;
}

/**
 * Ereignis-Detail lesen. `undefined` = nicht für dieses Produkt (keine Antwort), sonst
 * `{ productId, uploadId, width, height }` (width/height null = unbrauchbar → Antwort invalid).
 */
export function parseAdopt(detail, productId) {
    if (!detail || typeof detail !== 'object') return undefined;
    if (productId != null && detail.productId != null && String(detail.productId) !== String(productId)) return undefined;
    if (productId != null && detail.productId == null) return undefined;
    return {
        productId: detail.productId ?? productId ?? null,
        uploadId: detail.uploadId ?? null,
        width: roundMm(detail.widthMm),
        height: roundMm(detail.heightMm),
    };
}

/**
 * Lässt sich das Format übernehmen (ohne Server)? null = ja, sonst `fixedFormat` oder `outOfRange`.
 * Festformate: Gruppe vom Typ format ohne „frei“-Wert (Wert ohne Maße) – dann nur, wenn ein Wert genau passt (auch gedreht).
 * Grenzen: Min/Max des Materials; ist nur das gedrehte Maß erlaubt und darf gedreht werden, gilt es als übernehmbar.
 */
export function adoptCheck(state, width, height) {
    const { data, config } = state;
    const material = materialById(data, config.materialId);
    const fg = formatGroup(data, state);
    if (fg) {
        const values = allowedValues(fg, material);
        const free = fg.mode !== 'fixed' && values.some((v) => v.width == null && v.height == null);
        const exact = values.some((v) => (v.width === width && v.height === height) || (v.width === height && v.height === width));
        if (!free && !exact) return 'fixedFormat';
    }
    const formatErrors = (w, h) => localErrors(data, { ...config, format: { width: w, height: h } }).filter((e) => e.code.startsWith('format.'));
    if (!formatErrors(width, height).length) return null;
    if (material?.limits?.allowRotation !== false && !formatErrors(height, width).length) return null;
    return 'outOfRange';
}

/**
 * Verbindet Proba und Konfigurator. `onShow(value)` zeigt die Rückfrage (Zustand `adoptFormat`, null = weg).
 * Rückgabe `{ answer(yes), stop() }`; `answer` kommt von den Knöpfen „Übernehmen“ / „Format behalten“.
 */
export function createFormatAdopter({ controller, client, productId, target }) {
    let open = null; // offene Anfrage {productId, uploadId, width, height}
    let seq = 0;

    const send = (req, detail) => {
        target.dispatchEvent(new CustomEvent(RESULT_EVENT, { detail: { productId: req.productId, uploadId: req.uploadId, ...detail } }));
    };
    const show = (value) => controller.dispatch({ type: 'adoptFormat', value });
    const close = (req, detail) => {
        if (open === req) { open = null; show(null); }
        send(req, detail);
    };

    const handler = async (event) => {
        const req = parseAdopt(event?.detail, productId);
        if (req === undefined) return;
        // eine noch offene Rückfrage ist damit überholt: genau einmal beantworten
        if (open) close(open, { adopted: false, reason: 'declined' });
        const mine = ++seq;
        if (req.width == null || req.height == null) return send(req, { adopted: false, reason: 'invalid' });
        const { width, height } = controller.state.config.format;
        if (width === req.width && height === req.height) return send(req, { adopted: true, widthMm: width, heightMm: height });
        const reason = adoptCheck(controller.state, req.width, req.height);
        if (reason) return send(req, { adopted: false, reason });
        open = req;
        show({ ...req, from: { width, height }, pending: true });
        let res = null;
        try {
            const next = apply(controller.state, { type: 'format', width: req.width, height: req.height });
            res = await client.calculate(toConfiguration(next), {});
        } catch (e) {
            res = null;
        }
        if (mine !== seq || open !== req) return; // inzwischen überholt oder beantwortet
        if (!res || res.valid !== true || !res.price) {
            const outOfRange = (res?.errors || []).some((e) => String(e?.code || '').startsWith('format.'));
            return close(req, { adopted: false, reason: outOfRange ? 'outOfRange' : 'invalid' });
        }
        show({ ...req, from: { width, height }, pending: false, total: res.price.total, totalGross: res.price.totalGross ?? null });
    };

    target.addEventListener(ADOPT_EVENT, handler);
    return {
        answer(yes) {
            const req = open;
            if (!req) return;
            if (!yes) return close(req, { adopted: false, reason: 'declined' });
            open = null;
            controller.dispatch({ type: 'adoptFormat', value: null }, { render: false });
            controller.dispatch({ type: 'format', width: req.width, height: req.height });
            send(req, { adopted: true, widthMm: req.width, heightMm: req.height });
        },
        /** offene Anfrage (Test, Aufräumen) */
        get open() { return open; },
        stop() {
            target.removeEventListener(ADOPT_EVENT, handler);
            if (open) close(open, { adopted: false, reason: 'declined' });
        },
    };
}
