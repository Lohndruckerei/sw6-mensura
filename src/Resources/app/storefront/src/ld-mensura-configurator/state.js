/**
 * Gemeinsames Zustandsmodell beider Konfigurator-Varianten (kompakt und geführt).
 *
 * Rein funktional und ohne DOM: `apply(state, action)` liefert einen neuen Zustand.
 * Preise werden hier NIE berechnet – sie kommen ausschließlich aus der Store-API (`calculate`).
 * Lokal geprüft werden nur Dinge, die für sofortige Rückmeldung nötig sind (Formatgrenzen, sichtbare Gruppen);
 * maßgeblich ist immer das Ergebnis des Backends (docs/contract, KONZEPT 3.7).
 */

import { initialRepeatUi, normalizeRepeatOf, parseRepeatInput, repeatHashValue, repeatOfConfiguration } from './repeat.js';

const groupCache = new WeakMap();

export function groupMap(data) {
    if (!groupCache.has(data)) groupCache.set(data, new Map(data.groups.map((g) => [g.technicalName, g])));
    return groupCache.get(data);
}

export const getGroup = (data, name) => groupMap(data).get(name);
export const materialById = (data, id) => data.materials.find((m) => m.id === id) || null;
export const materialByTechnicalName = (data, name) => data.materials.find((m) => m.technicalName === name) || null;
export const deliveryGroup = (data) => data.groups.find((g) => g.type === 'delivery' && g.mode !== 'hidden') || null;

export function isAvailable(value, material) {
    const only = value.availableForMaterials;
    return !only || only.length === 0 || (material && only.includes(material.technicalName));
}

export function allowedValues(group, material) {
    return group ? group.values.filter((v) => isAvailable(v, material)) : [];
}

export function findValue(group, technicalName) {
    return group?.values.find((v) => v.technicalName === technicalName) || null;
}

/**
 * Standardwert einer Gruppe – Regel: immer den günstigsten Fall vorauswählen. Welcher Wert am günstigsten ist, weiß nur
 * das Backend (priceHint ist reine Anzeige), daher: Vorbelegung des Materials (`materials[].defaults`), sonst die
 * allgemeine Vorbelegung (`defaults.options`), sonst der erste erlaubte Wert. Nicht verpflichtende Gruppen ohne
 * Vorbelegung bleiben leer (ohne Option ist am günstigsten). Gruppen mit `preselect: false` werden nie vorbelegt:
 * Der Kunde muss selbst wählen (Fehler `option.choose`, bis dahin kein Preis).
 */
export function defaultValue(data, groupName, material) {
    const group = getGroup(data, groupName);
    if (group?.preselect === false) return null;
    const allowed = allowedValues(group, material);
    const isAllowed = (value) => value && allowed.some((v) => v.technicalName === value);
    const perMaterial = material?.defaults?.[groupName];
    if (isAllowed(perMaterial)) return perMaterial;
    const preset = data.defaults?.options?.[groupName];
    if (isAllowed(preset)) return preset;
    if (!group?.required) return null;
    return allowed[0]?.technicalName ?? null;
}

/* ---------- bedingt sichtbare Gruppen (visibleWhen, z. B. „oversize“ = Teilung) ---------- */

/** Gruppen mit visibleWhen – sie erscheinen nur, wenn calculate sie in activeGroups meldet (Modul Teilung). */
export const conditionalGroupNames = (data) => data.groups.filter((g) => g.visibleWhen).map((g) => g.technicalName);

/**
 * Ist eine bedingte Gruppe gerade aktiv? Der Zustand führt die Liste `conditionalGroups` (aus dem letzten Ergebnis,
 * anfangs aus ausdrücklich übergebenen Werten); eine Konfiguration ohne diese Liste (Anfrage, Beispielfall) zählt
 * eine bedingte Gruppe als aktiv, wenn sie einen Wert hat.
 */
function conditionalActive(config, name) {
    return Array.isArray(config.conditionalGroups) ? config.conditionalGroups.includes(name) : Boolean(config.options?.[name]);
}

/**
 * Start-Set eines Materials: das Set seiner Kalkulation (`materials[].calculation.optionSet`, wie die Engine). Fehlt das
 * Feld (ältere Antworten), gilt `startSet` des Konfigurators; ein ausdrückliches null heißt: kein Start-Set.
 */
export function startSetOf(data, material) {
    const calc = material?.calculation;
    if (calc && Object.prototype.hasOwnProperty.call(calc, 'optionSet')) return calc.optionSet || null;
    return data.startSet || null;
}

/**
 * Aktive Gruppen in Reihenfolge: Set der Kalkulation des Materials → Set des Materials → Folge-Sets der gewählten
 * Werte (rekursiv). Enthält auch Gruppen mit mode=hidden (deren Wert gehört in die Konfiguration), nicht aber die
 * Lieferzeit-Gruppe.
 */
export function activeGroupNames(data, config) {
    const material = materialById(data, config.materialId);
    const queue = [];
    const start = startSetOf(data, material);
    if (start) queue.push(start);
    if (material?.optionSet) queue.push(material.optionSet);
    const seenSets = new Set();
    const names = [];
    while (queue.length) {
        const set = queue.shift();
        if (!set || seenSets.has(set)) continue;
        seenSets.add(set);
        for (const name of data.sets?.[set] || []) {
            const group = getGroup(data, name);
            if (!group || group.type === 'delivery' || names.includes(name)) continue;
            if (group.visibleWhen && !conditionalActive(config, name)) continue;
            names.push(name);
            const chosen = config.options?.[name] ?? defaultValue(data, name, material);
            const follow = findValue(group, chosen)?.optionSet;
            if (follow) queue.push(follow);
        }
    }
    return names;
}

/** Sichtbare Gruppen (ohne mode=hidden). Format-Gruppen stehen im Abschnitt Endformat, nicht bei den Optionen. */
export function visibleGroups(data, state) {
    const local = activeGroupNames(data, state.config);
    let names = local;
    if (isFresh(state) && Array.isArray(state.result?.activeGroups)) {
        // maßgeblich ist die Liste des Backends; eine Gruppe, zu der ein Fehler gemeldet ist (z. B. option.choose),
        // bleibt aber immer sichtbar – sonst könnte der Kunde sie nicht wählen
        const backend = state.result.activeGroups;
        const errored = new Set((state.result.errors || []).map((e) => String(e.field || '').replace(/^(options|inputs)\./, '')));
        names = [...local.filter((n) => backend.includes(n) || errored.has(n)), ...backend.filter((n) => !local.includes(n))];
    }
    return names.map((n) => getGroup(data, n)).filter((g) => g && g.mode !== 'hidden' && g.type !== 'delivery');
}

export const optionGroups = (data, state) => visibleGroups(data, state).filter((g) => g.type !== 'format');
export const formatGroup = (data, state) => visibleGroups(data, state).find((g) => g.type === 'format') || null;

/**
 * Optionen nach einem Wechsel (Material oder Wert mit Folge-Set) an die neuen aktiven Gruppen anpassen.
 * Regeln (KONZEPT 3.7): gemeinsame Gruppen behalten ihren Wert, solange erlaubt; wegfallende Gruppen werden gemerkt
 * und bei Rückkehr wiederhergestellt; sonst gilt der Standardwert. Liefert die Änderungen für die Hinweis-Box.
 */
export function syncOptions(data, prevConfig, nextConfig, memory = {}) {
    const material = materialById(data, nextConfig.materialId);
    const before = activeGroupNames(data, prevConfig);
    const options = { ...nextConfig.options };
    const mem = { ...memory };
    const changes = [];
    for (let round = 0; round < 8; round++) {
        const after = activeGroupNames(data, { ...nextConfig, options });
        let changed = false;
        for (const name of after) {
            const group = getGroup(data, name);
            const allowed = allowedValues(group, material);
            const current = options[name];
            if (current && allowed.some((v) => v.technicalName === current)) continue;
            if (!current && mem[name] && allowed.some((v) => v.technicalName === mem[name])) {
                options[name] = mem[name];
                delete mem[name];
                changes.push({ code: 'option.restored', group: name, to: options[name] });
                changed = true;
                continue;
            }
            const def = defaultValue(data, name, material);
            if (current) changes.push({ code: 'option.reset', group: name, from: current, to: def });
            else if (!before.includes(name) && group.mode !== 'hidden') changes.push({ code: 'option.added', group: name });
            if (def) options[name] = def;
            else delete options[name];
            if (current || def) changed = true;
        }
        for (const name of Object.keys(options)) {
            if (after.includes(name)) continue;
            const value = options[name];
            mem[name] = value;
            const prevMaterial = materialById(data, prevConfig.materialId);
            if (value && value !== defaultValue(data, name, prevMaterial)) changes.push({ code: 'option.removed', group: name, from: value });
            delete options[name];
            changed = true;
        }
        if (!changed) break;
    }
    return { options, memory: mem, changes };
}

/** Formatgrenzen und Mengengrenzen des Materials – sofortige Rückmeldung; das Backend prüft dasselbe. */
export function localErrors(data, config, analysis = null) {
    const material = materialById(data, config.materialId);
    const l = material?.limits || {};
    const errors = [];
    const check = (dim, value, min, max) => {
        if (min != null && value < min) errors.push({ code: `format.${dim}_min`, field: `format.${dim}`, fix: { [`format.${dim}`]: min }, limit: min, local: true });
        if (max != null && value > max) errors.push({ code: `format.${dim}_max`, field: `format.${dim}`, fix: { [`format.${dim}`]: max }, limit: max, local: true });
    };
    check('width', config.format.width, l.widthMin, l.widthMax);
    check('height', config.format.height, l.heightMin, l.heightMax);
    if (l.maxMotifs != null && config.motifs > l.maxMotifs) errors.push({ code: 'quantity.motifs_max', field: 'motifs', fix: { motifs: l.maxMotifs }, limit: l.maxMotifs, local: true });
    if (l.maxQuantity != null && config.motifs * config.perMotif > l.maxQuantity) {
        errors.push({ code: 'quantity.max', field: 'perMotif', fix: { perMotif: Math.max(1, Math.floor(l.maxQuantity / config.motifs)) }, limit: l.maxQuantity, local: true });
    }
    // Pflichtgruppe ohne Wert (Gruppe ohne Vorauswahl): der Kunde muss wählen – wie Backend-Fehler option.choose
    const active = activeGroupNames(data, config);
    for (const name of active) {
        const group = getGroup(data, name);
        if (group?.required && group.mode !== 'hidden' && !config.options?.[name]) errors.push({ code: 'option.choose', field: `options.${name}`, group: name, local: true });
    }
    return [...errors, ...inputErrors(data, config, active), ...holeErrors(data, config, analysis)];
}

/* ---------- Farbfelder und freie Eingabe (Vertrag „Farbfelder und freie Eingabe – swatches, input“) ---------- */

/** Darstellung als Farbfelder (`displayType: swatches`); sonst verhält sich die Gruppe wie eine Auswahlliste */
export const isSwatchGroup = (group) => group?.displayType === 'swatches' && group.type !== 'format' && group.type !== 'delivery';

/** Höchstlänge einer Eingabe im Zustand (Schutz; maßgeblich ist `input.maxLength` bzw. das Backend) */
const INPUT_HARD_MAX = 1000;

/**
 * Eingabefeld zum gewählten Wert einer Gruppe: `values[].input` mit Beschriftung (ohne = Name des Werts), sonst null.
 * Nur Gruppen vom Typ standard (der Server liefert `input` ohnehin nur dort).
 */
export function inputSpec(data, config, name) {
    const group = getGroup(data, name);
    if (!group || (group.type && group.type !== 'standard')) return null;
    const value = findValue(group, config.options?.[name]);
    const spec = value?.input;
    if (!spec || typeof spec !== 'object') return null;
    return { ...spec, label: spec.label || value.name, group, value };
}

/** Text so, wie ihn das Backend nimmt: Leerzeichen am Rand entfernt */
export const cleanInput = (text) => String(text ?? '').trim();

/**
 * Prüfung wie im Backend (sofortige Rückmeldung): leer bei Pflicht → option.input_required; Steuerzeichen, zu lang
 * (Zeichen, nicht Bytes) oder unpassend zu `pattern` (ganzer Text) → option.input_invalid; sonst null.
 */
export function inputProblem(spec, text) {
    if (!text) return spec?.required ? 'option.input_required' : null;
    // eslint-disable-next-line no-control-regex
    if (/[\u0000-\u001f\u007f]/.test(text)) return 'option.input_invalid';
    if (Number.isInteger(spec?.maxLength) && [...text].length > spec.maxLength) return 'option.input_invalid';
    if (spec?.pattern) {
        let re = null;
        try { re = new RegExp(`^(?:${spec.pattern})$`); } catch (e) { re = null; /* unbekanntes Muster: das Backend entscheidet */ }
        if (re && !re.test(text)) return 'option.input_invalid';
    }
    return null;
}

/** Eingaben für configuration.inputs: nur zu aktiven Gruppen, deren gewählter Wert `input` hat, ohne leere; sonst null */
export function inputsInput(data, config, active = activeGroupNames(data, config)) {
    const out = {};
    for (const name of active) {
        if (!inputSpec(data, config, name)) continue;
        const text = cleanInput(config.inputs?.[name]);
        if (text) out[name] = text;
    }
    return Object.keys(out).length ? out : null;
}

/** Fehler zu den Eingaben (wie Backend: field `inputs.<gruppe>`) */
export function inputErrors(data, config, active = activeGroupNames(data, config)) {
    const errors = [];
    for (const name of active) {
        const spec = inputSpec(data, config, name);
        if (!spec || spec.group.mode === 'hidden') continue;
        const code = inputProblem(spec, cleanInput(config.inputs?.[name]));
        if (code) errors.push({ code, field: `inputs.${name}`, group: name, label: spec.label, valueName: spec.value.name, maxLength: Number.isInteger(spec.maxLength) ? spec.maxLength : null, local: true });
    }
    return errors;
}

/** Eingaben aus Link, Wiederbestellen oder Teil-Konfiguration: nur Texte, gekürzt */
function normalizeInputs(inputs) {
    if (!inputs || typeof inputs !== 'object' || Array.isArray(inputs)) return {};
    return Object.fromEntries(Object.entries(inputs).filter(([k, v]) => k && (typeof v === 'string' || typeof v === 'number')).map(([k, v]) => [k, String(v).slice(0, INPUT_HARD_MAX)]));
}

/* ---------- Bohrungen (I8, Vertrag docs/contract/README.md „Bohrungen“) ---------- */

/**
 * Vorgaben laut Vertrag, falls die Gruppe keine eigenen `holes`-Einstellungen mitbringt: Schraubengröße mit Lochmaß
 * nach ISO 273 mittel (I8-12 a, Runde 14), gebohrt wird `mm`. Im Shop kommen Liste und Texte vom Server.
 */
export const HOLE_DEFAULTS = Object.freeze({
    diameters: [['M4', 4.5], ['M5', 5.5], ['M6', 6.6], ['M8', 9], ['M10', 11]].map(([screw, mm]) => ({ mm, label: `für ${screw} (Ø ${String(mm).replace('.', ',')} mm)` })),
    defaultDiameterMm: 5.5, minDiameterMm: 4, freeDiameter: true, edgeMm: 10, edgeMinFactor: 2, evenCount: { min: 2, max: 40 },
});
export const HOLE_PATTERNS = ['none', 'corners', 'even', 'top', 'bottom', 'contour'];
/** Bohrungen je Stück bei fester Lage */
const FIXED_HOLES = { none: 0, corners: 4, top: 2, bottom: 2 };

const posNum = (v) => { const n = Number(v); return v !== '' && v != null && Number.isFinite(n) && n > 0 ? n : null; };
const posInt = (v) => { const n = posNum(v); return n != null && Number.isInteger(n) ? n : null; };

/**
 * Gewählte Bohrungs-Lage: aktive Gruppe vom Typ holes, gewählter Wert und Einstellungen; null ohne solche Gruppe.
 * `pattern` null = alter Wert ohne holePattern (z. B. „bohrung: ja“), rechnet wie bisher ohne Eingaben.
 */
export function holeChoice(data, config, active = activeGroupNames(data, config)) {
    for (const name of active) {
        const group = getGroup(data, name);
        if (group?.type !== 'holes') continue;
        const value = findValue(group, config.options?.[name]);
        const pattern = HOLE_PATTERNS.includes(value?.holePattern) ? value.holePattern : null;
        const settings = { ...HOLE_DEFAULTS, ...(group.holes || {}) };
        if (!Array.isArray(settings.diameters) || !settings.diameters.length) settings.diameters = HOLE_DEFAULTS.diameters;
        return { group, value, pattern, settings };
    }
    return null;
}

/**
 * Bohrungen je Stück, soweit bekannt: feste Lage (holeCount bzw. 4/2), Eingabe bei even/manual, Zahl aus der Datei
 * bei contour/auto (`analysis` von LdProba); null = unbekannt.
 */
export function holeCountOf(choice, input = {}, analysis = null) {
    if (!choice?.pattern) return null;
    const { pattern, value } = choice;
    if (pattern in FIXED_HOLES) return Number.isInteger(value?.holeCount) ? value.holeCount : FIXED_HOLES[pattern];
    if (pattern === 'contour' && input.source !== 'manual') return posInt(analysis?.count);
    return posInt(input.count);
}

/**
 * Randabstand, mit dem gerechnet wird: Eingabe des Kunden, sonst max(Vorgabe, edgeMinFactor × Durchmesser)
 * (Vertrag 51d8865: wächst ohne Eingabe mit dem Durchmesser, damit z. B. Ø 8 nicht sofort hole.edge_min auslöst).
 */
export function effectiveEdgeMm(settings, diameterMm, input = {}) {
    const own = posNum(input.edgeMm);
    if (own != null) return own;
    return Math.max(settings.edgeMm, Math.round(settings.edgeMinFactor * diameterMm * 10) / 10);
}

/** Angaben für configuration.holes – nur bei einer Lage mit Bohrungen (nicht none, nicht alte Werte); edgeMm nur bei Eingabe */
export function holesInput(data, config, analysis = null, active = activeGroupNames(data, config)) {
    const choice = holeChoice(data, config, active);
    if (!choice?.pattern || choice.pattern === 'none') return null;
    const input = config.holes || {};
    const { pattern, settings } = choice;
    const out = {};
    if (pattern === 'contour') out.source = input.source === 'manual' ? 'manual' : 'auto';
    if (pattern === 'even' || pattern === 'contour') {
        const count = holeCountOf(choice, input, analysis);
        if (count != null) out.count = count;
    }
    out.diameterMm = posNum(input.diameterMm) ?? settings.defaultDiameterMm;
    // Randabstand nur, wenn der Kunde ihn eingibt – sonst rechnet das Backend mit max(Vorgabe, Faktor × Ø)
    if (pattern !== 'contour' && posNum(input.edgeMm) != null) out.edgeMm = posNum(input.edgeMm);
    return out;
}

/** Eingaben zu Bohrungen übernehmen: Anzahl ganzzahlig, Maße als Zahl, leer = Vorgabe (entfernt) */
function normalizeHolesPatch(current, patch) {
    const next = { ...(current || {}) };
    for (const [key, raw] of Object.entries(patch || {})) {
        if (key === 'source') next.source = raw === 'manual' ? 'manual' : 'auto';
        else if (key === 'customDiameter') { if (raw) next.customDiameter = true; else delete next.customDiameter; }
        else if (key === 'count') { const n = Math.round(Number(raw)); if (raw === '' || raw == null || !Number.isFinite(n) || n < 1) delete next.count; else next.count = Math.min(999, n); }
        else if (key === 'diameterMm' || key === 'edgeMm') {
            const n = Math.round(Number(raw) * 10) / 10;
            if (raw === '' || raw == null || !Number.isFinite(n) || n <= 0) delete next[key]; else next[key] = Math.min(1000, n);
        }
    }
    return next;
}

/** Feld zu den Bohrungs-Codes (Backend liefert ggf. kein `field`) */
export const HOLE_FIELDS = {
    'hole.count_required': 'holes.count', 'hole.count_range': 'holes.count', 'hole.diameter_min': 'holes.diameterMm',
    'hole.edge_min': 'holes.edgeMm', 'hole.edge_too_large': 'holes.edgeMm',
};
export const holeField = (e) => (String(e?.field || '').startsWith('holes') ? e.field : HOLE_FIELDS[e?.code] || null);

/** Sofortige Prüfung der Bohrungs-Eingaben wie im Vertrag (Backend prüft dasselbe; Datei-Fragen nur dort) */
export function holeErrors(data, config, analysis = null) {
    const choice = holeChoice(data, config);
    const input = holesInput(data, config, analysis);
    if (!choice || !input) return [];
    const { pattern, settings } = choice;
    const errors = [];
    const push = (code, field, extra = {}) => errors.push({ code, field, local: true, ...extra });
    const manualCount = pattern === 'even' || (pattern === 'contour' && input.source === 'manual');
    if (manualCount && input.count == null) push('hole.count_required', 'holes.count');
    const range = settings.evenCount || {};
    if (pattern === 'even' && input.count != null && ((range.min != null && input.count < range.min) || (range.max != null && input.count > range.max))) {
        const fix = input.count < (range.min ?? 0) ? range.min : range.max;
        push('hole.count_range', 'holes.count', { min: range.min, max: range.max, fix: { 'holes.count': fix } });
    }
    const d = input.diameterMm;
    const listed = settings.diameters.some((x) => x.mm === d);
    if (d < settings.minDiameterMm || (!listed && !settings.freeDiameter)) push('hole.diameter_min', 'holes.diameterMm', { limit: settings.minDiameterMm, fix: { 'holes.diameterMm': settings.defaultDiameterMm } });
    if (pattern !== 'contour') {
        // edge_min nur bei eigener Eingabe; ohne Eingabe wächst der Rand mit dem Durchmesser
        const minEdge = Math.round(settings.edgeMinFactor * d * 10) / 10;
        const edge = effectiveEdgeMm(settings, d, config.holes || {});
        const { width, height } = config.format;
        if (input.edgeMm != null && input.edgeMm < minEdge) push('hole.edge_min', 'holes.edgeMm', { limit: minEdge, fix: { 'holes.edgeMm': minEdge } });
        else if (2 * edge >= width || (pattern === 'top' || pattern === 'bottom' ? edge >= height : 2 * edge >= height)) push('hole.edge_too_large', 'holes.edgeMm');
    }
    return errors;
}

/** Konfiguration, wie sie an die Store-API geht (configuration.schema.json). */
export function toConfiguration(state) {
    const { data, config } = state;
    const active = activeGroupNames(data, config);
    const options = {};
    for (const name of active) if (config.options[name]) options[name] = config.options[name];
    const out = {
        schema: 1,
        productId: data.productId,
        materialId: config.materialId,
        format: { width: config.format.width, height: config.format.height },
        motifs: config.motifs,
        perMotif: config.perMotif,
        options,
    };
    // Festformat: Die Engine erwartet format.formatValueId (Vertragsvorschlag: optionale id an Format-Werten).
    // Ohne id bleibt nur options[<Format-Gruppe>].
    for (const name of active) {
        const group = getGroup(data, name);
        if (group?.type !== 'format') continue;
        const value = findValue(group, config.options[name]);
        if (value?.id) out.format.formatValueId = value.id;
    }
    if (config.deliveryValue) out.deliveryValue = config.deliveryValue;
    if (config.reference) out.reference = config.reference;
    const panelization = panelizationInput(data, config, active);
    if (panelization) out.panelization = panelization;
    const holes = holesInput(data, config, state.holeAnalysis, active);
    if (holes) out.holes = holes;
    // freie Eingabe zum gewählten Wert (Sonderfarbe …); ändert nie den Preis, wird aber serverseitig geprüft
    const inputs = inputsInput(data, config, active);
    if (inputs) out.inputs = inputs;
    // „Gleiche Einstellungen wie Best.-Nr. …“ (N3): Bezug samt filesReused; die Einstellungen selbst übernimmt repeat.js (F-5)
    const repeatOf = repeatOfConfiguration(config.repeatOf);
    if (repeatOf) out.repeatOf = repeatOf;
    return out;
}

/* ---------- Modul Teilung: Eingaben des Kunden ---------- */

/** Art der Teilung aus dem gewählten Wert der aktiven bedingten Gruppe (auto/custom/individual), sonst null. */
export function panelModeOf(data, config, active = activeGroupNames(data, config)) {
    for (const name of active) {
        const group = getGroup(data, name);
        if (group?.visibleWhen !== 'oversize') continue;
        const value = findValue(group, config.options?.[name]);
        return value ? value.panelMode || 'auto' : 'auto';
    }
    return null;
}

/**
 * Teilungs-Angaben für die Anfrage – nur, wenn eine Oversize-Gruppe aktiv ist, und normalisiert wie im Backend:
 * Richtung (Standard auto; nicht bei individueller Teilung), Bahnen nur bei Kundenwunsch, Überlappung (Eingabe oder
 * Vorgabe des Materials), Kommentar nur, wenn nicht leer.
 */
export function panelizationInput(data, config, active = activeGroupNames(data, config)) {
    const mode = panelModeOf(data, config, active);
    if (!mode) return null;
    const input = config.panelization || {};
    const material = materialById(data, config.materialId);
    const out = {};
    if (mode !== 'individual') out.direction = ['auto', 'vertical', 'horizontal'].includes(input.direction) ? input.direction : 'auto';
    if (mode === 'custom' && Number.isInteger(input.panels)) out.panels = Math.min(50, Math.max(1, input.panels));
    const overlap = Number.isInteger(input.overlap) ? input.overlap : material?.panelization?.overlap;
    if (Number.isInteger(overlap)) out.overlap = Math.min(500, Math.max(0, overlap));
    const comment = typeof input.comment === 'string' ? input.comment.trim().slice(0, 1000) : '';
    if (comment) out.comment = comment;
    return out;
}

/** Teilungs-Infos des letzten Ergebnisses (auch während neu gerechnet wird), sonst null. */
export const panelizationInfo = (state) => state.result?.panelization || null;

/** Stabiler Schlüssel einer Konfiguration (Objekt-Schlüssel sortiert) – erkennt, ob ein Ergebnis zur Auswahl passt. */
export function configKey(configuration) {
    const sort = (v) => (Array.isArray(v) ? v.map(sort) : v && typeof v === 'object' ? Object.fromEntries(Object.keys(v).sort().map((k) => [k, sort(v[k])])) : v);
    return JSON.stringify(sort(configuration));
}

export const isFresh = (state) => Boolean(state.result) && state.resultKey === configKey(toConfiguration(state));

/** Alle Fehler zur aktuellen Auswahl: vom Backend, solange das Ergebnis frisch ist, sonst die lokale Grenzprüfung. */
export function allErrors(state) {
    if (isFresh(state)) return state.result.errors || [];
    return localErrors(state.data, state.config, state.holeAnalysis);
}

/**
 * Fehler zum Anzeigen: wie allErrors, aber ohne die Meldungen zum Feld, in dem der Kunde gerade tippt (`state.editing`,
 * z. B. „format.width“) – Grenzwert-Meldung und Fix-Knopf erst nach dem Verlassen des Feldes.
 */
export function currentErrors(state) {
    const errors = allErrors(state);
    return state.editing ? errors.filter((e) => e.field !== state.editing) : errors;
}

/** Feldname im DOM (data-lm-field) → Pfad in Konfiguration und Fehlern (`field`) */
export const FIELD_PATHS = {
    width: 'format.width', height: 'format.height', motifs: 'motifs', perMotif: 'perMotif', reference: 'reference',
    panelPanels: 'panelization.panels', panelOverlap: 'panelization.overlap', panelComment: 'panelization.comment',
    holeCount: 'holes.count', holeDiameter: 'holes.diameterMm', holeEdge: 'holes.edgeMm',
};

/** Pfad zu einem Feld; die freie Eingabe hängt an ihrer Gruppe (data-lm-group) → „inputs.<gruppe>“ */
export const fieldPathOf = (field, group = null) => FIELD_PATHS[field] || (field === 'optionInput' && group ? `inputs.${group}` : null);

export const currentHints = (state) => (isFresh(state) ? state.result.hints || [] : []);

export function canOrder(state) {
    return isFresh(state) && state.result.valid === true && Boolean(state.result.price) && !state.pending;
}

const clampInt = (v, min = 1) => {
    const n = Math.round(Number(v));
    return Number.isFinite(n) && n >= min ? n : min;
};

/** Vorbelegungen ohne Gruppen mit preselect: false */
function presetsOnly(data, presets) {
    return Object.fromEntries(Object.entries(presets || {}).filter(([name]) => getGroup(data, name)?.preselect !== false));
}

function initialConfig(data, partial) {
    const d = data.defaults;
    const materialId = partial?.materialId && materialById(data, partial.materialId) ? partial.materialId : d.materialId;
    return {
        materialId,
        format: { width: clampInt(partial?.format?.width ?? d.format.width), height: clampInt(partial?.format?.height ?? d.format.height) },
        motifs: clampInt(partial?.motifs ?? d.motifs),
        perMotif: clampInt(partial?.perMotif ?? d.perMotif),
        // allgemeine Vorbelegung → günstigste Werte des Materials → eigene Auswahl (Link, Wiederbestellen);
        // Gruppen ohne Vorauswahl (preselect false) nie aus Vorbelegungen füllen
        options: { ...presetsOnly(data, d.options), ...presetsOnly(data, materialById(data, materialId)?.defaults), ...(partial?.options || {}) },
        deliveryValue: partial?.deliveryValue ?? d.deliveryValue ?? null,
        reference: partial?.reference ?? '',
        // bedingte Gruppen nur, wenn ausdrücklich übergeben (Link, Wiederbestellen); danach entscheidet calculate
        conditionalGroups: conditionalGroupNames(data).filter((n) => partial?.options?.[n]),
        panelization: partial?.panelization ? { ...partial.panelization } : {},
        holes: partial?.holes ? normalizeHolesPatch({}, partial.holes) : {},
        // freie Eingaben je Gruppe (Text wie getippt; bleibt beim Wechsel des Werts für die Rückkehr erhalten)
        inputs: normalizeInputs(partial?.inputs),
        // Bezug auf eine frühere Position (N3); Prüfung beim Server
        repeatOf: normalizeRepeatOf(partial?.repeatOf),
    };
}

/* ---------- Darstellungen (Vertrag: layout, materials[].layout; KONZEPT 3c) ---------- */

/** kompakt, geführt, einfach (seit 04.12.2026), Kacheln (seit 07.12.2026); weitere können dazukommen, Unbekanntes gilt als kompakt */
export const LAYOUTS = ['compact', 'guided', 'simple', 'tiles'];
export const normalizeLayout = (value) => (LAYOUTS.includes(value) ? value : 'compact');

/** eigene Darstellung des Materials oder null (= Produktprofil bzw. Plugin-Einstellung: data.profileLayout, fehlt es, data.layout) */
export function materialLayout(data, materialId) {
    const value = materialById(data, materialId)?.layout;
    return value == null || value === '' ? null : normalizeLayout(value);
}

/** Standard-Darstellung für ein Material: Material vor Produktprofil vor Plugin-Einstellung */
// data.layout enthält schon das Startmaterial; für Materialien ohne eigene Darstellung gilt profileLayout (Vertrag 04.12.2026)
export const standardLayout = (data, materialId) => materialLayout(data, materialId) ?? normalizeLayout(data.profileLayout ?? data.layout);

/**
 * Neuer Zustand aus den Konfigurator-Daten (GET …/configurator), optional mit einer Teil-Konfiguration
 * (z. B. aus dem URL-Hash) und einer gewünschten Darstellung.
 * `layoutChosen`: Die Darstellung hat der Kunde selbst gewählt (Umschalter, Link, gemerkte Wahl) bzw. die Testzuteilung
 * vorgegeben – dann wechselt sie beim Materialwechsel nicht mit. Ohne Angabe gilt eine übergebene Darstellung als gewählt.
 */
export function createState(data, { initial = null, layout = null, step = null, layoutForced = false, layoutChosen = Boolean(layout) } = {}) {
    const config = initialConfig(data, initial);
    const synced = syncOptions(data, config, config, {});
    config.options = synced.options;
    const dg = deliveryGroup(data);
    if (dg && !findValue(dg, config.deliveryValue)) config.deliveryValue = defaultValue(data, dg.technicalName, materialById(data, config.materialId)) || dg.values[0]?.technicalName || null;
    if (!dg) config.deliveryValue = initial?.deliveryValue ?? data.defaults.deliveryValue ?? null;
    const standard = standardLayout(data, config.materialId);
    const wanted = LAYOUTS.includes(layout) && (layoutChosen || layoutForced) ? layout : null;
    // layoutForced: Testzuteilung (layout-test.js) gilt auch, wenn der Kunde selbst nicht umschalten darf
    const use = wanted && (layoutForced || data.allowLayoutSwitch || wanted === standard);
    return {
        data,
        layout: use ? wanted : standard,
        layoutChosen: Boolean(use),
        // Kacheln beginnen mit den Maßen (Vertrag „Kacheln“: Maße zuerst), die anderen mit dem Material
        step: normalizeStep(step) || ((use ? wanted : standard) === 'tiles' ? 'format' : 'material'),
        gross: false,
        // Kacheln: Liste oder Karten (null = nach Breite: am Handy Liste); gemerkt im Gerät (mount.js), nur Anzeige
        tilesView: null,
        config,
        memory: synced.memory,
        changes: [],
        changeContext: null,
        result: null,
        resultKey: null,
        pending: false,
        netError: false,
        // Feld, in dem gerade getippt wird (Pfad wie „format.width“), sonst null – nur Anzeige
        editing: null,
        // Wahlfeld „Gleiche Einstellungen wie …“ (repeat.js): Liste, Eingabe von Hand, Meldung – nur Anzeige
        repeat: initialRepeatUi(),
        // Suche in Farbfeldern je Gruppe – nur Anzeige
        swatchSearch: {},
    };
}

/** Wert unter einem Pfad wie „format.height“ oder „perMotif“ setzen (für `fix`-Vorschläge des Backends). */
function setPath(config, path, value) {
    const next = { ...config, format: { ...config.format }, options: { ...config.options } };
    const parts = path.split('.');
    if (parts[0] === 'format' && parts.length === 2) next.format[parts[1]] = clampInt(value);
    else if (parts[0] === 'options' && parts.length === 2) next.options[parts[1]] = String(value);
    else if (parts[0] === 'motifs' || parts[0] === 'perMotif') next[parts[0]] = clampInt(value);
    else if (parts[0] === 'deliveryValue') next.deliveryValue = String(value);
    else if (parts[0] === 'materialId') next.materialId = String(value);
    else if (parts[0] === 'panelization' && parts.length === 2) next.panelization = normalizePanelPatch({ ...config.panelization }, { [parts[1]]: value });
    else if (parts[0] === 'holes' && parts.length === 2) next.holes = normalizeHolesPatch(config.holes, { [parts[1]]: value });
    else if (parts[0] === 'inputs' && parts.length === 2) next.inputs = { ...(config.inputs || {}), [parts[1]]: String(value ?? '').slice(0, INPUT_HARD_MAX) };
    return next;
}

/** Eingaben zur Teilung übernehmen: Zahlen als ganze Zahlen, leere Zahl = Vorgabe (entfernt) */
function normalizePanelPatch(current, patch) {
    const next = { ...current };
    for (const [key, raw] of Object.entries(patch || {})) {
        if (key === 'panels' || key === 'overlap') {
            const n = Math.round(Number(raw));
            if (raw === '' || raw == null || !Number.isFinite(n)) delete next[key];
            else next[key] = key === 'panels' ? Math.min(50, Math.max(1, n)) : Math.min(500, Math.max(0, n));
        } else if (key === 'direction') {
            next.direction = ['auto', 'vertical', 'horizontal'].includes(raw) ? raw : 'auto';
        } else if (key === 'comment') {
            next.comment = String(raw ?? '').slice(0, 1000);
        }
    }
    return next;
}

function withFormatGroup(data, state, config) {
    // Bei freier Eingabe: Festformat-Gruppe auf einen passenden Wert bzw. „frei“ (Wert ohne Maße) stellen
    const group = formatGroup(data, { ...state, config, result: null });
    if (!group) return config;
    const match = group.values.find((v) => v.width === config.format.width && v.height === config.format.height)
        || group.values.find((v) => v.width == null && v.height == null);
    return match ? { ...config, options: { ...config.options, [group.technicalName]: match.technicalName } } : config;
}

/** Aktionen, die die Konfiguration ändern (→ neue Preisberechnung). */
export const CONFIG_ACTIONS = new Set(['material', 'format', 'rotate', 'motifs', 'perMotif', 'option', 'delivery', 'matrix', 'fix', 'restore', 'reference', 'panelization', 'holes', 'holeAnalysis', 'repeatOf', 'input']);

export function apply(state, action) {
    const { data } = state;
    switch (action.type) {
        case 'material': {
            const material = materialById(data, action.id);
            if (!material || material.id === state.config.materialId) return state;
            const next = { ...state.config, materialId: material.id };
            const synced = syncOptions(data, state.config, next, state.memory);
            const changes = [...synced.changes];
            for (const err of localErrors(data, next)) if (err.code.startsWith('format.')) changes.push({ code: 'format.check', error: err });
            return {
                ...state,
                // Darstellung wechselt mit dem Material (materials[].layout), außer der Kunde hat selbst umgeschaltet
                layout: state.layoutChosen ? state.layout : standardLayout(data, material.id),
                config: { ...next, options: synced.options },
                memory: synced.memory,
                changes,
                changeContext: { material: material.id, previous: state.config.materialId },
            };
        }
        case 'format': {
            const format = { ...state.config.format };
            if (action.width != null) format.width = clampInt(action.width);
            if (action.height != null) format.height = clampInt(action.height);
            return { ...state, config: withFormatGroup(data, state, { ...state.config, format }) };
        }
        case 'formatValue': {
            // Festformat aus einer Gruppe vom Typ „format“ oder einer Schnellwahl {width, height}
            const group = action.group ? getGroup(data, action.group) : null;
            const value = group ? findValue(group, action.value) : null;
            const width = value?.width ?? action.width;
            const height = value?.height ?? action.height;
            let config = { ...state.config };
            if (group && value) config.options = { ...config.options, [group.technicalName]: value.technicalName };
            if (width && height) config.format = { width: clampInt(width), height: clampInt(height) };
            else if (!group) return state;
            if (!value) config = withFormatGroup(data, state, config);
            return { ...state, config };
        }
        case 'rotate': {
            const material = materialById(data, state.config.materialId);
            if (material?.limits?.allowRotation === false) return state;
            const { width, height } = state.config.format;
            return { ...state, config: withFormatGroup(data, state, { ...state.config, format: { width: height, height: width } }) };
        }
        case 'motifs':
        case 'perMotif':
            return { ...state, config: { ...state.config, [action.type]: clampInt(action.value) } };
        case 'option': {
            const group = getGroup(data, action.group);
            if (!group) return state;
            const material = materialById(data, state.config.materialId);
            const value = action.value ? findValue(group, action.value) : null;
            if (action.value && (!value || !isAvailable(value, material))) return state;
            const options = { ...state.config.options };
            if (value) options[group.technicalName] = value.technicalName;
            else if (!group.required) delete options[group.technicalName];
            const next = { ...state.config, options };
            const synced = syncOptions(data, state.config, next, state.memory);
            const changes = synced.changes.filter((c) => c.group !== group.technicalName);
            return {
                ...state,
                config: { ...next, options: synced.options },
                memory: synced.memory,
                changes: changes.length ? changes : state.changes,
                changeContext: changes.length ? { group: group.technicalName } : state.changeContext,
            };
        }
        case 'delivery': {
            const dg = deliveryGroup(data);
            if (dg && !findValue(dg, action.value)) return state;
            return { ...state, config: { ...state.config, deliveryValue: action.value } };
        }
        case 'matrix': {
            // Klick in die Preismatrix wählt Menge (Stück je Motiv) und Lieferzeit zugleich
            const next = { ...state.config, perMotif: clampInt(action.quantity) };
            if (action.delivery) next.deliveryValue = action.delivery;
            return { ...state, config: next };
        }
        case 'fix': {
            let config = state.config;
            for (const [path, value] of Object.entries(action.fix || {})) config = setPath(config, path, value);
            const stillOpen = state.changes.filter((c) => !(c.code === 'format.check' && Object.keys(action.fix || {}).includes(c.error.field)));
            return { ...state, config: withFormatGroup(data, state, config), changes: stillOpen };
        }
        case 'reference':
            return { ...state, config: { ...state.config, reference: String(action.value || '').slice(0, 255) } };
        case 'input': {
            // freie Eingabe zum gewählten Wert (z. B. Farbnummer bei Sonderfarbe); Preis bleibt gleich, Prüfung beim Server
            if (!getGroup(data, action.group)) return state;
            return { ...state, config: { ...state.config, inputs: { ...(state.config.inputs || {}), [action.group]: String(action.value ?? '').slice(0, INPUT_HARD_MAX) } } };
        }
        case 'repeatOf':
            // Bezug auf eine frühere Position setzen bzw. entfernen (null); die Übernahme der Einstellungen macht repeat.js per restore
            return { ...state, config: { ...state.config, repeatOf: normalizeRepeatOf(action.value) } };
        case 'repeat':
            // Anzeige des Wahlfelds (Liste, Eingabe, Meldung); ändert die Konfiguration nicht
            return { ...state, repeat: { ...(state.repeat || initialRepeatUi()), ...(action.patch || {}) } };
        case 'panelization':
            // Eingaben zur Teilung (Richtung, Bahnen, Überlappung, Kommentar); wirksam nur bei Übergröße
            return { ...state, config: { ...state.config, panelization: normalizePanelPatch(state.config.panelization, action.patch) } };
        case 'holes':
            // Eingaben zu Bohrungen (Anzahl, automatisch/selbst, Durchmesser, Randabstand); wirksam nur bei passender Lage
            return { ...state, config: { ...state.config, holes: normalizeHolesPatch(state.config.holes, action.patch) } };
        case 'holeAnalysis':
            // Zählung der Bohrkontur aus der Druckdatei (LdProba, ldProba:analysis); null = Datei entfernt
            return { ...state, holeAnalysis: action.value || null };
        case 'preview':
            // Vorschau-Schalter „Bahnen anzeigen“ / „Lineal anzeigen“ (nur Anzeige)
            return { ...state, preview: { ...(state.preview || {}), [action.key]: Boolean(action.value) } };
        case 'adoptFormat':
            // Rückfrage „Format aus Datei übernehmen?“ (adopt-format.js); nur Anzeige, null = keine
            return { ...state, adoptFormat: action.value || null };
        case 'artwork':
            // Vorschau der Druckdatei von LdProba (artwork.js); null = entfernt → Skizze. Nur Anzeige, rechnet nicht.
            return { ...state, artwork: action.value || null };
        case 'restore': {
            // komplette Auswahl übernehmen (URL-Hash, Wiederbestellen); unbekannte Werte normalisiert das Backend
            const chosen = Boolean(action.layout) || Boolean(state.layoutChosen);
            const fresh = createState(data, { initial: action.config, layout: action.layout || (chosen ? state.layout : null), layoutChosen: chosen, step: action.step || state.step });
            return { ...fresh, gross: state.gross, swatchSearch: state.swatchSearch || {}, artwork: state.artwork || null, holeAnalysis: state.holeAnalysis || null, repeat: state.repeat || fresh.repeat, adoptFormat: state.adoptFormat || null };
        }
        case 'layout': {
            if (!LAYOUTS.includes(action.value)) return state;
            if (!data.allowLayoutSwitch && action.value !== standardLayout(data, state.config.materialId)) return state;
            return { ...state, layout: action.value, layoutChosen: true };
        }
        case 'step':
            return { ...state, step: normalizeStep(action.key) };
        case 'gross':
            return { ...state, gross: Boolean(action.value) };
        case 'swatchSearch':
            // Suche in den Farbfeldern (nur Anzeige)
            return { ...state, swatchSearch: { ...(state.swatchSearch || {}), [action.group]: String(action.value ?? '').slice(0, 100) } };
        case 'tilesView':
            return { ...state, tilesView: TILES_VIEWS.includes(action.value) ? action.value : null };
        case 'editing':
            // Tippen beginnt (Pfad) bzw. Feld verlassen/Enter (null); ändert die Konfiguration nicht
            return (state.editing || null) === (action.field || null) ? state : { ...state, editing: action.field || null };
        case 'dismissNotice':
            return { ...state, changes: [], changeContext: null };
        case 'pending':
            return { ...state, pending: true, netError: false };
        case 'netError':
            return { ...state, pending: false, netError: true };
        case 'result': {
            const result = action.result;
            if (!result || result.apiVersion !== 1) return { ...state, pending: false, netError: true };
            // normalisierte Werte des Backends übernehmen (ersetzte Optionen, Lieferzeit) – Format und Menge nie still ändern
            const normalized = result.configuration || {};
            const config = {
                ...state.config,
                options: normalized.options ? { ...normalized.options } : state.config.options,
                deliveryValue: normalized.deliveryValue ?? state.config.deliveryValue,
                // bedingte Gruppen (Teilung) gelten genau so, wie das Backend sie meldet
                conditionalGroups: Array.isArray(result.activeGroups)
                    ? conditionalGroupNames(state.data).filter((n) => result.activeGroups.includes(n))
                    : state.config.conditionalGroups,
                // normalisierte Teilungs-Angaben übernehmen; ohne Teilung bleiben die Eingaben für später erhalten
                panelization: normalized.panelization ? { ...state.config.panelization, ...normalized.panelization } : state.config.panelization,
            };
            // Hinweise des Backends zu entfallenen/ersetzten Optionen in die Hinweis-Box, wenn lokal nicht schon gemeldet
            const changes = [...state.changes];
            for (const hint of result.hints || []) {
                if (!/^option\./.test(hint.code)) continue;
                const group = (hint.field || '').replace(/^options\./, '');
                // option.replaced (M27-1 a): gewünschter und genommener Wert für einen Text ohne message
                const extra = hint.code === 'option.replaced' ? { from: hint.requested ?? null, to: hint.taken ?? null } : {};
                if (!changes.some((c) => c.group === group || c.message === hint.message)) changes.push({ code: hint.code, group, message: hint.message, backend: true, ...extra });
            }
            // resultAt: Zeitpunkt der Antwort nach der Uhr des Browsers – nur für die verstrichene Zeit (Restzeit, F3)
            const next = { ...state, config, changes, result, resultAt: typeof action.at === 'number' ? action.at : null, pending: false, netError: false };
            next.resultKey = configKey(toConfiguration(next));
            return next;
        }
        default:
            return state;
    }
}

/* ---------- Geführte Darstellung: Schritte ---------- */

/** früherer Schlüssel „quantity“ (Menge & Lieferzeit) = heute der Schritt „delivery“ (alte Links/Hashes) */
export const normalizeStep = (key) => (key === 'quantity' ? 'delivery' : key);

/** Darstellung „einfach“: Material → Format & Menge → Optionen → fertig (Preis & Warenkorb). Schritte der geführten
 * Darstellung werden zugeordnet, damit ein Wechsel zwischen den Darstellungen an derselben Stelle weitergeht. */
export const SIMPLE_STEPS = ['material', 'format', 'options', 'done'];
export function simpleStep(key) {
    const k = normalizeStep(key);
    if (SIMPLE_STEPS.includes(k)) return k;
    if (typeof k === 'string' && (k.startsWith('group:') || k === 'delivery')) return 'options';
    if (k === 'finish') return 'done';
    return 'material';
}

/**
 * Schritte (Reiter): Material · Format & Stückzahl · je sichtbare Optionsgruppe ein Reiter · Lieferzeit.
 * Die Stückzahl gehört zum Format: daraus ergibt sich früh die Gesamtfläche (Breite × Höhe × Stück), auf der die
 * folgenden Optionen rechnen. steps[].key „quantity“ aus den Konfigurator-Daten steht für den Lieferzeit-Schritt.
 * Labels für Format und Lieferzeit kommen aus den Storefront-Snippets (Inhalt der Schritte ist hier festgelegt).
 */
export function guidedSteps(data, state) {
    const labels = Object.fromEntries((data.steps || []).map((s) => [s.key, s.label]));
    const order = (data.steps || []).map((s) => normalizeStep(s.key)).filter((k) => ['material', 'format', 'options', 'delivery'].includes(k));
    if (!order.includes('material')) order.unshift('material');
    if (!order.includes('format')) order.splice(order.indexOf('material') + 1, 0, 'format');
    if (!order.includes('delivery')) order.push('delivery');
    if (!order.includes('options')) order.splice(order.indexOf('delivery'), 0, 'options');
    const steps = [];
    for (const key of order) {
        if (key === 'material') steps.push({ key, kind: key, label: labels.material || null });
        else if (key === 'format' || key === 'delivery') steps.push({ key, kind: key, label: null });
        else for (const g of optionGroups(data, state)) steps.push({ key: `group:${g.technicalName}`, kind: 'group', group: g.technicalName, label: g.name });
    }
    return steps;
}

/* ---------- Darstellung „Kacheln“: Schritte (Vertrag „Kacheln“ – tiles, Führung nur im Frontend) ---------- */

/** Liste oder Karten (Umschalter in der Darstellung Kacheln) */
export const TILES_VIEWS = ['list', 'cards'];

/**
 * Hat die Gruppe nur eine Möglichkeit? Dann wird sie nicht gefragt, sondern nur als Zeile gezeigt (automatisch gewählt):
 * feste Wahl, oder genau ein erlaubter Wert ohne zusätzliches „keine“.
 */
export function tilesAutoGroup(data, state, g) {
    if (!g) return false;
    if (g.mode === 'fixed') return true;
    const material = materialById(data, state.config.materialId);
    const values = allowedValues(g, material);
    // ein einziger Wert mit freier Eingabe muss gefragt werden (Textfeld)
    if (values.length !== 1 || g.type === 'holes' || values[0].input) return false;
    return Boolean(g.required) || Boolean(defaultValue(data, g.technicalName, material));
}

/**
 * Schritte der Kacheln: Maße zuerst, dann Material, je sichtbare Optionsgruppe eine Frage, Lieferzeit, Zusammenfassung.
 * `auto` = nur eine Möglichkeit (Zeile ohne Frage, wird beim Weitergehen übersprungen).
 */
export function tilesSteps(data, state) {
    const steps = [{ key: 'format', kind: 'format' }];
    if (data.materials.length) steps.push({ key: 'material', kind: 'material', auto: data.materials.length === 1 });
    for (const g of optionGroups(data, state)) steps.push({ key: `group:${g.technicalName}`, kind: 'group', group: g.technicalName, auto: tilesAutoGroup(data, state, g) });
    const dg = deliveryGroup(data);
    if (dg) steps.push({ key: 'delivery', kind: 'delivery', auto: tilesAutoGroup(data, state, dg) });
    steps.push({ key: 'done', kind: 'done' });
    return steps;
}

/** aktueller Schritt der Kacheln; unbekannte bzw. automatische Schritte (alte Links, Wechsel der Darstellung) → nächste Frage */
export function tilesCurrent(data, state) {
    const steps = tilesSteps(data, state);
    const key = normalizeStep(state.step);
    let i = steps.findIndex((s) => s.key === key);
    if (i < 0) i = key === 'options' ? steps.findIndex((s) => s.kind === 'group') : (key === 'finish' ? steps.length - 1 : 0);
    if (i < 0) i = 0;
    while (steps[i].auto && i < steps.length - 1) i++;
    return { steps, index: i, step: steps[i] };
}

/** nächste Frage nach dem aktuellen Schritt (automatische überspringen), am Ende „done“ */
export function tilesNextKey(data, state) {
    const { steps, index } = tilesCurrent(data, state);
    for (let i = index + 1; i < steps.length; i++) if (!steps[i].auto) return steps[i].key;
    return 'done';
}

export function currentStep(data, state) {
    const steps = guidedSteps(data, state);
    return steps.find((s) => s.key === normalizeStep(state.step)) || steps[0];
}

export function nextStepKey(data, state) {
    const steps = guidedSteps(data, state);
    const i = steps.findIndex((s) => s.key === normalizeStep(state.step));
    return steps[Math.min(steps.length - 1, Math.max(0, i) + 1)].key;
}

/* ---------- URL-Hash: Konfiguration teilen und wiederherstellen ---------- */

const HASH_PREFIX = '#lm?';

export function encodeHash(state) {
    const { data, config } = state;
    const material = materialById(data, config.materialId);
    const p = new URLSearchParams();
    p.set('m', material ? material.technicalName : config.materialId);
    p.set('w', config.format.width);
    p.set('h', config.format.height);
    p.set('mo', config.motifs);
    p.set('pm', config.perMotif);
    for (const name of activeGroupNames(data, config)) if (config.options[name]) p.set(`o.${name}`, config.options[name]);
    if (config.deliveryValue) p.set('d', config.deliveryValue);
    // Teilung (ohne Kommentar – Freitext gehört nicht in den Link)
    const pan = panelizationInput(data, config);
    if (pan?.direction && pan.direction !== 'auto') p.set('pd', pan.direction);
    if (pan?.panels) p.set('pn', pan.panels);
    // Überlappung nur, wenn sie von der Vorgabe des Materials abweicht
    if (pan && Number.isInteger(pan.overlap) && pan.overlap !== materialById(data, config.materialId)?.panelization?.overlap) p.set('po', pan.overlap);
    // Bohrungen: nur Abweichungen von der Vorgabe (Anzahl, Quelle, Durchmesser, Randabstand)
    const holes = holesInput(data, config, null);
    if (holes) {
        const st = holeChoice(data, config).settings;
        if (config.holes?.count && holes.source !== 'auto') p.set('hc', config.holes.count);
        if (holes.source === 'manual') p.set('hs', 'manual');
        if (holes.diameterMm !== st.defaultDiameterMm) p.set('hd', holes.diameterMm);
        if (holes.edgeMm != null) p.set('he', holes.edgeMm);
    }
    // v= bei Abweichung vom Standard und bei ausdrücklicher Wahl (Link, Umschalter): sonst schlägt nach dem Neuladen eine
    // gemerkte andere Wahl den Link, weil v= beim Zurückschreiben verloren ging (Shop-Test 05.12.)
    if (state.layoutChosen || state.layout !== standardLayout(data, config.materialId)) p.set('v', state.layout);
    if (state.layout === 'guided' && state.step && state.step !== 'material') p.set('s', state.step);
    if (state.layout === 'tiles' && state.step && state.step !== 'format') p.set('s', state.step);
    // „Gleiche Einstellungen wie …“: rp=<Best.-Nr.>-<Pos.> (N3); die Prüfung macht der Server
    const rp = repeatHashValue(config.repeatOf);
    if (rp) p.set('rp', rp);
    // freie Eingaben (kurz, z. B. Farbnummer): ohne sie ließe sich Bearbeiten/Wiederbestellen nicht bestellen
    for (const [name, text] of Object.entries(inputsInput(data, config) || {})) p.set(`i.${name}`, text);
    return HASH_PREFIX + p.toString();
}

/** Liefert {config, layout, step} oder null, wenn der Hash nicht von Mensura stammt. */
export function decodeHash(data, hash) {
    if (!hash || !hash.startsWith(HASH_PREFIX)) return null;
    const p = new URLSearchParams(hash.slice(HASH_PREFIX.length));
    const material = materialByTechnicalName(data, p.get('m')) || materialById(data, p.get('m'));
    const int = (k) => (p.has(k) && /^\d+$/.test(p.get(k)) ? Number(p.get(k)) : undefined);
    const options = {};
    for (const [k, v] of p.entries()) if (k.startsWith('o.') && v) options[k.slice(2)] = v;
    const inputs = {};
    for (const [k, v] of p.entries()) if (k.startsWith('i.') && k.length > 2 && v) inputs[k.slice(2)] = v;
    const config = {
        materialId: material?.id,
        format: { width: int('w'), height: int('h') },
        motifs: int('mo'),
        perMotif: int('pm'),
        options, // fehlende Gruppen füllt initialConfig (Vorbelegung des Materials, sonst allgemein)
        deliveryValue: p.get('d') || undefined,
        panelization: Object.fromEntries([
            ['direction', ['vertical', 'horizontal'].includes(p.get('pd')) ? p.get('pd') : undefined],
            ['panels', int('pn')],
            ['overlap', int('po')],
        ].filter(([, v]) => v !== undefined)),
        holes: Object.fromEntries([
            ['count', int('hc')],
            ['source', p.get('hs') === 'manual' ? 'manual' : undefined],
            ['diameterMm', /^\d+(\.\d+)?$/.test(p.get('hd') || '') ? Number(p.get('hd')) : undefined],
            ['edgeMm', /^\d+(\.\d+)?$/.test(p.get('he') || '') ? Number(p.get('he')) : undefined],
        ].filter(([, v]) => v !== undefined)),
        // rp=10362-1 (auch „10362 - 1“): Bezug vorbelegen; ungültig = kein Bezug
        repeatOf: parseRepeatInput(p.get('rp')) || undefined,
        inputs,
    };
    // li=<Positions-ID>: „Konfiguration ändern“ aus dem Warenkorb (Änderungsmodus); nur 32 hex, sonst kein Bezug
    const li = /^[0-9a-f]{32}$/.test(p.get('li') || '') ? p.get('li') : null;
    return { config, layout: p.get('v') || null, step: p.get('s') || null, editLineItemId: li };
}
