/**
 * Bereiche von Mensura. Eine Liste für Übersichtskacheln und die Reiter der Einrichtungsseite –
 * neue Oberflächen hier ergänzen (plus Route in ../index.js und Snippets).
 *
 * color: Bereichsfarbe c1–c4 (Kategorie-Farben aus ld-admin-design)
 */
export const AREAS = [
    { name: 'profile', route: 'ld.mensura.profile', icon: 'regular-products', color: 'c1' },
    { name: 'calculation', route: 'ld.mensura.calculation', icon: 'regular-euro', color: 'c1' },
    { name: 'material', route: 'ld.mensura.material', icon: 'regular-layer-group', color: 'c2' },
    { name: 'option', route: 'ld.mensura.option', icon: 'regular-sliders-v', color: 'c3' },
    { name: 'optionSet', route: 'ld.mensura.optionSet', icon: 'regular-list', color: 'c4' },
];

export const OVERVIEW = { name: 'overview', route: 'ld.mensura.overview', icon: 'regular-dashboard' };

export const NAV_ITEMS = [OVERVIEW, ...AREAS];

/** Konfigurator-Layouts (configurator.schema.json, KONZEPT 3c); leer/null = erben */
/** Darstellungen im Shop (Vertrag configurator.schema.json); Standard bleibt `simple`. */
export const LAYOUTS = ['compact', 'guided', 'simple', 'tiles'];

/**
 * Bohrungen (I8, docs/contract/README.md „Bohrungen“, Service\Calculation\Holes): Lage am Optionswert und Grundwerte
 * der Einstellungen `holeSettings` (Gruppe ⊕ Kalkulation ⊕ Material, gesetzte Schlüssel gewinnen).
 */
export const HOLE_PATTERNS = ['none', 'corners', 'even', 'top', 'bottom', 'contour'];
export const HOLE_FIXED_COUNT = { corners: 4, top: 2, bottom: 2 };
export const HOLE_DEFAULTS = {
    diameters: [4, 5, 6, 8, 10],
    defaultDiameterMm: 5,
    minDiameterMm: 4,
    freeDiameter: true,
    edgeMm: 10,
    edgeMinFactor: 2,
    evenCount: { min: 2, max: 40 },
    autoRequiresFile: true,
};
