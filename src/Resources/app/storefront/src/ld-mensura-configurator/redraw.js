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

/**
 * Zeichnet `html` in `app`. Liegt der Fokus in einem behaltbaren Feld, das im neuen HTML wieder vorkommt (gleiche id),
 * bleibt dieses Element erhalten. `keepValue: false` übernimmt den Wert aus dem neuen HTML (z. B. nach dem Verlassen
 * des Feldes, wenn der Wert normalisiert wurde); während des Tippens bleibt der getippte Wert.
 * Gibt das behaltene Element zurück, sonst null.
 */
export function redrawKeepingFocus(app, html, { doc = app.ownerDocument, keepValue = true } = {}) {
    const active = doc.activeElement;
    const keep = active && active !== app && app.contains(active) && isKeepable(active) ? active : null;
    const tpl = keep ? doc.createElement('template') : null;
    if (tpl) tpl.innerHTML = html;
    const slot = tpl ? [...tpl.content.querySelectorAll('[id]')].find((n) => n.id === keep.id) : null;
    if (!slot || String(slot.tagName).toUpperCase() !== String(keep.tagName).toUpperCase()) {
        app.innerHTML = html;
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
