/**
 * Margenrechner und Margenschutz (docs/KONZEPT.md 3.5, 3.5a). EK und VK sind getrennte Felder, der Rechner schlägt
 * den VK nur vor, gespeichert wird immer, was im VK-Feld steht.
 *
 * - Marge %     = (VK − EK) ÷ VK   (auf den Verkaufspreis)
 * - Aufschlag % = (VK − EK) ÷ EK   (auf den Einkaufspreis)
 * - Ampel: rot (err) < Mindestmarge, gelb (warn) < Zielmarge, grün (ok) ab Zielmarge. Verglichen wird die angezeigte
 *   Marge (eine Nachkommastelle), damit ein übernommener Vorschlag (z. B. 38,57 bei EK 27,00 = 29,997 %) grün ist.
 * - Schwellen: Kalkulation (`marginMin` = Mindestmarge, `marginMax` = Zielmarge) vor den Plugin-Einstellungen
 *   (`minMargin` 25, `targetMargin` 30), leer = global. Gleiche Regeln wie `Service\Calculation\MarginGuard`.
 * - Vorschlag: MAX(bisheriger VK; EK ÷ (1 − Zielmarge)) auf Cent. Ohne VK zählt der Vorschlag der VK-Regel mit.
 *
 * Alles hier enthält EK-Werte: nur mit dem Recht ld_mensura.purchase anzeigen (KONZEPT 3b).
 * Die Datei hat keine Imports, damit `tests/Backend/margin.test.mjs` sie ohne Shop laden kann.
 */

export const GLOBAL_MARGINS = { minMargin: 25, targetMargin: 30, floorActive: false };

export const DEFAULT_RULE = {
    saleRule: 'margin',
    saleRuleValue: 25,
    marginMin: GLOBAL_MARGINS.minMargin,
    marginMax: GLOBAL_MARGINS.targetMargin,
    minSource: 'global',
    targetSource: 'global',
    floorActive: false,
    priceRounding: null,
};

const num = (value) => (value === null || value === undefined || value === '' || Number.isNaN(Number(value)) ? null : Number(value));

/** Prozentwert 0 ≤ x < 100, sonst null (wie MarginGuard::percent). */
export function percent(value) {
    const n = num(value);

    return n !== null && n >= 0 && n < 100 ? n : null;
}

/** Marge % auf den VK; null ohne EK oder VK. */
export function marginOf(purchase, sale) {
    const ek = num(purchase);
    const vk = num(sale);
    if (ek === null || vk === null || ek <= 0 || vk <= 0) {
        return null;
    }

    return ((vk - ek) / vk) * 100;
}

/** Ampel zur Marge: err = rot, warn = gelb, ok = grün; null ohne Marge. */
export function marginState(margin, rule = DEFAULT_RULE) {
    if (margin === null || margin === undefined) {
        return null;
    }
    const shown = Math.round(margin * 10) / 10;
    if (shown < (num(rule?.marginMin) ?? GLOBAL_MARGINS.minMargin)) {
        return 'err';
    }

    return shown < (num(rule?.marginMax) ?? GLOBAL_MARGINS.targetMargin) ? 'warn' : 'ok';
}

/**
 * @returns {{ margin: number, markup: number, state: 'ok'|'warn'|'err' } | null}
 */
export function marginInfo(purchase, sale, rule = DEFAULT_RULE) {
    const margin = marginOf(purchase, sale);
    if (margin === null) {
        return null;
    }
    const ek = Number(purchase);
    const vk = Number(sale);

    return { margin, markup: ((vk - ek) / ek) * 100, state: vk <= ek ? 'err' : marginState(margin, rule) };
}

/** Untergrenze EK ÷ (1 − Marge); null ohne EK. */
export function floorOf(purchase, marginPercent) {
    const ek = num(purchase);
    const m = num(marginPercent);
    if (ek === null || ek <= 0 || m === null || m >= 100) {
        return null;
    }

    return ek / (1 - m / 100);
}

/** VK nach VK-Regel der Kalkulation (Marge, Aufschlag, Faktor); null bei „frei“ oder ohne EK. */
export function ruleSale(purchase, rule = DEFAULT_RULE) {
    const ek = num(purchase);
    const value = num(rule?.saleRuleValue);
    if (ek === null || ek <= 0 || value === null) {
        return null;
    }
    switch (rule.saleRule) {
        case 'margin':
            return value < 100 ? ek / (1 - value / 100) : null;
        case 'markup':
            return ek * (1 + value / 100);
        case 'factor':
            return ek * value;
        default:
            return null;
    }
}

/**
 * VK-Vorschlag (KONZEPT 3.5a Punkt 2): MAX(bisheriger VK; EK ÷ (1 − Zielmarge)), auf Cent gerundet (aufgerundet, wenn
 * die gerundete Marge sonst unter der Zielmarge läge) bzw. auf die Rundung der Kalkulation aufgerundet. Ohne bisherigen VK zählt auch der Vorschlag der VK-Regel. Null ohne EK.
 * Beispiel Zielmarge 30 %: EK 27,00 → 38,57; EK 16,10 → 23,00; VK 50,00 bleibt 50,00.
 */
export function suggestSale(purchase, rule = DEFAULT_RULE, sale = null) {
    const floor = floorOf(purchase, num(rule?.marginMax) ?? GLOBAL_MARGINS.targetMargin);
    if (floor === null) {
        return null;
    }
    const current = num(sale);
    let vk = Math.max(floor, current === null ? (ruleSale(purchase, rule) ?? 0) : 0);
    const step = num(rule?.priceRounding);
    if (step && step > 0) {
        vk = Math.ceil(vk / step - 1e-9) * step;
    }
    let rounded = Math.round(vk * 100) / 100;
    // kleine Beträge: kaufmännisch gerundet fiele die Marge unter die Zielmarge (EK 0,10 → 0,14 = 28,6 %), dann aufrunden (0,15)
    if (marginState(marginOf(purchase, rounded), rule) !== 'ok') {
        rounded = Math.ceil(vk * 100 - 1e-9) / 100;
    }
    vk = rounded;

    return current !== null && current >= vk ? Math.round(current * 10000) / 10000 : vk;
}

/** Plugin-Einstellungen `LdMensura.config.*` in Schwellen umwandeln (fehlend = Vorgabe 25/30, Untergrenze aus). */
export function settingsFromConfig(values) {
    const get = (key) => (values ?? {})[`LdMensura.config.${key}`];

    return {
        minMargin: percent(get('minMargin')) ?? GLOBAL_MARGINS.minMargin,
        targetMargin: percent(get('targetMargin')) ?? GLOBAL_MARGINS.targetMargin,
        floorActive: get('minMarginFloorActive') === true,
    };
}

let settingsPromise = null;

/** Einstellungen einmal je Admin-Sitzung laden (systemConfigApiService); bei Fehler die Vorgaben. */
export function loadMarginSettings(systemConfigApiService) {
    if (!settingsPromise) {
        settingsPromise = Promise.resolve(systemConfigApiService?.getValues?.('LdMensura.config'))
            .then((values) => settingsFromConfig(values))
            .catch(() => {
                settingsPromise = null;

                return { ...GLOBAL_MARGINS };
            });
    }

    return settingsPromise;
}

/** VK-Regel und Schwellen einer Kalkulation (Entity oder Objekt); leere Schwellen = Plugin-Einstellung. */
export function ruleOf(calculation, settings = GLOBAL_MARGINS) {
    const global = settings ?? GLOBAL_MARGINS;
    const min = percent(calculation?.marginMin);
    const target = percent(calculation?.marginMax);

    return {
        saleRule: calculation?.saleRule ?? DEFAULT_RULE.saleRule,
        saleRuleValue: calculation?.saleRuleValue ?? DEFAULT_RULE.saleRuleValue,
        marginMin: min ?? global.minMargin,
        marginMax: target ?? global.targetMargin,
        minSource: min !== null ? 'calculation' : 'global',
        targetSource: target !== null ? 'calculation' : 'global',
        floorActive: global.floorActive === true,
        priceRounding: calculation?.priceRounding ?? null,
    };
}

/** Staffelstufe zum Messwert (größtes `from` ≤ Messwert), wie Tiers::pick. */
export function pickStep(tier, measure) {
    if (!tier || !Array.isArray(tier.steps) || tier.basis === 'none') {
        return null;
    }
    let picked = null;
    tier.steps.forEach((step) => {
        const from = num(step.from);
        if (from !== null && from <= measure + 1e-9 && (picked === null || from >= num(picked.from))) {
            picked = step;
        }
    });

    return picked;
}

/** Satz je Einheit an einer Stelle: Stufe mit `price` ersetzt, Stufe mit `discount` mindert den Grundsatz. */
export function rateAt(base, tier, measure) {
    const step = pickStep(tier, measure);
    if (step && num(step.price) !== null && step.discount === undefined) {
        return num(step.price);
    }
    const b = num(base);
    if (b === null) {
        return null;
    }

    return step && num(step.discount) !== null ? b * (1 - num(step.discount) / 100) : b;
}

const activeTier = (tier) => (tier && tier.basis && tier.basis !== 'none' ? tier : null);

/**
 * Prüfung je Staffelstufe über die Vereinigung der EK- und VK-Stufen (KONZEPT 3.5a Punkt 3), wie MarginGuard::tierCheck.
 *
 * @param {{ purchase: object|null, sale: object|null }} tiers normalisierte Staffel (lm-tier-editor)
 * @returns {{ basis: string, basisMismatch: object|null, tiers: Array }}
 */
export function tierCheck(basePurchase, baseSale, tiers, rule = DEFAULT_RULE) {
    const purchaseTier = activeTier(tiers?.purchase);
    const saleTier = activeTier(tiers?.sale);
    const bases = {};
    if (purchaseTier) {
        bases.purchase = purchaseTier.basis;
    }
    if (saleTier) {
        bases.sale = saleTier.basis;
    }
    const basis = bases.purchase ?? bases.sale ?? 'none';
    const mismatch = new Set(Object.values(bases)).size > 1 ? bases : null;
    const result = { basis, basisMismatch: mismatch, tiers: [] };
    if (mismatch) {
        return result;
    }

    const froms = [0];
    [purchaseTier, saleTier].forEach((tier) => (tier?.steps ?? []).forEach((step) => {
        if (num(step.from) !== null) {
            froms.push(Math.round(num(step.from) * 1e6) / 1e6);
        }
    }));
    [...new Set(froms)].sort((a, b) => a - b).forEach((from, index, list) => {
        const purchase = rateAt(basePurchase, purchaseTier, from);
        const sale = rateAt(baseSale, saleTier, from);
        if (from === 0 && list.length > 1 && purchase === null && sale === null) {
            return;
        }
        const margin = marginOf(purchase, sale);
        result.tiers.push({
            from,
            purchase,
            sale,
            margin,
            state: margin === null ? null : (sale <= purchase ? 'err' : marginState(margin, rule)),
            suggestion: suggestSale(purchase, rule, sale),
        });
    });

    return result;
}

/**
 * „VK-Stufen an EK-Stufen angleichen“ (KONZEPT 3.5a Punkt 3): VK bekommt Basis und Schwellen der EK-Staffel.
 * Bei gleicher Basis behält jede neue Stufe den VK, der dort bisher galt (Preis oder Rabatt der gewählten Stufe, sonst
 * der Grund-VK); bei anderer Basis sind die alten VK-Stufen nicht vergleichbar, die Preise bleiben dann leer.
 *
 * @returns {{ basis: string, steps: Array }|null} neue VK-Seite, null ohne EK-Staffel
 */
export function alignSaleToPurchase(tiers, baseSale = null) {
    const purchaseTier = activeTier(tiers?.purchase);
    if (!purchaseTier) {
        return null;
    }
    const saleTier = activeTier(tiers?.sale);
    const sameBasis = saleTier !== null && saleTier.basis === purchaseTier.basis;

    return {
        basis: purchaseTier.basis,
        steps: purchaseTier.steps.map((step) => {
            const from = num(step.from) ?? 0;
            if (!sameBasis) {
                return { from, price: saleTier === null && num(baseSale) !== null ? num(baseSale) : null };
            }
            const picked = pickStep(saleTier, from);
            if (picked && num(picked.discount) !== null && picked.discount !== undefined) {
                return { from, discount: num(picked.discount) };
            }

            return { from, price: picked ? num(picked.price) : num(baseSale) };
        }),
    };
}

/** EK- und VK-Stufen gleich (Basis und Schwellen)? Ohne Staffel auf einer Seite gilt das als gleich. */
export function tiersAligned(tiers) {
    const purchaseTier = activeTier(tiers?.purchase);
    const saleTier = activeTier(tiers?.sale);
    if (!purchaseTier || !saleTier) {
        return true;
    }
    const froms = (tier) => tier.steps.map((step) => num(step.from)).sort((a, b) => a - b).join('|');

    return purchaseTier.basis === saleTier.basis && froms(purchaseTier) === froms(saleTier);
}

/**
 * Untergrenze einer Kundengruppen-Staffel (KONZEPT 3.5a Punkt 4), nur zur Anzeige:
 * Gruppensatz (Gruppen-`priceSale` oder Stufen-`price`) gegen EK derselben Stufe ÷ (1 − Mindestmarge).
 * Rabattstufen auf den Basis-VK sind kein Gruppensatz, dort wirkt keine Untergrenze.
 *
 * @returns {{ basisMismatch: boolean, lines: Array<{ from, rate, purchase, floor, below }> }}
 */
export function groupFloorCheck({ priceSale = null, tiers = null }, basePurchase, purchaseTier, rule = DEFAULT_RULE) {
    const ekTier = activeTier(purchaseTier);
    const groupTier = activeTier(tiers);
    const result = { basisMismatch: false, lines: [] };
    const line = (from, rate) => {
        const purchase = rateAt(basePurchase, ekTier, from);
        const floor = floorOf(purchase, rule?.marginMin ?? GLOBAL_MARGINS.minMargin);
        if (floor === null || rate === null) {
            return;
        }
        result.lines.push({ from, rate, purchase, floor, below: rate < floor - 1e-9 });
    };
    if (num(priceSale) !== null) {
        line(0, num(priceSale));
    }
    if (groupTier) {
        if (ekTier && ekTier.basis !== groupTier.basis) {
            result.basisMismatch = true;

            return result;
        }
        groupTier.steps.forEach((step) => {
            const from = num(step.from) ?? 0;
            if (num(step.price) !== null && step.discount === undefined) {
                line(from, num(step.price));
            } else if (num(step.discount) !== null && num(priceSale) !== null) {
                // Rabatt auf den Gruppen-`priceSale` bleibt ein Gruppensatz
                line(from, num(priceSale) * (1 - num(step.discount) / 100));
            }
        });
    }

    return result;
}

/**
 * Vorschläge für die Sammelfunktion „VK neu vorschlagen“ (KONZEPT 3.5a Punkt 2): nur Preise mit EK, deren Vorschlag
 * vom bisherigen VK abweicht. Jeder Eintrag: { key, label, purchase, old, suggestion, marginOld, marginNew, apply }.
 * `apply(value)` setzt den neuen VK erst, wenn der Benutzer in der Vorschau bestätigt.
 *
 * @param {Array<{ key: string, label: string, purchase: *, sale: *, apply: Function }>} prices
 */
export function collectSuggestions(prices, rule = DEFAULT_RULE) {
    return (prices ?? []).map((price) => {
        const suggestion = suggestSale(price.purchase, rule, price.sale);
        const old = num(price.sale);
        if (suggestion === null || (old !== null && Math.abs(suggestion - old) < 0.00005)) {
            return null;
        }
        const marginOld = marginOf(price.purchase, old);
        const marginNew = marginOf(price.purchase, suggestion);

        return {
            ...price,
            old,
            suggestion,
            marginOld,
            marginNew,
            stateOld: marginOld === null ? null : marginInfo(price.purchase, old, rule).state,
            stateNew: marginState(marginNew, rule),
        };
    }).filter(Boolean);
}

/** Preisanteile (KONZEPT 3.3), deren EK/VK Beträge sind: Marge nur dort, nicht bei Prozent oder Faktor. */
export const AMOUNT_COMPONENTS = ['per_area', 'per_area_net', 'per_piece', 'per_motif', 'per_order', 'per_perimeter', 'per_hole', 'base_area'];

export function formatNumber(value, digits = 2) {
    if (value === null || value === undefined || value === '' || Number.isNaN(Number(value))) {
        return '–';
    }
    const locale = globalThis.Shopware?.Store?.get?.('session')?.currentLocale ?? 'de-DE';

    return Number(value).toLocaleString(locale, {
        minimumFractionDigits: digits,
        maximumFractionDigits: digits,
    });
}

/** Betrag mit zwei Nachkommastellen und „€“, ohne Wert „–“. */
export function formatMoney(value) {
    return value === null || value === undefined ? '–' : `${formatNumber(value, 2)} €`;
}
