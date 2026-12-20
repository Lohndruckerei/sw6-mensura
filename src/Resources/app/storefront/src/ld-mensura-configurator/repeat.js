/**
 * „Gleiche Einstellungen wie Best.-Nr. …“ (N3, docs/INTEGRATION.md 1 „repeatOf“): Bezug auf eine Position einer
 * früheren Bestellung desselben angemeldeten Kunden. Die Produktion (Opus) übernimmt deren Druck- und Farbeinstellungen.
 * Seit 20.12.2026 (F-5, Entscheidung des Benutzers) übernimmt der Konfigurator bei Auswahl bzw. Eingabe von Hand auch
 * Format, Material, Motive, Stückzahl und Optionen (samt freier Eingabe) aus dem Listeneintrag und schickt
 * `filesReused: true` (Druckdaten übernehmen), bis der Kunde das abwählt. Geprüft wird immer serverseitig.
 *
 * Ohne DOM (in Node testbar): Eingabe lesen, Liste laden (GET /ld-mensura/repeat/positions), Eingabe von Hand prüfen.
 * Die Ergebnisse gehen als Aktionen an den Controller: `repeatOf` (Konfiguration) und `repeat` (nur Anzeige).
 */
import { findValue, getGroup, isAvailable, materialById, materialByTechnicalName } from './state.js';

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
    // Druckdaten der früheren Position übernehmen (F-5); nur echtes true zählt
    const files = value.filesReused === true ? { filesReused: true } : {};
    if (!orderNumber || !Number.isInteger(position) || position < 1) return lineItemId ? { lineItemId, ...files } : null;
    return lineItemId ? { orderNumber, position, lineItemId, ...files } : { orderNumber, position, ...files };
}

/** Bezug für den Body von calculate/cart/add (configuration.repeatOf) */
export function repeatOfConfiguration(ref) {
    const n = normalizeRepeatOf(ref);
    if (!n) return null;
    const out = { source: 'configurator' };
    if (n.lineItemId) out.lineItemId = n.lineItemId;
    if (n.orderNumber) { out.orderNumber = n.orderNumber; out.position = n.position; }
    if (n.filesReused) out.filesReused = true;
    return out;
}

/** Gleicher Bezug? (über lineItemId, sonst Bestellnummer + Position) */
export function sameRepeat(a, b) {
    if (!a || !b) return false;
    if (a.lineItemId && b.lineItemId) return a.lineItemId === b.lineItemId;
    return String(a.orderNumber) === String(b.orderNumber) && Number(a.position) === Number(b.position);
}

const positiveInt = (v) => (Number.isInteger(v) && v >= 1 ? v : null);

/**
 * Einstellungen eines Listeneintrags (repeat-positions.schema.json) für die aktuelle Konfiguration (F-5).
 * Material über id, sonst über den technischen Namen (key); Optionen nur, wenn Gruppe und Wert beim aktuellen Produkt
 * vorhanden und für das Material erlaubt sind. Lieferzeit, Referenz, Teilung und Bohrungen bleiben wie gewählt.
 * Rückgabe `{ config, skipped }`: `config` für die Aktion `restore`, `skipped` = Texte dessen, was es hier nicht gibt.
 */
export function repeatAdoption(state, entry) {
    const { data, config } = state;
    const skipped = [];
    const found = materialById(data, entry?.material?.id) || (entry?.material?.key ? materialByTechnicalName(data, entry.material.key) : null);
    if (!found && entry?.material?.name) skipped.push(entry.material.name);
    const material = found || materialById(data, config.materialId);
    const width = positiveInt(entry?.format?.width);
    const height = positiveInt(entry?.format?.height);
    const options = {};
    const inputs = {};
    for (const o of Array.isArray(entry?.options) ? entry.options : []) {
        const group = o?.group ? getGroup(data, o.group) : null;
        if (group?.type === 'delivery') continue; // Lieferzeit wählt der Kunde neu
        const value = group && o.value ? findValue(group, o.value) : null;
        if (!value || !isAvailable(value, material)) {
            const text = [o?.groupName, o?.valueName].filter(Boolean).join(': ');
            if (text) skipped.push(text);
            continue;
        }
        options[group.technicalName] = value.technicalName;
        if (typeof o.input === 'string' && o.input !== '') inputs[group.technicalName] = o.input;
    }
    return {
        config: {
            materialId: material?.id ?? config.materialId,
            format: width && height ? { width, height } : { ...config.format },
            motifs: positiveInt(entry?.motifs) ?? config.motifs,
            perMotif: positiveInt(entry?.perMotif) ?? config.perMotif,
            options,
            inputs: { ...(config.inputs || {}), ...inputs },
            deliveryValue: config.deliveryValue,
            reference: config.reference,
            repeatOf: { lineItemId: entry.lineItemId, orderNumber: entry.orderNumber, position: entry.position, filesReused: true },
        },
        skipped,
    };
}

/** Listeneintrag übernehmen: alle Einstellungen (restore) und Bezug mit Druckdaten; Anzeige merkt sich Weggelassenes */
function adoptEntry(controller, entry) {
    const { config, skipped } = repeatAdoption(controller.state, entry);
    controller.dispatch({ type: 'repeat', patch: { details: entry, message: null, input: '', skipped, say: 'set' } }, { render: false });
    return controller.dispatch({ type: 'restore', config });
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
        skipped: [], // bei der Übernahme weggelassen (gibt es bei diesem Produkt nicht), nur Anzeige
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
        controller.dispatch({ type: 'repeat', patch: { checking: false } }, { render: false });
        if (fromLink) {
            // Link (rp=): Der Link bringt seine eigene Konfiguration mit – nur Bezug und Anzeige, nichts überschreiben
            controller.dispatch({ type: 'repeat', patch: { message: null, details: hit, input: '', skipped: [], say: 'set' } }, { render: false });
            controller.dispatch({ type: 'repeatOf', value: { orderNumber: hit.orderNumber ?? ref.orderNumber, position: hit.position ?? ref.position } });
        } else {
            // Eingabe von Hand: alles übernehmen (F-5); Bezug über Nummer + Position, der Server ermittelt die Position
            const { config, skipped } = repeatAdoption(controller.state, hit);
            config.repeatOf = { orderNumber: hit.orderNumber ?? ref.orderNumber, position: hit.position ?? ref.position, filesReused: true };
            controller.dispatch({ type: 'repeat', patch: { message: null, details: hit, input: '', skipped, say: 'set' } }, { render: false });
            controller.dispatch({ type: 'restore', config });
        }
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
        controller.dispatch({ type: 'repeat', patch: { details: null, message: null, skipped: [], say: 'cleared' } }, { render: false });
        return controller.dispatch({ type: 'repeatOf', value: null });
    }
    const entry = (controller.state.repeat.positions || []).find((p) => p.lineItemId === lineItemId)
        || (controller.state.repeat.details?.lineItemId === lineItemId ? controller.state.repeat.details : null);
    if (!entry) return controller.state;
    // dieselbe Position erneut gewählt (z. B. Eintrag „__ref“): nichts überschreiben
    if (sameRepeat(controller.state.config.repeatOf, entry)) return controller.state;
    return adoptEntry(controller, entry);
}

/** „Druckdaten dieser Position verwenden“ an- bzw. abwählen (filesReused) */
export function setRepeatFiles(controller, on) {
    const ref = controller.state.config.repeatOf;
    if (!ref) return controller.state;
    return controller.dispatch({ type: 'repeatOf', value: { ...ref, filesReused: Boolean(on) } });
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
