// Kleines Test-DOM ohne Abhängigkeiten: gerade genug für redraw.js (HTML einlesen, Knoten umsetzen, Fokus, Cursor).
// Verhalten wie im Browser: Ein entferntes Element verliert den Fokus; ein neu erzeugtes Feld hat den Cursor am Anfang;
// bei type="number" gibt es kein selectionStart (null) und setSelectionRange wirft.
const VOID = new Set(['area', 'base', 'br', 'col', 'embed', 'hr', 'img', 'input', 'link', 'meta', 'source', 'track', 'wbr']);
const decode = (s) => s.replace(/&quot;/g, '"').replace(/&#39;/g, "'").replace(/&lt;/g, '<').replace(/&gt;/g, '>').replace(/&nbsp;/g, ' ').replace(/&amp;/g, '&');

class Node {
    constructor(doc) { this.ownerDocument = doc; this.parentNode = null; this.childNodes = []; }
    append(...nodes) {
        for (const n of nodes) {
            if (n instanceof Fragment) for (const c of [...n.childNodes]) this.insertBefore(c, null);
            else this.insertBefore(n, null);
        }
    }
    insertBefore(node, ref) {
        node.remove();
        const i = ref ? this.childNodes.indexOf(ref) : -1;
        if (i < 0) this.childNodes.push(node); else this.childNodes.splice(i, 0, node);
        node.parentNode = this;
        return node;
    }
    remove() {
        if (!this.parentNode) return;
        const p = this.parentNode;
        p.childNodes.splice(p.childNodes.indexOf(this), 1);
        this.parentNode = null;
        const doc = this.ownerDocument;
        if (doc.activeElement && (doc.activeElement === this || this.contains(doc.activeElement))) doc.activeElement = doc.body;
    }
    contains(n) { for (let x = n; x; x = x.parentNode) if (x === this) return true; return false; }
    get textContent() { return this.childNodes.map((c) => c.textContent).join(''); }
    *walk() { for (const c of this.childNodes) { if (c instanceof Element) { yield c; yield* c.walk(); } } }
    querySelectorAll(sel) {
        if (sel === '*') return [...this.walk()];
        if (sel === '[id]') return [...this.walk()].filter((e) => e.hasAttribute('id'));
        const cls = /^\.([\w-]+)$/.exec(sel);
        if (cls) return [...this.walk()].filter((e) => (e.getAttribute('class') || '').split(/\s+/).includes(cls[1]));
        throw new Error(`mini-dom: Selektor ${sel} nicht unterstützt`);
    }
    getElementById(id) { return [...this.walk()].find((e) => e.id === id) || null; }
    set innerHTML(html) { for (const c of [...this.childNodes]) c.remove(); this.append(parse(this.ownerDocument, html)); }
}

class Text extends Node {
    constructor(doc, text) { super(doc); this.data = text; }
    get textContent() { return this.data; }
}

class Fragment extends Node {}

class Element extends Node {
    constructor(doc, tag) { super(doc); this.tagName = tag.toUpperCase(); this.attrs = new Map(); this.caret = 0; this.dirty = null; }
    getAttribute(n) { return this.attrs.has(n) ? this.attrs.get(n) : null; }
    setAttribute(n, v) { this.attrs.set(n, String(v)); }
    removeAttribute(n) { this.attrs.delete(n); }
    hasAttribute(n) { return this.attrs.has(n); }
    getAttributeNames() { return [...this.attrs.keys()]; }
    get id() { return this.getAttribute('id') || ''; }
    get type() { return (this.getAttribute('type') || 'text').toLowerCase(); }
    get value() { return this.dirty ?? (this.tagName === 'TEXTAREA' ? this.textContent : this.getAttribute('value') ?? ''); }
    set value(v) { this.dirty = String(v); this.caret = this.dirty.length; }
    get selectionStart() { return this.type === 'number' ? null : this.caret; }
    get selectionEnd() { return this.selectionStart; }
    setSelectionRange(a) { if (this.type === 'number') throw new Error('InvalidStateError'); this.caret = a; }
    focus() {
        // wie im Browser: deaktivierte und nicht eingehängte Elemente nehmen keinen Fokus
        if (this.hasAttribute('disabled') || !this.ownerDocument.body.contains(this)) return;
        this.ownerDocument.activeElement = this;
    }
    get classList() {
        const el = this;
        const list = () => (el.getAttribute('class') || '').split(/\s+/).filter(Boolean);
        return {
            contains: (c) => list().includes(c),
            toggle: (c, on) => { const l = list().filter((x) => x !== c); if (on ?? !list().includes(c)) l.push(c); el.setAttribute('class', l.join(' ')); },
        };
    }
    closest(sel) { return sel ? this : null; }
    get content() { return this._content || (this._content = new Fragment(this.ownerDocument)); }
    set innerHTML(html) {
        if (this.tagName === 'TEMPLATE') { this._content = parse(this.ownerDocument, html); return; }
        super.innerHTML = html;
    }
    /** Tippen wie im Browser: Zeichen an der Cursorposition einfügen */
    typeChar(ch) { const v = this.value; this.dirty = v.slice(0, this.caret) + ch + v.slice(this.caret); this.caret += 1; }
}

export function parse(doc, html) {
    const root = new Fragment(doc);
    const stack = [root];
    const re = /<!--[\s\S]*?-->|<\/([a-zA-Z][\w:-]*)\s*>|<([a-zA-Z][\w:-]*)((?:\s+[^\s=>/]+(?:\s*=\s*(?:"[^"]*"|'[^']*'|[^\s>]+))?)*)\s*(\/?)>|([^<]+)|(<)/g;
    let m;
    while ((m = re.exec(html))) {
        const top = stack[stack.length - 1];
        if (m[1]) {
            const tag = m[1].toUpperCase();
            const i = stack.map((n) => n.tagName).lastIndexOf(tag);
            if (i > 0) stack.length = i;
        } else if (m[2]) {
            const el = new Element(doc, m[2]);
            const ar = /([^\s=>/]+)(?:\s*=\s*(?:"([^"]*)"|'([^']*)'|([^\s>]+)))?/g;
            let a;
            while ((a = ar.exec(m[3] || ''))) el.setAttribute(a[1], decode(a[2] ?? a[3] ?? a[4] ?? ''));
            top.insertBefore(el, null);
            if (!m[4] && !VOID.has(m[2].toLowerCase())) stack.push(el);
        } else if (m[5] || m[6]) {
            top.insertBefore(new Text(doc, decode(m[5] || m[6])), null);
        }
    }
    return root;
}

export function createDocument({ moveBefore = false } = {}) {
    const doc = { activeElement: null };
    doc.createElement = (tag) => new Element(doc, tag);
    doc.body = new Element(doc, 'body');
    doc.activeElement = doc.body;
    if (moveBefore) {
        // wie Element.moveBefore: umsetzen, ohne den Fokus zu verlieren
        Element.prototype.moveBefore = function moveBefore(node, ref) {
            const focused = doc.activeElement;
            const p = node.parentNode;
            if (p) { p.childNodes.splice(p.childNodes.indexOf(node), 1); node.parentNode = null; }
            this.insertBefore(node, ref);
            doc.activeElement = focused;
        };
    } else {
        delete Element.prototype.moveBefore;
    }
    return doc;
}
