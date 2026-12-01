/**
 * Neuzeichnen, ohne das Feld zu ersetzen, in dem der Kunde gerade schreibt.
 *
 * Der Konfigurator wird bei jeder Änderung komplett aus HTML neu aufgebaut. Ein dabei ersetztes Eingabefeld verliert
 * Cursor und Auswahl (bei type="number" gibt es kein selectionStart zum Wiederherstellen) – getippte Ziffern landen
 * dann vorn („1200“ → „0021“). Deshalb wird das fokussierte Zahlen-/Textfeld behalten und an die Stelle seines
 * Gegenstücks im neuen Inhalt gesetzt; nur seine Attribute (z. B. is-invalid) kommen aus dem neuen HTML.
 * Mit Element.moveBefore (neuere Browser) bleibt der Fokus beim Umsetzen erhalten, sonst wird er wieder gesetzt.
 */

/** Felder, die beim Neuzeichnen erhalten bleiben: Zahlen-/Textfelder und Textbereiche des Konfigurators mit id */
export function isKeepable(el) {
    if (!el || !el.id || !el.getAttribute?.('data-lm-field')) return false;
    const tag = String(el.tagName || '').toUpperCase();
    if (tag === 'TEXTAREA') return true;
    if (tag !== 'INPUT') return false;
    const type = String(el.type || el.getAttribute('type') || 'text').toLowerCase();
    return type !== 'checkbox' && type !== 'radio' && type !== 'button' && type !== 'submit';
}

function selectionOf(el) {
    try {
        return el.selectionStart != null ? [el.selectionStart, el.selectionEnd, el.selectionDirection || 'none'] : null;
    } catch (e) {
        return null; // type="number" kennt keine Auswahl
    }
}

/* ---------- Fokus über stabile Kennungen (data-lm-focus-key, sonst id) ---------- */

const FOCUS_TAGS = new Set(['BUTTON', 'INPUT', 'SELECT', 'TEXTAREA', 'SUMMARY']);

/** Kennung, über die ein fokussierbares Element nach dem Neuzeichnen wiedergefunden wird */
export const focusKeyOf = (el) => (el?.getAttribute?.('data-lm-focus-key') || el?.id || null);

/** per Tab erreichbar (ohne Rücksicht auf Sichtbarkeit; ob focus() greift, prüft restoreFocus) */
export function isFocusable(el) {
    if (!el?.getAttribute || el.hasAttribute('disabled')) return false;
    const tabindex = el.getAttribute('tabindex');
    if (tabindex != null) return Number(tabindex) >= 0;
    const tag = String(el.tagName || '').toUpperCase();
    if (tag === 'A') return el.hasAttribute('href');
    if (tag === 'INPUT' && String(el.getAttribute('type') || '').toLowerCase() === 'hidden') return false;
    return FOCUS_TAGS.has(tag);
}

const keyedFocusables = (root) => [...root.querySelectorAll('*')].filter((el) => isFocusable(el) && focusKeyOf(el));

/**
 * Fokus vor dem Neuzeichnen merken: Kennung, ausdrücklicher Ablageort (data-lm-focus-fallback) und die Kennungen
 * davor/danach in Tab-Reihenfolge – fehlt das Element danach, landet der Fokus beim nächsten Nachbarn, nie auf BODY.
 */
export function captureFocus(app, doc = app.ownerDocument) {
    const active = doc.activeElement;
    if (!active || active === app || !app.contains(active)) return null;
    const key = focusKeyOf(active);
    const list = keyedFocusables(app);
    const i = list.indexOf(active);
    const keys = list.map(focusKeyOf);
    return {
        key,
        fallback: active.getAttribute?.('data-lm-focus-fallback') || null,
        before: i >= 0 ? keys.slice(0, i).reverse() : [],
        after: i >= 0 ? keys.slice(i + 1) : keys,
    };
}

function findByKey(app, key) {
    if (!key) return null;
    return [...app.querySelectorAll('*')].find((el) => focusKeyOf(el) === key) || null;
}

function tryFocus(el, doc) {
    if (!el || el.hasAttribute?.('disabled')) return false;
    el.focus({ preventScroll: true });
    return doc.activeElement === el;
}

/**
 * Fokus nach dem Neuzeichnen wiederherstellen: dasselbe logische Element (Kennung) → Ablageort → Nachbar davor →
 * Nachbar danach → der Konfigurator selbst (tabindex -1). Gibt das fokussierte Element zurück.
 */
export function restoreFocus(app, info, doc = app.ownerDocument) {
    if (!info) return null;
    const candidates = [info.key, info.fallback, ...info.before, ...info.after];
    for (const key of candidates) {
        const el = findByKey(app, key);
        if (el && (key === info.key || key === info.fallback || isFocusable(el)) && tryFocus(el, doc)) return el;
    }
    if (!app.hasAttribute('tabindex')) app.setAttribute('tabindex', '-1');
    app.focus({ preventScroll: true });
    return app;
}

/**
 * Geführt: Fokus auf die Überschrift des (neuen) Schritts – nach dem automatischen Weiter (Kachel gewählt), damit
 * Tastatur- und Screenreader-Nutzer im neuen Schritt beginnen statt auf dem Reiter. Die Überschrift hat tabindex -1
 * und eine unsichtbare Ansage „Schritt n von m:“ (render.js). Gibt die Überschrift zurück, sonst null.
 */
export function focusStepTitle(app, doc = app.ownerDocument) {
    const title = [...app.querySelectorAll('*')].find((el) => el.hasAttribute('data-lm-step-title'));
    if (!title) return null;
    title.focus({ preventScroll: true });
    return doc.activeElement === title ? title : null;
}

/**
 * Zeichnet `html` in `app`. Liegt der Fokus in einem behaltbaren Feld, das im neuen HTML wieder vorkommt (gleiche id),
 * bleibt dieses Element erhalten. `keepValue: false` übernimmt den Wert aus dem neuen HTML (z. B. nach dem Verlassen
 * des Feldes, wenn der Wert normalisiert wurde); während des Tippens bleibt der getippte Wert.
 * Sonst (Knopf, Hilfesymbol, Auswahlliste …) wird der Fokus über die Kennung wiederhergestellt (restoreFocus).
 * Gibt das behaltene Element zurück, sonst null.
 */
export function redrawKeepingFocus(app, html, { doc = app.ownerDocument, keepValue = true } = {}) {
    const active = doc.activeElement;
    const keep = active && active !== app && app.contains(active) && isKeepable(active) ? active : null;
    const tpl = keep ? doc.createElement('template') : null;
    if (tpl) tpl.innerHTML = html;
    const slot = tpl ? [...tpl.content.querySelectorAll('[id]')].find((n) => n.id === keep.id) : null;
    if (!slot || String(slot.tagName).toUpperCase() !== String(keep.tagName).toUpperCase()) {
        const info = captureFocus(app, doc);
        app.innerHTML = html;
        restoreFocus(app, info, doc);
        return null;
    }
    const selection = selectionOf(keep);
    const old = [...app.childNodes];
    app.append(tpl.content);
    for (const name of keep.getAttributeNames()) if (name !== 'value' && !slot.hasAttribute(name)) keep.removeAttribute(name);
    for (const name of slot.getAttributeNames()) if (name !== 'value') keep.setAttribute(name, slot.getAttribute(name));
    const parent = slot.parentNode;
    let moved = false;
    if (typeof parent.moveBefore === 'function') {
        try { parent.moveBefore(keep, slot); moved = true; } catch (e) { moved = false; }
    }
    if (!moved) parent.insertBefore(keep, slot);
    slot.remove();
    for (const node of old) node.remove();
    if (!keepValue) {
        const fresh = String(slot.tagName).toUpperCase() === 'TEXTAREA' ? slot.textContent : (slot.getAttribute('value') ?? '');
        if (keep.value !== fresh) keep.value = fresh;
    }
    if (doc.activeElement !== keep) {
        keep.focus({ preventScroll: true });
        try { if (selection) keep.setSelectionRange(...selection); } catch (e) { /* number-Felder */ }
    }
    return keep;
}
