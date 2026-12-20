/**
 * Kleine Helfer ohne DOM: Escaping, Übersetzung, Zahlen-/Datumsformat.
 * Wird im Browser (Shopware-Storefront) und in Node (tests/Frontend) genutzt.
 */

export function esc(value) {
    return String(value ?? '').replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
}

/**
 * Übersetzer aus einem flachen Objekt {schlüssel: text}. Platzhalter wie in Shopware-Snippets: %name%.
 * Fehlt ein Schlüssel, erscheint der Schlüssel selbst (fällt in Tests sofort auf).
 */
export function createTranslator(texts) {
    const has = (key) => Boolean(texts && Object.prototype.hasOwnProperty.call(texts, key));
    const fill = (text, params) => {
        let out = text;
        for (const [name, value] of Object.entries(params)) out = out.split(`%${name}%`).join(String(value));
        return out;
    };
    const t = (key, params = {}) => fill(has(key) ? texts[key] : key, params);
    t.has = has;
    /** wie t(), aber Snippet-Text wird escaped; Parameter müssen bereits sicheres HTML sein */
    t.html = (key, htmlParams = {}) => fill(esc(has(key) ? texts[key] : key), htmlParams);
    return t;
}

/** Snippet-Datei (verschachtelt) → flaches Objekt ab einem Präfix, z. B. "ldMensura.configurator". */
export function flattenSnippets(tree, prefix) {
    let node = tree;
    for (const part of prefix.split('.')) node = node?.[part];
    const out = {};
    const walk = (obj, path) => {
        for (const [k, v] of Object.entries(obj || {})) {
            if (v && typeof v === 'object') walk(v, `${path}${k}.`);
            else out[`${path}${k}`] = v;
        }
    };
    walk(node, '');
    return out;
}

export function createFormatter(locale = 'de-DE', currency = 'EUR') {
    const cache = {};
    const nf = (min, max) => {
        const key = `${min}-${max}`;
        cache[key] ??= new Intl.NumberFormat(locale, { minimumFractionDigits: min, maximumFractionDigits: max });
        return cache[key];
    };
    const symbol = (() => {
        try {
            const part = new Intl.NumberFormat(locale, { style: 'currency', currency }).formatToParts(1).find((p) => p.type === 'currency');
            return part ? part.value : currency;
        } catch (e) {
            return currency;
        }
    })();
    return {
        locale,
        currency,
        /** Geldbetrag mit 2 Nachkommastellen, z. B. „353,00 €“ */
        money: (v) => `${nf(2, 2).format(v)} ${symbol}`,
        /** Geldbetrag mit bis zu 4 Nachkommastellen (je Stück bei großen Mengen) */
        money4: (v) => `${nf(2, 4).format(v)} ${symbol}`,
        int: (v) => nf(0, 0).format(v),
        num: (v, max = 3) => nf(0, max).format(v),
        /** ISO-Datum YYYY-MM-DD → „Fr., 14.11.“ (ohne Zeitzonen-Verschiebung) */
        date: (iso) => {
            if (!iso) return '';
            const [y, m, d] = iso.split('-').map(Number);
            return new Intl.DateTimeFormat(locale, { weekday: 'short', day: '2-digit', month: '2-digit', timeZone: 'UTC' }).format(new Date(Date.UTC(y, m - 1, d)));
        },
    };
}

/** Annahmeschluss „HH:MM“ gegenüber jetzt: {passed, minutesLeft} */
export function cutoffStatus(cutoff, now = new Date()) {
    if (!cutoff || !/^\d{2}:\d{2}$/.test(cutoff)) return null;
    const [h, m] = cutoff.split(':').map(Number);
    const minutesNow = now.getHours() * 60 + now.getMinutes();
    const left = h * 60 + m - minutesNow;
    return { passed: left <= 0, minutesLeft: Math.max(0, left), time: cutoff };
}

/**
 * Restzeit bis zum Annahmeschluss aus calculate.orderDeadline (F3, Vertrag 20.12.2026): Grundlage sind die Zeitpunkte des
 * Servers (deadline − now); die Uhr des Browsers zählt nur die seit der Antwort verstrichene Zeit ab (`resultAt`, `nowMs`).
 * Rückgabe null ohne Angabe, sonst {minutesLeft, passed, day, cutoff, date} (date = Tag des Schlusses, YYYY-MM-DD).
 */
export function deadlineStatus(orderDeadline, resultAt, nowMs) {
    const deadline = Date.parse(orderDeadline?.deadline ?? '');
    const serverNow = Date.parse(orderDeadline?.now ?? '');
    if (!Number.isFinite(deadline) || !Number.isFinite(serverNow)) return null;
    const elapsed = typeof resultAt === 'number' && typeof nowMs === 'number' ? Math.max(0, nowMs - resultAt) : 0;
    const left = deadline - serverNow - elapsed;
    return {
        minutesLeft: Math.max(0, Math.floor(left / 60000)),
        passed: left <= 0,
        day: orderDeadline.day ?? null,
        cutoff: orderDeadline.cutoff ?? '',
        date: orderDeadline.deadline.slice(0, 10),
    };
}

/**
 * Geschlossene Werktage (delivery[].closedDays) zu Zeiträumen zusammenfassen: Tage, zwischen denen nur ein Wochenende
 * liegt, gehören zusammen (24.12., 25.12., 28.12. … 01.01. → ein Zeitraum). Rückgabe [{from, to}] als YYYY-MM-DD.
 */
export function closedRanges(days) {
    const list = (Array.isArray(days) ? days : []).filter((d) => /^\d{4}-\d{2}-\d{2}$/.test(d)).sort();
    const ms = (iso) => Date.UTC(Number(iso.slice(0, 4)), Number(iso.slice(5, 7)) - 1, Number(iso.slice(8, 10)));
    const ranges = [];
    for (const day of list) {
        const last = ranges.at(-1);
        if (last) {
            let onlyWeekend = true;
            for (let t = ms(last.to) + 86400000; t < ms(day); t += 86400000) {
                const wd = new Date(t).getUTCDay();
                if (wd !== 0 && wd !== 6) { onlyWeekend = false; break; }
            }
            if (onlyWeekend) { last.to = day; continue; }
        }
        ranges.push({ from: day, to: day });
    }
    return ranges;
}

export function debounce(fn, ms) {
    let timer = null;
    const wrapped = (...args) => {
        clearTimeout(timer);
        timer = setTimeout(() => { timer = null; fn(...args); }, ms);
    };
    wrapped.flush = (...args) => { clearTimeout(timer); timer = null; fn(...args); };
    wrapped.cancel = () => { clearTimeout(timer); timer = null; };
    return wrapped;
}
