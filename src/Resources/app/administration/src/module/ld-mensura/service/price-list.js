/**
 * Alle EK/VK-Paare einer Seite für den Margenschutz (KONZEPT 3.5a): Sammelfunktion „VK neu vorschlagen“ und Warnung
 * beim Speichern. Jeder Eintrag: { key, label, purchase, sale, apply(value) } – `apply` setzt den VK nur im Formular.
 *
 * - Material: Grundpreis, Mindestpreis, Preisanteile (Beträge), VK-Preisstufen (EK der Stufe).
 * - Kalkulation: Preisanteile, Mindestpreis, Einrichtung, VK-Preisstufen, Optionspreise je Wert (+ je Material).
 *   Materialpreise gehören zum Material und werden dort vorgeschlagen.
 * Rabattstufen (%) und Prozent-/Faktor-Anteile haben keinen eigenen Betrag und werden nicht vorgeschlagen.
 */
import { AMOUNT_COMPONENTS, rateAt, tierCheck } from './margin';
import { formatNumber } from '../../../ld-admin-design/format';
import { normalizeTiers } from '../component/lm-tier-editor';

const fromText = (value) => formatNumber(value, Number.isInteger(Number(value)) ? 0 : 2);

function componentEntries(owner, field, prefix, label, tc) {
    const rows = Array.isArray(owner[field]) ? owner[field] : [];

    return rows.map((row, index) => (AMOUNT_COMPONENTS.includes(row.type) ? {
        key: `${prefix}.${field}.${index}`,
        label: `${label}${tc(`ld-mensura.components.types.${row.type}`)}`,
        purchase: row.purchase,
        sale: row.sale,
        apply: (value) => {
            const next = (Array.isArray(owner[field]) ? owner[field] : []).map((entry) => ({ ...entry }));
            if (next[index]) {
                next[index].sale = value;
                owner[field] = next;
            }
        },
    } : null)).filter(Boolean);
}

function pairEntry(owner, purchaseField, saleField, key, label) {
    return { key, label, purchase: owner[purchaseField], sale: owner[saleField], apply: (value) => { owner[saleField] = value; } };
}

/** VK-Preisstufen mit dem EK derselben Stufe (nur bei gleicher Basis oder ohne EK-Staffel). */
function tierEntries(owner, basePurchase, prefix, label, tc) {
    const tiers = normalizeTiers(owner.tiers, owner.tierBasis);
    const { sale, purchase } = tiers;
    if (sale.basis === 'none' || (purchase.basis !== 'none' && purchase.basis !== sale.basis)) {
        return [];
    }
    const basis = tc(`ld-mensura.tiers.bases.${sale.basis}`);

    return sale.steps.map((step, index) => (step.discount === undefined ? {
        key: `${prefix}.tiers.${index}`,
        label: `${label}${tc('ld-mensura.margin.stepLabel', 0, { from: fromText(step.from), basis })}`,
        purchase: rateAt(basePurchase, purchase, Number(step.from) || 0),
        sale: step.price,
        apply: (value) => {
            const next = normalizeTiers(owner.tiers, owner.tierBasis);
            if (next.sale.steps[index]) {
                next.sale.steps[index].price = value;
                owner.tiers = next;
            }
        },
    } : null)).filter(Boolean);
}

/** Rote Stufen aus der Prüfung je Stufe (auch Rabattstufen und Stufen, an denen nur der EK wechselt). */
function redTierLabels(owner, basePurchase, baseSale, rule, label, tc) {
    const tiers = normalizeTiers(owner.tiers, owner.tierBasis);
    const check = tierCheck(basePurchase, baseSale, tiers, rule);

    return check.tiers.filter((row) => row.state === 'err')
        .map((row) => `${label}${tc('ld-mensura.margin.stepLabel', 0, { from: fromText(row.from), basis: tc(`ld-mensura.tiers.bases.${check.basis}`) })}`);
}

export function materialPrices(material, tc) {
    if (!material) {
        return [];
    }

    return [
        pairEntry(material, 'pricePurchase', 'priceSale', 'material.price', tc('ld-mensura.material.detail.labelPrice')),
        pairEntry(material, 'minimumPricePurchase', 'minimumPriceSale', 'material.minimum', tc('ld-mensura.material.detail.labelMinimumPrice')),
        ...componentEntries(material, 'priceComponents', 'material', `${tc('ld-mensura.material.detail.cardComponents')}: `, tc),
        ...tierEntries(material, material.pricePurchase, 'material', `${tc('ld-mensura.material.detail.cardTiers')}: `, tc),
    ];
}

export function calculationPrices(calculation, valueName, materialName, tc) {
    if (!calculation) {
        return [];
    }
    const options = [...(calculation.optionValues ?? [])].flatMap((row) => {
        const name = valueName(row.optionValueId) + (row.materialId ? ` · ${materialName(row.materialId)}` : '');

        return [
            ...componentEntries(row, 'priceComponents', `option.${row.id}`, `${name}: `, tc),
            ...tierEntries(row, null, `option.${row.id}`, `${name}: `, tc),
        ];
    });

    return [
        ...componentEntries(calculation, 'priceComponents', 'calculation', `${tc('ld-mensura.calculation.detail.cardBasePrices')}: `, tc),
        pairEntry(calculation, 'minimumPricePurchase', 'minimumPriceSale', 'calculation.minimum', tc('ld-mensura.material.detail.labelMinimumPrice')),
        pairEntry(calculation, 'setupPricePurchase', 'setupPriceSale', 'calculation.setup', tc('ld-mensura.calculation.detail.labelSetup')),
        ...tierEntries(calculation, null, 'calculation', `${tc('ld-mensura.material.detail.cardTiers')}: `, tc),
        ...options,
    ];
}

/** Bezeichnungen aller roten Preise und Stufen (Warnung beim Speichern; Speichern bleibt möglich). */
export function redLabels(prices, tierOwners, rule, marginInfo, tc) {
    const labels = prices
        .filter((price) => marginInfo(price.purchase, price.sale, rule)?.state === 'err')
        .filter((price) => !price.key.includes('.tiers.'))
        .map((price) => price.label);
    tierOwners.forEach(({ owner, basePurchase, baseSale, label }) => {
        labels.push(...redTierLabels(owner, basePurchase, baseSale, rule, label, tc));
    });

    return [...new Set(labels)];
}
