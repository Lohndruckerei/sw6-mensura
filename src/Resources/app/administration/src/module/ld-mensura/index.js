import './acl';
import './mensura.scss';
import './extension/sw-product-detail';
import { mainMenuEntry } from '../../ld-admin-design/mainmenu';

// Bausteine (Seiten- und Listenrahmen kommen aus ld-admin-design: ldd-page, ldd-detail-page, ldd-entity-list)
Shopware.Component.register('lm-price-pair', () => import('./component/lm-price-pair'));
Shopware.Component.register('lm-price-components', () => import('./component/lm-price-components'));
Shopware.Component.register('lm-tier-editor', () => import('./component/lm-tier-editor'));
Shopware.Component.register('lm-supplier-codes', () => import('./component/lm-supplier-codes'));
Shopware.Component.register('lm-shipping-class', () => import('./component/lm-shipping-class'));
Shopware.Component.register('lm-group-tiers', () => import('./component/lm-group-tiers'));
Shopware.Component.register('lm-suggest-modal', () => import('./component/lm-suggest-modal'));
Shopware.Component.register('lm-hole-settings', () => import('./component/lm-hole-settings'));
Shopware.Component.register('lm-hole-pattern', () => import('./component/lm-hole-pattern'));
Shopware.Component.register('lm-raw-formats', () => import('./component/lm-raw-formats'));
Shopware.Component.register('lm-min-format', () => import('./component/lm-min-format'));
Shopware.Component.register('lm-value-modal', () => import('./component/lm-value-modal'));
Shopware.Component.register('lm-assignment-modal', () => import('./component/lm-assignment-modal'));
Shopware.Component.register('lm-price-tables', () => import('./component/lm-price-tables'));
Shopware.Component.register('lm-test-calculator', () => import('./component/lm-test-calculator'));
Shopware.Component.register('lm-logistics-card', () => import('./component/lm-logistics-card'));

// Seiten
Shopware.Component.register('lm-overview', () => import('./page/lm-overview'));
Shopware.Component.register('lm-material-list', () => import('./page/lm-material-list'));
Shopware.Component.register('lm-material-detail', () => import('./page/lm-material-detail'));
Shopware.Component.register('lm-calculation-list', () => import('./page/lm-calculation-list'));
Shopware.Component.register('lm-calculation-detail', () => import('./page/lm-calculation-detail'));
Shopware.Component.register('lm-option-list', () => import('./page/lm-option-list'));
Shopware.Component.register('lm-option-detail', () => import('./page/lm-option-detail'));
Shopware.Component.register('lm-option-set-list', () => import('./page/lm-option-set-list'));
Shopware.Component.register('lm-option-set-detail', () => import('./page/lm-option-set-detail'));
Shopware.Component.register('lm-profile-list', () => import('./page/lm-profile-list'));
Shopware.Component.register('lm-product-profile', () => import('./page/lm-product-profile'));

/**
 * Weiterleitung alter bzw. naheliegender Einstiege (`ld.mensura.index`, `ld.mensura.setup`) auf die Einrichtungsseite,
 * damit Links aus Akten, Hilfetexten und Lesezeichen nicht brechen (DESIGN.md 7.44).
 */
Shopware.Component.register('lm-setup-redirect', {
    template: '<div class="lm-setup-redirect"></div>',
    created() {
        this.$router.replace({ name: 'ld.mensura.overview', query: this.$route.query });
    },
});

const COLOR = '#0B6E79';

/**
 * Einrichtung ohne Recht (DESIGN.md 7.46, Benutzer 22.12.2026, F3): Die Routen verlangen kein `meta.privilege`, sonst zeigt
 * Shopware die Fehlerseite „Zugriff verweigert“. Stattdessen prüft `lm-setup-guard` das Recht „Einrichtung ansehen“
 * (`ld_mensura.setup_view`, Ordo-Vertrag 5.29.2; ältere Rollen mit `ld_mensura.viewer` zählen mit) bzw. für Neuanlagen
 * `ld_mensura.creator` und zeigt
 * ohne Recht nur eine Hinweiszeile. Schreibrechte prüft weiter der Server. Der Menüeintrag behält sein Recht.
 */
const GUARDED = {};
const SETUP_VIEW = "(acl.can('ld_mensura.setup_view') || acl.can('ld_mensura.viewer'))";
function guarded(page, privilege = null) {
    const name = `${page}--guard`;
    if (!GUARDED[name]) {
        GUARDED[name] = true;
        Shopware.Component.register(name, {
            inheritAttrs: false,
            inject: ['acl'],
            template: `
<lm-setup-guard v-if="!${privilege ? `acl.can('${privilege}')` : SETUP_VIEW}" />
<template v-else>
    <ldd-view-note v-if="!acl.can('ld_mensura.editor')" class="lm-setup-view-note" :who="$tc('ld-mensura.general.noAccess.admin')" />
    <component :is="'${page}'" v-bind="$attrs" />
</template>`,
        });
    }

    return name;
}

Shopware.Component.register('lm-setup-guard', {
    template: `
<ldd-page :title="$tc('ld-mensura.general.mainMenuItem')">
    <ldd-view-note :subject="$tc('ld-mensura.general.noAccess.subject')" :who="$tc('ld-mensura.general.noAccess.right')" />
</ldd-page>`,
});

const viewer = { parentPath: 'ld.mensura.overview' };

/**
 * Detailrouten eines Bereichs: Liste, Neuanlage, Detail (ID als Prop).
 */
function areaRoutes(name, list, detail, propName) {
    return {
        [name]: { component: guarded(list), path: name, meta: viewer },
        [`${name}Create`]: {
            component: guarded(detail, 'ld_mensura.creator'),
            path: `${name}/create`,
            meta: { parentPath: `ld.mensura.${name}` },
        },
        [`${name}Detail`]: {
            component: guarded(detail),
            path: `${name}/detail/:id`,
            props: { default: (route) => ({ [propName]: route.params.id }) },
            meta: { parentPath: `ld.mensura.${name}` },
        },
    };
}

/**
 * Einrichtung von Mensura unter dem gemeinsamen Hauptpunkt „Lohndruckerei“ (DESIGN.md 7.44, Position 60 zwischen
 * LieferLotse und Pecunia). Shopware kennt nur zwei Menüebenen: Die früheren Unterpunkte (Übersicht, Produktprofile,
 * Kalkulationen, Materialien, Optionen, Optionssets) sind Reiter der Einrichtungsseite (nav-tabs.js), ihre Routen
 * bleiben unverändert erreichbar.
 */
Shopware.Module.register('ld-mensura', {
    type: 'plugin',
    name: 'ld-mensura',
    title: 'ld-mensura.general.mainMenuItem',
    description: 'ld-mensura.general.description',
    color: COLOR,
    icon: 'regular-crop',

    routes: {
        index: { component: 'lm-setup-redirect', path: 'index', meta: viewer },
        setup: { component: 'lm-setup-redirect', path: 'setup', meta: viewer },
        overview: {
            component: guarded('lm-overview'),
            path: 'overview',
            meta: {},
        },
        // Profile werden im Produkt bearbeitet (Reiter „Mensura“), hier nur die Übersicht
        profile: { component: guarded('lm-profile-list'), path: 'profile', meta: viewer },
        ...areaRoutes('calculation', 'lm-calculation-list', 'lm-calculation-detail', 'calculationId'),
        ...areaRoutes('material', 'lm-material-list', 'lm-material-detail', 'materialId'),
        ...areaRoutes('option', 'lm-option-list', 'lm-option-detail', 'groupId'),
        ...areaRoutes('optionSet', 'lm-option-set-list', 'lm-option-set-detail', 'setId'),
    },

    navigation: [mainMenuEntry({ path: 'ld.mensura.overview', privilege: 'ld_mensura.setup_view', icon: 'regular-crop', color: COLOR })],
});

/**
 * Reiter „Kalkulation“ in der Produktdetailseite: Route als Kind von sw.product.detail
 * (Reiter selbst in extension/sw-product-detail).
 */
Shopware.Module.register('ld-mensura-product', {
    type: 'plugin',
    name: 'ld-mensura-product',
    title: 'ld-mensura.profile.tab',
    description: 'ld-mensura.profile.info.title',
    color: COLOR,
    icon: 'regular-crop',

    routeMiddleware(next, currentRoute) {
        const name = 'sw.product.detail.ldMensura';
        if (currentRoute.name === 'sw.product.detail' && !currentRoute.children.some((route) => route.name === name)) {
            currentRoute.children.push({
                name,
                path: '/sw/product/detail/:id?/ld-mensura',
                component: 'lm-product-profile',
                meta: { parentPath: 'sw.product.index', privilege: 'ld_mensura.viewer' },
            });
        }
        next(currentRoute);
    },
});
