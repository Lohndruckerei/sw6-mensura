/**
 * Bohrungen im Konfigurator (I8, Vertrag docs/contract/README.md „Bohrungen“):
 * Felder nach der Lage (Anzahl bei even, automatisch/selbst bei contour, Durchmesser, Randabstand) und die Bohrungen
 * maßstäblich in Skizze bzw. Dateivorschau. Die Lage selbst wählt der Kunde über die Optionsgruppe (Kacheln/Liste).
 * Gerechnet und endgültig geprüft wird im Backend; hier nur Eingaben, Anzeige und die sofortige Prüfung aus state.js.
 */

import { currentErrors, effectiveEdgeMm, holeChoice, holeCountOf, holeField, holesInput } from './state.js';
import { esc } from './util.js';

const fid = (ctx, name) => `${ctx.uid}-${name}`;
const focusKey = (key) => ` data-lm-focus-key="${esc(key)}"`;

// wie helpIcon in render.js (dort nicht importierbar: render.js importiert dieses Modul)
function helpIcon(ctx, text, id) {
    if (ctx.simpleInfos) { ctx.simpleInfos.set(id, text); return `<!--lm-info:${id}-->`; }
    return `<span class="lm-help" tabindex="0" role="button"${focusKey(`help:${id}`)} aria-label="${esc(ctx.t('help.label'))}: ${esc(text)}" aria-describedby="${id}">?<span class="lm-help__tip" role="tooltip" id="${id}">${esc(text)}</span></span>`;
}

const mmText = (ctx, v) => `${ctx.fmt.num(v, 1)} mm`;

/**
 * Bohrungen je Motiv, wenn die Motive verschieden viele haben (I8-10 a): „Motiv 1: 4, Motiv 2: 2 Bohrungen“.
 * Aus der frischen calculate-Antwort (holes.perMotif, maßgeblich) bzw. vorher aus der Zählung der Datei (Proba);
 * leer, wenn alle gleich sind oder nichts bekannt ist.
 */
export function perMotifText(ctx, state) {
    const fromServer = state.result?.holes?.perMotif;
    const list = Array.isArray(fromServer) && fromServer.length ? fromServer : state.holeAnalysis?.perMotif || [];
    if (list.length < 2 || new Set(list).size < 2) return '';
    const items = list.map((count, i) => ctx.t('holes.motif', { n: ctx.fmt.int(i + 1), count: count == null ? '?' : ctx.fmt.int(count) }));
    return ctx.t('holes.fromFilePerMotif', { list: items.join(', ') });
}

/**
 * Felder zur gewählten Lage – nur, was die Lage braucht. Leer bei „keine“, alten Werten ohne holePattern und ohne
 * Gruppe vom Typ holes. `errorText`/`fixButton` kommen aus render.js (gleiche Meldungen wie überall).
 */
export function holesFields(ctx, state, { errorText, fixButton }) {
    const { data, config } = state;
    const choice = holeChoice(data, config);
    const input = holesInput(data, config, state.holeAnalysis);
    if (!choice || !input) return '';
    const { pattern, settings } = choice;
    const raw = config.holes || {};
    const errs = currentErrors(state).filter((e) => holeField(e));
    const at = (field) => errs.filter((e) => holeField(e) === field);
    const msgs = (field, id) => {
        const list = at(field);
        return list.length ? `<ul class="lm-msgs lm-msgs--error invalid-feedback d-block" id="${id}">${list.map((e) => `<li data-lm-code="${esc(e.code)}"><span>${esc(errorText(ctx, state, e))}</span> ${fixButton(ctx, e)}</li>`).join('')}</ul>` : '';
    };
    const aria = (field, id) => (at(field).length ? ` aria-describedby="${id}" aria-invalid="true"` : '');
    const bad = (field) => (at(field).length ? ' is-invalid' : '');
    const parts = [];

    const countField = () => {
        const id = fid(ctx, 'hcount');
        const range = pattern === 'even' ? settings.evenCount || {} : {};
        const helpText = pattern === 'even' && range.min != null && range.max != null
            ? ctx.t('help.holeCountEven', { min: ctx.fmt.int(range.min), max: ctx.fmt.int(range.max) }) : ctx.t('help.holeCount');
        return `<div class="lm-field lm-field--hcount"><label class="form-label" for="${id}">${esc(ctx.t('holes.count'))} ${helpIcon(ctx, helpText, `${id}-h`)}</label>
          <input id="${id}" type="number" inputmode="numeric" step="1" min="${range.min ?? 1}"${range.max != null ? ` max="${range.max}"` : ''} value="${esc(raw.count ?? '')}" data-lm-field="holeCount" class="form-control${bad('holes.count')}"${aria('holes.count', `${id}-msg`)}>${msgs('holes.count', `${id}-msg`)}</div>`;
    };

    if (pattern === 'even') parts.push(countField());
    if (pattern === 'contour') {
        const source = input.source;
        const btn = (value) => `<button${focusKey(`holeSource:${value}`)} type="button" class="btn btn-outline-primary${source === value ? ' active' : ''}" data-lm-action="holeSource" data-lm-value="${value}" aria-pressed="${source === value}">${esc(ctx.t(value === 'auto' ? 'holes.sourceAuto' : 'holes.sourceManual'))}</button>`;
        const label = fid(ctx, 'hsrc');
        parts.push(`<div class="lm-field lm-field--hsource"><span class="form-label" id="${label}">${esc(ctx.t('holes.source'))} ${helpIcon(ctx, ctx.t('help.holeSource'), `${label}-h`)}</span>
          <div class="btn-group btn-group-sm lm-holes__source" role="group" aria-labelledby="${label}">${btn('auto')}${btn('manual')}</div></div>`);
        if (source === 'manual') parts.push(countField());
        else {
            // Zahl aus der Datei; Datei ausgewertet, aber nicht sicher gezählt → selbst eingeben anbieten; noch keine Datei → später
            const count = holeCountOf(choice, raw, state.holeAnalysis);
            const analysed = Boolean(state.holeAnalysis);
            const status = count != null ? 'file' : analysed ? 'uncertain' : 'pending';
            const text = {
                file: perMotifText(ctx, state) || ctx.t('holes.fromFile', { count: ctx.fmt.int(count ?? 0) }),
                uncertain: ctx.t('holes.uncertain'),
                pending: ctx.t('holes.pending'),
            }[status];
            const manual = status === 'uncertain' ? ` <button${focusKey('holeSource:manual:status')} type="button" class="btn btn-link btn-sm p-0 align-baseline" data-lm-action="holeSource" data-lm-value="manual">${esc(ctx.t('holes.enterManually'))}</button>` : '';
            parts.push(`<p class="lm-holes__status lm-small" data-lm-hole-status="${status}">${esc(text)}${manual}</p>`);
        }
    }

    // Durchmesser: Liste aus holes.diameters (Anzeige nur aus label, I8-12 offen), optional eigener Wert
    const did = fid(ctx, 'hdia');
    const listed = settings.diameters.some((d) => d.mm === input.diameterMm);
    const custom = settings.freeDiameter && (raw.customDiameter || !listed);
    const options = settings.diameters.map((d) => `<option value="${esc(d.mm)}" ${!custom && d.mm === input.diameterMm ? 'selected' : ''}>${esc(d.label || mmText(ctx, d.mm))}</option>`).join('')
        + (settings.freeDiameter ? `<option value="custom" ${custom ? 'selected' : ''}>${esc(ctx.t('holes.diameterOther'))}</option>` : '');
    const free = custom ? `<input id="${fid(ctx, 'hdiafree')}" type="number" inputmode="decimal" step="0.1" min="${settings.minDiameterMm}" value="${esc(raw.diameterMm ?? '')}" placeholder="${esc(ctx.fmt.num(settings.defaultDiameterMm, 1))}" data-lm-field="holeDiameterFree" class="form-control lm-holes__free${bad('holes.diameterMm')}" aria-label="${esc(ctx.t('holes.diameterFree'))}"${aria('holes.diameterMm', `${did}-msg`)}>` : '';
    parts.push(`<div class="lm-field lm-field--hdia"><label class="form-label" for="${did}">${esc(ctx.t('holes.diameter'))} ${helpIcon(ctx, ctx.t('help.holeDiameter', { min: ctx.fmt.num(settings.minDiameterMm, 1) }), `${did}-h`)}</label>
      <div class="lm-holes__dia"><select class="form-select${custom ? '' : bad('holes.diameterMm')}" id="${did}" data-lm-field="holeDiameter"${custom ? '' : aria('holes.diameterMm', `${did}-msg`)}>${options}</select>${free}</div>${msgs('holes.diameterMm', `${did}-msg`)}</div>`);

    // Randabstand (Mitte Bohrung zum Rand) mit Vorgabe; nicht bei Bohrkontur (Lage kommt aus der Datei)
    if (pattern !== 'contour') {
        const eid = fid(ctx, 'hedge');
        // Platzhalter = Rand, mit dem ohne Eingabe gerechnet wird: max(Vorgabe, Faktor × Ø), z. B. Ø 8 → 16
        const edgeDefault = effectiveEdgeMm(settings, input.diameterMm, {});
        parts.push(`<div class="lm-field lm-field--hedge"><label class="form-label" for="${eid}">${esc(ctx.t('holes.edge'))} ${helpIcon(ctx, ctx.t('help.holeEdge', { mm: ctx.fmt.num(edgeDefault, 1), factor: ctx.fmt.num(settings.edgeMinFactor, 1) }), `${eid}-h`)}</label>
          <input id="${eid}" type="number" inputmode="decimal" step="1" min="1" value="${esc(raw.edgeMm ?? '')}" placeholder="${esc(ctx.fmt.num(edgeDefault, 1))}" data-lm-field="holeEdge" class="form-control${bad('holes.edgeMm')}"${aria('holes.edgeMm', `${eid}-msg`)}>${msgs('holes.edgeMm', `${eid}-msg`)}</div>`);
    }
    return `<div class="lm-holes" data-lm-holes="${esc(pattern)}"><div class="lm-row">${parts.join('')}</div></div>`;
}

/**
 * Lage der Bohrungen in mm (Ursprung oben links) für ein Format `W` × `H` mit Randabstand `e` (Mitte zum Rand).
 * corners: 4 Ecken; top/bottom: 2 Ecken oben/unten; even: Ecken, die übrigen gleichmäßig nach Kantenlänge verteilt
 * (unter 4: oben, bei 3 eine unten Mitte); contour/none: keine (Lage steht in der Datei).
 */
export function holePointsMm(pattern, count, W, H, e) {
    const L = e; const R = W - e; const T = e; const B = H - e;
    if (pattern === 'corners') return [[L, T], [R, T], [L, B], [R, B]];
    if (pattern === 'top') return [[L, T], [R, T]];
    if (pattern === 'bottom') return [[L, B], [R, B]];
    if (pattern !== 'even' || !Number.isInteger(count) || count < 1) return [];
    if (count === 1) return [[W / 2, T]];
    if (count === 2) return [[L, T], [R, T]];
    if (count === 3) return [[L, T], [R, T], [W / 2, B]];
    const edges = [
        { len: R - L, at: (t) => [L + t * (R - L), T] }, { len: R - L, at: (t) => [L + t * (R - L), B] },
        { len: B - T, at: (t) => [L, T + t * (B - T)] }, { len: B - T, at: (t) => [R, T + t * (B - T)] },
    ];
    // übrige Bohrungen nach Kantenlänge verteilen (größter Rest), je Kante gleichmäßig zwischen den Ecken
    const extra = count - 4;
    const total = edges.reduce((sum, x) => sum + Math.max(0, x.len), 0) || 1;
    const shares = edges.map((x) => (extra * Math.max(0, x.len)) / total);
    const n = shares.map(Math.floor);
    let rest = extra - n.reduce((a, b) => a + b, 0);
    shares.map((v, i) => [v - Math.floor(v), i]).sort((a, b) => b[0] - a[0] || a[1] - b[1]).forEach(([, i]) => { if (rest > 0) { n[i] += 1; rest -= 1; } });
    const pts = [[L, T], [R, T], [L, B], [R, B]];
    edges.forEach((x, i) => { for (let k = 1; k <= n[i]; k += 1) pts.push(x.at(k / (n[i] + 1))); });
    return pts;
}

/**
 * Bohrungen für die Skizze: Lage, Anzahl, Durchmesser, Randabstand aus der Auswahl; null ohne Bohrungen.
 * Alte Werte ohne holePattern (z. B. „bohrung: ja“) und Gruppen ohne Typ holes: wie bisher 4 Ecken als Andeutung.
 */
export function sketchHoles(state) {
    const { data, config } = state;
    const choice = holeChoice(data, config);
    if (choice?.pattern) {
        if (choice.pattern === 'none' || choice.pattern === 'contour') return null;
        const input = holesInput(data, config, state.holeAnalysis);
        return { pattern: choice.pattern, count: holeCountOf(choice, config.holes || {}, state.holeAnalysis), diameterMm: input.diameterMm, edgeMm: effectiveEdgeMm(choice.settings, input.diameterMm, config.holes || {}), scaled: true };
    }
    const legacy = Object.entries(config.options || {}).some(([g, v]) => /bohr|loch|hole|oese|öse/i.test(g) && !/^(nein|no|none|keine|ohne)$/i.test(v));
    return legacy ? { pattern: 'corners', scaled: false } : null;
}

/**
 * Kreise der Bohrungen in einem Blatt (px: x, y, w, h, Eckradius r) mit Maßstab `s` (px je mm) für Format W × H mm.
 * Maßstäblich, aber nie unsichtbar klein: Radius mindestens 1,6 px, Mittelpunkt mindestens Radius + 1 px vom Rand.
 */
export function holeMarksSvg(holes, { x, y, w, h, r, s, W, H }, cornerPositions) {
    if (!holes) return '';
    const n = (v) => Math.round(v * 100) / 100;
    const circle = ([cx, cy], rad) => `<circle cx="${n(cx)}" cy="${n(cy)}" r="${n(rad)}" class="lm-pv__hole"/>`;
    if (!holes.scaled) {
        const inset = Math.max(2.6 + 2, Math.min(8, w / 6, h / 6));
        return cornerPositions(x, y, w, h, r, inset).map((p) => circle(p, 2.6)).join('');
    }
    const rad = Math.max(1.6, (holes.diameterMm / 2) * s);
    const edgePx = Math.max(rad + 1, holes.edgeMm * s);
    // Ecken bei gerundeter Kontur wie bisher auf der Winkelhalbierenden (holePositions in render.js)
    if (holes.pattern === 'corners') return cornerPositions(x, y, w, h, r, edgePx).map((p) => circle(p, rad)).join('');
    const e = edgePx / s;
    return holePointsMm(holes.pattern, holes.count, W, H, e).map(([px, py]) => circle([x + px * (w / W), y + py * (h / H)], rad)).join('');
}
