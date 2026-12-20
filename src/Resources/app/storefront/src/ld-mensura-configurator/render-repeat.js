/**
 * Wahlfeld „Gleiche Einstellungen wie eine frühere Bestellung“ (N3, repeat.js) als HTML-Zeichenkette.
 * Nur für angemeldete Kunden (state.repeat.enabled). Auswahl aus der Liste früherer Positionen oder Eingabe von Hand
 * „Best.-Nr. - Pos.“; die gewählte Position wird mit ihren Einstellungen gezeigt. Format, Material und Optionen werden
 * nicht übernommen. Meldungen hängen per aria-describedby am Feld, angesagt wird über die Live-Region (mount.js).
 */

import { chosenEntry, droppedHint, repeatLabel } from './repeat.js';
import { currentStep, isFresh, tilesCurrent } from './state.js';
import { esc } from './util.js';

/** Grund (Vertrag) → Snippet-Schlüssel */
const REASON_KEYS = { not_found: 'repeat.reasonNotFound', foreign: 'repeat.reasonForeign', not_configurable: 'repeat.reasonNotConfigurable' };

/** Steht das Wahlfeld in der aktuellen Ansicht? (kompakt, einfach: immer; geführt: im letzten Schritt; Kacheln: in der Übersicht) */
export function repeatFieldShown(state) {
    if (!state.repeat?.enabled) return false;
    if (state.layout === 'guided') return currentStep(state.data, state).kind === 'delivery';
    if (state.layout === 'tiles') return tilesCurrent(state.data, state).step.kind === 'done';
    return true;
}

/** Datum YYYY-MM-DD → „20.11.2026“ (ohne Zeitzonen-Verschiebung) */
function fullDate(ctx, iso) {
    if (!iso || !/^\d{4}-\d{2}-\d{2}$/.test(iso)) return '';
    const [y, m, d] = iso.split('-').map(Number);
    return new Intl.DateTimeFormat(ctx.fmt.locale || 'de-DE', { day: '2-digit', month: '2-digit', year: 'numeric', timeZone: 'UTC' }).format(new Date(Date.UTC(y, m - 1, d)));
}

const formatText = (ctx, f) => (f && f.width != null && f.height != null ? `${ctx.fmt.int(f.width)} × ${ctx.fmt.int(f.height)} mm` : '');

/** Eine Zeile je Eintrag der Liste: „10362 - 1 · 20.11.2026 · Produkt · Material · 1.000 × 500 mm“ */
export function repeatOptionText(ctx, p) {
    return [p.label || repeatLabel(p), fullDate(ctx, p.orderDate), p.productName, p.material?.name, formatText(ctx, p.format)].filter(Boolean).join(' · ');
}

/** Text einer Meldung zur Eingabe (state.repeat.message) */
export function repeatMessageText(ctx, state) {
    const msg = state.repeat?.message;
    if (!msg) return '';
    if (msg.code === 'repeat.reason') return ctx.t(REASON_KEYS[msg.reason] || 'repeat.reasonNotFound', { label: state.repeat.input || '' });
    if (msg.code === 'repeat.invalid') return ctx.t('repeat.invalid');
    return ctx.t('repeat.error');
}

/** Ansage für die Live-Region nach Auswahl/Prüfung (mount.js), sonst '' */
export function repeatAnnouncement(ctx, state) {
    const say = state.repeat?.say;
    if (!say) return '';
    if (say === 'set') return state.config.repeatOf ? ctx.t('repeat.chosen', { label: repeatLabel(chosenEntry(state) || state.config.repeatOf) }) : '';
    if (say === 'cleared') return ctx.t('repeat.cleared');
    return repeatMessageText(ctx, state);
}

/** Einstellungen der gewählten Position (Datum, Produkt, Material, Format, Optionen) */
function chosenBox(ctx, state, id, dropped) {
    const ref = state.config.repeatOf;
    const entry = chosenEntry(state);
    const label = repeatLabel(entry || ref) || ctx.t('repeat.title');
    const skipped = Array.isArray(state.repeat?.skipped) ? state.repeat.skipped : [];
    const rows = entry ? [
        [ctx.t('repeat.date'), fullDate(ctx, entry.orderDate)],
        [ctx.t('repeat.product'), entry.productName],
        [ctx.t('repeat.material'), entry.material?.name],
        [ctx.t('repeat.format'), formatText(ctx, entry.format)],
        ...(entry.options || []).filter((o) => o.groupName && o.valueName).map((o) => [o.groupName, o.input ? `${o.valueName}: ${o.input}` : o.valueName]),
    ].filter(([, v]) => v) : [];
    return `<div class="lm-repeat__chosen${dropped ? ' is-bad' : ''}" id="${id}" data-lm-repeat-chosen="${esc(label)}">
        <p class="lm-repeat__head"><b>${esc(ctx.t('repeat.chosen', { label }))}</b></p>
        <p class="lm-repeat__note small">${esc(ctx.t('repeat.chosenNote'))}</p>
        ${rows.length ? `<dl class="lm-repeat__settings small">${rows.map(([k, v]) => `<dt>${esc(k)}</dt><dd>${esc(v)}</dd>`).join('')}</dl>` : ''}
        ${skipped.length ? `<p class="lm-repeat__skipped small" data-lm-repeat-skipped>${esc(ctx.t('repeat.skipped', { list: skipped.join(', ') }))}</p>` : ''}
        <div class="form-check lm-repeat__files">
          <input class="form-check-input" type="checkbox" id="${id}-files" data-lm-field="repeatFiles" data-lm-focus-key="repeat:files"${ref?.filesReused ? ' checked' : ''} aria-describedby="${id}-files-h">
          <label class="form-check-label" for="${id}-files">${esc(ctx.t('repeat.files'))}</label>
          <p class="form-text small mb-0" id="${id}-files-h">${esc(ctx.t('repeat.filesHelp'))}</p>
        </div>
        ${dropped ? `<p class="lm-msgs lm-msgs--error invalid-feedback d-block" data-lm-code="repeat.dropped">${esc(dropped.message || ctx.t('repeat.reasonNotFound', { label }))}</p>` : ''}
        <button type="button" class="lm-link btn btn-link p-0" data-lm-action="repeatClear" data-lm-focus-key="repeat:clear" data-lm-focus-fallback="${esc(`${ctx.uid}-rp`)}">${esc(ctx.t('repeat.remove'))}</button>
      </div>`;
}

/**
 * Das Wahlfeld. `help(ctx, text, id)` = Hilfesymbol der Darstellung (render.js helpIcon; bei „einfach“ hinter „i“).
 * `collapsible`: als zuklappbarer Zusatz (<details>, Darstellung „einfach“), offen, solange ein Bezug gesetzt ist oder
 * eine Meldung ansteht.
 */
export function repeatField(ctx, state, { help, collapsible = false } = {}) {
    const ui = state.repeat;
    if (!ui?.enabled) return '';
    const id = (name) => `${ctx.uid}-${name}`;
    const ref = state.config.repeatOf;
    const entry = chosenEntry(state);
    const dropped = ref && isFresh(state) ? droppedHint(state) : null;
    const msg = repeatMessageText(ctx, state);
    const msgId = id('rp-msg');
    const chosenId = id('rp-chosen');
    // Auswahlliste: „nein“, die geladenen Positionen, eine von Hand gewählte, die (noch) nicht in der Liste steht
    const list = [...(ui.positions || [])];
    if (entry && !list.some((p) => p.lineItemId === entry.lineItemId)) list.unshift(entry);
    const selectedId = entry?.lineItemId || (ref ? '__ref' : '');
    const options = [`<option value=""${selectedId ? '' : ' selected'}>${esc(ctx.t('repeat.none'))}</option>`,
        ...(ref && !entry ? [`<option value="__ref" selected>${esc(repeatLabel(ref) || ctx.t('repeat.title'))}</option>`] : []),
        ...list.map((p) => `<option value="${esc(p.lineItemId)}"${p.lineItemId === selectedId ? ' selected' : ''}>${esc(repeatOptionText(ctx, p))}</option>`)].join('');
    const shown = (ui.positions || []).length;
    const more = shown < (ui.total || 0)
        ? `<button type="button" class="lm-repeat__more btn btn-link btn-sm p-0" data-lm-action="repeatMore" data-lm-focus-key="repeat:more" data-lm-focus-fallback="${esc(id('rp'))}"${ui.loading ? ' disabled' : ''}>${esc(ctx.t(ui.loading ? 'repeat.loading' : 'repeat.more', { shown: ctx.fmt.int(shown), total: ctx.fmt.int(ui.total) }))}</button>` : '';
    let status = '';
    if (ui.loading && !shown) status = ctx.t('repeat.loading');
    else if (ui.listError) status = ctx.t('repeat.listError');
    else if (!shown && !ui.loading && ui.page) status = ctx.t('repeat.empty');
    const bad = Boolean(msg);
    const inner = `<div class="lm-field lm-field--wide lm-repeat${ref ? ' is-set' : ''}" data-lm-repeat>
        <label class="form-label" for="${id('rp')}">${esc(ctx.t('repeat.title'))} ${help(ctx, ctx.t('help.repeat'), id('rp-h'))}</label>
        <select id="${id('rp')}" class="form-select" data-lm-field="repeatPick"${ref ? ` aria-describedby="${chosenId}"` : ''}>${options}</select>
        ${status ? `<p class="lm-repeat__status form-text">${esc(status)}</p>` : ''}${more}
        ${ref ? chosenBox(ctx, state, chosenId, dropped) : ''}
        <div class="lm-repeat__manual">
          <label class="form-label" for="${id('rp-in')}">${esc(ctx.t('repeat.manual'))}</label>
          <div class="input-group">
            <input id="${id('rp-in')}" type="text" maxlength="80" class="form-control${bad ? ' is-invalid' : ''}" value="${esc(ui.input || '')}" placeholder="${esc(ctx.t('repeat.placeholder'))}" data-lm-field="repeatInput" autocomplete="off" inputmode="text"${bad ? ` aria-describedby="${msgId}" aria-invalid="true"` : ''}>
            <button type="button" class="btn btn-outline-primary" data-lm-action="repeatCheck" data-lm-focus-key="repeat:check"${ui.checking ? ' disabled aria-busy="true"' : ''}>${esc(ctx.t(ui.checking ? 'repeat.checking' : 'repeat.check'))}</button>
          </div>
          ${msg ? `<ul class="lm-msgs lm-msgs--error invalid-feedback d-block" id="${msgId}"><li data-lm-code="${esc(ui.message.code)}">${esc(msg)}</li></ul>` : ''}
        </div>
      </div>`;
    if (!collapsible) return inner;
    const open = Boolean(ref || msg);
    return `<details class="lm-more lm-repeat-more" data-lm-details="repeat"${open ? ' open' : ''}><summary data-lm-focus-key="details:repeat">${esc(ctx.t('repeat.title'))}${ref ? ` <span class="lm-repeat__badge">${esc(repeatLabel(entry || ref))}</span>` : ''}</summary>${inner}</details>`;
}
