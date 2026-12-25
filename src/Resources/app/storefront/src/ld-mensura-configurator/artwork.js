/**
 * Vorschau der Druckdatei statt der Skizze (docs/INTEGRATION.md Abschnitt 8, Wunsch des Benutzers 04.12.2026).
 *
 * LdProba meldet auf `document` das Ereignis `ldProba:preview` mit
 * `detail = { uploadId, productId, lineItemId, page, pages, imageUrl, imageSource?, trimMm, bleedMm, mediaMm, safetyMm }`.
 * Mensura fragt nach dem Start mit `ldMensura:previewRequest { productId }` nach; Proba antwortet sofort.
 * Es gilt immer das letzte Ereignis (bei PDFs kommt erst ein Platzhalter, dann das Canvas-Bild mit imageSource 'pdf').
 * `uploadId: null` = Datei entfernt → wieder Skizze. Nur Ereignisse zum eigenen Produkt zählen; vorerst nur Seite 1.
 * Ohne Proba passiert nichts: Niemand antwortet, die Skizze bleibt.
 */

export const PREVIEW_EVENT = 'ldProba:preview';
export const REQUEST_EVENT = 'ldMensura:previewRequest';

const mm = (v) => (typeof v === 'number' && Number.isFinite(v) && v >= 0 ? v : null);

/** Abstand je Seite in mm: Zahl (rundum) oder { top, right, bottom, left }; Fehlendes = 0 */
function sides(v) {
    if (mm(v) != null) return { top: v, right: v, bottom: v, left: v };
    const o = v && typeof v === 'object' ? v : {};
    return { top: mm(o.top) ?? 0, right: mm(o.right) ?? 0, bottom: mm(o.bottom) ?? 0, left: mm(o.left) ?? 0 };
}

/**
 * Nur Bild-Adressen, die ein <image> gefahrlos laden kann: http(s), relativ, blob: und data:image (Canvas-Bild bei PDFs).
 * Andere Schemata (javascript:, data:text/html …) werden verworfen.
 */
export function safeImageUrl(url) {
    if (typeof url !== 'string') return null;
    const u = url.trim();
    if (!u) return null;
    if (/^https?:\/\//i.test(u) || /^blob:/i.test(u) || /^data:image\/(png|jpe?g|webp|gif);base64,/i.test(u)) return u;
    if (/^[a-z][a-z0-9+.-]*:/i.test(u)) return null;
    return u;
}

/**
 * Ereignis-Detail → Vorschau für den Zustand.
 * Rückgabe: `undefined` = nicht für uns bzw. unbrauchbar (Zustand bleibt), `null` = Datei entfernt (Skizze),
 * sonst `{ uploadId, imageUrl, imageSource, page, pages, trim, bleed, media, safety }` in mm.
 */
export function artworkFromEvent(detail, productId) {
    if (!detail || typeof detail !== 'object' || !productId) return undefined;
    if (String(detail.productId || '').toLowerCase() !== String(productId).toLowerCase()) return undefined;
    if (detail.uploadId == null) return null;
    const page = Number.isInteger(detail.page) ? detail.page : 1;
    if (page !== 1) return undefined;
    const imageUrl = safeImageUrl(detail.imageUrl);
    const trim = { width: mm(detail.trimMm?.width), height: mm(detail.trimMm?.height) };
    if (!imageUrl || !trim.width || !trim.height) return undefined;
    const bleed = sides(detail.bleedMm);
    const media = {
        width: mm(detail.mediaMm?.width) || trim.width + bleed.left + bleed.right,
        height: mm(detail.mediaMm?.height) || trim.height + bleed.top + bleed.bottom,
    };
    return {
        uploadId: String(detail.uploadId),
        imageUrl,
        imageSource: typeof detail.imageSource === 'string' ? detail.imageSource : null,
        page,
        pages: Number.isInteger(detail.pages) ? detail.pages : 1,
        trim,
        bleed,
        media,
        safety: sides(detail.safetyMm),
    };
}

/**
 * Auf Proba hören und einmal nachfragen. `onArtwork(value)` bekommt die Vorschau oder `null` (entfernt).
 * Rückgabe: Abmelden. `target` ist `document` (im Test ein EventTarget).
 */
export function listenForArtwork(target, productId, onArtwork, extra = {}) {
    const handler = (event) => {
        const value = artworkFromEvent(event?.detail, productId);
        if (value !== undefined) onArtwork(value);
    };
    target.addEventListener(PREVIEW_EVENT, handler);
    // erst zuhören, dann fragen: Proba antwortet synchron
    // extra.editLineItemId im Änderungsmodus: Proba zeigt die Datei dieser Warenkorbposition
    target.dispatchEvent(new CustomEvent(REQUEST_EVENT, { detail: { productId, ...extra } }));
    return () => target.removeEventListener(PREVIEW_EVENT, handler);
}

/* ---------- Zählung der Bohrkontur (I8, Vertrag „Bohrungen“, Proba 0.8.1) ---------- */

/**
 * LdProba meldet nach der Dateiprüfung `ldProba:analysis` mit `detail = { productId, lineItemId, uploadId, contours }`;
 * `contours.hole.count` = Bohrungen je Stück. Mensura fragt nach dem Start mit `ldMensura:analysisRequest { productId }`
 * nach. `uploadId: null` = Datei entfernt. Ohne Proba passiert nichts (Hinweis hole.count_pending bleibt).
 */
export const ANALYSIS_EVENT = 'ldProba:analysis';
export const ANALYSIS_REQUEST_EVENT = 'ldMensura:analysisRequest';

/**
 * Ereignis-Detail → `{ uploadId, count, perMotif }`, `null` = Datei entfernt, `undefined` = nicht für uns bzw. unbrauchbar.
 * Positionen im Warenkorb (lineItemId gesetzt) zählen hier nicht.
 * `count`: Bohrungen je Stück (contours.hole.count); null = Proba hat nicht sicher gezählt → Kunde gibt selbst ein.
 * Fehlt count ganz, gilt die höchste Zahl aus `contours.hole.pages[]` (verschiedene Motive, vorläufig, Proba 05.12.).
 * `perMotif`: Bohrungen je Stück je Motiv (Index = Motiv − 1), null = nicht sicher gezählt bzw. fehlt; [] ohne Angaben.
 * Proba 0.8.2: `pages[] = { page, motif, count }`; motif null = Rückseite (4/4) → weglassen; fehlt motif ganz, gilt die
 * Reihenfolge im Array. count 0 ist eine echte Zahl. Maßgeblich rechnet der Server (I8-10 a); count bleibt die höchste.
 */
export function analysisFromEvent(detail, productId) {
    if (!detail || typeof detail !== 'object' || !productId) return undefined;
    if (String(detail.productId || '').toLowerCase() !== String(productId).toLowerCase()) return undefined;
    if (detail.lineItemId) return undefined;
    if (detail.uploadId == null) return null;
    const hole = detail.contours?.hole || {};
    const perMotif = [];
    (Array.isArray(hole.pages) ? hole.pages : []).filter((p) => p && typeof p === 'object').forEach((p, i) => {
        if ('motif' in p && p.motif === null) return; // Rückseite bei 4/4
        const motif = 'motif' in p ? p.motif : i + 1;
        if (!Number.isInteger(motif) || motif < 1 || motif > 999) return;
        const value = Number.isInteger(p.count) && p.count >= 0 ? p.count : null;
        while (perMotif.length < motif) perMotif.push(null);
        // mehrere Einträge je Motiv: die höhere Zahl zählt
        perMotif[motif - 1] = perMotif[motif - 1] == null ? value : (value == null ? perMotif[motif - 1] : Math.max(perMotif[motif - 1], value));
    });
    const pages = perMotif.filter((c) => c != null && c > 0);
    let count = hole.count;
    if (count === undefined && pages.length) count = Math.max(...pages);
    return {
        uploadId: String(detail.uploadId),
        count: Number.isInteger(count) && count > 0 ? count : null,
        perMotif,
    };
}

/** Auf Proba hören und einmal nachfragen; `onAnalysis(value)` bekommt `{ count, uploadId }` oder `null`. */
export function listenForAnalysis(target, productId, onAnalysis, extra = {}) {
    const handler = (event) => {
        const value = analysisFromEvent(event?.detail, productId);
        if (value !== undefined) onAnalysis(value);
    };
    target.addEventListener(ANALYSIS_EVENT, handler);
    target.dispatchEvent(new CustomEvent(ANALYSIS_REQUEST_EVENT, { detail: { productId, ...extra } }));
    return () => target.removeEventListener(ANALYSIS_EVENT, handler);
}
