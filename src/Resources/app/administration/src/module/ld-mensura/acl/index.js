/**
 * Rechte für Mensura (KONZEPT 3b), freigegeben je Rolle unter Einstellungen → Benutzer & Rechte → Rollen.
 *
 * Katalog (Ansehen/Bearbeiten/Anlegen/Löschen, Schlüssel `ld_mensura`): Kalkulationen, Materialien, Optionen,
 * Optionssets, Preistabellen – nur VK. Zusätzliche Rechte (`ld_mensura.<recht>`):
 * - profiles        Produktprofile pflegen (Reiter „Mensura“ im Produkt)
 * - purchase        Einkaufspreise, Margen, Deckungsbeitrag sehen und pflegen – serverseitig geschützt
 *                   (Service\Security\PurchaseProtectionSubscriber), Rolle wird dort als Schlüssel geprüft
 * - customer_groups Kundengruppen-Aufschläge pflegen
 * - orders          Rechenweg-Schnappschuss in Bestellungen lesen (EK darin nur zusammen mit purchase)
 * - settings        Plugin-Einstellungen
 */
const CATALOG = [
    'ld_mensura_calculation',
    'ld_mensura_calculation_material',
    'ld_mensura_calculation_option_value',
    'ld_mensura_material',
    'ld_mensura_material_translation',
    'ld_mensura_option_group',
    'ld_mensura_option_group_translation',
    'ld_mensura_option_value',
    'ld_mensura_option_value_translation',
    'ld_mensura_option_set',
    'ld_mensura_option_set_group',
    'ld_mensura_price_table',
    'ld_mensura_price_table_row',
    'ld_mensura_feature',
    'ld_mensura_feature_translation',
    'ld_mensura_use_case',
    'ld_mensura_use_case_translation',
    'ld_mensura_accessory_rule',
    'ld_mensura_accessory_rule_translation',
];

const PROFILES = [
    'ld_mensura_product_profile',
    'ld_mensura_product_profile_material',
    'ld_mensura_product_profile_option',
    'ld_mensura_feature_value',
    'ld_mensura_use_case_assignment',
];

/**
 * Unterdaten, die beim Bearbeiten einer Detailseite entfernt werden (Zeile löschen + Speichern):
 * Optionswerte einer Gruppe, Zuordnungen/Preise einer Kalkulation, Gruppen eines Optionssets, Preistabellen und
 * deren Zeilen. Ohne `delete` darauf scheitert das Speichern für die Rolle „Bearbeiten“ mit 403.
 */
const CHILDREN = [
    'ld_mensura_calculation_material',
    'ld_mensura_calculation_option_value',
    'ld_mensura_option_value',
    'ld_mensura_option_set_group',
    'ld_mensura_price_table',
    'ld_mensura_price_table_row',
];

// Kundengruppen: %-Aufschlag und eigene VK-Staffel (KONZEPT 2c), lesen mit viewer, schreiben mit customer_groups
const CUSTOMER_GROUPS = ['ld_mensura_customer_group_rule', 'ld_mensura_customer_group_tier'];
const READ_ONLY = CUSTOMER_GROUPS;

const privileges = (entities, ...actions) => entities.flatMap((entity) => actions.map((action) => `${entity}:${action}`));

/**
 * „Einrichtung ansehen“ (F3, Benutzer 22.12.2026, Ordo-Vertrag 1.46 Abschnitt 5.29.2, DESIGN.md 7.46): nur lesen, ohne
 * Einkaufspreise (die schützt weiter `purchase` serverseitig). Ordo vergibt den Schlüssel an jede Rolle mit Arbeitsplatz;
 * ohne Ordo setzt ihn der Einrichter von Hand. `viewer` (Ansehen im Katalog) hängt davon ab.
 */
const SETUP_VIEW_READ = () => [
    ...privileges([...CATALOG, ...PROFILES, ...READ_ONLY], 'read'),
    'customer_group:read',
    'product:read',
    'sales_channel:read',
    'sales_channel_domain:read',
    'media:read',
    'system_config:read',
    'user_config:read',
    'user_config:create',
    'user_config:update',
];
const SETUP_VIEW = SETUP_VIEW_READ();

Shopware.Service('privileges').addPrivilegeMappingEntry({
    category: 'permissions',
    parent: null,
    key: 'ld_mensura',
    roles: {
        viewer: {
            privileges: SETUP_VIEW,
            dependencies: ['ld_mensura.setup_view'],
        },
        editor: {
            privileges: [...privileges(CATALOG, 'update', 'create'), ...privileges(CHILDREN, 'delete')],
            dependencies: ['ld_mensura.viewer'],
        },
        creator: {
            privileges: privileges(CATALOG, 'create'),
            dependencies: ['ld_mensura.viewer', 'ld_mensura.editor'],
        },
        deleter: {
            privileges: privileges(CATALOG, 'delete'),
            dependencies: ['ld_mensura.viewer'],
        },
    },
});

Shopware.Service('privileges').addPrivilegeMappingEntry({
    category: 'additional_permissions',
    parent: null,
    key: 'ld_mensura',
    roles: {
        setup_view: {
            privileges: SETUP_VIEW,
            dependencies: [],
        },
        profiles: {
            privileges: [...privileges(PROFILES, 'create', 'update', 'delete'), 'product:update'],
            dependencies: ['ld_mensura.viewer'],
        },
        purchase: {
            privileges: [],
            dependencies: ['ld_mensura.viewer'],
        },
        customer_groups: {
            privileges: privileges(CUSTOMER_GROUPS, 'create', 'update', 'delete'),
            dependencies: ['ld_mensura.viewer'],
        },
        // bewusst ohne ld_mensura.viewer: Rechenweg in der Bestellung (z. B. Buchhaltung) ohne Zugriff auf den Katalog
        orders: {
            privileges: ['ld_mensura_order_line_item:read', 'order:read', 'order_line_item:read'],
            dependencies: [],
        },
        // wirkt über die Rechte an der Plugin-Konfiguration (system_config), kein eigener Bildschirm
        settings: {
            privileges: ['system_config:read', 'system_config:create', 'system_config:update'],
            dependencies: ['ld_mensura.viewer'],
        },
        // Logistikanteil (KONZEPT 3d): Die Entity-Rechte gehören bewusst nicht zu ld_mensura.viewer,
        // damit Rollen ohne dieses Recht den unsichtbaren Anteil auch über die Admin-API nicht sehen.
        logistics: {
            privileges: [...logisticsPrivileges('read'), 'ld_mensura_order_line_item_logistics:read'],
            dependencies: ['ld_mensura.viewer'],
        },
        logistics_edit: {
            privileges: [...logisticsPrivileges('read', 'create', 'update', 'delete')],
            dependencies: ['ld_mensura.viewer', 'ld_mensura.logistics'],
        },
    },
});

function logisticsPrivileges(...actions) {
    return ['ld_mensura_logistics_rule'].flatMap((entity) => actions.map((action) => `${entity}:${action}`));
}
