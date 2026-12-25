/**
 * Darstellung beider Varianten als HTML-Zeichenkette (ohne DOM, daher in Node testbar).
 * Bedienelemente tragen data-lm-* Attribute; das JS-Plugin übersetzt Ereignisse daran in Aktionen.
 *
 * Kompakt (Vorbild Comdatek): eine Seite, Abschnitte 1 Material · 2 Format & Auflage · 3 Druck & Weiterverarbeitung.
 * Geführt (Vorbild flyeralarm): Reiter je Schritt, Kacheln, Preismatrix Menge × Lieferzeit.
 * Kacheln (Bedienprinzip Probo, Vertrag „Kacheln“ – tiles): Maße zuerst, eine Frage je Schritt, Preis je Kachel.
 * Rechts in beiden: Preis (nur aus der Store-API), „Ihr Produkt“, Vorschau mit Schnittmarken.
 */

import {
    allErrors, allowedValues, canOrder, cleanInput, currentErrors, currentHints, currentStep, defaultValue, deliveryGroup, findValue, formatGroup, getGroup,
    guidedSteps, inputSpec, isFresh, isSwatchGroup, LAYOUTS, materialById, optionGroups, SIMPLE_STEPS, simpleStep, tilesCurrent,
} from './state.js';
import { closedRanges, cutoffStatus, deadlineStatus, esc } from './util.js';
import { materialPictogram, nonePictogram, pictogramFor } from './pictograms.js';
import { isPanelGroup, maxSizeHint, panelizationFields, panelPreviewSvg, previewToggles } from './render-panelization.js';
import { holeMarksSvg, holesFields, sketchHoles } from './render-holes.js';
import { repeatField, repeatFieldShown } from './render-repeat.js';
import { chosenEntry, repeatLabel } from './repeat.js';

/* ---------- kleine Bausteine ---------- */

/**
 * Stabile Kennung für jedes fokussierbare Element ohne id: mount.js/redraw.js finden darüber den Fokus nach dem
 * Neuzeichnen wieder. `fallback` = id/Kennung, auf die der Fokus fällt, wenn das Element danach fehlt.
 */
export const focusKey = (key, fallback = null) => ` data-lm-focus-key="${esc(key)}"${fallback ? ` data-lm-focus-fallback="${esc(fallback)}"` : ''}`;

/**
 * Hilfesymbol: bleibt ein span mit role="button" (ein echter button wäre im <label for> nicht erlaubt), per Tab
 * erreichbar; Enter/Leertaste blendet den Hilfetext ein/aus, Escape aus (mount.js).
 */
export function helpIcon(ctx, text, id) {
    if (!text) return '';
    // Darstellung „einfach“: nur Platzhalter; liftInfos() macht daraus „i“-Knopf neben dem Label und ausklappbaren Text
    if (ctx.simpleInfos) { ctx.simpleInfos.set(id, text); return `<!--lm-info:${id}-->`; }
    return `<span class="lm-help" tabindex="0" role="button"${focusKey(`help:${id}`)} aria-label="${esc(ctx.t('help.label'))}: ${esc(text)}" aria-describedby="${id}">?<span class="lm-help__tip" role="tooltip" id="${id}">${esc(text)}</span></span>`;
}
const help = helpIcon;

/** Konfigurationspfad (Fehler-`field`) → id des Eingabefelds, als Ablageort für den Fokus */
const FIELD_IDS = { 'format.width': 'width', 'format.height': 'height', motifs: 'motifs', perMotif: 'perMotif', 'panelization.panels': 'ppan', 'panelization.overlap': 'pover', 'panelization.comment': 'pcom', 'holes.count': 'hcount', 'holes.diameterMm': 'hdia', 'holes.edgeMm': 'hedge', reference: 'reference', repeatOf: 'rp', deliveryValue: 'delivery', materialId: 'material' };
export const fieldIdForPath = (ctx, path) => {
    const p = String(path || '');
    if (FIELD_IDS[p]) return `${ctx.uid}-${FIELD_IDS[p]}`;
    if (p.startsWith('options.')) return `${ctx.uid}-g-${p.slice(8)}`;
    if (p.startsWith('inputs.')) return `${ctx.uid}-in-${p.slice(7)}`;
    return null;
};

const badges = (list) => (list && list.length ? `<span class="lm-badges">${list.map((b) => `<span class="lm-badge badge rounded-pill text-bg-light border">${esc(b)}</span>`).join('')}</span>` : '');

function fieldId(ctx, name) {
    return `${ctx.uid}-${name}`;
}

function errorText(ctx, state, err) {
    if (err.message && !err.local) return err.message;
    const material = materialById(state.data, state.config.materialId);
    const map = {
        'format.width_min': 'error.widthMin', 'format.width_max': 'error.widthMax',
        'format.height_min': 'error.heightMin', 'format.height_max': 'error.heightMax',
        'quantity.motifs_max': 'error.motifsMax', 'quantity.max': 'error.quantityMax',
    };
    const holeKeys = {
        'hole.count_required': 'error.holeCountRequired', 'hole.count_range': 'error.holeCountRange', 'hole.diameter_min': 'error.holeDiameterMin',
        'hole.edge_min': 'error.holeEdgeMin', 'hole.edge_too_large': 'error.holeEdgeTooLarge',
    };
    if (holeKeys[err.code]) {
        const num = (v) => (v == null ? '' : ctx.fmt.num(v, 1));
        return ctx.t(holeKeys[err.code], { min: num(err.min), max: num(err.max), limit: num(err.limit) });
    }
    // freie Eingabe (Vertrag „Farbfelder und freie Eingabe“): Text wie im Backend „Sonderfarbe: Bitte „Farbnummer“ angeben“
    if (err.code === 'option.input_required' || err.code === 'option.input_invalid') {
        const name = err.group || String(err.field || '').replace(/^inputs\./, '');
        const spec = inputSpec(state.data, state.config, name);
        const vars = { value: err.valueName || spec?.value?.name || '', label: err.label || spec?.label || '', max: err.maxLength ?? spec?.maxLength ?? '' };
        if (err.code === 'option.input_required') return ctx.t('error.inputRequired', vars);
        return ctx.t(Number.isInteger(vars.max) ? 'error.inputInvalidMax' : 'error.inputInvalid', vars);
    }
    if (err.code === 'option.choose') {
        const name = err.group || String(err.field || '').replace(/^options\./, '');
        return ctx.t('error.choose', { group: getGroup(state.data, name)?.name || name });
    }
    const key = map[err.code];
    if (key) return ctx.t(key, { material: material?.name || '', limit: ctx.fmt.int(err.limit) });
    return err.message || err.code;
}

/**
 * Fix-Knopf zu einer Meldung. `fallback` = Ablageort für den Fokus, wenn der Knopf nach dem Klick verschwindet
 * (sonst das Feld zu `err.field`). Mindestformat einer Option (`option.format_min`, Vertrag „Mindestformat je Option“):
 * „Format auf 150 × 150 mm setzen“ bzw. „Höhe auf 150 mm setzen“ – gesetzt werden nur die Maße aus `fix`.
 */
function fixButton(ctx, err, place = 'field', fallback = null) {
    if (!err.fix || typeof err.fix !== 'object') return '';
    const entries = Object.entries(err.fix);
    if (!entries.length) return '';
    const [path, value] = entries[0];
    const fw = err.fix['format.width'];
    const fh = err.fix['format.height'];
    let label;
    if (entries.length === 2 && fw != null && fh != null) label = ctx.t('fix.formatBoth', { width: ctx.fmt.int(fw), height: ctx.fmt.int(fh) });
    else if (entries.length === 1 && err.code === 'option.format_min' && (fw != null || fh != null)) label = ctx.t(fw != null ? 'fix.width' : 'fix.height', { value: ctx.fmt.int(fw ?? fh) });
    else if (entries.length === 1 && path.startsWith('format.')) label = ctx.t('fix.format', { value: ctx.fmt.int(value) });
    else if (entries.length === 1 && (path === 'motifs' || path === 'perMotif')) label = ctx.t('fix.quantity', { value: ctx.fmt.int(value) });
    else if (entries.length === 1 && path === 'panelization.panels') label = ctx.t('fix.panels', { value: ctx.fmt.int(value) });
    else if (entries.length === 1 && path === 'holes.count') label = ctx.t('fix.quantity', { value: ctx.fmt.int(value) });
    else if (entries.length === 1 && path.startsWith('holes.')) label = ctx.t('fix.format', { value: ctx.fmt.num(value, 1) });
    else label = ctx.t('fix.generic');
    // verschwindet nach dem Klick (Fehler behoben) → Fokus aufs zugehörige Feld
    return `<button${focusKey(`fix:${place}:${err.code || ''}:${Object.keys(err.fix).join(',')}`, fallback || fieldIdForPath(ctx, err.field || entries[0][0]))} type="button" class="lm-fix btn btn-sm btn-outline-primary" data-lm-action="fix" data-lm-fix="${esc(JSON.stringify(err.fix))}">${esc(label)}</button>`;
}

function errorsFor(state, field) {
    return currentErrors(state).filter((e) => e.field === field || (field === 'format' && (e.field || '').startsWith('format')));
}

/**
 * Meldungsliste. Ohne role="alert": Der Konfigurator wird bei jeder Änderung neu gezeichnet, ein Alarm-Bereich würde
 * dabei jedes Mal neu vorgelesen. Angesagt wird zentral über die feste Live-Region in mount.js (announcementFor);
 * am Feld hängt die Liste per aria-describedby (`id`).
 */
function messageList(ctx, state, list, cls, place = 'field', id = null, fallback = null) {
    if (!list.length) return '';
    return `<ul class="lm-msgs ${cls} ${cls === 'lm-msgs--error' ? 'invalid-feedback d-block' : 'form-text'}"${id ? ` id="${id}"` : ''}>${list.map((e) => `<li data-lm-code="${esc(e.code)}"><span>${esc(errorText(ctx, state, e))}</span> ${fixButton(ctx, e, place, fallback)}</li>`).join('')}</ul>`;
}

/**
 * Hinweis `option.replaced` (M27-1 a) an der Gruppe: Der Server hat einen gewünschten Wert, den das Produkt nicht
 * anbietet, ersetzt. In allen Darstellungen direkt an der Gruppe, solange das Ergebnis frisch ist; dauerhaft steht er
 * zusätzlich in der Hinweis-Box (renderNotice), bis der Kunde sie schließt.
 */
export function replacedText(ctx, state, h) {
    if (h.message) return h.message;
    const name = String(h.field || h.group || '').replace(/^options\./, '');
    const g = getGroup(state.data, name);
    const vName = (v) => findValue(g, v)?.name || v || '';
    const req = h.requested ?? h.from;
    const taken = h.taken ?? h.to;
    return taken
        ? ctx.t('notice.replaced', { group: g?.name || name, requested: vName(req), taken: vName(taken) })
        : ctx.t('notice.replacedNone', { group: g?.name || name, requested: vName(req) });
}
export function replacedHints(ctx, state, groupName) {
    const list = currentHints(state).filter((h) => h.code === 'option.replaced' && h.field === `options.${groupName}`);
    if (!list.length) return '';
    return `<ul class="lm-msgs lm-msgs--hint lm-msgs--replaced form-text" data-lm-replaced="${esc(groupName)}">${list.map((h) => `<li data-lm-code="option.replaced">${esc(replacedText(ctx, state, h))}</li>`).join('')}</ul>`;
}

/** aria-describedby/aria-invalid für ein Feld mit Meldungsliste `msgId` */
const describedBy = (msgId, bad) => ` aria-describedby="${msgId}"${bad ? ' aria-invalid="true"' : ''}`;

/**
 * Text für die Live-Region (Screenreader): Preis bzw. Grund, warum es keinen gibt – nur aus frischen Ergebnissen,
 * nicht während des Tippens (Meldungen zum Feld kommen erst nach dem Verlassen). null = nichts Neues ansagen.
 */
export function announcementFor(ctx, state) {
    if (state.netError) return ctx.t('price.netError');
    if (!isFresh(state) || state.pending) return null;
    const errs = currentErrors(state);
    if (errs.length) return ctx.t('a11y.blocked', { reason: errorText(ctx, state, errs[0]), count: errs.length });
    const price = state.result?.price;
    if (!price || !state.result.valid) return null;
    const factor = state.gross && price.totalGross != null ? price.totalGross / price.total : 1;
    return ctx.t('a11y.price', { price: ctx.fmt.money(price.total * factor), mode: ctx.t(state.gross ? 'price.grossShort' : 'price.netShort'), quantity: ctx.fmt.int(price.quantity) });
}

/** Anzeige-Schalter aus den Konfigurator-Daten (display, Vertrag); fehlt einer = anzeigen */
export const shows = (state, key) => state.data.display?.[key] !== false;

/** Aufpreis-Hinweis eines Werts – abschaltbar global (display.showPriceHints) und je Gruppe (showPriceHint), damit der Gesamtpreis im Fokus steht */
export function priceHintOf(state, group, value) {
    if (!value?.priceHint || !shows(state, 'showPriceHints') || group?.showPriceHint === false) return null;
    return value.priceHint;
}

/**
 * Mindestformat eines Werts (`values[].minFormat`, Vertrag „Mindestformat je Option“) als kurzer Text:
 * „ab 150 × 150 mm“, mit nur einem Maß „ab 150 mm Höhe“ bzw. „ab 150 mm Breite“; ohne Grenze null.
 * Nur Anzeige – geprüft wird serverseitig (Fehler option.format_min).
 */
export function minFormatText(ctx, value) {
    const mf = value?.minFormat;
    if (!mf || typeof mf !== 'object') return null;
    const w = Number(mf.width) > 0 ? ctx.fmt.int(mf.width) : null;
    const h = Number(mf.height) > 0 ? ctx.fmt.int(mf.height) : null;
    if (w && h) return ctx.t('option.minBoth', { width: w, height: h });
    if (w) return ctx.t('option.minWidth', { width: w });
    if (h) return ctx.t('option.minHeight', { height: h });
    return null;
}

/** Fokus-Ablage für Fix-Knöpfe an einer Kachelgruppe (geführt, Kacheln): die Kachel des gewählten Werts */
const groupTileFallback = (ctx, state, g) => (isSwatchGroup(g) && g.mode !== 'fixed'
    ? `${fieldId(ctx, `sw-${g.technicalName}`)}-${String(state.config.options[g.technicalName] || 'none').replace(/[^\w-]/g, '_')}`
    : `tile:option:${g.technicalName}:${state.config.options[g.technicalName] || ''}`);

function valueLabel(v, hint, min = null) {
    return [v.name, hint, min].filter(Boolean).join(' · ');
}

/** Materialien nach Kalkulation gruppiert (Plattenart), wie bei Comdatek: [{name, items}] */
function materialsByCalculation(data) {
    const byCalc = new Map();
    for (const m of data.materials) {
        const k = m.calculation.technicalName;
        if (!byCalc.has(k)) byCalc.set(k, { name: m.calculation.name, items: [] });
        byCalc.get(k).items.push(m);
    }
    return [...byCalc.values()];
}

/* ---------- Hinweis-Box beim Materialwechsel (KONZEPT 3.7) ---------- */

export function renderNotice(ctx, state) {
    if (!state.changes.length) return '';
    const { data } = state;
    const material = materialById(data, state.config.materialId);
    const prev = state.changeContext?.previous ? materialById(data, state.changeContext.previous) : null;
    const mName = material?.calculation?.name || material?.name || '';
    const gName = (g) => getGroup(data, g)?.name || g;
    const vName = (g, v) => findValue(getGroup(data, g), v)?.name || v;
    const items = state.changes.map((c) => {
        if (c.backend) return esc(c.code === 'option.replaced' ? replacedText(ctx, state, c) : c.message);
        switch (c.code) {
            case 'option.removed': return ctx.t.html('notice.removed', { group: `<b>${esc(gName(c.group))}</b>`, material: esc(mName), value: esc(vName(c.group, c.from)) });
            case 'option.reset':
                if (!c.to) return ctx.t.html('notice.resetChoose', { group: `<b>${esc(gName(c.group))}</b>`, material: esc(mName), from: esc(vName(c.group, c.from)) });
                return ctx.t.html('notice.reset', { group: `<b>${esc(gName(c.group))}</b>`, material: esc(mName), from: esc(vName(c.group, c.from)), to: esc(vName(c.group, c.to)) });
            case 'option.added': return ctx.t.html('notice.added', { group: `<b>${esc(gName(c.group))}</b>`, material: esc(mName) });
            case 'option.restored': return ctx.t.html('notice.restored', { group: `<b>${esc(gName(c.group))}</b>`, value: esc(vName(c.group, c.to)) });
            case 'format.check': return `<b>${esc(ctx.t('notice.formatTitle'))}</b> ${esc(errorText(ctx, state, c.error))} ${fixButton(ctx, c.error, 'notice')}`;
            default: return esc(c.message || c.code);
        }
    });
    const keep = prev ? `<span class="lm-notice__keep">${esc(ctx.t('notice.keep'))}</span>` : '';
    return `<div class="lm-notice alert alert-warning" data-lm-notice>
        <div class="lm-notice__head"><b>${esc(ctx.t('notice.title'))}</b><button${focusKey('notice:close')} type="button" class="lm-notice__close btn-close" data-lm-action="dismissNotice" aria-label="${esc(ctx.t('notice.close'))}"></button></div>
        <ul>${items.map((i) => `<li>${i}</li>`).join('')}</ul>${keep}</div>`;
}

/* ---------- Farbfelder und freie Eingabe (Vertrag „Farbfelder und freie Eingabe – swatches, input“) ---------- */

/** ab so vielen Farbfeldern gibt es eine Suche (Name, Nummer) */
export const SWATCH_SEARCH_MIN = 10;

/** Vergleichstext für die Suche: klein, ohne Leerzeichen/Bindestriche/Punkte („751031“ findet „751-031“) */
const searchNorm = (text) => String(text ?? '').toLowerCase().replace(/[\s\-_./]+/g, '');
export const swatchMatches = (v, term) => {
    const t = searchNorm(term);
    return !t || [v.name, v.code, v.technicalName].some((x) => searchNorm(x).includes(t));
};

/** Farbfläche aus `values[].color` (#rrggbb, nur Anzeige); ohne Farbe (z. B. Sonderfarbe) ein Muster */
function swatchChip(v) {
    const color = /^#[0-9a-f]{6}$/i.test(String(v.color || '')) ? v.color : null;
    return color ? `<span class="lm-sw__chip" style="--lm-sw: ${esc(color)}" aria-hidden="true"></span>` : '<span class="lm-sw__chip is-open" aria-hidden="true"></span>';
}

/** Text des gewählten Werts für Zusammenfassungen: Name, bei Farbfeldern mit Nummer, dazu die freie Eingabe */
export function chosenValueText(state, g) {
    const v = findValue(g, state.config.options[g.technicalName]);
    if (!v) return null;
    let text = isSwatchGroup(g) && v.code ? `${v.name} (${v.code})` : v.name;
    const spec = inputSpec(state.data, state.config, g.technicalName);
    const typed = spec ? cleanInput(state.config.inputs?.[g.technicalName]) : '';
    if (typed) text += ` · ${spec.label}: ${typed}`;
    return text;
}

/**
 * Farbfelder einer Gruppe als echte Radiogruppe (Pfeiltasten, Name und Nummer im Namen – nicht nur Farbe). Bei vielen
 * Werten eine Suche; der gewählte Wert bleibt immer sichtbar. `price(v)` = Preis-Platz wie bei den Kacheln.
 */
function swatchList(ctx, state, g, { price = hintPrice(state, g), named = false } = {}) {
    const { config } = state;
    const material = materialById(state.data, config.materialId);
    const values = allowedValues(g, material);
    const chosen = config.options[g.technicalName] || '';
    const base = fieldId(ctx, `sw-${g.technicalName}`);
    const term = state.swatchSearch?.[g.technicalName] || '';
    const withSearch = values.length >= SWATCH_SEARCH_MIN;
    const hits = withSearch ? values.filter((v) => swatchMatches(v, term)) : values;
    const shown = withSearch ? values.filter((v) => v.technicalName === chosen || hits.includes(v)) : values;
    const safe = (x) => String(x).replace(/[^\w-]/g, '_');
    const radio = (v, { name, chip, code = '', extra = '' }) => {
        const id = `${base}-${safe(v || 'none')}`;
        const on = chosen === v;
        const off = g.mode === 'fixed' && !on;
        return `<label class="lm-sw${on ? ' is-on' : ''}${off ? ' is-off' : ''}" for="${id}"><input type="radio" class="lm-sw__input" id="${id}" name="${base}" value="${esc(v)}" data-lm-field="option" data-lm-group="${esc(g.technicalName)}"${on ? ' checked' : ''}${off ? ' disabled' : ''}>${chip}<span class="lm-sw__text"><span class="lm-sw__name">${esc(name)}</span>${code ? `<span class="lm-sw__code">${esc(code)}</span>` : ''}${extra}</span></label>`;
    };
    const none = offersNone(state, g, material) ? radio('', { name: ctx.t('option.none'), chip: '<span class="lm-sw__chip is-none" aria-hidden="true"></span>' }) : '';
    const items = shown.map((v) => radio(v.technicalName, { name: v.name, chip: swatchChip(v), code: v.code || '', extra: `${minFormatText(ctx, v) ? `<small class="lm-tile__min" data-lm-min-format="1">${esc(minFormatText(ctx, v))}</small>` : ''}${price(v)}` })).join('');
    const countId = `${base}-count`;
    const search = withSearch ? `<div class="lm-sw-search"><input type="search" id="${base}-q" class="form-control form-control-sm" data-lm-field="swatchSearch" data-lm-group="${esc(g.technicalName)}" value="${esc(term)}" placeholder="${esc(ctx.t('swatch.searchPlaceholder'))}" aria-label="${esc(ctx.t('swatch.search', { group: g.name }))}" aria-describedby="${countId}" autocomplete="off" enterkeyhint="search">
        <small class="lm-sw-search__count" id="${countId}">${esc(ctx.t('swatch.count', { count: ctx.fmt.int(shown.length), total: ctx.fmt.int(values.length) }))}</small></div>` : '';
    const empty = withSearch && !hits.length ? `<p class="lm-sw__empty lm-muted">${esc(ctx.t('swatch.empty'))}</p>` : '';
    // ohne umgebende Legende (geführt, Kacheln) bekommt die Radiogruppe selbst den Namen der Gruppe
    const group = named ? ` role="radiogroup" aria-label="${esc(g.name)}"` : '';
    return `${search}<div class="lm-swatches${withSearch ? ' is-long' : ''}" data-lm-swatches="${esc(g.technicalName)}"${group}>${none}${items}</div>${empty}`;
}

/** Farbfelder als eigene Feldgruppe (kompakt, einfach): Legende mit Hilfe, Farbfelder, Meldungen; danach die Eingabe */
function swatchField(ctx, state, g) {
    const id = fieldId(ctx, `g-${g.technicalName}`);
    const errs = errorsFor(state, `options.${g.technicalName}`);
    return `<fieldset class="lm-field lm-field--swatches lm-tilegroup${errs.length ? ' is-bad' : ''}" id="${id}" tabindex="-1" data-lm-group-field="${esc(g.technicalName)}"${errs.length ? describedBy(`${id}-msg`, true) : ''}><legend class="form-label">${esc(g.name)} ${help(ctx, g.helpText || ctx.t('help.swatches'), `${id}-h`)}</legend>${swatchList(ctx, state, g)}${replacedHints(ctx, state, g.technicalName)}${messageList(ctx, state, errs, 'lm-msgs--error', 'field', `${id}-msg`)}</fieldset>`;
}

/**
 * Freie Eingabe zum gewählten Wert (`values[].input`): Textfeld mit Beschriftung, Beispiel (placeholder), Hilfe,
 * Pflicht-Kennzeichen und Meldungen `inputs.<gruppe>`. Ändert den Preis nie; geprüft wird entprellt beim Server.
 */
export function inputField(ctx, state, g) {
    const spec = inputSpec(state.data, state.config, g.technicalName);
    if (!spec || g.mode === 'hidden') return '';
    const id = fieldId(ctx, `in-${g.technicalName}`);
    const errs = errorsFor(state, `inputs.${g.technicalName}`);
    const msgId = `${id}-msg`;
    const max = Number.isInteger(spec.maxLength) && spec.maxLength > 0 ? ` maxlength="${spec.maxLength}"` : '';
    const mark = spec.required
        ? ` <span class="lm-req" aria-hidden="true">*</span><span class="lm-sr">${esc(ctx.t('input.required'))}</span>`
        : ` <span class="lm-optional">${esc(ctx.t('input.optional'))}</span>`;
    return `<div class="lm-field lm-field--input${errs.length ? ' is-bad' : ''}" data-lm-input="${esc(g.technicalName)}"><label class="form-label" for="${id}">${esc(spec.label)}${mark} ${help(ctx, spec.helpText || ctx.t('help.input', { value: spec.value.name }), `${id}-h`)}</label>
      <input id="${id}" type="text" class="form-control${errs.length ? ' is-invalid' : ''}" data-lm-field="optionInput" data-lm-group="${esc(g.technicalName)}" value="${esc(state.config.inputs?.[g.technicalName] || '')}"${max}${spec.placeholder ? ` placeholder="${esc(spec.placeholder)}"` : ''} autocomplete="off" spellcheck="false"${spec.required ? ' aria-required="true"' : ''}${errs.length ? describedBy(msgId, true) : ''}>
      ${messageList(ctx, state, errs, 'lm-msgs--error', 'field', msgId)}</div>`;
}

/* ---------- Format- und Mengenfelder (beide Varianten) ---------- */

function formatFields(ctx, state) {
    const { data, config } = state;
    const material = materialById(data, config.materialId);
    const l = material?.limits || {};
    const errs = errorsFor(state, 'format');
    const bad = (dim) => errs.some((e) => e.field === `format.${dim}`);
    // Meldungen bzw. „möglich bei …“ beschreiben beide Maßfelder (aria-describedby)
    const msgId = fieldId(ctx, 'format-msg');
    const fg = formatGroup(data, state);
    const fgSelect = fg ? `<div class="lm-field"><label class="form-label" for="${fieldId(ctx, 'fmt')}">${esc(fg.name)} ${help(ctx, fg.helpText || ctx.t('help.formatGroup'), fieldId(ctx, 'fmt-h'))}</label>
        <select class="form-select" id="${fieldId(ctx, 'fmt')}" data-lm-field="formatValue" data-lm-group="${esc(fg.technicalName)}">${allowedValues(fg, material).map((v) => `<option value="${esc(v.technicalName)}" ${config.options[fg.technicalName] === v.technicalName ? 'selected' : ''}>${esc(valueLabel(v, priceHintOf(state, fg, v)))}</option>`).join('')}</select></div>` : '';
    const range = (min, max) => `${ctx.fmt.int(min ?? 1)}–${max != null ? ctx.fmt.int(max) : '∞'}`;
    const possible = ctx.t.html('format.possible', { material: esc(material?.name || ''), width: range(l.widthMin, l.widthMax), height: range(l.heightMin, l.heightMax) });
    // einfach: „möglich bei …“ nicht als Zusatzzeile, sondern in der Erklärung zu Breite und Höhe
    const possibleText = ctx.simpleInfos ? ` ${ctx.t('format.possible', { material: material?.name || '', width: range(l.widthMin, l.widthMax), height: range(l.heightMin, l.heightMax) })}` : '';
    const rotate = l.allowRotation !== false ? `<button${focusKey('rotate')} type="button" class="lm-rotate btn btn-outline-secondary" data-lm-action="rotate" title="${esc(ctx.t('field.rotateHelp'))}" aria-label="${esc(ctx.t('field.rotate'))}">⇄</button>` : '';
    return `${fgSelect}${fg ? replacedHints(ctx, state, fg.technicalName) : ''}
      <div class="lm-row">
        <div class="lm-field ${bad('width') ? 'is-bad' : ''}"><label class="form-label" for="${fieldId(ctx, 'width')}">${esc(ctx.t('field.width'))} ${help(ctx, ctx.t('help.width') + possibleText, fieldId(ctx, 'width-h'))}</label>
          <input id="${fieldId(ctx, 'width')}" type="number" inputmode="numeric" min="1" step="1" value="${config.format.width}" data-lm-field="width" class="form-control${bad('width') ? ' is-invalid' : ''}"${describedBy(msgId, bad('width'))}></div>
        <span class="lm-times" aria-hidden="true">×</span>
        <div class="lm-field ${bad('height') ? 'is-bad' : ''}"><label class="form-label" for="${fieldId(ctx, 'height')}">${esc(ctx.t('field.height'))} ${help(ctx, ctx.t('help.height') + possibleText, fieldId(ctx, 'height-h'))}</label>
          <input id="${fieldId(ctx, 'height')}" type="number" inputmode="numeric" min="1" step="1" value="${config.format.height}" data-lm-field="height" class="form-control${bad('height') ? ' is-invalid' : ''}"${describedBy(msgId, bad('height'))}></div>
        ${rotate}
      </div>
      ${errs.length ? messageList(ctx, state, errs, 'lm-msgs--error', 'field', msgId) : (ctx.simpleInfos ? '' : `<div class="lm-limit" id="${msgId}">${possible}</div>`)}
      ${maxSizeHint(ctx, state)}`;
}

/** Eingaben zur Teilung (nur bei Übergröße), mit den Fehler-/Vorschlagsbausteinen dieses Moduls */
const panelFields = (ctx, state) => panelizationFields(ctx, state, { errorText, fixButton });
const holeFields = (ctx, state) => holesFields(ctx, state, { errorText, fixButton });

function quantityFields(ctx, state) {
    const { data, config } = state;
    const material = materialById(data, config.materialId);
    const split = material?.calculation?.motifMode === 'split';
    const total = split ? config.perMotif : config.motifs * config.perMotif;
    const errs = currentErrors(state).filter((e) => e.field === 'motifs' || e.field === 'perMotif' || (e.code || '').startsWith('quantity.'));
    const sum = split ? ctx.t.html('quantity.totalSplit', { count: ctx.fmt.int(total), motifs: ctx.fmt.int(config.motifs) }) : ctx.t.html('quantity.total', { count: `<b>${ctx.fmt.int(total)}</b>` });
    const msgId = fieldId(ctx, 'quantity-msg');
    const desc = (field) => (errs.length ? describedBy(msgId, errs.some((e) => e.field === field)) : '');
    return `<div class="lm-row">
        <div class="lm-field"><label class="form-label" for="${fieldId(ctx, 'motifs')}">${esc(ctx.t('field.motifs'))} ${help(ctx, ctx.t(split ? 'help.motifsSplit' : 'help.motifs'), fieldId(ctx, 'motifs-h'))}</label>
          <input id="${fieldId(ctx, 'motifs')}" type="number" inputmode="numeric" min="1" step="1" value="${config.motifs}" data-lm-field="motifs" class="form-control"${desc('motifs')}></div>
        <span class="lm-times" aria-hidden="true">${split ? '' : '×'}</span>
        <div class="lm-field"><label class="form-label" for="${fieldId(ctx, 'perMotif')}">${esc(ctx.t(split ? 'field.totalQuantity' : 'field.perMotif'))} ${help(ctx, ctx.t(split ? 'help.totalQuantity' : 'help.perMotif'), fieldId(ctx, 'perMotif-h'))}</label>
          <input id="${fieldId(ctx, 'perMotif')}" type="number" inputmode="numeric" min="1" step="1" value="${config.perMotif}" data-lm-field="perMotif" class="form-control"${desc('perMotif')}></div>
        ${ctx.simpleInfos ? '' : `<span class="lm-limit lm-sum">${sum}</span>`}
      </div>${messageList(ctx, state, errs, 'lm-msgs--error', 'field', msgId)}`;
}

/**
 * Preisaufbau unter dem Preis (F4, Vertrag 20.12.2026, calculate.priceComposition): Ware, darunter jede Pauschale je
 * Position als eigene Zeile (z. B. Daten-Check); an der Ware steht, ob der Mindestpreis bzw. die Mindestfläche greift.
 * Nur, wenn es etwas zu erklären gibt (Pauschale, Mindestpreis oder Mindestfläche). `factor` = Brutto-Umschalter.
 */
export function priceComposition(ctx, result, factor = 1) {
    const comp = result?.priceComposition;
    const price = result?.price;
    if (!comp || !price || typeof comp.goods !== 'number') return '';
    const flats = Array.isArray(comp.flats) ? comp.flats.filter((f) => typeof f?.amount === 'number') : [];
    const min = price.areas?.minArea;
    const areaApplied = typeof min === 'number' && min > 0 && typeof price.area === 'number' && price.area < min - 1e-9;
    if (!flats.length && !price.minimumApplied && !areaApplied) return '';
    const tags = [
        price.minimumApplied ? ctx.t('price.compositionMinimum') : '',
        areaApplied ? ctx.t('price.compositionMinArea', { area: ctx.fmt.num(min) }) : '',
    ].filter(Boolean);
    const rows = [[`${ctx.t('price.compositionGoods')}${tags.length ? ` (${tags.join(', ')})` : ''}`, comp.goods, 'goods'],
        ...flats.map((f) => [f.label || ctx.t('price.compositionFlat'), f.amount, f.value || 'flat'])];
    return `<dl class="lm-composition lm-kv small" data-lm-composition>${rows.map(([k, v, key]) => `<dt data-lm-part="${esc(key)}">${esc(k)}</dt><dd>${ctx.fmt.money(v * factor)}</dd>`).join('')}</dl>`;
}

/**
 * F-1 (Testtag 20.12.2026): Liegt die Fläche der Position unter der Mindestfläche (price.areas.minArea), erfährt der Kunde
 * es schon hier und nicht erst im Warenkorb – unabhängig von der Einstellung „Fläche anzeigen“.
 */
export function minAreaHint(ctx, price) {
    const min = price?.areas?.minArea;
    const area = price?.area;
    if (typeof min !== 'number' || !(min > 0) || typeof area !== 'number' || area >= min - 1e-9) return '';
    return `<p class="lm-min-area alert alert-info py-2 px-3 mb-0 small" data-lm-min-area="${min}">${esc(ctx.t('price.minimumAreaHint', { min: ctx.fmt.num(min), area: ctx.fmt.num(area) }))}</p>`;
}

/**
 * Fläche Breite × Höhe × Stück – reine Anzeige, damit der Kunde früh sieht, worauf flächenbezogene Optionen rechnen.
 * Maßgeblich (auch abgerechnete Fläche, Mindestfläche) ist das Backend: ist das Ergebnis frisch, steht dessen price.area hier.
 */
function areaInfo(ctx, state) {
    // einfach: keine Zusatzzeile; die Fläche steht in der Preisbox
    if (!shows(state, 'showArea') || ctx.simpleInfos) return '';
    const { data, config } = state;
    const material = materialById(data, config.materialId);
    const qty = material?.calculation?.motifMode === 'split' ? config.perMotif : config.motifs * config.perMotif;
    const piece = (config.format.width * config.format.height) / 1e6;
    const price = isFresh(state) ? state.result?.price : null;
    const total = price?.area ?? piece * qty;
    const billedArea = price?.areas?.billed;
    const billed = billedArea != null && billedArea > total + 1e-9
        ? ` <span class="lm-area__billed">${ctx.t.html('area.billed', { area: esc(ctx.fmt.num(billedArea)) })}</span>` : '';
    return `<div class="lm-area" data-lm-area="${total}">${ctx.t.html('area.summary', { piece: esc(ctx.fmt.num(piece)), count: esc(ctx.fmt.int(qty)), total: `<b>${esc(ctx.fmt.num(total))}</b>` })}${billed} ${help(ctx, ctx.t('help.area'), fieldId(ctx, 'area-h'))}</div>`;
}

/** Format und Stückzahl gehören zusammen (ergibt die Gesamtfläche) */
function formatQuantityFields(ctx, state) {
    return `${formatFields(ctx, state)}<div class="lm-g-group lm-qty">${quantityFields(ctx, state)}</div>${areaInfo(ctx, state)}`;
}

function deliveryTiles(ctx, state) {
    const dg = deliveryGroup(state.data);
    if (!dg) return '';
    const material = materialById(state.data, state.config.materialId);
    return `<div class="lm-tiles">${allowedValues(dg, material).map((v) => {
        const info = deliveryInfo(state, v.technicalName);
        const text = [deliveryDaysText(ctx, v), info?.date ? ctx.fmt.date(info.date) : null].filter(Boolean).join(' · ');
        const hint = priceHintOf(state, dg, v);
        const extra = `${hint ? `<span class="lm-tile__price">${esc(hint)}</span>` : ''}${info && info.available === false ? `<small>${esc(info.reason || ctx.t('delivery.unavailable'))}</small>` : ''}`;
        return tile(ctx, { action: 'delivery', attrs: `data-lm-value="${esc(v.technicalName)}"`, pressed: state.config.deliveryValue === v.technicalName, title: v.name, text, extra, image: v.image, picture: pictogramFor(dg, v).svg, info: v.description, disabled: info?.available === false });
    }).join('')}</div>`;
}

function referenceField(ctx, state) {
    return `<div class="lm-field lm-field--wide"><label class="form-label" for="${fieldId(ctx, 'reference')}">${esc(ctx.t('field.reference'))} ${help(ctx, ctx.t('help.reference'), fieldId(ctx, 'reference-h'))}</label>
      <input id="${fieldId(ctx, 'reference')}" type="text" maxlength="255" value="${esc(state.config.reference || '')}" data-lm-field="reference" class="form-control" autocomplete="off"></div>`;
}

/** Liefertermin/Verfügbarkeit einer Lieferzeit aus dem letzten Ergebnis des Backends (auch wenn nicht mehr frisch) */
function deliveryInfo(state, value) {
    return (state.result?.delivery || []).find((x) => x.value === value) || null;
}

/** Nennt der Name schon Tage („5 Arbeitstage“, „0,5 Arbeitstage (Express)“, „3 working days“)? */
const NAME_HAS_DAYS = /\d\s*(arbeits|werk|liefer)?tag|\d\s*(working |business )?days?\b|\d\s*(WT|AT)\b/i;

/**
 * Zusatz „%days% Werktage“ zu einer Lieferzeit – nur, wenn der Name die Tage nicht schon nennt (sonst doppelt:
 * „5 Arbeitstage · 5 Werktage“, Testbericht 04.12. F3). `key` = 'delivery.days' oder 'delivery.daysShort'.
 */
export function deliveryDaysText(ctx, v, key = 'delivery.days') {
    if (v?.deliveryDays == null || NAME_HAS_DAYS.test(v.name || '')) return null;
    return ctx.t(key, { days: v.deliveryDays });
}

/**
 * Freiwillige Gruppe: eigene Wahl „keine“ nur, wenn die Gruppe keinen Standardwert hat. Hat sie einen (z. B. „ohne“,
 * „keine Bohrung“), ist das ihr Nein-Wert und „keine“ wäre doppelt (Testbericht 04.12. F3). Ist trotzdem nichts gewählt
 * (alter Link), bleibt „keine“ sichtbar, damit die Anzeige zur Konfiguration passt.
 */
export function offersNone(state, g, material) {
    if (g.required) return false;
    // Bohrungen mit eigener Lage „keine“ (holePattern none): kein zweites „keine“
    if (g.type === 'holes' && g.values.some((v) => v.holePattern === 'none')) return false;
    return !defaultValue(state.data, g.technicalName, material) || !state.config.options[g.technicalName];
}

function deliveryOptionText(ctx, state, v) {
    const info = deliveryInfo(state, v.technicalName);
    const parts = [v.name];
    const days = deliveryDaysText(ctx, v);
    if (days) parts.push(days);
    if (info?.date) parts.push(ctx.fmt.date(info.date));
    const hint = priceHintOf(state, deliveryGroup(state.data), v);
    if (hint) parts.push(hint);
    let text = parts.join(' · ');
    if (info && info.available === false) text += ` (${info.reason || ctx.t('delivery.unavailable')})`;
    return text;
}

function deliverySelect(ctx, state) {
    const dg = deliveryGroup(state.data);
    if (!dg) return '';
    const material = materialById(state.data, state.config.materialId);
    const cutoff = state.data.orderCutoff ? ctx.t('delivery.cutoff', { time: state.data.orderCutoff }) : '';
    return `<div class="lm-field"><label class="form-label" for="${fieldId(ctx, 'delivery')}">${esc(dg.name)} ${help(ctx, dg.helpText || cutoff || ctx.t('help.delivery'), fieldId(ctx, 'delivery-h'))}</label>
      <select class="form-select" id="${fieldId(ctx, 'delivery')}" data-lm-field="delivery">${allowedValues(dg, material).map((v) => {
        const info = deliveryInfo(state, v.technicalName);
        return `<option value="${esc(v.technicalName)}" ${state.config.deliveryValue === v.technicalName ? 'selected' : ''} ${info && info.available === false ? 'disabled' : ''}>${esc(deliveryOptionText(ctx, state, v))}</option>`;
    }).join('')}</select></div>`;
}

/* ---------- Variante „kompakt“ ---------- */

/** Auswahl des Materials, nach Kalkulation gruppiert (kompakt und einfach) */
function materialSelect(ctx, state, helpText) {
    const { data, config } = state;
    const matOptions = materialsByCalculation(data).map((c) => `<optgroup label="${esc(c.name)}">${c.items.map((m) => `<option value="${esc(m.id)}" ${m.id === config.materialId ? 'selected' : ''}>${esc(m.name)}</option>`).join('')}</optgroup>`).join('');
    return `<div class="lm-field"><label class="form-label" for="${fieldId(ctx, 'material')}">${esc(ctx.t('field.material'))} ${help(ctx, helpText, fieldId(ctx, 'material-h'))}</label>
          <select class="form-select" id="${fieldId(ctx, 'material')}" data-lm-field="material">${matOptions}</select></div>`;
}

/** Optionsgruppen als Auswahlfelder (kompakt und einfach); `only` filtert die Gruppen (einfach: ohne Kachelgruppen) */
function optionFields(ctx, state, only = () => true) {
    const { data, config } = state;
    const material = materialById(data, config.materialId);
    const groups = optionGroups(data, state).filter(only);
    const errsOf = (g) => errorsFor(state, `options.${g.technicalName}`);
    return groups.map((g) => {
        if (isSwatchGroup(g) && g.mode !== 'fixed') return swatchField(ctx, state, g) + inputField(ctx, state, g);
        const id = fieldId(ctx, `g-${g.technicalName}`);
        const values = allowedValues(g, material);
        // freiwillig ohne eigenen Nein-Wert: „keine“; Pflicht ohne Vorauswahl: Platzhalter „Bitte wählen“, bis der Kunde wählt
        const empty = offersNone(state, g, material)
            ? `<option value="" ${!config.options[g.technicalName] ? 'selected' : ''}>${esc(ctx.t('option.none'))}</option>`
            : (g.required && !config.options[g.technicalName] ? `<option value="" selected disabled>${esc(ctx.t('option.choose'))}</option>` : '');
        const ctrl = g.mode === 'fixed'
            ? `<div class="lm-fixed" id="${id}">${esc(findValue(g, config.options[g.technicalName])?.name || '')}</div>`
            : `<select class="form-select" id="${id}" data-lm-field="option" data-lm-group="${esc(g.technicalName)}"${errsOf(g).length ? describedBy(`${id}-msg`, true) : ''}>${empty}${values.map((v) => `<option value="${esc(v.technicalName)}" ${config.options[g.technicalName] === v.technicalName ? 'selected' : ''}>${esc(valueLabel(v, priceHintOf(state, g, v), minFormatText(ctx, v)))}</option>`).join('')}</select>`;
        const errs = errsOf(g);
        return `<div class="lm-field ${errs.length ? 'is-bad' : ''}" data-lm-group-field="${esc(g.technicalName)}"><label class="form-label" for="${id}">${esc(g.name)} ${help(ctx, g.helpText || ctx.t('help.option'), `${id}-h`)}</label>${ctrl}${replacedHints(ctx, state, g.technicalName)}${messageList(ctx, state, errs, 'lm-msgs--error', 'field', `${id}-msg`)}</div>${inputField(ctx, state, g)}`;
    }).join('');
}

export function renderCompact(ctx, state) {
    const { data, config } = state;
    const material = materialById(data, config.materialId);
    const options = optionFields(ctx, state);
    const sec = (no, title, body, key) => `<section class="lm-sec" data-lm-section="${key}" aria-labelledby="${fieldId(ctx, `sec-${key}`)}"><span class="lm-sec__no" aria-hidden="true">${no}</span><h3 class="lm-sec__title" id="${fieldId(ctx, `sec-${key}`)}">${esc(title)}</h3><div class="lm-sec__body">${body}</div></section>`;
    return `<div class="lm-compact">
      ${sec(1, ctx.t('section.material'), `${materialSelect(ctx, state, ctx.t('help.material'))}
        ${material?.description ? `<p class="lm-muted">${esc(material.description)} ${badges(material.badges)}</p>` : badges(material?.badges)}`, 'material')}
      ${sec(2, ctx.t('section.format'), formatQuantityFields(ctx, state), 'format')}
      ${sec(3, ctx.t('section.options'), `<div class="lm-opts">${options}${deliverySelect(ctx, state)}</div>${holeFields(ctx, state)}${panelFields(ctx, state)}${referenceField(ctx, state)}${repeatField(ctx, state, { help })}`, 'options')}
    </div>`;
}

/* ---------- Variante „einfach“ (KONZEPT 3c, Wunsch 04.12.2026) ---------- */

/**
 * Hilfetexte der Darstellung „einfach“: Der Platzhalter aus helpIcon() wird zu einem echten Knopf neben dem Label
 * (aria-expanded, aria-controls) und einem ausklappbaren Text direkt darunter. Der Text steht im HTML (hidden), also
 * für Suchmaschinen und Screenreader lesbar; mount.js klappt auf und zu und merkt sich den Zustand über das Neuzeichnen.
 * Der Knopf steht bewusst außerhalb von <label>, damit er nicht in den Namen des Feldes rutscht.
 */
const infoButton = (ctx, id, about) => `<button${focusKey(`info:${id}`)} type="button" class="lm-info-btn btn btn-link p-0" data-lm-info="${esc(id)}" aria-expanded="false" aria-controls="${esc(id)}" aria-label="${esc(ctx.t('simple.more'))}${about ? `: ${esc(about)}` : ''}"><span aria-hidden="true">i</span></button>`;
const infoPanel = (id, text) => `<div class="lm-info" id="${esc(id)}" hidden>${esc(text)}</div>`;
/** „i“-Knopf mit ausklappbarem Text (mount.js klappt auf/zu); leer ohne Text */
export function infoToggle(ctx, id, text, about = '') {
    return text ? `${infoButton(ctx, id, about)}${infoPanel(id, text)}` : '';
}

export function liftInfos(ctx, html) {
    const infos = ctx.simpleInfos;
    const plain = (h) => h.replace(/<!--[\s\S]*?-->/g, '').replace(/<[^>]*>/g, '').replace(/\s+/g, ' ').trim();
    const button = (id, about) => infoButton(ctx, id, about);
    const panel = (id) => infoPanel(id, infos.get(id));
    const marker = /<!--lm-info:([\w-]+)-->/g;
    const withLabels = html.replace(/<(label|legend)([^>]*)>([\s\S]*?)<\/\1>/g, (all, tag, attrs, inner) => {
        const ids = [...inner.matchAll(marker)].map((m) => m[1]);
        if (!ids.length) return all;
        const clean = inner.replace(/\s*<!--lm-info:[\w-]+-->/g, '');
        // <legend> muss erstes Kind des <fieldset> bleiben: Knopf und Text folgen ihm
        if (tag === 'legend') return `<legend${attrs}>${clean}</legend>${ids.map((id) => button(id, plain(clean))).join('')}${ids.map(panel).join('')}`;
        return `<div class="lm-label-row"><label${attrs}>${clean}</label>${ids.map((id) => button(id, plain(clean))).join('')}</div>${ids.map(panel).join('')}`;
    });
    // Platzhalter außerhalb eines Labels (z. B. an Überschriften): Knopf und Text an Ort und Stelle
    return withLabels.replace(marker, (all, id) => `${button(id, '')}${panel(id)}`);
}

function simpleSummary(ctx, state, key) {
    const { data, config } = state;
    const material = materialById(data, config.materialId);
    if (key === 'material') return material?.name || '';
    if (key === 'format') {
        const split = material?.calculation?.motifMode === 'split';
        const qty = split ? config.perMotif : config.motifs * config.perMotif;
        const fg = formatGroup(data, state);
        const size = fg ? findValue(fg, config.options[fg.technicalName])?.name : null;
        return `${size || `${ctx.fmt.int(config.format.width)} × ${ctx.fmt.int(config.format.height)} mm`} · ${ctx.fmt.int(qty)} ${ctx.t('summary.pieces')}`;
    }
    const parts = optionGroups(data, state).map((g) => chosenValueText(state, g)).filter(Boolean);
    const dg = deliveryGroup(data);
    const dv = dg ? findValue(dg, config.deliveryValue) : null;
    if (dv) parts.push(dv.name);
    return parts.join(' · ');
}

/**
 * Einfach: drei Schritte untereinander. Der aktuelle Schritt ist offen und hervorgehoben, die anderen sind eine Zeile
 * mit der Auswahl und „ändern“. Schritte mit Fehlern bleiben offen, damit Meldung und Feld sichtbar sind. Keine
 * Zusatzzeilen unter den Feldern, Erklärungen hinter „i“. Preis und Warenkorb stehen nur in der Preisbox.
 */
/** „einfach“: bis zu so vielen Werten (inkl. „keine“) Kacheln, darüber eine Auswahlliste */
export const SIMPLE_TILE_MAX = 6;

export function renderSimple(baseCtx, state) {
    const ctx = { ...baseCtx, simpleInfos: new Map() };
    const { data, config } = state;
    const material = materialById(data, config.materialId);
    const current = simpleStep(state.step);
    const errs = currentErrors(state);
    const hasErrors = {
        material: errs.some((e) => e.field === 'materialId'),
        format: errs.some((e) => /^(format|motifs|perMotif|quantity)/.test(e.field || e.code || '')),
        options: errs.some((e) => /^(options\.|inputs\.|deliveryValue|panelization|reference)/.test(e.field || '')),
    };
    // einheitlich (Shop-Test 04.12.): jede wählbare Gruppe als Kacheln mit Piktogramm; erst bei vielen Werten
    // (mehr als SIMPLE_TILE_MAX inkl. „keine“) eine Auswahlliste, damit der Schritt übersichtlich bleibt
    // Farbfelder haben ihre eigene Darstellung (optionFields → swatchField)
    const asTiles = (g) => Boolean(g) && g.mode !== 'fixed' && !isSwatchGroup(g) && (g.type === 'holes' || allowedValues(g, material).length + (g !== dg && offersNone(state, g, material) ? 1 : 0) <= SIMPLE_TILE_MAX);
    const dg = deliveryGroup(data);
    const tileGroup = (g, inner, field) => {
        const id = fieldId(ctx, field);
        const errs = errorsFor(state, g === dg ? 'deliveryValue' : `options.${g.technicalName}`);
        return `<fieldset class="lm-tilegroup${errs.length ? ' is-bad' : ''}" id="${id}" tabindex="-1" data-lm-group-field="${esc(g.technicalName)}"><legend class="form-label">${esc(g.name)} ${help(ctx, g.helpText || ctx.t('help.option'), `${id}-h`)}</legend>${inner}${g === dg ? '' : replacedHints(ctx, state, g.technicalName)}${messageList(ctx, state, errs, 'lm-msgs--error', 'field', `${id}-msg`)}</fieldset>`;
    };
    // in der Reihenfolge der Daten: Kacheln oder (bei vielen Werten bzw. fester Wahl) Auswahlliste
    const groupsInOrder = () => optionGroups(data, state).map((g) => (asTiles(g)
        ? tileGroup(g, optionTiles(ctx, state, g), `g-${g.technicalName}`) + inputField(ctx, state, g)
        : `<div class="lm-opts">${optionFields(ctx, state, (x) => x === g)}</div>`) + (g.type === 'holes' ? holeFields(ctx, state) : '')).join('');
    const bodies = {
        material: () => materialSelect(ctx, state, [material?.description, ctx.t('help.material')].filter(Boolean).join(' ')),
        format: () => formatQuantityFields(ctx, state),
        options: () => `<div class="lm-simple-groups">${groupsInOrder()}${asTiles(dg) ? tileGroup(dg, deliveryTiles(ctx, state), 'delivery') : (dg ? `<div class="lm-opts">${deliverySelect(ctx, state)}</div>` : '')}</div>${panelFields(ctx, state)}${referenceField(ctx, state)}`,
    };
    const titles = { material: ctx.t('section.material'), format: ctx.t('section.format'), options: ctx.t('section.options') };
    const keys = SIMPLE_STEPS.filter((k) => k !== 'done');
    const sections = keys.map((key, i) => {
        const open = key === current || hasErrors[key];
        const titleId = fieldId(ctx, `s-${key}`);
        const next = SIMPLE_STEPS[i + 1];
        const head = `<h3 class="lm-s__title" id="${titleId}"${key === current ? ' tabindex="-1" data-lm-step-title="1"' : ''}><span class="lm-s__no" aria-hidden="true">${i + 1}</span>${esc(titles[key])}</h3>`;
        if (!open) {
            return `<section class="lm-s is-done" data-lm-section="${key}" aria-labelledby="${titleId}">${head}
              <p class="lm-s__sum">${esc(simpleSummary(ctx, state, key))}</p>
              <button${focusKey(`simple:open:${key}`)} type="button" class="lm-s__change btn btn-link p-0" data-lm-action="simpleStep" data-lm-value="${key}" aria-describedby="${titleId}">${esc(ctx.t('summary.change'))}</button></section>`;
        }
        const nextBtn = key === current
            ? `<div class="lm-s__nav"><button${focusKey(`simple:next:${key}`)} type="button" class="btn btn-primary" data-lm-action="simpleStep" data-lm-value="${next}">${esc(ctx.t(next === 'done' ? 'simple.done' : 'simple.next'))}</button></div>` : '';
        return `<section class="lm-s is-open${key === current ? ' is-current' : ''}${hasErrors[key] ? ' is-bad' : ''}" data-lm-section="${key}" aria-labelledby="${titleId}"${key === current ? ' aria-current="step"' : ''}>${head}
          <div class="lm-s__body">${bodies[key]()}</div>${nextBtn}</section>`;
    }).join('');
    // „Gleiche Einstellungen wie …“: zuklappbarer Zusatz am Ende (nur angemeldet)
    return liftInfos(ctx, `<div class="lm-simple${current === 'done' ? ' is-done' : ''}">${sections}${repeatField(ctx, state, { help, collapsible: true })}</div>`);
}

/**
 * Kacheln einer Optionsgruppe mit Piktogrammen (geführt; bei „einfach“ für Gruppen mit Kacheln bzw. Radio).
 * Kacheln-Darstellung: `price(v)` liefert den Preis je Kachel (alternatives), `describe` zeigt Beschreibung und
 * Liefertage direkt in der Kachel statt hinter „i“.
 */
const hintPrice = (state, g) => (v) => (priceHintOf(state, g, v) ? `<span class="lm-tile__price">${esc(priceHintOf(state, g, v))}</span>` : '');
function optionTiles(ctx, state, g, { price = hintPrice(state, g), describe = false } = {}) {
    const { config } = state;
    const material = materialById(state.data, config.materialId);
    const none = offersNone(state, g, material) ? tile(ctx, { action: 'option', attrs: `data-lm-group="${esc(g.technicalName)}" data-lm-value=""`, pressed: !config.options[g.technicalName], title: ctx.t('option.none'), text: '', picture: nonePictogram(g) }) : '';
    // Mindestformat als eigene Zeile – außer der Preis-Platz zeigt es schon (Kacheln: alternatives mit option.format_min)
    const minLine = (v, priceHtml) => {
        const min = minFormatText(ctx, v);
        return min && !priceHtml.includes('lm-tile__min') ? `<small class="lm-tile__min" data-lm-min-format="1">${esc(min)}</small>` : '';
    };
    return `<div class="lm-tiles">${none}${allowedValues(g, material).map((v) => { const p = price(v); return tile(ctx, {
        action: 'option', attrs: `data-lm-group="${esc(g.technicalName)}" data-lm-value="${esc(v.technicalName)}"`, pressed: config.options[g.technicalName] === v.technicalName,
        title: v.name, info: describe ? '' : v.description, image: v.image, picture: pictogramFor(g, v).svg, disabled: g.mode === 'fixed' && config.options[g.technicalName] !== v.technicalName,
        text: describe ? [v.description, deliveryDaysText(ctx, v)].filter(Boolean).join(' · ') : '',
        extra: `${badges(v.badges)}${minLine(v, p)}${p}`,
    }); }).join('')}</div>`;
}

/* ---------- Variante „geführt“ ---------- */

const PRESETS = [[210, 297, 'DIN A4'], [297, 420, 'DIN A3'], [420, 594, 'DIN A2'], [594, 841, 'DIN A1'], [600, 400, null], [1000, 500, null]];

function matrixFactor(state) {
    const p = state.result?.price;
    return state.gross && p && p.totalGross && p.total ? p.totalGross / p.total : 1;
}

function renderMatrix(ctx, state) {
    const { data, config } = state;
    const dg = deliveryGroup(data);
    const material = materialById(data, config.materialId);
    const deliveries = dg ? allowedValues(dg, material) : [{ technicalName: config.deliveryValue || '', name: ctx.t('delivery.title') }];
    const steps = data.quantitySteps && data.quantitySteps.length ? data.quantitySteps : [1, 2, 5, 10, 25];
    const matrix = state.result?.matrix || [];
    const factor = matrixFactor(state);
    const blocked = currentErrors(state).some((e) => (e.field || '').startsWith('format'));
    const head = deliveries.map((d) => {
        const info = deliveryInfo(state, d.technicalName);
        const sub = [deliveryDaysText(ctx, d, 'delivery.daysShort'), info?.date ? ctx.fmt.date(info.date) : null, priceHintOf(state, dg, d)].filter(Boolean).join(' · ');
        return `<th scope="col">${esc(d.name)}${sub ? `<small>${esc(sub)}</small>` : ''}</th>`;
    }).join('');
    const rows = steps.map((q) => `<tr><th scope="row">${ctx.fmt.int(q)} ${esc(ctx.t(config.motifs > 1 ? 'guided.piecesPerMotif' : 'guided.pieces'))}</th>${deliveries.map((d) => {
        const info = deliveryInfo(state, d.technicalName);
        if (blocked || (info && info.available === false)) return `<td><span class="lm-na" title="${esc(blocked ? ctx.t('price.blocked') : info.reason || ctx.t('delivery.unavailable'))}">–</span></td>`;
        const cell = matrix.find((m) => m.quantity === q && m.delivery === d.technicalName);
        const on = config.perMotif === q && (config.deliveryValue || '') === d.technicalName;
        const label = cell && cell.total != null ? ctx.fmt.money(cell.total * factor) : '–';
        const title = cell && cell.total != null ? '' : ` title="${esc(ctx.t('guided.matrixOnRequest'))}"`;
        // beim Durchtabben sonst nur „12,50 €“ – Menge und Lieferzeit mit ansagen
        const name = ctx.t('guided.matrixCell', { quantity: `${ctx.fmt.int(q)} ${ctx.t(config.motifs > 1 ? 'guided.piecesPerMotif' : 'guided.pieces')}`, delivery: d.name, price: cell && cell.total != null ? label : ctx.t('guided.matrixOnRequest') });
        return `<td><button${focusKey(`matrix:${q}:${d.technicalName}`)} type="button" class="btn btn-sm w-100 ${on ? 'btn-primary' : 'btn-link text-body text-decoration-none'}" data-lm-action="matrix" data-lm-quantity="${q}" data-lm-delivery="${esc(d.technicalName)}" aria-pressed="${on}" aria-label="${esc(name)}"${title}>${esc(label)}</button></td>`;
    }).join('')}</tr>`).join('');
    return `<div class="lm-matrix-wrap"><table class="lm-matrix table table-hover align-middle"><caption class="lm-sr">${esc(ctx.t('guided.matrixTitle'))}</caption><thead><tr><th scope="col">${esc(ctx.t('guided.matrixQty'))}</th>${head}</tr></thead><tbody>${rows}</tbody></table></div>`;
}

/**
 * Kachel (geführt, und bei „einfach“ für Gruppen mit Kacheln): Bild oben – gepflegtes `image` vor Piktogramm –, darunter
 * der Name. Die Beschreibung steckt hinter „i“ neben der Kachel (ein Knopf im Knopf wäre ungültig). Ausgewählt: Rahmen
 * und Haken, nicht nur Farbe. Bilder sind Schmuck (alt="" bzw. aria-hidden), der Name steht daneben.
 */
function tile(ctx, { action, attrs, pressed, title, text, extra = '', image = null, picture = '', info = '', disabled = false }) {
    // Kennung aus Aktion und Werten (Gruppe, Wert, Maße) – eindeutig je Kachel
    const parts = [...String(attrs).matchAll(/data-lm-[\w-]+="([^"]*)"/g)].map((m) => m[1]);
    const key = ['tile', action, ...parts].join(':');
    const media = image ? `<img class="lm-tile__img" src="${esc(image)}" alt="" loading="lazy">` : picture;
    const check = pressed ? '<span class="lm-tile__check" aria-hidden="true"><svg viewBox="0 0 16 16" focusable="false"><path d="M3.5 8.5l3 3 6-7"/></svg></span>' : '';
    const infoId = info ? fieldId(ctx, `ti-${parts.join('-').replace(/[^\w-]/g, '_')}`) : '';
    const button = `<button${focusKey(key)} type="button" class="lm-tile btn btn-outline-secondary text-start${pressed ? ' active' : ''}" data-lm-action="${action}" ${attrs} aria-pressed="${pressed}" ${disabled ? 'disabled' : ''}>
      ${media ? `<span class="lm-tile__media">${media}</span>` : ''}<b class="lm-tile__name">${esc(title)}</b>${text ? `<small>${esc(text)}</small>` : ''}${extra}${check}</button>`;
    return `<div class="lm-tile-wrap${info ? ' has-info' : ''}">${button}${info ? infoToggle(ctx, infoId, info, title) : ''}</div>`;
}

export function renderGuided(ctx, state) {
    const { data, config } = state;
    const material = materialById(data, config.materialId);
    const steps = guidedSteps(data, state);
    const step = currentStep(data, state);
    const idx = Math.max(0, steps.findIndex((s) => s.key === step.key));
    // ohne Lieferzeit-Gruppe ist der letzte Schritt nur noch „Bestellen“ (Vergleich, Referenz, Warenkorb)
    const stepLabel = (s) => s.label || ctx.t(s.kind === 'delivery' && !deliveryGroup(data) ? 'steps.finish' : `steps.${s.kind}`);
    const nav = `<nav class="lm-steps" aria-label="${esc(ctx.t('guided.stepsLabel'))}"><ol class="nav nav-tabs">${steps.map((s, i) => `<li class="nav-item"><button${focusKey(`nav:${s.key}`)} type="button" data-lm-action="step" data-lm-value="${esc(s.key)}" class="nav-link${i === idx ? ' active' : ''}${i < idx ? ' is-done' : ''}" ${i === idx ? 'aria-current="step"' : ''}><span class="lm-steps__n" aria-hidden="true">${i < idx ? '✓' : i + 1}</span>${esc(stepLabel(s))}</button></li>`).join('')}</ol></nav>`;
    let body = '';
    if (step.kind === 'material') {
        body = `<h3 class="lm-g-title">${esc(ctx.t('guided.materialTitle'))} ${help(ctx, ctx.t('help.material'), fieldId(ctx, 'gm-h'))}</h3>` + materialsByCalculation(data).map((c) => `<div class="lm-g-group"><h4>${esc(c.name)}</h4><div class="lm-tiles">${c.items.map((m) => tile(ctx, {
            action: 'material', attrs: `data-lm-value="${esc(m.id)}"`, pressed: m.id === config.materialId, title: m.name, info: m.description, image: m.image, picture: materialPictogram(m),
            extra: `${badges(m.badges)}${m.fromPricePerSqm != null && shows(state, 'showFromPrice') ? `<span class="lm-tile__price">${esc(ctx.t('guided.fromPrice', { price: ctx.fmt.money(m.fromPricePerSqm) }))}</span>` : ''}`,
        })).join('')}</div></div>`).join('');
    } else if (step.kind === 'format') {
        const l = material?.limits || {};
        const fits = ([w, h]) => (l.widthMin == null || w >= l.widthMin) && (l.widthMax == null || w <= l.widthMax) && (l.heightMin == null || h >= l.heightMin) && (l.heightMax == null || h <= l.heightMax);
        const fg = formatGroup(data, state);
        const presets = fg ? '' : `<div class="lm-g-group"><h4>${esc(ctx.t('guided.presets'))}</h4><div class="lm-tiles lm-tiles--small">${PRESETS.filter(fits).map(([w, h, n]) => tile(ctx, {
            action: 'formatValue', attrs: `data-lm-width="${w}" data-lm-height="${h}"`, pressed: config.format.width === w && config.format.height === h,
            title: n || `${ctx.fmt.int(w)} × ${ctx.fmt.int(h)} mm`, text: n ? `${ctx.fmt.int(w)} × ${ctx.fmt.int(h)} mm` : '',
            picture: pictogramFor({ type: 'format' }, { technicalName: n && /^DIN A\d$/.test(n) ? `a${n.slice(-1)}` : `${w}x${h}` }).svg,
        })).join('')}</div></div>`;
        body = `<h3 class="lm-g-title">${esc(ctx.t('guided.formatTitle', { material: material?.name || '' }))}</h3><div class="lm-g-group">${formatQuantityFields(ctx, state)}</div>${presets}`;
    } else if (step.kind === 'group') {
        const g = getGroup(data, step.group);
        // Hilfetext hinter „i“ (wie bei „einfach“) statt Tooltip und Zusatzzeile
        body = `<div class="lm-g-head"><h3 class="lm-g-title">${esc(g.name)}</h3>${infoToggle(ctx, fieldId(ctx, `gg-${g.technicalName}-h`), g.helpText || ctx.t('help.option'), g.name)}</div>
          ${isSwatchGroup(g) && g.mode !== 'fixed' ? swatchList(ctx, state, g, { named: true }) : optionTiles(ctx, state, g)}${replacedHints(ctx, state, g.technicalName)}${messageList(ctx, state, errorsFor(state, `options.${g.technicalName}`), 'lm-msgs--error', 'field', null, groupTileFallback(ctx, state, g))}
          ${inputField(ctx, state, g)}${g.type === 'holes' ? holeFields(ctx, state) : ''}${isPanelGroup(data, g.technicalName) ? panelFields(ctx, state) : ''}`;
    } else {
        // Lieferzeit: Kacheln mit Termin; Staffelpreise (Menge × Lieferzeit) nur noch zum Vergleichen, Klick übernimmt beides
        const dgroup = deliveryGroup(data);
        body = `<h3 class="lm-g-title">${dgroup
            ? `${esc(ctx.t('guided.deliveryTitle'))} ${help(ctx, dgroup.helpText || ctx.t('help.delivery'), fieldId(ctx, 'gd-h'))}`
            : esc(ctx.t('guided.finishTitle'))}</h3>
          ${deliveryTiles(ctx, state)}
          <details class="lm-more"><summary${focusKey('matrix:more')}>${esc(ctx.t('guided.matrixCompare'))}</summary><div class="lm-g-group">
            <p class="lm-muted">${esc(ctx.t('guided.matrixHelp', { mode: ctx.t(state.gross ? 'price.grossShort' : 'price.netShort') }))}</p>
            ${renderMatrix(ctx, state)}</div></details>
          ${referenceField(ctx, state)}${repeatField(ctx, state, { help })}`;
    }
    // Überschrift des Schritts: Ziel für den Fokus beim automatischen Weiter (tabindex -1, nicht in der Tab-Reihenfolge);
    // die unsichtbare Ansage „Schritt n von m:“ liest der Screenreader beim Fokussieren mit
    body = body.replace('<h3 class="lm-g-title">', `<h3 class="lm-g-title" id="${fieldId(ctx, 'step-title')}" tabindex="-1" data-lm-step-title="${esc(step.key)}"><span class="lm-sr">${esc(ctx.t('guided.stepOf', { n: idx + 1, total: steps.length }))} </span>`);
    const last = idx === steps.length - 1;
    // „Weiter“ sperren nach allen Fehlern – auch denen zum Feld, in dem gerade getippt wird (Meldung kommt erst danach)
    const all = allErrors(state);
    const formatBlocked = (step.kind === 'format' && all.some((e) => String(e.field || '').startsWith('format')))
        || (step.kind === 'group' && all.some((e) => e.field === `options.${step.group}` || e.field === `inputs.${step.group}`))
        || (step.kind === 'group' && isPanelGroup(data, step.group) && all.some((e) => String(e.field || '').startsWith('panelization')));
    const navBtns = `<div class="lm-g-nav">
        <button${focusKey('guided:back')} type="button" class="btn btn-outline-secondary" data-lm-action="back" ${idx === 0 ? 'disabled' : ''}>${esc(ctx.t('guided.back'))}</button>
        ${last
        ? cartButtons(ctx, state, 'guided:cart', 'btn btn-primary btn-buy')
        : `<button${focusKey('guided:next')} type="button" class="btn btn-primary" data-lm-action="next" ${formatBlocked ? 'disabled' : ''}>${esc(ctx.t('guided.next'))}</button>`}
      </div>`;
    // Änderungsmodus: die Konfiguration ist schon vollständig – übernehmen, als neu hinzufügen oder abbrechen auf jedem Schritt
    const editBar = ctx.edit && !last ? `<div class="lm-g-edit">${cartButtons(ctx, state, 'guided:edit', 'btn btn-outline-primary')}</div>` : '';
    return `<div class="lm-guided">${nav}<div class="lm-g-body" data-lm-step="${esc(step.key)}">${body}</div>${navBtns}${editBar}</div>`;
}

/* ---------- Variante „Kacheln“ (Vertrag „Kacheln“ – tiles, Konzept KONFIGURATOR-PROBO-ART 3) ---------- */

/** Preise je Kachel aus dem frischen, gültigen Ergebnis (calculate mit alternatives) – sonst keine */
export function tilesAlternatives(state) {
    return isFresh(state) && state.result?.valid ? state.result.alternatives || null : null;
}

/** Grund für „nicht bestellbar“ (reason = Code des ersten Fehlers) als kurzer Text */
export function tileReasonText(ctx, reason) {
    const r = String(reason || '');
    if (r.startsWith('format.') || r === 'option.format_min') return ctx.t('tiles.reasonFormat');
    if (r.startsWith('quantity.') || r.startsWith('motifs') || r.startsWith('perMotif')) return ctx.t('tiles.reasonQuantity');
    if (r.startsWith('hole.')) return ctx.t('tiles.reasonHoles');
    return ctx.t('tiles.reasonOther');
}

const naText = (ctx, reason) => `<small class="lm-tile__na" data-lm-reason="${esc(reason || '')}">${esc(tileReasonText(ctx, reason))}</small>`;

/** Gesamtpreis je Material (alternatives.materials); null = mit diesem Material nicht bestellbar */
function materialTilePrice(ctx, state, alt, m) {
    const entry = alt?.materials?.find((x) => x.id === m.id);
    if (!entry) return '';
    if (entry.total == null) return naText(ctx, entry.reason);
    return `<span class="lm-tile__price lm-tile__total" data-lm-total="${entry.total}">${esc(ctx.t('tiles.total', { price: ctx.fmt.money(entry.total * matrixFactor(state)) }))}</span>`;
}

/**
 * Aufpreis je Wert (alternatives.options.<gruppe>): 0 = aktuelle Wahl bzw. gleich teuer, negativ = günstiger,
 * null = nicht bestellbar. Fehlt die Gruppe (showPriceHint/showPriceHints aus), zeigt die Kachel keinen Preis.
 */
const optionTilePrice = (ctx, state, alt, g) => (v) => {
    const entry = alt?.options?.[g.technicalName]?.find((x) => x.value === v.technicalName);
    if (!entry) return '';
    if (entry.delta == null) {
        // Mindestformat (Vertrag „Mindestformat je Option“): statt Preis „ab 150 × 150 mm“
        const min = entry.reason === 'option.format_min' ? minFormatText(ctx, v) : null;
        return min ? `<small class="lm-tile__na lm-tile__min" data-lm-reason="option.format_min">${esc(min)}</small>` : naText(ctx, entry.reason);
    }
    if (state.config.options[g.technicalName] === v.technicalName) return `<span class="lm-tile__price is-current">${esc(ctx.t('tiles.current'))}</span>`;
    const amount = ctx.fmt.money(Math.abs(entry.delta) * matrixFactor(state));
    const key = Math.abs(entry.delta) < 0.005 ? 'tiles.deltaZero' : (entry.delta > 0 ? 'tiles.deltaPlus' : 'tiles.deltaMinus');
    return `<span class="lm-tile__price${entry.delta < 0 ? ' is-cheaper' : ''}" data-lm-delta="${entry.delta}">${esc(ctx.t(key, { price: amount }))}</span>`;
};

/** Text der Zeile eines Schritts: die Wahl (auch bei Zahlenfeldern der Wert) */
function tilesStepValue(ctx, state, s) {
    const { data, config } = state;
    if (s.kind === 'format') return simpleSummary(ctx, state, 'format');
    if (s.kind === 'material') return materialById(data, config.materialId)?.name || '';
    if (s.kind === 'delivery') {
        const dg = deliveryGroup(data);
        const v = dg ? findValue(dg, config.deliveryValue) : null;
        const info = v ? deliveryInfo(state, v.technicalName) : null;
        return v ? [v.name, info?.date ? ctx.fmt.date(info.date) : null].filter(Boolean).join(' · ') : '';
    }
    const g = getGroup(data, s.group);
    const v = findValue(g, config.options[s.group]);
    let text = (g && chosenValueText(state, g)) || ctx.t(g?.required ? 'option.choose' : 'option.none');
    if (g?.type === 'holes' && v && config.holes?.count) text += ` · ${ctx.fmt.int(config.holes.count)}`;
    return text;
}

/** Fehler eines Schritts – solche Schritte bleiben offen, damit Meldung und Feld sichtbar sind */
function tilesStepHasErrors(state, s, errs) {
    const f = (e) => String(e.field || '');
    if (s.kind === 'format') return errs.some((e) => /^(format|motifs|perMotif|quantity)/.test(f(e) || e.code || ''));
    if (s.kind === 'material') return errs.some((e) => f(e) === 'materialId');
    if (s.kind === 'delivery') return errs.some((e) => f(e) === 'deliveryValue');
    if (s.kind === 'group') {
        const g = getGroup(state.data, s.group);
        return errs.some((e) => f(e) === `options.${s.group}` || f(e) === `inputs.${s.group}` || (g?.type === 'holes' && f(e).startsWith('holes'))
            || (isPanelGroup(state.data, s.group) && f(e).startsWith('panelization')));
    }
    return false;
}

/**
 * Kacheln: Schritte untereinander. Fertige Schritte als Zeile „Material: Aluverbund 3 mm ✓ ändern“, der aktuelle offen
 * mit Kacheln (Bild, Name, Kurztext, Plaketten, Liefertage, Preis je Kachel), nach der Wahl automatisch weiter. Gruppen
 * mit nur einer Möglichkeit sind schon gewählt und nur eine Zeile. Am Ende die Zusammenfassung mit „ändern“ je Zeile.
 * Liste/Karten umschaltbar (gemerkt im Gerät); Preise nur aus calculate (alternatives), nie selbst gerechnet.
 */
export function renderTiles(ctx, state) {
    const { data, config } = state;
    const material = materialById(data, config.materialId);
    const { steps, index } = tilesCurrent(data, state);
    const errs = currentErrors(state);
    const all = allErrors(state);
    const alt = tilesAlternatives(state);
    const dg = deliveryGroup(data);
    const view = state.tilesView || 'cards';
    const questions = steps.filter((s) => !s.auto && s.kind !== 'done');
    const title = (s) => {
        if (s.kind === 'format') return ctx.t('steps.format');
        if (s.kind === 'material') return ctx.t('steps.material');
        if (s.kind === 'delivery') return dg?.name || ctx.t('steps.delivery');
        return getGroup(data, s.group)?.name || s.group;
    };
    const stepTitle = (s, text, n) => `<h3 class="lm-t__title lm-g-title" id="${fieldId(ctx, 'step-title')}" tabindex="-1" data-lm-step-title="${esc(s.key)}">${n ? `<span class="lm-sr">${esc(ctx.t('guided.stepOf', { n, total: questions.length }))} </span>` : ''}${text}</h3>`;
    const nextBtn = (s, blocked) => {
        const toDone = steps.slice(steps.indexOf(s) + 1).every((x) => x.auto || x.kind === 'done');
        return `<div class="lm-t__nav"><button${focusKey(`tiles:next:${s.key}`)} type="button" class="btn btn-primary" data-lm-action="tilesNext" ${blocked ? 'disabled' : ''}>${esc(ctx.t(toDone ? 'tiles.toSummary' : 'guided.next'))}</button></div>`;
    };
    const body = (s) => {
        const n = questions.indexOf(s) + 1;
        if (s.kind === 'format') {
            const blocked = all.some((e) => /^(format|motifs|perMotif|quantity)/.test(String(e.field || e.code || '')));
            return `${stepTitle(s, esc(ctx.t('tiles.formatTitle')), n)}<div class="lm-g-group">${formatQuantityFields(ctx, state)}</div>${nextBtn(s, blocked)}`;
        }
        if (s.kind === 'material') {
            const groups = materialsByCalculation(data);
            const tiles = (c) => `<div class="lm-tiles">${c.items.map((m) => tile(ctx, {
                action: 'material', attrs: `data-lm-value="${esc(m.id)}"`, pressed: m.id === config.materialId, title: m.name, text: m.description || '', image: m.image, picture: materialPictogram(m),
                extra: `${badges(m.badges)}${materialTilePrice(ctx, state, alt, m)}${m.fromPricePerSqm != null && shows(state, 'showFromPrice') ? `<small class="lm-tile__from">${esc(ctx.t('guided.fromPrice', { price: ctx.fmt.money(m.fromPricePerSqm) }))}</small>` : ''}`,
            })).join('')}</div>`;
            return `${stepTitle(s, `${esc(ctx.t('guided.materialTitle'))} ${help(ctx, ctx.t('help.material'), fieldId(ctx, 'tm-h'))}`, n)}
              ${groups.length > 1 ? groups.map((c) => `<div class="lm-g-group"><h4>${esc(c.name)}</h4>${tiles(c)}</div>`).join('') : tiles(groups[0])}
              ${messageList(ctx, state, errorsFor(state, 'materialId'), 'lm-msgs--error')}${nextBtn(s, false)}`;
        }
        if (s.kind === 'delivery') {
            const cutoff = data.orderCutoff ? ctx.t('delivery.cutoff', { time: data.orderCutoff }) : '';
            return `${stepTitle(s, `${esc(ctx.t('guided.deliveryTitle'))} ${help(ctx, dg.helpText || cutoff || ctx.t('help.delivery'), fieldId(ctx, 'td-h'))}`, n)}
              ${deliveryTiles(ctx, state)}${messageList(ctx, state, errorsFor(state, 'deliveryValue'), 'lm-msgs--error')}${nextBtn(s, false)}`;
        }
        const g = getGroup(data, s.group);
        const blocked = all.some((e) => e.field === `options.${s.group}` || e.field === `inputs.${s.group}`) || (isPanelGroup(data, s.group) && all.some((e) => String(e.field || '').startsWith('panelization')));
        return `<div class="lm-g-head">${stepTitle(s, esc(g.name), n)}${infoToggle(ctx, fieldId(ctx, `tg-${g.technicalName}-h`), g.helpText || ctx.t('help.option'), g.name)}</div>
          ${isSwatchGroup(g) && g.mode !== 'fixed' ? swatchList(ctx, state, g, { price: optionTilePrice(ctx, state, alt, g), named: true }) : optionTiles(ctx, state, g, { price: optionTilePrice(ctx, state, alt, g), describe: true })}${replacedHints(ctx, state, g.technicalName)}${messageList(ctx, state, errorsFor(state, `options.${g.technicalName}`), 'lm-msgs--error', 'field', null, groupTileFallback(ctx, state, g))}
          ${inputField(ctx, state, g)}${g.type === 'holes' ? holeFields(ctx, state) : ''}${isPanelGroup(data, g.technicalName) ? panelFields(ctx, state) : ''}${nextBtn(s, blocked)}`;
    };
    const rows = steps.filter((s) => s.kind !== 'done').map((s, i) => {
        const current = i === index;
        const open = current || tilesStepHasErrors(state, s, errs);
        const done = i < index;
        const rowId = fieldId(ctx, `t-${s.key.replace(/[^\w-]/g, '_')}`);
        if (!open) {
            // Gruppen mit nur einer Möglichkeit: gewählt, ohne „ändern“ (und ohne Hinweis zum Ersetzen, der steht in der Box)
            const change = s.auto ? `<span class="lm-t__auto">${esc(ctx.t('tiles.auto'))}</span>`
                : `<button${focusKey(`tiles:open:${s.key}`)} type="button" class="lm-t__change btn btn-link p-0" data-lm-action="tilesStep" data-lm-value="${esc(s.key)}" aria-describedby="${rowId}">${esc(ctx.t('summary.change'))}</button>`;
            const replaced = s.kind === 'group' ? replacedHints(ctx, state, s.group) : '';
            return `<section class="lm-t is-row${done || s.auto ? ' is-done' : ' is-later'}" data-lm-section="${esc(s.key)}">
              <span class="lm-t__mark" aria-hidden="true">${done || s.auto ? '✓' : ''}</span>
              <p class="lm-t__line" id="${rowId}"><b>${esc(title(s))}:</b> <span class="lm-t__val">${esc(tilesStepValue(ctx, state, s))}</span></p>${change}${replaced}</section>`;
        }
        return `<section class="lm-t is-open${current ? ' is-current' : ''}${tilesStepHasErrors(state, s, errs) ? ' is-bad' : ''}" data-lm-section="${esc(s.key)}"${current ? ' aria-current="step"' : ''}>
          <div class="lm-t__body">${body(s)}</div></section>`;
    }).join('');
    let finish = '';
    if (steps[index].kind === 'done') {
        const price = isFresh(state) && state.result?.valid ? state.result.price : null;
        const total = price ? `<p class="lm-t__total" data-lm-total="${price.total}">${esc(ctx.t('tiles.sum', { price: ctx.fmt.money(price.total * matrixFactor(state)), mode: ctx.t(state.gross ? 'price.grossShort' : 'price.netShort') }))}</p>` : '';
        finish = `<section class="lm-t lm-t--finish is-open is-current" data-lm-section="done" aria-current="step"><div class="lm-t__body">
            ${stepTitle({ key: 'done' }, esc(ctx.t('guided.finishTitle')), 0)}${total}
            ${referenceField(ctx, state)}${repeatField(ctx, state, { help })}
            <div class="lm-t__nav">${cartButtons(ctx, state, 'tiles:cart', 'btn btn-primary btn-buy')}</div></div></section>`;
    }
    const switcher = `<div class="lm-tv-switch btn-group btn-group-sm" role="group" aria-label="${esc(ctx.t('tiles.viewLabel'))}">${['list', 'cards'].map((v) => `<button${focusKey(`tiles:view:${v}`)} type="button" class="btn btn-outline-secondary${view === v ? ' active' : ''}" data-lm-action="tilesView" data-lm-value="${v}" aria-pressed="${view === v}">${esc(ctx.t(`tiles.view${v === 'list' ? 'List' : 'Cards'}`))}</button>`).join('')}</div>`;
    return `<div class="lm-tiles-view lm-tv--${view}${material ? '' : ' is-empty'}"><div class="lm-tv-head">${switcher}</div>${rows}${finish}</div>`;
}

/* ---------- rechte Spalte: Preis, Ihr Produkt, Vorschau ---------- */

const CART_SLOT = '<!--lm-cart-->';

/** Hinweise, die schon am Feld stehen (Bohrungen: Zählung aus der Datei unter dem Schalter) – nicht noch einmal im Preis */
const SHOWN_AT_FIELD = new Set(['hole.count_pending']);
/** … dazu „Bezug verworfen“, wenn das Wahlfeld gerade offen dasteht (bei „einfach“ kann es zugeklappt sein) */
const shownAtField = (state, h) => SHOWN_AT_FIELD.has(h.code) || (h.code === 'repeat.dropped' && state.layout !== 'simple' && repeatFieldShown(state));

/**
 * Rückfrage „Format aus Ihrer Datei übernehmen?“ (adopt-format.js, Vertrag contract/format-aus-datei): neues Format und
 * neuer Preis vor der Übernahme; während der Berechnung sind die Knöpfe gesperrt.
 */
export function adoptFormatPanel(ctx, state) {
    const a = state.adoptFormat;
    if (!a) return '';
    const fmt = (f) => `${ctx.fmt.int(f.width)} × ${ctx.fmt.int(f.height)} mm`;
    const price = state.result?.price;
    const gross = state.gross && a.totalGross != null && price?.totalGross != null;
    const now = price ? ctx.fmt.money(gross ? price.totalGross : price.total) : '';
    const next = a.pending ? '' : ctx.fmt.money(gross ? a.totalGross : a.total);
    const id = fieldId(ctx, 'adopt');
    const text = a.pending
        ? ctx.t('adopt.pending', { format: fmt(a) })
        : ctx.t(now ? 'adopt.text' : 'adopt.textNoPrice', { format: fmt(a), from: fmt(a.from), price: next, before: now });
    const off = a.pending ? ' disabled aria-busy="true"' : '';
    return `<div class="lm-adopt alert alert-primary py-2 px-3 small" role="group" aria-labelledby="${id}-t" data-lm-adopt="${esc(`${a.width}x${a.height}`)}">
        <p class="mb-1" id="${id}-t"><b>${esc(ctx.t('adopt.title'))}</b></p>
        <p class="mb-2">${esc(text)}</p>
        <button${focusKey('adopt:yes')} type="button" class="btn btn-primary btn-sm" data-lm-action="adoptYes"${off}>${esc(ctx.t('adopt.yes'))}</button>
        <button${focusKey('adopt:no')} type="button" class="btn btn-outline-secondary btn-sm" data-lm-action="adoptNo">${esc(ctx.t('adopt.no'))}</button>
      </div>`;
}

export function renderPrice(ctx, state) {
    const fresh = isFresh(state);
    const result = state.result;
    const price = result?.price;
    const errs = currentErrors(state);
    const hints = currentHints(state);
    const hasGross = Boolean(price && price.totalGross != null);
    const factor = state.gross && hasGross ? price.totalGross / price.total : 1;
    const toggle = hasGross ? `<span class="lm-toggle btn-group btn-group-sm" role="group" aria-label="${esc(ctx.t('price.toggle'))}">
        <button${focusKey('gross:0')} type="button" class="btn btn-outline-secondary${state.gross ? '' : ' active'}" data-lm-action="gross" data-lm-value="0" aria-pressed="${!state.gross}">${esc(ctx.t('price.net'))}</button>
        <button${focusKey('gross:1')} type="button" class="btn btn-outline-secondary${state.gross ? ' active' : ''}" data-lm-action="gross" data-lm-value="1" aria-pressed="${state.gross}">${esc(ctx.t('price.gross'))}</button></span>` : '';
    let body;
    if (state.netError) {
        body = `<div class="lm-blocked text-danger">${esc(ctx.t('price.netError'))} <button${focusKey('retry')} type="button" class="lm-fix btn btn-sm btn-outline-primary" data-lm-action="retry">${esc(ctx.t('price.retry'))}</button></div>`;
    } else if (errs.length) {
        body = `<div class="lm-blocked text-danger">${esc(ctx.t('price.blocked'))}</div>${messageList(ctx, state, errs, 'lm-msgs--error', 'price')}`;
    } else if (price && result.valid) {
        const minimum = price.minimumApplied ? hints.find((h) => h.code === 'price.minimum_applied') : null;
        const other = hints.filter((h) => h.code !== 'price.minimum_applied' && !/^option\./.test(h.code) && !shownAtField(state, h));
        const kv = `<dl class="lm-kv">
            ${shows(state, 'showPerPiece') ? `<dt>${esc(ctx.t('price.perPiece'))}</dt><dd>${ctx.fmt.money4(price.perPiece * factor)}</dd>` : ''}
            ${shows(state, 'showPerSqm') ? `<dt>${esc(ctx.t('price.perSqm'))}</dt><dd>${ctx.fmt.money(price.perSqm * factor)}</dd>` : ''}
            <dt>${esc(ctx.t('price.quantity'))}</dt><dd>${ctx.fmt.int(price.quantity)}</dd>
            ${shows(state, 'showArea') ? `<dt>${esc(ctx.t('price.area'))}</dt><dd>${ctx.fmt.num(price.area)} m²</dd>` : ''}
            ${shows(state, 'showArea') && price.areas?.billed != null && price.areas.billed > price.area + 1e-9 ? `<dt>${esc(ctx.t('price.billedArea'))}</dt><dd data-lm-billed="${price.areas.billed}">${ctx.fmt.num(price.areas.billed)} m²${price.areas.minArea ? ` <small>(${esc(ctx.t('price.minimumArea', { area: ctx.fmt.num(price.areas.minArea) }))})</small>` : ''}</dd>` : ''}
          </dl>`;
        // einfach: Preisdetails eingeklappt, damit Preis und Warenkorb oben in der (mitlaufenden) Preisbox stehen
        const details = state.layout === 'simple'
            ? `<details class="lm-price__details" data-lm-details="price"><summary${focusKey('details:price')}>${esc(ctx.t('price.details'))}</summary>${kv}</details>` : kv;
        body = `<div class="lm-total ${state.pending || !fresh ? 'is-stale' : ''}" data-lm-total="${price.total}"><span class="lm-total__value">${ctx.fmt.money(price.total * factor)}</span> <small>${esc(ctx.t(state.gross ? 'price.grossLabel' : 'price.netLabel'))}</small></div>
          ${priceComposition(ctx, result, factor)}
          ${CART_SLOT}${details}
          ${minAreaHint(ctx, price)}
          ${minimum ? `<p class="lm-minimum alert alert-info py-2 px-3 mb-0 small" data-lm-code="price.minimum_applied">${esc(minimum.message)}</p>` : ''}
          ${other.length ? `<ul class="lm-msgs lm-msgs--hint">${other.map((h) => `<li data-lm-code="${esc(h.code)}">${esc(h.message)} ${fixButton(ctx, h, 'hint')}</li>`).join('')}</ul>` : ''}`;
    } else if (state.pending || !result || (state.editing && allErrors(state).length > errs.length)) {
        // auch während des Tippens, solange die Meldung zum Feld noch zurückgehalten wird
        body = `<div class="lm-pending" aria-busy="true">${esc(ctx.t('price.pending'))}</div>`;
    } else {
        const info = hints.filter((h) => !/^option\./.test(h.code) && !shownAtField(state, h));
        body = `<div class="lm-none">${esc(ctx.t('price.none'))}</div>${info.length ? `<ul class="lm-msgs lm-msgs--hint">${info.map((h) => `<li data-lm-code="${esc(h.code)}">${esc(h.message)}</li>`).join('')}</ul>` : ''}`;
    }
    const dg = deliveryGroup(state.data);
    const dv = dg ? findValue(dg, state.config.deliveryValue) : null;
    const dInfo = deliveryInfo(state, state.config.deliveryValue);
    const delivery = dv ? `<div class="lm-delivery"><span><b>${esc(ctx.t('delivery.title'))} ${esc(dv.name)}:</b> ${dInfo?.date ? `<time datetime="${esc(dInfo.date)}">${esc(ctx.fmt.date(dInfo.date))}</time>` : esc(deliveryDaysText(ctx, dv) || '')}</span>${deadlineText(ctx, state, dInfo)}${closedText(ctx, dInfo)}</div>` : '';
    const cart = state.layout !== 'guided' ? cartButtons(ctx, state, 'cart', 'btn btn-primary btn-buy w-100') : '';
    // Warenkorb direkt unter dem Preis (vor Details und Lieferung), sonst – ohne Preis – am Ende
    const placed = body.includes(CART_SLOT);
    return `<div class="lm-card card card-body lm-price"><div class="lm-price__head"><h3>${esc(ctx.t('price.title'))}</h3>${toggle}</div>${adoptFormatPanel(ctx, state)}${body.replace(CART_SLOT, cart)}${delivery}${placed ? '' : cart}
      <button${focusKey('share')} type="button" class="lm-link btn btn-link p-0" data-lm-action="share">${esc(ctx.t('share.copy'))}</button>${ctx.fixtureMode ? `<p class="lm-fixture small text-body-secondary">${esc(ctx.t('fixtureMode'))}</p>` : ''}</div>`;
}

/**
 * Restzeit bis zum Annahmeschluss (F3): „Noch 2 Std. 15 Min. bestellen – Lieferung am Do., 24.12.“. Grundlage ist
 * calculate.orderDeadline (Server-Zeit, Ordo-Kalender); ohne die Angabe wie bisher aus orderCutoff und der Browser-Uhr.
 */
export function deadlineText(ctx, state, dInfo) {
    const now = ctx.now();
    const od = state.result?.orderDeadline;
    const st = od ? deadlineStatus(od, state.resultAt, now.getTime()) : null;
    let text = '';
    let attrs = '';
    if (st) {
        const date = dInfo?.date ? ctx.fmt.date(dInfo.date) : '';
        attrs = ` data-lm-countdown="${st.passed ? 'passed' : st.minutesLeft}"`;
        if (st.passed) text = ctx.t('delivery.cutoffPassed', { time: st.cutoff });
        else if (st.day === 'today') {
            const left = { hours: Math.floor(st.minutesLeft / 60), minutes: st.minutesLeft % 60 };
            text = ctx.t(date ? 'delivery.countdown' : 'delivery.countdownNoDate', { ...left, date });
        } else text = ctx.t(date ? 'delivery.nextCutoff' : 'delivery.nextCutoffNoDate', { day: ctx.fmt.date(st.date), time: st.cutoff, date });
    } else {
        const cut = cutoffStatus(state.data.orderCutoff, now);
        // am Wochenende gibt es „heute“ keinen Annahmeschluss – dann nur die Regel nennen, nicht „für heute vorbei“
        const weekend = now.getDay() === 0 || now.getDay() === 6;
        if (cut && weekend) text = ctx.t('delivery.cutoff', { time: cut.time });
        else if (cut) text = cut.passed ? ctx.t('delivery.cutoffPassed', { time: cut.time }) : `${ctx.t('delivery.cutoff', { time: cut.time })} · ${ctx.t('delivery.cutoffLeft', { hours: Math.floor(cut.minutesLeft / 60), minutes: cut.minutesLeft % 60 })}`;
    }
    return text ? `<span class="lm-muted lm-delivery__deadline"${attrs}>${esc(text)}</span>` : '';
}

/** Betriebsferien bzw. Feiertage bis zum Liefertermin (delivery[].closedDays, F3) */
export function closedText(ctx, dInfo) {
    const ranges = closedRanges(dInfo?.closedDays);
    if (!ranges.length) return '';
    const list = ranges.map((r) => (r.from === r.to ? ctx.fmt.date(r.from) : `${ctx.fmt.date(r.from)} – ${ctx.fmt.date(r.to)}`)).join(', ');
    return `<span class="lm-delivery__closed small" data-lm-closed="${esc(dInfo.closedDays.join(','))}">${esc(ctx.t('delivery.closed', { list }))}</span>`;
}

export function renderSummary(ctx, state) {
    const { data, config } = state;
    const material = materialById(data, config.materialId);
    const guided = state.layout === 'guided';
    const link = (step, focus) => (guided
        ? ` <button${focusKey(`summary:${step}:${focus}`)} type="button" class="lm-link btn btn-link p-0" data-lm-action="step" data-lm-value="${esc(step)}">${esc(ctx.t('summary.change'))}</button>`
        : ` <button${focusKey(`summary:${step}:${focus}`)} type="button" class="lm-link btn btn-link p-0" data-lm-action="focus" data-lm-value="${esc(fieldId(ctx, focus))}">${esc(ctx.t('summary.change'))}</button>`);
    const split = material?.calculation?.motifMode === 'split';
    const qty = split ? `${ctx.fmt.int(config.perMotif)} (${ctx.fmt.int(config.motifs)} ${ctx.t('field.motifs')})` : `${ctx.fmt.int(config.motifs)} × ${ctx.fmt.int(config.perMotif)} = ${ctx.fmt.int(config.motifs * config.perMotif)}`;
    const dg = deliveryGroup(data);
    const dv = dg ? findValue(dg, config.deliveryValue) : null;
    const rows = [
        [ctx.t('summary.material'), material?.name || '', link('material', 'material')],
        [ctx.t('summary.format'), `${ctx.fmt.int(config.format.width)} × ${ctx.fmt.int(config.format.height)} mm`, link('format', 'width')],
        ...optionGroups(data, state).map((g) => [g.name, chosenValueText(state, g) || ctx.t(g.required ? 'option.choose' : 'option.none'), link(`group:${g.technicalName}`, `g-${g.technicalName}`)]),
        [ctx.t('summary.quantity'), `${qty} ${ctx.t('summary.pieces')}`, link('format', 'motifs')],
    ];
    if (dv) rows.push([ctx.t('summary.delivery'), dv.name, link('delivery', 'delivery')]);
    if (config.reference) rows.push([ctx.t('field.reference'), config.reference, link('delivery', 'reference')]);
    if (config.repeatOf) rows.push([ctx.t('summary.repeat'), repeatLabel(chosenEntry(state) || config.repeatOf), state.repeat?.enabled ? link('delivery', 'rp') : '']);
    // einklappbar (mount.js merkt sich den Zustand über das Neuzeichnen), damit die mitlaufende Spalte niedrig bleiben kann
    return `<details class="lm-card card card-body lm-summary" data-lm-details="summary" open><summary${focusKey('details:summary')}><h3>${esc(ctx.t('summary.title'))}</h3></summary><dl>${rows.map(([k, v, l]) => `<dt>${esc(k)}</dt><dd>${esc(v)}${l}</dd>`).join('')}</dl></details>`;
}

/** Radius der Bohrungen in der Skizze (SVG-Einheiten) */
const HOLE_R = 2.6;

/**
 * Mittelpunkte der vier Eckbohrungen in einem Blatt (x, y, w, h) mit Eckradius `r`, Abstand `d` zum Rand.
 * Ist die Ecke stärker gerundet als `d` (abgerundet, Freiform), liegt die Bohrung auf der Winkelhalbierenden im Abstand
 * `d` zur Rundung – nie in der weggeschnittenen Ecke (Wunsch 04.12.). Sonst wie bisher `d` von beiden Kanten.
 */
export function holePositions(x, y, w, h, r, d) {
    const radius = Math.max(0, Math.min(r, w / 2, h / 2));
    const off = radius > d ? radius - (radius - d) / Math.SQRT2 : d;
    return [[x + off, y + off], [x + w - off, y + off], [x + off, y + h - off], [x + w - off, y + h - off]];
}

/**
 * Druckdatei statt Skizze (LdProba, artwork.js): Bild deckt mediaMm ab, das Endformat liegt um bleedMm eingerückt.
 * Außerhalb des Endformats (Beschnitt) abgeblendet, Sicherheitsabstand gestrichelt; Schnittmarken, Kontur und Bohrungen
 * bleiben als Overlay. Maßstäblich zur Datei (anders als die Skizze).
 */
function artworkPreview(ctx, state, art, { contour, bad }) {
    const { trim, bleed, media, safety } = art;
    const maxW = 250; const maxH = 160;
    const s = Math.min(maxW / media.width, maxH / media.height);
    const mw = media.width * s; const mh = media.height * s;
    const mx = (320 - mw) / 2; const my = 20 + (maxH - mh) / 2;
    const x = mx + bleed.left * s; const y = my + bleed.top * s; const w = trim.width * s; const h = trim.height * s;
    const r = contour ? Math.min(w, h) * 0.18 : 1.5;
    const n = (v) => Math.round(v * 100) / 100;
    const crop = (cx, cy, dx, dy) => `<path d="M${n(cx + dx * 4)} ${n(cy)} h${dx * 12} M${n(cx)} ${n(cy + dy * 4)} v${dy * 12}" class="lm-pv__crop"/>`;
    const holeMarks = holeMarksSvg(sketchHoles(state), { x, y, w, h, r, s, W: trim.width, H: trim.height }, holePositions);
    const sx = safety.left * s; const sy = safety.top * s;
    const sw = w - (safety.left + safety.right) * s; const sh = h - (safety.top + safety.bottom) * s;
    const safe = (safety.top || safety.right || safety.bottom || safety.left) && sw > 0 && sh > 0
        ? `<rect x="${n(x + sx)}" y="${n(y + sy)}" width="${n(sw)}" height="${n(sh)}" rx="${n(Math.max(0, r - Math.max(sx, sy)))}" class="lm-pv__safe"/>` : '';
    const mask = `${ctx.uid}-pv-bleed`;
    const size = { width: ctx.fmt.int(trim.width), height: ctx.fmt.int(trim.height) };
    const label = `${size.width} × ${size.height} mm${bad ? ` – ${ctx.t('preview.outside')}` : ''}`;
    return `<div class="lm-card card card-body lm-preview lm-preview--artwork"><h3>${esc(ctx.t('preview.title'))}</h3>
      <svg viewBox="0 0 320 ${maxH + 64}" role="img" aria-label="${esc(ctx.t('preview.artworkLabel', size))}" class="lm-pv lm-pv--artwork ${bad ? 'is-bad' : ''}">
        <defs><mask id="${esc(mask)}"><rect x="${n(mx)}" y="${n(my)}" width="${n(mw)}" height="${n(mh)}" fill="#fff"/><rect x="${n(x)}" y="${n(y)}" width="${n(w)}" height="${n(h)}" rx="${n(r)}" fill="#000"/></mask></defs>
        <image href="${esc(art.imageUrl)}" x="${n(mx)}" y="${n(my)}" width="${n(mw)}" height="${n(mh)}" preserveAspectRatio="none"/>
        <rect x="${n(mx)}" y="${n(my)}" width="${n(mw)}" height="${n(mh)}" mask="url(#${esc(mask)})" class="lm-pv__bleed"/>
        ${crop(x, y, -1, -1)}${crop(x + w, y, 1, -1)}${crop(x, y + h, -1, 1)}${crop(x + w, y + h, 1, 1)}
        <rect x="${n(x)}" y="${n(y)}" width="${n(w)}" height="${n(h)}" rx="${n(r)}" class="lm-pv__trim"/>
        ${safe}${holeMarks}
        <text x="160" y="${n(my + mh + 26)}" text-anchor="middle" class="lm-pv__text">${esc(label)}</text>
      </svg><p class="lm-muted lm-small">${esc(ctx.t('preview.artworkCaption'))}</p></div>`;
}

/** Vorschau des Endformats mit Schnittmarken; Bohrungen/Kontur nur als Andeutung (reine Anzeige). */
export function renderPreview(ctx, state) {
    const { config } = state;
    const { width, height } = config.format;
    const bad = currentErrors(state).some((e) => (e.field || '').startsWith('format'));
    const maxW = 250; const maxH = 160;
    const s = Math.min(maxW / width, maxH / height);
    const w = Math.max(16, width * s); const h = Math.max(16, height * s);
    const x = (320 - w) / 2; const y = 20 + (maxH - h) / 2;
    const opts = Object.entries(config.options || {});
    // Konturschnitt nur aus Schnitt-Gruppen – „nach Bohrkontur“ (Gruppe vom Typ holes) rundet die Platte nicht
    const contour = opts.some(([g, v]) => getGroup(state.data, g)?.type !== 'holes' && /kontur|contour|freiform/i.test(v));
    // Teilung: maßstäbliche Skizze mit Bahnen hat Vorrang; sonst die Druckdatei, wenn LdProba eine meldet
    if (state.artwork && !panelPreviewSvg(ctx, state, { bad })) return artworkPreview(ctx, state, state.artwork, { contour, bad });
    const r = contour ? Math.min(w, h) * 0.18 : 1.5;
    const crop = (cx, cy, dx, dy) => `<path d="M${cx + dx * 4} ${cy} h${dx * 12} M${cx} ${cy + dy * 4} v${dy * 12}" class="lm-pv__crop"/>`;
    // Bohrungen maßstäblich mit Randabstand (I8); alte Werte ohne Lage nur als Andeutung in den Ecken
    const holeMarks = holeMarksSvg(sketchHoles(state), { x, y, w, h, r, s, W: width, H: height }, holePositions);
    const label = `${ctx.fmt.int(width)} × ${ctx.fmt.int(height)} mm${bad ? ` – ${ctx.t('preview.outside')}` : ''}`;
    // Teilung: maßstäbliche Skizze mit Bahnen, Überlappung und Lineal (F17)
    const panelSvg = panelPreviewSvg(ctx, state, { bad });
    if (panelSvg) {
        return `<div class="lm-card card card-body lm-preview"><h3>${esc(ctx.t('preview.title'))}</h3>${panelSvg}${previewToggles(ctx, state)}
          <p class="lm-muted lm-small">${esc(ctx.t('preview.panelsCaption'))}</p></div>`;
    }
    return `<div class="lm-card card card-body lm-preview"><h3>${esc(ctx.t('preview.title'))}</h3>
      <svg viewBox="0 0 320 ${maxH + 64}" role="img" aria-label="${esc(ctx.t('preview.label', { width: ctx.fmt.int(width), height: ctx.fmt.int(height) }))}" class="lm-pv ${bad ? 'is-bad' : ''}">
        ${crop(x, y, -1, -1)}${crop(x + w, y, 1, -1)}${crop(x, y + h, -1, 1)}${crop(x + w, y + h, 1, 1)}
        <rect x="${x}" y="${y}" width="${w}" height="${h}" rx="${r}" class="lm-pv__sheet"/>
        <rect x="${x + w * 0.12}" y="${y + h * 0.3}" width="${w * 0.5}" height="${Math.max(3, h * 0.12)}" class="lm-pv__art1"/>
        <rect x="${x + w * 0.12}" y="${y + h * 0.52}" width="${w * 0.72}" height="${Math.max(2, h * 0.06)}" class="lm-pv__art2"/>
        ${holeMarks}
        <text x="160" y="${y + h + 26}" text-anchor="middle" class="lm-pv__text">${esc(label)}</text>
      </svg><p class="lm-muted lm-small">${esc(ctx.t('preview.caption'))}</p></div>`;
}

/* ---------- Gesamtansicht ---------- */

/**
 * Warenkorb-Knopf. Im Änderungsmodus („Konfiguration ändern“ aus dem Warenkorb, ctx.edit = { lineItemId, cartUrl })
 * heißt er „Änderung übernehmen“ und ersetzt die Position; daneben unauffällig „Als neue Position hinzufügen“ und
 * „Abbrechen“ (zurück zum Warenkorb).
 */
export function cartButtons(ctx, state, key, cls) {
    const disabled = canOrder(state) ? '' : 'disabled';
    if (!ctx.edit) return `<button${focusKey(key)} type="button" class="${cls}" data-lm-action="cart" ${disabled}>${esc(ctx.t('cart.add'))}</button>`;
    const cancel = ctx.edit.cartUrl ? `<a class="btn btn-link btn-sm" href="${esc(ctx.edit.cartUrl)}" data-lm-action="cart-cancel">${esc(ctx.t('cart.cancel'))}</a>` : '';
    return `<button${focusKey(key)} type="button" class="${cls}" data-lm-action="cart" ${disabled}>${esc(ctx.t('cart.apply'))}</button>
      <span class="lm-edit-more"><button${focusKey(`${key}:new`)} type="button" class="btn btn-link btn-sm" data-lm-action="cart-new" ${disabled}>${esc(ctx.t('cart.addNew'))}</button>${cancel}</span>`;
}

/** Hinweis oben im Änderungsmodus */
export function renderEditNote(ctx) {
    return ctx.edit ? `<div class="lm-edit-note alert alert-info" role="note" data-lm-edit-line-item="${esc(ctx.edit.lineItemId)}">${esc(ctx.t('cart.editNote'))}</div>` : '';
}

export function renderConfigurator(ctx, state) {
    const { data } = state;
    const switcher = data.allowLayoutSwitch ? `<div class="lm-switch btn-group" role="group" aria-label="${esc(ctx.t('layout.label'))}">
        ${LAYOUTS.map((l) => `<button${focusKey(`layout:${l}`)} type="button" class="btn btn-outline-primary${state.layout === l ? ' active' : ''}" data-lm-action="layout" data-lm-value="${l}" aria-pressed="${state.layout === l}">${esc(ctx.t(`layout.${l}`))}</button>`).join('')}</div>` : '';
    const views = { guided: renderGuided, simple: renderSimple, compact: renderCompact, tiles: renderTiles };
    const view = (views[state.layout] || renderCompact)(ctx, state);
    // einfach und Kacheln: die Schritte fassen sich selbst zu Zeilen zusammen, „Ihr Produkt“ wäre doppelt
    return `<div class="lm-cfg lm-cfg--${state.layout}" data-lm-layout="${state.layout}">
      <div class="lm-cfg__head"><h2 class="lm-cfg__title">${esc(ctx.t('title'))}</h2>${switcher}</div>
      <div class="lm-cfg__grid">
        <div class="lm-cfg__main">${renderEditNote(ctx)}${renderNotice(ctx, state)}<div class="lm-card card lm-view">${view}</div></div>
        <aside class="lm-cfg__aside">${renderPrice(ctx, state)}${state.layout === 'simple' || state.layout === 'tiles' ? '' : renderSummary(ctx, state)}${renderPreview(ctx, state)}</aside>
      </div>
    </div>`;
}
