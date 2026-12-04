/**
 * Modul Teilung im Konfigurator (docs/FOLIEN.md E-F4/E-F5, F5, F17; Vertrag „Teilung und Rohformate“):
 * Eingaben zur Teilung, Hinweis auf die verfügbaren Breiten und maßstäbliche Vorschau der Bahnen.
 * Gerechnet wird nur im Backend – das Frontend zeichnet den Plan aus calculate (panelization.plan, mm, Ursprung oben links).
 */

import { currentErrors, getGroup, materialById, panelizationInfo, panelModeOf } from './state.js';
import { esc } from './util.js';

const fid = (ctx, name) => `${ctx.uid}-${name}`;

// wie helpIcon in render.js (dort nicht importierbar: render.js importiert dieses Modul); Kennung für den Fokus
function helpIcon(ctx, text, id) {
    // Darstellung „einfach“: Platzhalter, render.js liftInfos() macht daraus „i“ und ausklappbaren Text
    if (ctx.simpleInfos) { ctx.simpleInfos.set(id, text); return `<!--lm-info:${id}-->`; }
    return `<span class="lm-help" tabindex="0" role="button" data-lm-focus-key="help:${esc(id)}" aria-label="${esc(ctx.t('help.label'))}: ${esc(text)}" aria-describedby="${id}">?<span class="lm-help__tip" role="tooltip" id="${id}">${esc(text)}</span></span>`;
}

function errorsAt(state, field, errorText, ctx, fixButton) {
    const list = currentErrors(state).filter((e) => e.field === field);
    if (!list.length) return '';
    // ohne role="alert" (bei jedem Neuzeichnen neu vorgelesen); Ansage zentral über die Live-Region in mount.js
    return `<ul class="lm-msgs lm-msgs--error invalid-feedback d-block">${list.map((e) => `<li data-lm-code="${esc(e.code)}"><span>${esc(errorText(ctx, state, e))}</span> ${fixButton(ctx, e)}</li>`).join('')}</ul>`;
}

const directionLabel = (ctx, d) => ctx.t(d === 'vertical' ? 'panel.directionVertical' : d === 'horizontal' ? 'panel.directionHorizontal' : 'panel.directionAuto');

/** Rohformate als Text: Rolle „1.370 mm“, Platte „1.500 × 3.050 mm“ */
function rawFormatsText(ctx, formats) {
    return formats.map((f) => (f.length ? `${ctx.fmt.int(f.width)} × ${ctx.fmt.int(f.length)} mm` : `${ctx.fmt.int(f.width)} mm`)).join(' / ');
}

/**
 * Hinweis unter dem Format (auch bei Konturschnitt): verfügbare Breiten des Materials, ungeteilt bedruckbares
 * Höchstmaß aus calculate (hängt vom Rand der Schnittart ab) und ob größere Formate geteilt werden.
 */
export function maxSizeHint(ctx, state) {
    const material = materialById(state.data, state.config.materialId);
    const pz = material?.panelization;
    if (!pz?.rawFormats?.length) return '';
    const info = panelizationInfo(state);
    const max = info?.maxSize;
    const parts = [ctx.t('panel.rawFormats', { list: rawFormatsText(ctx, pz.rawFormats) })];
    if (max?.width) parts.push(max.length ? ctx.t('panel.maxSizePlate', { width: ctx.fmt.int(max.width), length: ctx.fmt.int(max.length) }) : ctx.t('panel.maxSize', { width: ctx.fmt.int(max.width) }));
    parts.push(ctx.t(pz.allowed ? 'panel.splitAllowed' : 'panel.splitNotAllowed'));
    return `<div class="lm-panel-hint lm-limit" data-lm-panel-hint>${esc(parts.join(' · '))} ${helpIcon(ctx, ctx.t('help.panelWidths'), fid(ctx, 'pw-h'))}</div>`;
}

/**
 * Eingaben zur Teilung – nur, wenn calculate eine Teilung verlangt (panelization.required) und eine Teilungsart gewählt
 * ist. Welche Felder: nach panelMode des gewählten Werts (auto: Richtung + Überlappung; custom: + Bahnen; individual: Kommentar).
 */
export function panelizationFields(ctx, state, { errorText, fixButton }) {
    const { data, config } = state;
    const info = panelizationInfo(state);
    const mode = panelModeOf(data, config);
    if (!info?.required || info.allowed === false || !mode) return '';
    const material = materialById(data, config.materialId);
    const p = config.panelization || {};
    const defaultOverlap = material?.panelization?.overlap ?? 0;
    const err = (field) => errorsAt(state, field, errorText, ctx, fixButton);
    const bad = (field) => currentErrors(state).some((e) => e.field === field);

    const direction = mode === 'individual' ? '' : `<div class="lm-field"><label class="form-label" for="${fid(ctx, 'pdir')}">${esc(ctx.t('panel.direction'))} ${helpIcon(ctx, ctx.t('help.panelDirection'), fid(ctx, 'pdir-h'))}</label>
        <select class="form-select" id="${fid(ctx, 'pdir')}" data-lm-field="panelDirection">${['auto', 'vertical', 'horizontal'].map((d) => `<option value="${d}" ${(p.direction || 'auto') === d ? 'selected' : ''}>${esc(directionLabel(ctx, d))}</option>`).join('')}</select></div>`;
    const panels = mode !== 'custom' ? '' : `<div class="lm-field ${bad('panelization.panels') ? 'is-bad' : ''}"><label class="form-label" for="${fid(ctx, 'ppan')}">${esc(ctx.t('panel.panels'))} ${helpIcon(ctx, ctx.t('help.panelPanels'), fid(ctx, 'ppan-h'))}</label>
        <input id="${fid(ctx, 'ppan')}" type="number" inputmode="numeric" min="1" max="50" step="1" value="${esc(p.panels ?? info.plan?.panels ?? '')}" data-lm-field="panelPanels" class="form-control${bad('panelization.panels') ? ' is-invalid' : ''}">${err('panelization.panels')}</div>`;
    const overlap = mode === 'individual' ? '' : `<div class="lm-field"><label class="form-label" for="${fid(ctx, 'pover')}">${esc(ctx.t('panel.overlap'))} ${helpIcon(ctx, ctx.t('help.panelOverlap', { mm: ctx.fmt.int(defaultOverlap) }), fid(ctx, 'pover-h'))}</label>
        <input id="${fid(ctx, 'pover')}" type="number" inputmode="numeric" min="0" max="500" step="1" value="${esc(p.overlap ?? '')}" placeholder="${esc(ctx.fmt.int(defaultOverlap))}" data-lm-field="panelOverlap" class="form-control"></div>`;
    const comment = mode !== 'individual' ? '' : `<div class="lm-field lm-field--full ${bad('panelization.comment') ? 'is-bad' : ''}"><label class="form-label" for="${fid(ctx, 'pcom')}">${esc(ctx.t('panel.comment'))} ${helpIcon(ctx, ctx.t('help.panelComment'), fid(ctx, 'pcom-h'))}</label>
        <textarea id="${fid(ctx, 'pcom')}" rows="3" maxlength="1000" data-lm-field="panelComment" class="form-control${bad('panelization.comment') ? ' is-invalid' : ''}" required aria-required="true">${esc(p.comment || '')}</textarea>${err('panelization.comment')}</div>`;
    const plan = info.plan;
    const summary = plan && mode !== 'individual' ? `<p class="lm-muted lm-small" data-lm-panel-plan>${esc(ctx.t('panel.planSummary', { panels: ctx.fmt.int(plan.panels), direction: ctx.t(plan.direction === 'vertical' ? 'panel.seamsVertical' : 'panel.seamsHorizontal'), width: ctx.fmt.int(plan.printableWidth), overlap: ctx.fmt.int(plan.overlap) }))}</p>` : '';
    const review = info.review ? `<p class="lm-muted lm-small">${esc(ctx.t('panel.review'))}</p>` : '';
    return `<fieldset class="lm-panel" data-lm-panel="${esc(mode)}"><legend class="lm-panel__title">${esc(ctx.t('panel.title'))}</legend>
      <div class="lm-row">${direction}${panels}${overlap}</div>${comment}${err('panelization')}${summary}${review}</fieldset>`;
}

/** Ist die Gruppe eine Teilungsgruppe (nur bei Übergröße)? */
export const isPanelGroup = (data, name) => Boolean(getGroup(data, name)?.visibleWhen);

/**
 * Maßstäbliche Skizze des Endformats mit Bahnen (gestrichelt), Überlappung (schraffiert), Bahnnummern und Lineal
 * (Vorbild Photowall „Bahnen anzeigen / Lineal anzeigen“). Gibt null zurück, wenn es keinen Plan gibt.
 */
export function panelPreviewSvg(ctx, state, { bad = false } = {}) {
    const info = panelizationInfo(state);
    const plan = info?.plan;
    if (!plan?.pieces?.length) return null;
    const { width, height } = state.config.format;
    const showPanels = state.preview?.panels !== false;
    const showRuler = state.preview?.ruler !== false;
    const W = 320; const maxW = 250; const maxH = 170;
    const top = showRuler ? 34 : 14; const left = showRuler ? 42 : 35;
    const s = Math.min(maxW / width, maxH / height);
    const w = width * s; const h = height * s;
    const x = left + (maxW - w) / 2; const y = top;
    const pieces = plan.pieces.map((p) => ({ x: x + p.x * s, y: y + p.y * s, w: p.width * s, h: p.height * s, mm: p }));
    const hatch = `${ctx.uid}-hatch`;
    // Überlappungen: Schnittflächen benachbarter Teile
    const overlaps = [];
    for (let i = 0; i < pieces.length; i++) {
        for (let j = i + 1; j < pieces.length; j++) {
            const a = pieces[i]; const b = pieces[j];
            const ox = Math.max(a.x, b.x); const oy = Math.max(a.y, b.y);
            const ow = Math.min(a.x + a.w, b.x + b.w) - ox; const oh = Math.min(a.y + a.h, b.y + b.h) - oy;
            if (ow > 0.01 && oh > 0.01) overlaps.push({ x: ox, y: oy, w: Math.max(ow, 1.2), h: Math.max(oh, 1.2) });
        }
    }
    const panelSvg = showPanels ? `
        ${overlaps.map((o) => `<rect x="${o.x}" y="${o.y}" width="${o.w}" height="${o.h}" fill="url(#${hatch})" class="lm-pv__overlap"/>`).join('')}
        ${pieces.map((p, i) => `<rect x="${p.x}" y="${p.y}" width="${p.w}" height="${p.h}" class="lm-pv__piece"/><text x="${p.x + p.w / 2}" y="${p.y + p.h / 2 + 4}" text-anchor="middle" class="lm-pv__num">${i + 1}</text>`).join('')}` : '';
    // Lineal: Gesamtmaße plus Teilmaße entlang der Nähte
    let ruler = '';
    if (showRuler) {
        const ty = y - 16; const lx = x - 22;
        const xs = [...new Set(pieces.flatMap((p) => [p.mm.x, p.mm.x + p.mm.width]))].sort((a, b) => a - b);
        const ys = [...new Set(pieces.flatMap((p) => [p.mm.y, p.mm.y + p.mm.height]))].sort((a, b) => a - b);
        const tickX = xs.map((v) => `<path d="M${x + v * s} ${ty - 3} v6" class="lm-pv__tick"/>`).join('');
        const tickY = ys.map((v) => `<path d="M${lx - 3} ${y + v * s} h6" class="lm-pv__tick"/>`).join('');
        const pieceW = plan.direction === 'vertical' && showPanels ? pieces.map((p) => `<text x="${p.x + p.w / 2}" y="${p.y + 12}" text-anchor="middle" class="lm-pv__dim">${esc(ctx.fmt.int(p.mm.width))}</text>`).join('') : '';
        const pieceH = plan.direction === 'horizontal' && showPanels ? pieces.map((p) => `<text x="${p.x + 4}" y="${p.y + p.h / 2 - 6}" class="lm-pv__dim">${esc(ctx.fmt.int(p.mm.height))}</text>`).join('') : '';
        ruler = `<path d="M${x} ${ty} h${w}" class="lm-pv__rule"/>${tickX}
          <text x="${x + w / 2}" y="${ty - 6}" text-anchor="middle" class="lm-pv__dim">${esc(ctx.fmt.int(width))} mm</text>
          <path d="M${lx} ${y} v${h}" class="lm-pv__rule"/>${tickY}
          <text x="${lx - 6}" y="${y + h / 2}" text-anchor="middle" transform="rotate(-90 ${lx - 6} ${y + h / 2})" class="lm-pv__dim">${esc(ctx.fmt.int(height))} mm</text>${pieceW}${pieceH}`;
    }
    const H = y + h + 18;
    const label = ctx.t('preview.panelsLabel', { width: ctx.fmt.int(width), height: ctx.fmt.int(height), panels: ctx.fmt.int(plan.panels), overlap: ctx.fmt.int(plan.overlap) });
    return `<svg viewBox="0 0 ${W} ${H}" role="img" aria-label="${esc(label)}" class="lm-pv lm-pv--panels ${bad ? 'is-bad' : ''}" data-lm-pieces="${pieces.length}">
        <defs><pattern id="${hatch}" width="5" height="5" patternUnits="userSpaceOnUse" patternTransform="rotate(45)"><path d="M0 0 V5" class="lm-pv__hatch"/></pattern></defs>
        <rect x="${x}" y="${y}" width="${w}" height="${h}" class="lm-pv__sheet"/>
        ${panelSvg}${ruler}
      </svg>`;
}

/** Schalter unter der Vorschau: Bahnen anzeigen / Lineal anzeigen */
export function previewToggles(ctx, state) {
    const box = (key, label) => `<label class="form-check form-check-inline lm-small"><input type="checkbox" class="form-check-input" data-lm-field="preview" data-lm-focus-key="preview:${key}" data-lm-key="${key}" ${state.preview?.[key] !== false ? 'checked' : ''}> <span class="form-check-label">${esc(ctx.t(label))}</span></label>`;
    return `<div class="lm-pv__toggles">${box('panels', 'preview.showPanels')}${box('ruler', 'preview.showRuler')}</div>`;
}
