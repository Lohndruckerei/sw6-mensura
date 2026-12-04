/**
 * Bereiche von Mensura. Eine Liste für Hauptmenü, Übersichtskacheln und Bereichsnavigation –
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
export const LAYOUTS = ['compact', 'guided', 'simple'];
