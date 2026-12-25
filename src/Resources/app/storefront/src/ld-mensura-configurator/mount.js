/**
 * Bindet den Konfigurator an ein DOM-Element: lädt die Daten, zeichnet bei jeder Änderung neu und übersetzt
 * Klicks/Eingaben in Aktionen. Wird vom Shopware-JS-Plugin und von der statischen Testseite genutzt.
 */

import { listenForAnalysis, listenForArtwork } from './artwork.js';
import { MensuraController } from './controller.js';
import { FixtureClient, loadFixturesFromUrl, StoreApiClient, StorefrontClient } from './api-client.js';
import { announcementFor, renderConfigurator } from './render.js';
import { configKey, decodeHash, encodeHash, fieldPathOf, findValue, getGroup, isFresh, nextStepKey, guidedSteps, normalizeStep, TILES_VIEWS, tilesNextKey, toConfiguration } from './state.js';
import { focusStepTitle, isKeepable, redrawKeepingFocus } from './redraw.js';
import { createFormatter, createTranslator, deadlineStatus } from './util.js';
import { createFormatAdopter } from './adopt-format.js';
import { browserStorage, rememberChoice, resolveLayout } from './layout-test.js';
import { checkRepeatInput, chosenEntry, loadRepeatPositions, pickRepeat, setRepeatFiles, startRepeat } from './repeat.js';
import { repeatAnnouncement } from './render-repeat.js';

let counter = 0;

export async function createClient(options) {
    if (options.fixtures) {
        const index = options.fixtureIndex || await (await fetch(`${options.fixtures}/index.json`)).json();
        const loaded = await loadFixturesFromUrl(options.fixtures, index);
        return new FixtureClient({ ...loaded, delayMs: options.fixtureDelayMs ?? 120 });
    }
    const storeApi = options.accessKey ? new StoreApiClient({ baseUrl: options.storeApiUrl || '/store-api', accessKey: options.accessKey, contextToken: options.contextToken }) : null;
    // im Shop: Storefront-Routen im Sitzungskontext (Shopware 6.7 gibt den Kontext-Token nicht heraus)
    if (options.storefrontUrl != null) return new StorefrontClient({ baseUrl: options.storefrontUrl, fallback: storeApi });
    return storeApi;
}

/**
 * Meldet eine geänderte Konfiguration, sobald eine Berechnung fertig ist und ihr Ergebnis zur Auswahl passt (frisch).
 * Die Berechnung selbst ist schon entprellt; dieselbe Konfiguration (z. B. nur Darstellung gewechselt, „Erneut
 * versuchen“, Neuzeichnen) wird nicht noch einmal gemeldet. `emit(configuration, holes)` bekommt den Body von
 * calculate/cart/add und `holes` aus dem Ergebnis dieser Berechnung (wie `result.holes`, ohne Bohrung `null`).
 * `holes` hängt nur von der Konfiguration ab (bei Bohrkontur über `configuration.holes.count`), deshalb genügt der
 * Vergleich über die Konfiguration.
 */
export function createConfigurationWatcher(emit) {
    let lastKey = null;
    return (state) => {
        if (!isFresh(state)) return false;
        const configuration = toConfiguration(state);
        const key = configKey(configuration);
        if (key === lastKey) return false;
        lastKey = key;
        // PT-1: Kalkulation, nach der der Server gerechnet hat (Proba wählt damit das Prüfprofil); nie selbst bestimmt
        const calculationId = state.result?.configuration?.calculationId;
        emit(typeof calculationId === 'string' && /^[0-9a-f]{32}$/.test(calculationId) ? { ...configuration, calculationId } : configuration, state.result?.holes ?? null);
        return true;
    };
}

/** Text der Anpassungs-Hinweise für die Live-Region: jeder Punkt für sich, durch Leerzeichen getrennt */
export function noticeText(app) {
    const box = [...app.querySelectorAll('.lm-notice')][0];
    if (!box) return '';
    return [...box.querySelectorAll('*')].filter((e) => e.tagName === 'LI').map((li) => li.textContent.replace(/\s+/g, ' ').trim()).filter(Boolean).join(' ');
}

/** Kacheln: gemerkte Ansicht Liste/Karten (im Gerät) */
export const TILES_VIEW_KEY = 'ldMensuraTilesView';

/**
 * Kacheln: nach der Wahl in einer Gruppe automatisch weiter? Nicht bei Teilung (es folgen Eingaben) und nicht bei
 * Bohrungen mit Lage (Anzahl, Durchmesser, Randabstand folgen) – dort führt „Weiter“.
 */
export function tilesAutoNext(data, groupName, value) {
    const g = getGroup(data, groupName);
    if (!g || g.visibleWhen) return false;
    // Wert mit freier Eingabe (z. B. Sonderfarbe): hier folgt noch das Textfeld
    if (findValue(g, value)?.input) return false;
    if (g.type === 'holes') return !value || (findValue(g, value)?.holePattern || 'none') === 'none';
    return true;
}

/** „Zurück“ in der geführten Darstellung: vorheriger Schritt; `first`, wenn das der erste ist („Zurück“ wird dann gesperrt) */
export function backStep(data, state) {
    const steps = guidedSteps(data, state);
    const i = Math.max(0, steps.findIndex((x) => x.key === normalizeStep(state.step)) - 1);
    return { key: steps[i].key, first: i === 0 };
}

/** Wartet auf `promise`, höchstens `ms` Millisekunden */
export function waitAtMost(promise, ms) {
    let timer;
    return Promise.race([promise, new Promise((resolve) => { timer = setTimeout(resolve, ms); })]).finally(() => clearTimeout(timer));
}

export async function mountConfigurator(el, options = {}) {
    const t = createTranslator(options.texts || {});
    const fmt = createFormatter(options.locale || document.documentElement.lang || 'de-DE', options.currency || 'EUR');
    const ctx = { t, fmt, uid: `lm${++counter}`, now: () => new Date(), fixtureMode: Boolean(options.fixtures) };

    el.innerHTML = `<div class="lm-loading" aria-busy="true">${t('loading')}</div>`;
    let client; let data;
    try {
        client = options.client || await createClient(options);
        data = options.data || await client.configurator(options.productId);
    } catch (e) {
        el.innerHTML = `<div class="lm-load-error" role="alert">${t('loadError')}</div>`;
        return null;
    }

    const app = document.createElement('div');
    const toast = document.createElement('div');
    toast.className = 'lm-toast';
    toast.setAttribute('role', 'status');
    toast.hidden = true;
    // feste Live-Region für Screenreader (wird nie neu gezeichnet): Preis bzw. Grund, Hinweise beim Materialwechsel
    const live = document.createElement('div');
    live.className = 'lm-sr';
    live.setAttribute('role', 'status');
    live.setAttribute('aria-live', 'polite');
    let lastSaid = '';
    el.innerHTML = '';
    el.append(app, toast, live);

    const fromHash = decodeHash(data, window.location.hash);
    // „Konfiguration ändern“ aus dem Warenkorb (li=<Positions-ID>): Änderungsmodus, „Änderung übernehmen“ ersetzt die Position
    const editFor = (id) => (id ? { lineItemId: id, cartUrl: options.cartUrl || null } : null);
    ctx.edit = editFor(fromHash?.editLineItemId);
    const editExtra = () => (ctx.edit ? { editLineItemId: ctx.edit.lineItemId } : {});
    const currentHash = () => encodeHash(controller.state) + (ctx.edit ? `&li=${ctx.edit.lineItemId}` : '');
    // Link → eigene Wahl → Testzuteilung (layoutTest.share) → Standard; Gruppe als data-Attribut für eine spätere Messung
    const storage = options.storage || browserStorage();
    const chosen = resolveLayout(data, { linkLayout: fromHash?.layout || null, storage, random: options.random || Math.random });
    el.setAttribute('data-lm-layout-source', chosen.source);
    if (chosen.group) {
        el.setAttribute('data-lm-test-group', chosen.group);
        el.setAttribute('data-lm-test-layout', chosen.group === 'test' ? (data.layout === 'guided' ? 'compact' : 'guided') : data.layout);
    }
    let frame = null;
    // Erweiterungspunkt (docs/INTEGRATION.md): z. B. LdProba hört auf ldMensura:configurationChange
    const watchConfiguration = createConfigurationWatcher((configuration, holes) => {
        el.dispatchEvent(new CustomEvent('ldMensura:configurationChange', { bubbles: true, detail: { productId: options.productId ?? configuration.productId, configuration, holes, ...editExtra() } }));
    });

    const controller = new MensuraController({
        data,
        client,
        debounceMs: options.debounceMs ?? 250,
        typingDebounceMs: options.typingDebounceMs ?? 700,
        initial: fromHash?.config || null,
        layout: chosen.layout,
        layoutForced: chosen.forced,
        // Standard (keine eigene Wahl): Darstellung folgt dem Material (materials[].layout)
        layoutChosen: chosen.source !== 'default',
        step: fromHash?.step || null,
        onChange: (state, action) => {
            if (action?.type === 'result') watchConfiguration(state);
            // gebündelt neu zeichnen; requestAnimationFrame pausiert in verdeckten Tabs, daher Zeitgeber als Rückfall
            if (frame) return;
            const run = () => {
                if (!frame) return;
                cancelAnimationFrame(frame.raf);
                clearTimeout(frame.timer);
                frame = null;
                draw();
            };
            frame = { raf: requestAnimationFrame(run), timer: setTimeout(run, 100) };
        },
    });

    // Kacheln: Liste oder Karten – gemerkte Wahl, sonst am Handy Liste, sonst Karten (Vertrag „Kacheln“)
    const storedView = storage.get(TILES_VIEW_KEY);
    const narrow = typeof window.matchMedia === 'function' && window.matchMedia('(max-width: 575.98px)').matches;
    controller.dispatch({ type: 'tilesView', value: TILES_VIEWS.includes(storedView) ? storedView : (narrow ? 'list' : 'cards') }, { render: false });

    // Vorschau der Druckdatei (LdProba, docs/INTEGRATION.md 8): zuhören, gefragt wird nach dem ersten Zeichnen
    const artworkProductId = options.productId ?? data.productId;

    let redrawing = false;
    let adopter = null;
    let pendingStepTitle = false;
    let pendingCart = false;
    // nach „Bezug entfernen“: Fokus auf die Auswahlliste (der Knopf verschwindet)
    let pendingFocusId = null;
    // Hilfesymbole: Hilfetext erscheint bei Hover/Fokus; Enter/Leertaste/Klick hält ihn offen bzw. schließt ihn,
    // Escape blendet ihn aus, solange der Fokus bleibt. Zustand je Kennung, damit er das Neuzeichnen übersteht.
    const helpState = { open: null, dismissed: null };
    function applyHelpState() {
        for (const icon of app.querySelectorAll('.lm-help')) {
            const key = icon.getAttribute('data-lm-focus-key');
            icon.classList.toggle('is-open', key === helpState.open);
            icon.classList.toggle('is-dismissed', key === helpState.dismissed);
        }
    }
    function toggleHelp(icon) {
        const key = icon.getAttribute('data-lm-focus-key');
        helpState.open = helpState.open === key ? null : key;
        helpState.dismissed = helpState.open ? null : key;
        applyHelpState();
    }
    app.addEventListener('keydown', (event) => {
        const icon = event.target.closest?.('.lm-help');
        if (!icon) return;
        if (event.key === 'Enter' || event.key === ' ') { event.preventDefault(); toggleHelp(icon); }
        if (event.key === 'Escape') { helpState.open = null; helpState.dismissed = icon.getAttribute('data-lm-focus-key'); applyHelpState(); }
    });
    app.addEventListener('click', (event) => {
        const icon = event.target.closest?.('.lm-help');
        if (!icon || !app.contains(icon)) return;
        event.preventDefault(); // im <label for> sonst Fokus aufs Feld
        toggleHelp(icon);
    });
    app.addEventListener('focusout', (event) => {
        if (redrawing) return;
        const icon = event.target.closest?.('.lm-help');
        if (!icon) return;
        const key = icon.getAttribute('data-lm-focus-key');
        if (helpState.open === key) helpState.open = null;
        if (helpState.dismissed === key) helpState.dismissed = null;
        applyHelpState();
    });

    // Darstellung „einfach“: Erklärungen hinter „i“ (render.js liftInfos). Offen bleibt, was der Kunde geöffnet hat –
    // auch über das Neuzeichnen hinweg; der Text steht immer im HTML.
    const openInfos = new Set();
    function applyInfoState() {
        for (const btn of app.querySelectorAll('[data-lm-info]')) {
            const id = btn.getAttribute('data-lm-info');
            const open = openInfos.has(id);
            btn.setAttribute('aria-expanded', String(open));
            const panel = document.getElementById(id);
            if (panel) panel.hidden = !open;
        }
    }
    app.addEventListener('click', (event) => {
        const btn = event.target.closest?.('[data-lm-info]');
        if (!btn || !app.contains(btn)) return;
        const id = btn.getAttribute('data-lm-info');
        if (openInfos.has(id)) openInfos.delete(id); else openInfos.add(id);
        applyInfoState();
    });

    // aufgeklappt/eingeklappt (Preisdetails, „Ihr Produkt“) bleibt über das Neuzeichnen so, wie der Kunde es gesetzt hat
    const detailsOpen = new Map();
    function applyDetailsState() {
        for (const d of app.querySelectorAll('details[data-lm-details]')) {
            const key = d.getAttribute('data-lm-details');
            if (detailsOpen.has(key)) d.open = detailsOpen.get(key);
        }
    }
    app.addEventListener('toggle', (event) => {
        const d = event.target;
        if (redrawing || !d?.matches?.('details[data-lm-details]')) return;
        detailsOpen.set(d.getAttribute('data-lm-details'), d.open);
    }, true);

    /** Ansage nur, wenn sich der Text ändert, und nicht während des Tippens (erst nach dem Verlassen des Feldes) */
    function announce() {
        if (controller.state.editing) return;
        const notice = noticeText(app);
        // „Gleiche Einstellungen wie …“: Ergebnis von Auswahl/Prüfung einmal ansagen, dann verbrauchen
        const repeatSay = repeatAnnouncement(ctx, controller.state);
        if (controller.state.repeat?.say) controller.dispatch({ type: 'repeat', patch: { say: null } }, { render: false });
        const say = [repeatSay, notice, announcementFor(ctx, controller.state) || ''].filter(Boolean).join(' ');
        if (!say || say === lastSaid) return;
        lastSaid = say;
        live.textContent = say;
    }

    /** Schmale Ansicht: Reiterleiste scrollt waagerecht – den aktiven Reiter nach dem Neuzeichnen sichtbar halten */
    function keepActiveStepVisible() {
        const bar = app.querySelector('.lm-steps');
        const active = bar?.querySelector('.nav-link.active');
        if (!bar || !active || bar.scrollWidth <= bar.clientWidth) return;
        const left = active.offsetLeft - bar.offsetLeft;
        bar.scrollLeft = Math.max(0, left - (bar.clientWidth - active.offsetWidth) / 2);
    }

    function draw() {
        redrawing = true;
        // fokussiertes Zahlen-/Textfeld behalten (Wert, Cursor, Auswahl; beim Tippen auch den getippten Wert), sonst den
        // Fokus über data-lm-focus-key/id wiederfinden – fehlt das Element, auf Ablageort/Nachbarn, nie auf BODY
        try {
            redrawKeepingFocus(app, renderConfigurator(ctx, controller.state), { doc: document, keepValue: Boolean(controller.state.editing) });
            // automatisch weiter (Kachel gewählt): im neuen Schritt bei der Überschrift beginnen
            if (pendingStepTitle) {
                pendingStepTitle = false;
                const title = focusStepTitle(app, document);
                // Kacheln: Schritte stehen untereinander – den neuen Schritt ins Bild holen
                if (title && controller.state.layout === 'tiles') title.scrollIntoView?.({ block: 'nearest', behavior: 'smooth' });
            }
            if (pendingCart) { pendingCart = false; app.querySelector('[data-lm-action="cart"]')?.focus({ preventScroll: false }); }
            if (pendingFocusId) { document.getElementById(pendingFocusId)?.focus(); pendingFocusId = null; }
        } finally { redrawing = false; }
        applyHelpState();
        applyInfoState();
        applyDetailsState();
        announce();
        keepActiveStepVisible();
        const hash = currentHash();
        if (window.location.hash !== hash && options.updateHash !== false) {
            try { window.history.replaceState(null, '', hash); } catch (e) { /* z. B. file:// */ }
        }
    }

    function showToast(text) {
        toast.textContent = text;
        toast.hidden = false;
        clearTimeout(showToast.timer);
        showToast.timer = setTimeout(() => { toast.hidden = true; }, 2800);
    }

    /** `auto`: nach Kachelwahl automatisch weiter → Fokus danach auf die Überschrift des neuen Schritts */
    function goNext({ auto = false } = {}) {
        const before = normalizeStep(controller.state.step);
        const key = nextStepKey(data, controller.state);
        if (auto && normalizeStep(key) !== before) pendingStepTitle = true;
        controller.dispatch({ type: 'step', key });
        el.scrollIntoView?.({ block: 'nearest', behavior: 'smooth' });
    }

    /** Kacheln: zur nächsten Frage (Schritte mit nur einer Möglichkeit übersprungen), am Ende die Zusammenfassung */
    function goTilesNext() {
        pendingStepTitle = true;
        controller.dispatch({ type: 'step', key: tilesNextKey(data, controller.state) });
    }

    /** `asNew`: im Änderungsmodus trotzdem als neue Position (alte bleibt) */
    async function addToCart({ asNew = false } = {}) {
        const replaceLineItemId = !asNew && ctx.edit ? ctx.edit.lineItemId : null;
        try {
            const res = await controller.addToCart(replaceLineItemId ? { replaceLineItemId } : {});
            if (!res.ok) { showToast(t('cart.invalid')); return; }
            if (res.mode === 'update') showToast(t('cart.updated'));
            else if (replaceLineItemId) {
                // Position war nicht mehr im Warenkorb: normal hinzugefügt, Änderungsmodus endet
                showToast(t('cart.missing'));
                ctx.edit = null;
                draw();
            } else showToast(t('cart.added'));
            // detail: { ok, cart, lineItemId, mode: 'add' | 'update', replacedLineItemId? } (INTEGRATION.md 8)
            // waitUntil(promise): ein Plugin (Proba: neue Datei im Änderungsmodus anhängen) darf vor dem Wechsel zum
            // Warenkorb noch etwas erledigen; Mensura wartet höchstens 3 s, Fehler darin halten nichts auf
            const pending = [];
            const detail = { ...res, waitUntil: (promise) => { if (promise && typeof promise.then === 'function') pending.push(promise); } };
            el.dispatchEvent(new CustomEvent('ldMensura:cartAdded', { bubbles: true, detail }));
            if (pending.length) await waitAtMost(Promise.allSettled(pending), options.waitUntilMs ?? 3000);
            if (typeof options.onCartAdded === 'function') options.onCartAdded(res);
        } catch (e) {
            showToast(t('cart.error'));
        }
    }

    app.addEventListener('click', (event) => {
        const btn = event.target.closest('[data-lm-action]');
        if (!btn || !app.contains(btn) || btn.disabled) return;
        const action = btn.getAttribute('data-lm-action');
        const value = btn.getAttribute('data-lm-value');
        const s = controller.state;
        switch (action) {
            case 'layout':
                controller.dispatch({ type: 'layout', value });
                rememberChoice(controller.state.layout, storage);
                el.setAttribute('data-lm-layout-source', 'choice');
                break;
            case 'material':
                controller.dispatch({ type: 'material', id: value });
                if (s.layout === 'guided') goNext({ auto: true });
                else if (s.layout === 'tiles' && controller.state.layout === 'tiles') goTilesNext();
                break;
            case 'option':
                controller.dispatch({ type: 'option', group: btn.getAttribute('data-lm-group'), value });
                // Teilungsgruppe: nicht automatisch weiter – dort folgen ggf. Eingaben (Bahnen, Kommentar)
                if (s.layout === 'guided' && !getGroup(data, btn.getAttribute('data-lm-group'))?.visibleWhen && !findValue(getGroup(data, btn.getAttribute('data-lm-group')), value)?.input) goNext({ auto: true });
                else if (s.layout === 'tiles' && tilesAutoNext(data, btn.getAttribute('data-lm-group'), value)) goTilesNext();
                break;
            case 'formatValue':
                controller.dispatch({ type: 'formatValue', width: Number(btn.getAttribute('data-lm-width')), height: Number(btn.getAttribute('data-lm-height')) });
                break;
            case 'delivery':
                controller.dispatch({ type: 'delivery', value });
                if (s.layout === 'tiles') goTilesNext();
                break;
            case 'tilesStep':
                // Kacheln: „ändern“ klappt den Schritt an Ort und Stelle auf, Fokus auf dessen Überschrift
                pendingStepTitle = true;
                controller.dispatch({ type: 'step', key: value });
                break;
            case 'tilesNext': goTilesNext(); break;
            case 'tilesView':
                controller.dispatch({ type: 'tilesView', value });
                storage.set(TILES_VIEW_KEY, controller.state.tilesView);
                break;
            case 'matrix':
                controller.dispatch({ type: 'matrix', quantity: Number(btn.getAttribute('data-lm-quantity')), delivery: btn.getAttribute('data-lm-delivery') });
                break;
            case 'fix':
                controller.dispatch({ type: 'fix', fix: JSON.parse(btn.getAttribute('data-lm-fix') || '{}') });
                break;
            case 'rotate': controller.dispatch({ type: 'rotate' }); break;
            case 'step': controller.dispatch({ type: 'step', key: value }); break;
            case 'simpleStep':
                // einfach: Weiter/ändern → Fokus auf die Überschrift des geöffneten Schritts; „fertig“ → auf den Warenkorb
                if (value === 'done') pendingCart = true; else pendingStepTitle = true;
                controller.dispatch({ type: 'step', key: value });
                break;
            case 'next': goNext(); break;
            case 'back': {
                // beim ersten Schritt ist „Zurück“ gesperrt → Fokus auf die Überschrift statt auf einen alten Nachbarn
                const { key, first } = backStep(data, s);
                if (first) pendingStepTitle = true;
                controller.dispatch({ type: 'step', key });
                break;
            }
            case 'gross': controller.dispatch({ type: 'gross', value: value === '1' }); break;
            case 'holeSource': controller.dispatch({ type: 'holes', patch: { source: value } }); break;
            case 'dismissNotice': controller.dispatch({ type: 'dismissNotice' }); break;
            case 'adoptYes': adopter?.answer(true); break;
            case 'adoptNo': adopter?.answer(false); break;
            case 'retry': controller.lastRequestKey = null; controller.calculateNow(); break;
            case 'focus': document.getElementById(value)?.focus(); break;
            case 'cart': addToCart(); break;
            case 'cart-new': addToCart({ asNew: true }); break;
            case 'repeatMore': loadRepeatPositions(controller, client, { page: (s.repeat?.page || 0) + 1 }); break;
            case 'repeatCheck': checkRepeatInput(controller, client, app.querySelector(`#${ctx.uid}-rp-in`)?.value ?? s.repeat?.input); break;
            case 'repeatClear':
                pickRepeat(controller, null);
                pendingFocusId = `${ctx.uid}-rp`;
                break;
            case 'share': {
                const url = window.location.href.split('#')[0] + encodeHash(controller.state);
                const done = () => showToast(t('share.copied'));
                if (navigator.clipboard?.writeText) navigator.clipboard.writeText(url).then(done, () => showToast(url));
                else showToast(url);
                break;
            }
            default:
        }
    });

    const fieldAction = (field, value, target) => {
        switch (field) {
            case 'material': return { type: 'material', id: value };
            case 'width': return { type: 'format', width: value };
            case 'height': return { type: 'format', height: value };
            case 'motifs': return { type: 'motifs', value };
            case 'perMotif': return { type: 'perMotif', value };
            case 'reference': return { type: 'reference', value };
            case 'optionInput': return { type: 'input', group: target.getAttribute('data-lm-group'), value };
            case 'delivery': return { type: 'delivery', value };
            case 'option': return { type: 'option', group: target.getAttribute('data-lm-group'), value };
            case 'formatValue': return { type: 'formatValue', group: target.getAttribute('data-lm-group'), value };
            case 'panelDirection': return { type: 'panelization', patch: { direction: value } };
            case 'panelPanels': return { type: 'panelization', patch: { panels: value } };
            case 'panelOverlap': return { type: 'panelization', patch: { overlap: value } };
            case 'panelComment': return { type: 'panelization', patch: { comment: value } };
            case 'holeCount': return { type: 'holes', patch: { count: value } };
            case 'holeDiameter': return { type: 'holes', patch: value === 'custom' ? { customDiameter: true } : { diameterMm: value, customDiameter: false } };
            case 'holeDiameterFree': return { type: 'holes', patch: { diameterMm: value } };
            case 'holeEdge': return { type: 'holes', patch: { edgeMm: value } };
            case 'preview': return { type: 'preview', key: target.getAttribute('data-lm-key'), value: target.checked };
            // Eingabe von Hand „Best.-Nr. - Pos.“: nur merken; geprüft wird mit „Übernehmen“ bzw. Enter
            case 'repeatInput': return { type: 'repeat', patch: { input: value } };
            default: return null;
        }
    };

    /** Feld verlassen oder Enter: Wert übernehmen, Meldungen zum Feld wieder zeigen, sofort rechnen */
    function commitField(target) {
        const action = fieldAction(target.getAttribute('data-lm-field'), target.value, target);
        if (action) controller.dispatch(action, { render: false });
        controller.dispatch({ type: 'editing', field: null });
        if (action) controller.calculateNow();
    }

    app.addEventListener('change', (event) => {
        if (redrawing) return;
        const target = event.target.closest('[data-lm-field]');
        if (!target) return;
        if (target.getAttribute('data-lm-field') === 'swatchSearch') return;
        if (target.getAttribute('data-lm-field') === 'repeatFiles') { setRepeatFiles(controller, target.checked); return; }
        if (target.getAttribute('data-lm-field') === 'repeatPick') { pickRepeat(controller, target.value === '__ref' ? controller.state.config.repeatOf?.lineItemId : target.value); return; }
        if (isKeepable(target)) { commitField(target); return; }
        const action = fieldAction(target.getAttribute('data-lm-field'), target.value, target);
        if (action) controller.dispatch(action);
    });

    app.addEventListener('keydown', (event) => {
        if (event.key !== 'Enter' || event.isComposing) return;
        const target = event.target.closest?.('input[data-lm-field]');
        if (!target || !isKeepable(target)) return;
        event.preventDefault();
        if (target.getAttribute('data-lm-field') === 'repeatInput') { checkRepeatInput(controller, client, target.value); return; }
        if (target.getAttribute('data-lm-field') === 'swatchSearch') return;
        commitField(target);
    });

    // Feld verlassen ohne Änderung (kein change): Meldungen zum Feld wieder zeigen
    app.addEventListener('focusout', (event) => {
        if (redrawing || !controller.state.editing) return;
        const target = event.target.closest?.('[data-lm-field]');
        if (target && fieldPathOf(target.getAttribute('data-lm-field'), target.getAttribute('data-lm-group')) === controller.state.editing) controller.dispatch({ type: 'editing', field: null });
    });

    // Tippen in Zahlen-/Textfeldern: Zustand sofort, Preis länger entprellt, neu zeichnen erst mit dem Ergebnis –
    // das Feld selbst bleibt dabei erhalten (redraw.js); Meldungen zum Feld erst nach dem Verlassen
    app.addEventListener('input', (event) => {
        const target = event.target.closest('input[data-lm-field], textarea[data-lm-field]');
        if (!target || !isKeepable(target)) return;
        // Suche in Farbfeldern: nur Anzeige, sofort filtern (das Suchfeld bleibt beim Neuzeichnen erhalten)
        if (target.getAttribute('data-lm-field') === 'swatchSearch') { controller.dispatch({ type: 'swatchSearch', group: target.getAttribute('data-lm-group'), value: target.value }); return; }
        const path = fieldPathOf(target.getAttribute('data-lm-field'), target.getAttribute('data-lm-group'));
        controller.dispatch({ type: 'editing', field: path }, { render: false });
        // Zahlen erst übernehmen, wenn sinnvoll (Überlappung darf 0 sein)
        const min = target.getAttribute('data-lm-field') === 'panelOverlap' ? 0 : 1;
        if (target.type === 'number' && (target.value === '' || Number(target.value) < min)) return;
        const action = fieldAction(target.getAttribute('data-lm-field'), target.value, target);
        if (action) controller.dispatch(action, { render: false, typing: true });
    });

    window.addEventListener('hashchange', () => {
        const parsed = decodeHash(data, window.location.hash);
        if (parsed && window.location.hash !== currentHash()) {
            ctx.edit = editFor(parsed.editLineItemId);
            controller.dispatch({ type: 'restore', config: parsed.config, layout: parsed.layout, step: parsed.step });
            // neuer Bezug aus dem Link (rp=): Einstellungen der Position holen bzw. Grund zeigen
            const ref = controller.state.config.repeatOf;
            if (controller.state.repeat?.enabled && ref && !chosenEntry(controller.state)) checkRepeatInput(controller, client, `${ref.orderNumber} - ${ref.position}`, { fromLink: true });
        }
    });

    draw();
    // Änderungsmodus: Kunde kommt aus dem Warenkorb – gleich zum Hinweis und Kalkulator, nicht zur Produktbeschreibung
    if (ctx.edit) app.querySelector('.lm-edit-note')?.scrollIntoView?.({ block: 'start' });
    const stopArtwork = listenForArtwork(document, artworkProductId, (value) => controller.dispatch({ type: 'artwork', value }), editExtra());
    // Bohrungen „automatisch ermitteln“: Zahl aus der Bohrkontur der Druckdatei (LdProba) übernehmen
    const stopAnalysis = listenForAnalysis(document, artworkProductId, (value) => controller.dispatch({ type: 'holeAnalysis', value }), editExtra());
    // „Endformat aus Datei übernehmen“ (LdProba, Vertrag contract/format-aus-datei): Preis zeigen, dann übernehmen
    adopter = createFormatAdopter({ controller, client, productId: artworkProductId, target: document });
    controller.calculateNow();
    // Restzeit bis zum Annahmeschluss (F3): jede halbe Minute neu zeichnen; ist der Schluss vorbei, einmal neu rechnen
    // (neuer Annahmetag, neue Liefertermine). Nur mit orderDeadline vom Server.
    let refreshedFor = null;
    const clock = setInterval(() => {
        const s = controller.state;
        const od = s.result?.orderDeadline;
        if (!od || s.pending) return;
        const st = deadlineStatus(od, s.resultAt, Date.now());
        if (st?.passed && refreshedFor !== od.deadline) { refreshedFor = od.deadline; controller.refresh(); return; }
        // nicht während des Tippens neu zeichnen
        if (!redrawing && !s.editing) draw();
    }, 30000);
    const stopClock = () => clearInterval(clock);
    // „Gleiche Einstellungen wie …“ (N3): nur angemeldet (Twig: loggedIn); 401 der Liste blendet das Feld still aus
    const repeatReady = startRepeat(controller, client, { loggedIn: options.loggedIn === true });
    return { controller, repeatReady, ctx, el, stopArtwork, stopAnalysis, stopClock, adopter, stopAdopt: () => adopter.stop() };
}
