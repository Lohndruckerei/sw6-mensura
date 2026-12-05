/**
 * Stilisierte Piktogramme für Kacheln (Wunsch des Benutzers 04.12.2026): schlicht, gleicher Strich, eine Akzentfarbe.
 * Inline-SVG ohne externe Dateien; Farben über CSS (currentColor, --bs-primary), daher im Hell- und Dunkelmodus lesbar.
 * Auswahl nach Gruppe und Wert (technicalName, zur Not der Name). Ein gepflegtes `image` hat immer Vorrang (render.js).
 * Unbekannte Werte bekommen das neutrale Symbol ihrer Gruppe, unbekannte Gruppen ein neutrales Optionssymbol –
 * nie einen leeren Kasten. Die Bilder sind Schmuck (aria-hidden): Der Name steht immer daneben.
 *
 * Klassen in der Zeichnung: a = Akzentlinie, f = Akzentfläche, w = weiße Fläche, t = Text.
 */

const svg = (inner) => `<svg class="lm-pic" viewBox="0 0 48 48" aria-hidden="true" focusable="false">${inner}</svg>`;
const txt = (x, y, s, size = 11) => `<text class="t" x="${x}" y="${y}" font-size="${size}" text-anchor="middle">${s}</text>`;

/* ---------- Bausteine ---------- */
const SHEET = '<rect x="12" y="10" width="24" height="28" rx="2"/>';
const BACK = '<rect x="16" y="6" width="24" height="28" rx="2"/>';
const FRONT = (cls = '') => `<rect x="10" y="12" width="24" height="28" rx="2"${cls ? ` class="${cls}"` : ''}/>`;
const BANNER = '<rect x="7" y="12" width="34" height="24" rx="1"/>';
const DOC = '<path d="M14 8h14l7 7v25H14z"/><path d="M28 8v7h7"/>';

/* ---------- je Art der Gruppe: Werte → Zeichnung ---------- */
const KINDS = {
    cut: {
        neutral: '<circle cx="14" cy="35" r="4"/><circle cx="26" cy="35" r="4"/><path d="M16 32 35 10M24 32 13 12"/>',
        values: [
            [/rolle/, '<circle cx="15" cy="18" r="7"/><circle cx="15" cy="18" r="2.5"/><path d="M15 25h24v10H11"/><path class="a" d="M22 30h14"/>'],
            [/durch/, '<rect x="9" y="11" width="30" height="26" rx="2"/><path class="a" d="M5 24h38"/>'],
            [/abgerund|rund/, '<rect x="13" y="13" width="22" height="22" rx="7"/><rect class="a" stroke-dasharray="3 3" x="9" y="9" width="30" height="30" rx="10"/>'],
            [/kontur|frei/, '<circle class="f" cx="24" cy="24" r="6"/><path class="a" stroke-dasharray="3 3" d="M24 9c7 0 10 4 13 8s3 10 0 14-7 8-13 8-11-3-13-8-3-10 0-15 6-7 13-7z"/>'],
            [/recht|format|schnitt/, '<rect x="13" y="13" width="22" height="22"/><rect class="a" stroke-dasharray="3 3" x="9" y="9" width="30" height="30"/>'],
        ],
    },
    weed: {
        neutral: txt(24, 30, 'Ab', 18),
        values: [
            [/nein|ohne|kein/, `<rect x="8" y="12" width="32" height="24" rx="1"/>${txt(24, 30, 'Ab', 16)}`],
            [/ja|mit/, `${txt(24, 31, 'Ab', 18)}<path class="a" d="M8 40h32"/>`],
        ],
    },
    finish: {
        neutral: `${SHEET}<rect class="a" x="15" y="7" width="24" height="28" rx="2"/>`,
        values: [
            [/^(kein|keine|ohne)|kein-laminat/, SHEET],
            [/doppelkleber/, `${SHEET}<path class="a" stroke-dasharray="2 2" d="M12 24h24"/>`],
            [/^ag-|anti|graf|kratz/, `${SHEET}<path class="a" d="M24 15l7 2.5v6c0 5-3 8-7 9.5-4-1.5-7-4.5-7-9.5v-6z"/>`],
            [/uv-lack|uv-[12]$/, `${SHEET}<path class="a" d="M24 15c3 4 5 7 5 9a5 5 0 0 1-10 0c0-2 2-5 5-9z"/>`],
            [/seidenmatt/, `${SHEET}<path class="a" d="M18 30l10-12"/><circle class="f" cx="28" cy="30" r="1"/><circle class="f" cx="31" cy="26" r="1"/>`],
            [/matt|sand/, `${SHEET}${[[17, 16], [23, 16], [29, 16], [20, 22], [26, 22], [17, 28], [23, 28], [29, 28], [20, 33], [26, 33]].map(([x, y]) => `<circle class="f" cx="${x}" cy="${y}" r="1.1"/>`).join('')}`],
            [/glanz|hochglanz/, `${SHEET}<path class="a" d="M17 30 29 15M22 33l10-12"/>`],
            [/2-seitig|doppelseitig|uv-2/, `${BACK}${FRONT()}<path class="a" d="M14 34l8-10"/>`],
            [/lam|oraguard|onevision|emblem|sonder|ice/, `${SHEET}<rect class="a" x="15" y="7" width="24" height="28" rx="2"/>`],
        ],
    },
    print: {
        neutral: '<circle class="f" cx="18" cy="20" r="7"/><circle cx="30" cy="20" r="7"/><circle cx="24" cy="30" r="7"/>',
        values: [
            [/day|5-0-dn|nacht/, '<circle class="a" cx="17" cy="20" r="6"/><path class="a" d="M17 9v3M17 28v3M6 20h3M25 20h3"/><path d="M35 23a8 8 0 1 1-8-11 6 6 0 0 0 8 11z"/>'],
            [/5-5/, `<rect class="w" x="16" y="6" width="24" height="28" rx="2"/><rect class="f" x="18" y="8" width="20" height="24"/>${FRONT('f')}`],
            [/w-voll|w-partiell|weiss/, `${BACK}<rect class="w" x="10" y="12" width="24" height="28" rx="2"/><rect class="f" x="13" y="15" width="18" height="15"/>`],
            [/^0-0|kein-druck|unbedruckt/, `${BACK}${FRONT()}`],
            [/4-4|beid|2-seitig/, `<rect class="f" x="16" y="6" width="24" height="28" rx="2"/>${FRONT('f')}<path d="M10 12h24v28H10z"/>`],
            [/mehrseitig|seiten/, `<rect x="18" y="6" width="20" height="26" rx="1"/><rect x="14" y="10" width="20" height="26" rx="1"/><rect class="w" x="10" y="14" width="20" height="26" rx="1"/>${txt(20, 31, '1')}`],
            [/1-motiv|motiv/, `${SHEET}<path class="a" d="M15 33l6-8 4 5 3-3 5 6"/><circle class="f" cx="29" cy="17" r="2.5"/>`],
            [/4-0|einseit/, `${BACK}${FRONT('f')}`],
        ],
    },
    white: {
        neutral: `<rect class="w" x="12" y="10" width="24" height="28" rx="2"/>${txt(24, 28, 'W', 12)}`,
        values: [
            [/^kein/, `${SHEET}<rect class="f" x="15" y="13" width="18" height="22"/>`],
            [/fl(a|ä|ae)ch|voll/, `${SHEET}<rect class="w" x="14" y="12" width="20" height="24"/><rect class="f" x="16" y="14" width="16" height="20"/>`],
            [/partiell/, `${SHEET}<rect class="w" x="15" y="15" width="12" height="12"/><rect class="f" x="18" y="18" width="12" height="12"/>`],
        ],
    },
    holes: {
        neutral: `${SHEET}<circle class="a" cx="24" cy="24" r="3"/>`,
        values: [
            [/^(nein|kein|keine|ohne)/, SHEET],
            [/ja|ecken|mit|\d/, `${SHEET}${[[17, 15], [31, 15], [17, 33], [31, 33]].map(([x, y]) => `<circle class="a" cx="${x}" cy="${y}" r="2.2"/>`).join('')}`],
        ],
    },
    hem: {
        neutral: `${BANNER}<circle class="a" cx="11" cy="16" r="2"/><circle class="a" cx="37" cy="16" r="2"/>`,
        values: [
            [/^(ohne|kein|keine|schnitt)$/, BANNER],
            [/saum-oesen|saum.*oese/, `${BANNER}<rect class="a" stroke-dasharray="2 2" x="10" y="15" width="28" height="18"/>${[[12, 17], [36, 17], [12, 31], [36, 31]].map(([x, y]) => `<circle class="a" cx="${x}" cy="${y}" r="1.8"/>`).join('')}`],
            [/oese|öse|50cm/, `${BANNER}${[11, 24, 37].map((x) => `<circle class="a" cx="${x}" cy="16" r="2"/>`).join('')}${[11, 37].map((x) => `<circle class="a" cx="${x}" cy="32" r="2"/>`).join('')}`],
            [/hohlsaum|tunnel/, `${BANNER}<path class="a" d="M7 18h34"/><path class="a" d="M4 15h3M41 15h3"/>`],
            [/keder/, `${BANNER}<path class="a" stroke-width="4" d="M7 12v24"/>`],
            [/flausch|klett/, `${BANNER}<path class="a" d="M10 13l2 4M14 13l2 4M18 13l2 4M22 13l2 4M26 13l2 4M30 13l2 4M34 13l2 4"/>`],
            [/gummi|lippe/, `${BANNER}<path class="a" d="M7 36c0 3 34 3 34 0"/>`],
            [/saum|rand/, `${BANNER}<rect class="a" stroke-dasharray="2 2" x="10" y="15" width="28" height="18"/>`],
        ],
    },
    delivery: {
        neutral: '<rect x="9" y="11" width="30" height="28" rx="2"/><path d="M9 18h30M16 8v6M32 8v6"/>',
        values: [
            [/standard|normal/, '<rect x="9" y="11" width="30" height="28" rx="2"/><path d="M9 18h30M16 8v6M32 8v6"/><path class="a" d="M17 29l5 4 9-9"/>'],
            [/express|at-0|at-05|eil/, '<circle cx="24" cy="25" r="13"/><path d="M24 17v8l5 3"/><path class="a" d="M8 12l4 4M6 20h4M8 28l3-2"/>'],
        ],
        /** Kalender mit der Zahl der Arbeitstage, wenn sie im technischen Namen steht (at-5 → 5) */
        dynamic: (value) => {
            const m = /(?:^|-)at-?(\d+)$/.exec(value.technicalName || '') || /^(\d+)\s*(arbeits|werk)?tag/i.exec(value.name || '');
            if (!m) return null;
            return `<rect x="9" y="11" width="30" height="28" rx="2"/><path d="M9 18h30M16 8v6M32 8v6"/>${txt(24, 34, m[1], 13)}`;
        },
    },
    data: {
        neutral: DOC,
        values: [
            [/^kein/, DOC],
            [/check|prüf/, `${DOC}<path class="a" d="M18 27l4 4 8-9"/>`],
            [/offen|übernahme|takeover/, `${DOC}<path class="a" d="M18 34l12-12 3 3-12 12h-3z"/>`],
        ],
    },
    direction: {
        neutral: '<path d="M14 18a11 11 0 0 1 20 0M34 30a11 11 0 0 1-20 0"/><path class="a" d="M34 11v7h-7M14 37v-7h7"/>',
        values: [
            [/fuss/, '<rect x="14" y="8" width="20" height="24" rx="1"/><path class="a" d="M24 30v12M19 37l5 5 5-5"/>'],
            [/kopf/, '<rect x="14" y="16" width="20" height="24" rx="1"/><path class="a" d="M24 18V6M19 11l5-5 5 5"/>'],
            [/links/, '<rect x="16" y="12" width="24" height="24" rx="1"/><path class="a" d="M18 24H6M11 19l-5 5 5 5"/>'],
            [/rechts/, '<rect x="8" y="12" width="24" height="24" rx="1"/><path class="a" d="M30 24h12M37 19l5 5-5 5"/>'],
            [/egal|beliebig/, '<path d="M14 18a11 11 0 0 1 20 0M34 30a11 11 0 0 1-20 0"/><path class="a" d="M34 11v7h-7M14 37v-7h7"/>'],
        ],
    },
    mirror: {
        neutral: `${txt(17, 31, 'R', 18)}<path class="a" stroke-dasharray="2 2" d="M24 8v32"/>`,
        values: [
            [/nicht/, txt(24, 32, 'R', 22)],
            [/gespiegelt/, `<g transform="matrix(-1 0 0 1 48 0)">${txt(24, 32, 'R', 22)}</g>`],
        ],
    },
    split: {
        neutral: '<rect x="7" y="12" width="34" height="24"/><path class="a" stroke-dasharray="3 3" d="M18 12v24M30 12v24"/>',
        values: [
            [/auto/, '<rect x="7" y="12" width="34" height="24"/><path class="a" stroke-dasharray="3 3" d="M18 12v24M30 12v24"/>'],
            [/kunden|wunsch|anzahl/, `<rect x="7" y="12" width="34" height="24"/><path class="a" stroke-dasharray="3 3" d="M24 12v24"/>${txt(15.5, 28, '1')}${txt(32.5, 28, '2')}`],
            [/individ|frei|komment/, '<rect x="7" y="12" width="34" height="24"/><path class="a" d="M16 32l14-14 3 3-14 14h-3z"/>'],
        ],
    },
    quality: {
        neutral: '<path class="a" d="M24 9l4.5 9.2 10.1 1.5-7.3 7.1 1.7 10-9-4.7-9 4.7 1.7-10-7.3-7.1 10.1-1.5z"/>',
        values: [],
    },
    format: {
        neutral: '<path d="M8 36 36 8l4 4L12 40z"/><path class="a" d="M14 30l2 2M18 26l3 3M22 22l2 2M26 18l3 3M30 14l2 2"/>',
        values: [
            [/messewand|wand/, '<path d="M8 12h32v26H8z"/><path class="a" d="M16 12v26M24 12v26M32 12v26"/><path d="M6 40h36"/>'],
            [/theke/, '<path d="M10 20c0-4 28-4 28 0v18H10z"/><path class="a" d="M10 20c0 4 28 4 28 0"/>'],
            [/dropflag|flag|fahne/, '<path d="M14 42V6"/><path class="a" d="M14 8c12 0 20 10 18 26-6-6-12-6-18-6"/><path d="M8 42h12"/>'],
            [/stopper|aufsteller/, '<path d="M14 40 20 8h8l6 32"/><path class="a" d="M17 26h14"/>'],
            [/rund|kreis/, '<circle cx="24" cy="24" r="14"/>'],
            [/eckig|quadrat/, '<rect x="11" y="11" width="26" height="26"/>'],
        ],
        /** feste Formate: Seitenverhältnis maßstäblich (z. B. 850x2000 → schlankes Hochformat); DIN A mit Beschriftung */
        dynamic: (value) => {
            const din = /^a([0-9])$/i.exec(value.technicalName || '');
            if (din) return `<rect x="15" y="7" width="18.4" height="26"/>${txt(24, 43, `A${din[1]}`, 10)}`;
            const m = /(\d+)\s*x\s*(\d+)/i.exec(value.technicalName || value.name || '');
            if (!m) return null;
            const [w, h] = [Number(m[1]), Number(m[2])];
            const s = 32 / Math.max(w, h);
            const rw = Math.max(4, w * s); const rh = Math.max(4, h * s);
            return `<rect x="${(48 - rw) / 2}" y="${(48 - rh) / 2}" width="${rw}" height="${rh}"/>`;
        },
    },
    generic: {
        neutral: '<path d="M10 14h28M10 24h28M10 34h28"/><circle class="w a" cx="18" cy="14" r="3"/><circle class="w a" cx="30" cy="24" r="3"/><circle class="w a" cx="22" cy="34" r="3"/>',
        values: [],
    },
};

/** Art einer Optionsgruppe aus technischem Namen, Typ und Name */
export function groupKind(group) {
    const k = `${group?.technicalName || ''} ${group?.name || ''}`.toLowerCase();
    if (group?.type === 'holes') return 'holes';
    if (group?.type === 'delivery' || /liefer/.test(k)) return 'delivery';
    if (group?.type === 'format' || /^format/.test(k)) return 'format';
    // spezielle Gruppen zuerst: „Druck spiegeln“ ist kein Druck, „Laufrichtung (Rolle)“ kein Schnitt
    if (/spiegel/.test(k)) return 'mirror';
    if (/laufricht|richtung/.test(k)) return 'direction';
    if (/entgitter/.test(k)) return 'weed';
    if (/daten/.test(k)) return 'data';
    if (/teilung|oversize|bahn/.test(k) || group?.visibleWhen) return 'split';
    if (/weiss|weiß/.test(k)) return 'white';
    if (/schnitt|schneid|kontur/.test(k)) return 'cut';
    if (/lamin|veredel|lack/.test(k)) return 'finish';
    if (/farb|druck/.test(k)) return 'print';
    if (/bohr|loch/.test(k)) return 'holes';
    if (/konfek|oese|öse|saum|rand|keder/.test(k)) return 'hem';
    if (/qualit/.test(k)) return 'quality';
    return 'generic';
}

/* Bohrungen nach Lage (holePattern, I8): Platte quer, Bohrungen als Akzent-Kreise */
const PLATE = '<rect x="7" y="12" width="34" height="24" rx="1.5"/>';
const dots = (pts) => pts.map(([x, y]) => `<circle class="a" cx="${x}" cy="${y}" r="2.2"/>`).join('');
export const HOLE_PATTERN_ART = {
    none: `${PLATE}<path class="a" d="M14 34 34 14"/>`,
    corners: `${PLATE}${dots([[12, 17], [36, 17], [12, 31], [36, 31]])}`,
    even: `${PLATE}${dots([[12, 17], [24, 17], [36, 17], [12, 31], [24, 31], [36, 31]])}`,
    top: `${PLATE}${dots([[12, 17], [36, 17]])}`,
    bottom: `${PLATE}${dots([[12, 31], [36, 31]])}`,
    contour: `${PLATE}<path class="a" stroke-dasharray="2.5 2" d="M15 19a4 4 0 1 0 0.01 0M31 26a5 5 0 1 0 0.01 0"/>${dots([[15, 23], [31, 31]]).replace(/r="2.2"/g, 'r="1.4"')}`,
};

/** Zeichnung für einen Wert; `exact` = eigenes Motiv (sonst neutrales Symbol der Gruppe) */
export function pictogramFor(group, value) {
    if (HOLE_PATTERN_ART[value?.holePattern]) return { svg: svg(HOLE_PATTERN_ART[value.holePattern]), exact: true };
    const kind = KINDS[groupKind(group)];
    const key = `${value?.technicalName || ''} ${value?.name || ''}`.toLowerCase().trim();
    const dyn = kind.dynamic ? kind.dynamic(value || {}) : null;
    if (dyn) return { svg: svg(dyn), exact: true };
    const hit = kind.values.find(([re, art]) => art && re.test(value?.technicalName || '') ) || kind.values.find(([re, art]) => art && re.test(key));
    return hit ? { svg: svg(hit[1]), exact: true } : { svg: svg(kind.neutral), exact: false };
}

/** „keine“ (eigene Wahl ohne Wert) einer freiwilligen Gruppe */
export function nonePictogram(group) {
    const kind = groupKind(group);
    const base = { hem: BANNER, holes: SHEET, finish: SHEET, print: `${BACK}${FRONT()}`, white: SHEET }[kind] || '<circle cx="24" cy="24" r="13"/>';
    return svg(`${base}<path class="a" d="M14 34 34 14"/>`);
}

/* ---------- Materialien: je Klasse eine Grafik ---------- */
const MATERIAL = [
    ['magnet', /magnet/, '<path d="M12 10v14a12 12 0 0 0 24 0V10h-7v14a5 5 0 0 1-10 0V10z"/><path class="a" d="M12 16h7M29 16h7"/>'],
    ['label', /etikett|label|aufkleber|sticker/, '<path d="M10 12h22l6 6v18H10z"/><path class="a" d="M32 12v6h6"/><path d="M15 22h14M15 28h10"/>'],
    ['paper', /karton|pappe|bierdeckel|papier|plakat/, '<path d="M10 14 24 8l14 6v20l-14 6-14-6z"/><path d="M10 14l14 6 14-6M24 20v20"/>'],
    ['display', /roll-?up|display|stopper|messe|aufsteller/, '<rect x="14" y="6" width="20" height="32"/><path d="M10 38h28v4H10z"/><path class="a" d="M18 12h12M18 17h8"/>'],
    ['textile', /textil|stoff|fahne|flag|light/, '<path d="M8 14c6-4 10 4 16 0s10-4 16 0v22c-6-4-10 4-16 0s-10-4-16 0z"/><path class="a" d="M12 22c4-2 8 2 12 0"/>'],
    ['banner', /banner|plane|mesh|frontlit|blockout/, `${BANNER}${[11, 37].map((x) => `<circle class="a" cx="${x}" cy="16" r="2"/><circle class="a" cx="${x}" cy="32" r="2"/>`).join('')}`],
    ['foil', /folie|emblem|orajet|oracal|arlon|vinyl|muster|backlit|plott/, '<circle cx="15" cy="18" r="7"/><circle cx="15" cy="18" r="2.5"/><path d="M15 25h24v10H11"/><path class="a" d="M39 25l-4 10"/>'],
    ['plate', /./, '<path d="M8 18l14-8h18v20l-14 8H8z"/><path d="M8 18h18v20M26 18l14-8"/><path class="a" d="M12 24h10"/>'],
];

/** Klasse eines Materials aus technischem Namen, Name und Kalkulation (Platte, Folie, Banner, Textil, Etikett, Magnet …) */
export function materialClass(material) {
    const k = `${material?.technicalName || ''} ${material?.name || ''} ${material?.calculation?.name || ''}`.toLowerCase();
    return MATERIAL.find(([, re]) => re.test(k))[0];
}

export function materialPictogram(material) {
    const cls = materialClass(material);
    return svg(MATERIAL.find(([c]) => c === cls)[2]);
}

/** für Tests: alle Arten von Gruppen */
export const GROUP_KINDS = Object.keys(KINDS);
