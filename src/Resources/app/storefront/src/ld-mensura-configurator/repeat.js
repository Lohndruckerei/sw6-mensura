/**
 * „Gleiche Einstellungen wie Best.-Nr. …“ (N3, docs/INTEGRATION.md 1 „repeatOf“): Bezug auf eine Position einer
 * früheren Bestellung desselben angemeldeten Kunden. Die Produktion (Opus) übernimmt deren Druck- und Farbeinstellungen;
 * Format, Material und Optionen übernimmt der Konfigurator bewusst NICHT. Geprüft wird immer serverseitig.
 *
 * Ohne DOM (in Node testbar): Eingabe lesen, Liste laden (GET /ld-mensura/repeat/positions), Eingabe von Hand prüfen.
 * Die Ergebnisse gehen als Aktionen an den Controller: `repeatOf` (Konfiguration) und `repeat` (nur Anzeige).
 */

/** Einträge je Seite der Positionsliste (Vertrag: limit 1–50, Standard 10) */
export const REPEAT_PAGE_SIZE = 10;

/** Gründe beim Verwerfen bzw. bei der Prüfung (Vertrag) – unbekannte zeigen den allgemeinen Text */
export const REPEAT_REASONS = ['not_found', 'foreign', 'not_configurable'];

/**
 * Eingabe von Hand „Best.-Nr. - Pos.“ → {orderNumber, position} oder null.
 * Tolerant: „10362 - 1“, „10362-1“, „ 10362 – 1 “, „10362/1“, „10362 1“. Die Bestellnummer darf selbst Bindestriche
 * enthalten („2026-10362 - 1“): Trenner ist der letzte vor der Positionsnummer.
 */
export function parseRepeatInput(text) {
    const s = String(text ?? '').replace(/\s+/g, ' ').trim();
    const m = s.match(/^(.*\S)\s*[-–—/]\s*(\d+)$/) || s.match(/^(\S+) (\d+)$/);
    if (!m) return null;
    const orderNumber = m[1].trim();
    const position = Number(m[2]);
    // Bestellnummer braucht mindestens eine Ziffer oder einen Buchstaben („- 1“ ist keine)
    if (!/[\p{L}\p{N}]/u.test(orderNumber) || orderNumber.length > 64 || !Number.isInteger(position) || position < 1) return null;
    return { orderNumber, position };
}

/** Anzeige „Best.-Nr. - Pos.“ wie im Vertrag (label), z. B. „10362 - 1“ */
export const repeatLabel = (ref) => (ref && ref.orderNumber != null && ref.position != null ? `${ref.orderNumber} - ${ref.position}` : '');

/** Hash-Wert `rp=<Best.-Nr.>-<Pos.>` (ohne Leerzeichen) */
export const repeatHashValue = (ref) => (ref && ref.orderNumber != null && ref.position != null ? `${ref.orderNumber}-${ref.position}` : '');

/**
 * Bezug normalisieren (Zustand): {orderNumber, position[, lineItemId]} oder null. `lineItemId` nur bei Auswahl aus
 * der Liste (32 hex); ohne sie ermittelt der Server die Position aus Bestellnummer + Positionsnummer.
 */
export function normalizeRepeatOf(value) {
    if (!value || typeof value !== 'object') return null;
    const orderNumber = typeof value.orderNumber === 'string' || typeof value.orderNumber === 'number' ? String(value.orderNumber).trim().slice(0, 64) : '';
    const position = Number(value.position);
    const lineItemId = typeof value.lineItemId === 'string' && /^[0-9a-f]{32}$/.test(value.lineItemId) ? value.lineItemId : null;
    if (!orderNumber || !Number.isInteger(position) || position < 1) return lineItemId ? { lineItemId } : null;
    return lineItemId ? { orderNumber, position, lineItemId } : { orderNumber, position };
}

/** Bezug für den Body von calculate/cart/add (configuration.repeatOf) */
export function repeatOfConfiguration(ref) {
    const n = normalizeRepeatOf(ref);
    if (!n) return null;
    const out = { source: 'configurator' };
    if (n.lineItemId) out.lineItemId = n.lineItemId;
    if (n.orderNumber) { out.orderNumber = n.orderNumber; out.position = n.position; }
    return out;
}

/** Gleicher Bezug? (über lineItemId, sonst Bestellnummer + Position) */
export function sameRepeat(a, b) {
    if (!a || !b) return false;
    if (a.lineItemId && b.lineItemId) return a.lineItemId === b.lineItemId;
    return String(a.orderNumber) === String(b.orderNumber) && Number(a.position) === Number(b.position);
}

/** Anzeige-Zustand des Wahlfelds (state.repeat) */
export function initialRepeatUi() {
    return {
        enabled: false, // nur angemeldete Kunden; 401 der Liste → aus
        positions: [], // geladene Einträge (repeat-positions.schema.json)
        total: 0,
        page: 0,
        loading: false,
        checking: false,
        input: '', // Eingabe von Hand
        message: null, // {code, reason?} zur Eingabe: repeat.invalid | repeat.reason | repeat.error
        details: null, // Eintrag der gewählten Position (Anzeige der Einstellungen)
        say: null, // Text für die Live-Region (mount.js)
    };
}

/** Eintrag der aktuell gewählten Position: aus den Details oder der geladenen Liste */
export function chosenEntry(state) {
    const ref = state.config.repeatOf;
    if (!ref) return null;
    const ui = state.repeat || {};
    if (ui.details && sameRepeat(ref, ui.details)) return ui.details;
    return (ui.positions || []).find((p) => sameRepeat(ref, p)) || null;
}

/** Hinweis `repeat.dropped` aus dem aktuellen Ergebnis (der Server hat den Bezug verworfen) */
export function droppedHint(state) {
    return (state.result?.hints || []).find((h) => h.code === 'repeat.dropped') || null;
}

/**
 * Liste der früheren Positionen laden (Seite `page`) und als Anzeige-Zustand übernehmen.
 * 401 (Gast, abgemeldet) → Feld still ausblenden. Andere Fehler: Feld bleibt, Eingabe von Hand geht weiter.
 */
export async function loadRepeatPositions(controller, client, { page = 1 } = {}) {
    if (!client?.repeatPositions) return controller.dispatch({ type: 'repeat', patch: { enabled: false } });
    controller.dispatch({ type: 'repeat', patch: { loading: true } });
    let res;
    try {
        res = await client.repeatPositions({ page, limit: REPEAT_PAGE_SIZE });
    } catch (e) {
        return controller.dispatch({ type: 'repeat', patch: { loading: false, listError: true } });
    }
    if (res.status === 401) return controller.dispatch({ type: 'repeat', patch: { enabled: false, loading: false } });
    if (!res.ok || !Array.isArray(res.json?.positions)) return controller.dispatch({ type: 'repeat', patch: { loading: false, listError: true } });
    const before = page > 1 ? controller.state.repeat.positions : [];
    const known = new Set(before.map((p) => p.lineItemId));
    return controller.dispatch({ type: 'repeat', patch: {
        enabled: true,
        loading: false,
        listError: false,
        positions: [...before, ...res.json.positions.filter((p) => !known.has(p.lineItemId))],
        total: Number(res.json.total) || 0,
        page,
    } });
}

/**
 * Eingabe von Hand prüfen (derselbe Endpunkt mit Filter orderNumber + position). Treffer → Bezug setzen
 * ({orderNumber, position}, ohne lineItemId) und Einstellungen zeigen; sonst Grund zeigen, Bezug nicht setzen.
 * `fromLink`: Bezug kam aus dem Link (rp=) – bei Fehlschlag wird er entfernt, die Eingabe bleibt zum Korrigieren stehen.
 */
export async function checkRepeatInput(controller, client, text, { fromLink = false } = {}) {
    const ref = parseRepeatInput(text);
    if (!ref) {
        controller.dispatch({ type: 'repeat', patch: { input: String(text ?? ''), message: { code: 'repeat.invalid' }, say: 'invalid' } });
        return null;
    }
    controller.dispatch({ type: 'repeat', patch: { input: repeatLabel(ref), checking: true, message: null } });
    let res;
    try {
        res = await client.repeatPositions({ page: 1, limit: 1, orderNumber: ref.orderNumber, position: ref.position });
    } catch (e) {
        res = null;
    }
    if (res?.status === 401) {
        // abgemeldet: Feld aus; ein Bezug aus dem Link bleibt, der Server meldet dann repeat.dropped
        controller.dispatch({ type: 'repeat', patch: { enabled: false, checking: false } });
        return null;
    }
    const hit = res?.ok ? res.json?.positions?.[0] : null;
    if (hit) {
        controller.dispatch({ type: 'repeat', patch: { checking: false, message: null, details: hit, input: '', say: 'set' } }, { render: false });
        controller.dispatch({ type: 'repeatOf', value: { orderNumber: hit.orderNumber ?? ref.orderNumber, position: hit.position ?? ref.position } });
        return hit;
    }
    const reason = res?.ok ? (REPEAT_REASONS.includes(res.json?.reason) ? res.json.reason : 'not_found') : null;
    controller.dispatch({ type: 'repeat', patch: { checking: false, details: null, message: reason ? { code: 'repeat.reason', reason } : { code: 'repeat.error' }, say: 'message' } });
    // Netzfehler: Bezug aus dem Link bleibt (der Server prüft ohnehin), nur passt der Grund sicher nicht
    if (fromLink && reason) controller.dispatch({ type: 'repeatOf', value: null });
    return null;
}

/** Auswahl aus der Liste (lineItemId) bzw. leer = abwählen */
export function pickRepeat(controller, lineItemId) {
    if (!lineItemId) {
        controller.dispatch({ type: 'repeat', patch: { details: null, message: null, say: 'cleared' } }, { render: false });
        return controller.dispatch({ type: 'repeatOf', value: null });
    }
    const entry = (controller.state.repeat.positions || []).find((p) => p.lineItemId === lineItemId)
        || (controller.state.repeat.details?.lineItemId === lineItemId ? controller.state.repeat.details : null);
    if (!entry) return controller.state;
    controller.dispatch({ type: 'repeat', patch: { details: entry, message: null, input: '', say: 'set' } }, { render: false });
    return controller.dispatch({ type: 'repeatOf', value: { lineItemId: entry.lineItemId, orderNumber: entry.orderNumber, position: entry.position } });
}

/**
 * Beim Start (nur angemeldet): Liste laden; kam ein Bezug aus dem Link (rp=), ihn prüfen, um die Einstellungen zu zeigen.
 * Nicht angemeldet: Feld bleibt aus – ein Bezug aus dem Link geht trotzdem mit, der Server verwirft ihn mit Hinweis.
 */
export async function startRepeat(controller, client, { loggedIn = false } = {}) {
    if (!loggedIn || !client?.repeatPositions) return controller.state;
    controller.dispatch({ type: 'repeat', patch: { enabled: true } });
    await loadRepeatPositions(controller, client);
    const ref = controller.state.config.repeatOf;
    if (controller.state.repeat.enabled && ref && !ref.lineItemId && !chosenEntry(controller.state)) {
        await checkRepeatInput(controller, client, repeatLabel(ref), { fromLink: true });
    }
    return controller.state;
}
