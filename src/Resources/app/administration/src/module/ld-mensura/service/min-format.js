/**
 * Mindestformat je Option (Vertrag `minFormat`, docs/contract/README.md; KONZEPT 3.3): kleinstes Endformat je Stück
 * (mm, ohne Zugaben), ab dem ein Wert wählbar ist. Gleiche Regeln wie `Service\Calculation\MinFormat` im Kern:
 * - Ein Maß leer (oder < 1) = nur das andere zählt; beide leer = keine Grenze (null).
 * - Die Zuordnung Kalkulation × Wert (× Material) ersetzt die Grenze am Wert, leer = der Wert gilt.
 * - Mit Drehen (`allowRotation`, Vorgabe an) reicht das gedrehte Format.
 * Hinweis „nie wählbar“ wie der Probelauf des Imports (`SortimentImport::unreachableMinFormats`): Grenze über der
 * größten Breite/Höhe von Kalkulation und Material (kleinere Obergrenze gilt); ohne Obergrenze kein Hinweis.
 * Die Datei hat keine Imports, damit `tests/Backend/min-format.test.mjs` sie ohne Shop laden kann.
 */

const size = (raw) => {
    const number = typeof raw === 'string' && raw.trim() !== '' ? Number(raw) : raw;

    return typeof number === 'number' && Number.isFinite(number) && Math.trunc(number) >= 1 ? Math.trunc(number) : null;
};

/** gepflegten Wert vereinheitlichen: {width, height} oder null */
export function minFormatOf(raw) {
    if (!raw || typeof raw !== 'object' || Array.isArray(raw)) {
        return null;
    }
    const min = { width: size(raw.width), height: size(raw.height) };

    return min.width === null && min.height === null ? null : min;
}

/** Eingabe eines Maßes übernehmen; liefert den zu speichernden Wert (null = keine Grenze) */
export function setMinFormat(raw, key, entry) {
    return minFormatOf({ ...(minFormatOf(raw) ?? {}), [key]: entry });
}

/** Grenze einer Zuordnung: eigene Grenze vor der des Werts */
export function effectiveMinFormat(assignment, value) {
    return minFormatOf(assignment?.minFormat) ?? minFormatOf(value?.minFormat);
}

export function fitsMinFormat(min, width, height, allowRotation) {
    const fits = (w, h) => (min.width === null || w >= min.width) && (min.height === null || h >= min.height);

    return fits(width, height) || (allowRotation && fits(height, width));
}

/** Kurztext für Chip und Hinweis: „ab 100 × 100“, „ab Breite 200“, „ab Höhe 200“ */
export function minFormatText(min, tc) {
    if (!min) {
        return '';
    }
    if (min.width !== null && min.height !== null) {
        return tc('ld-mensura.minFormat.chipBoth', 0, { width: min.width, height: min.height });
    }

    return min.width !== null
        ? tc('ld-mensura.minFormat.chipWidth', 0, { width: min.width })
        : tc('ld-mensura.minFormat.chipHeight', 0, { height: min.height });
}

const limitOf = (...limits) => {
    const set = limits.filter((limit) => typeof limit === 'number' && Number.isFinite(limit));

    return set.length ? Math.min(...set) : null;
};

const numberOrNull = (raw) => (raw === null || raw === undefined || raw === '' || !Number.isFinite(Number(raw)) ? null : Math.trunc(Number(raw)));

/**
 * Zuordnungen, deren Grenze in der Kalkulation bzw. beim Material nie erreichbar ist.
 *
 * @param {object} input
 * @param {Array} input.assignments  Zeilen {calculationId, materialId, optionValueId, minFormat}
 * @param {Function} input.calculation  id → {widthMax, heightMax, allowRotation, materialIds} oder null
 * @param {Function} input.material  id → {widthMax, heightMax} oder null
 * @param {Function} input.value  id → Optionswert {minFormat} oder null
 * @returns {Array<{assignment, materialId, min, maxWidth, maxHeight}>}
 */
export function unreachableMinFormats({ assignments, calculation, material, value }) {
    const found = [];
    (assignments ?? []).forEach((assignment) => {
        const min = effectiveMinFormat(assignment, value(assignment.optionValueId));
        const calc = calculation(assignment.calculationId);
        if (min === null || !calc) {
            return;
        }
        const owners = assignment.materialId ? [assignment.materialId] : (calc.materialIds ?? []);
        (owners.length ? owners : [null]).forEach((materialId) => {
            const data = materialId ? (material(materialId) ?? {}) : {};
            const maxWidth = limitOf(numberOrNull(calc.widthMax), numberOrNull(data.widthMax));
            const maxHeight = limitOf(numberOrNull(calc.heightMax), numberOrNull(data.heightMax));
            if (maxWidth === null || maxHeight === null) {
                return; // ohne Obergrenze ist jedes Mindestformat erreichbar
            }
            if (!fitsMinFormat(min, maxWidth, maxHeight, calc.allowRotation !== false)) {
                found.push({ assignment, materialId, min, maxWidth, maxHeight });
            }
        });
    });

    return found;
}
