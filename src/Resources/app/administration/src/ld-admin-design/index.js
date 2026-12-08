/* GENERIERT aus ld-admin-design 1.8.2 (b43b1cc) – nicht hier ändern, sondern in ~/projekte/sw6-entwicklung-lohndruckerei/ld-admin-design/vorlage und ./sync.sh ausführen. */
/**
 * Lohndruckerei Admin-Design (Richtung B · Druckbogen) für LdMensura.
 *
 * Seiten mit metaInfo nutzen das Mixin `lm-page-title` (Tab-Titel beim Verlassen zurücksetzen).
 * Komponenten nutzen das Mixin `lm-design` (`lmDesign`, `lmDesignClass`) und setzen
 * `lmDesignClass` an ihr Wurzelelement. `lmDesign` ist immer 'b'; die Wahl A/B/C über
 * `LdMensura.config.adminDesign` und user_config `ld-mensura.admin-design` gibt es nicht mehr.
 * Bausteine: lm-design-switch (nur noch „Markieren“), lm-status, lm-chip, lm-transport-chip,
 * lm-tabs, lm-info-card, lm-tile-board, lm-picker, lm-workplace-jump, lm-workspace-frame (mit workspace.js); Klassen siehe design.scss und DESIGN.md.
 */
import './design.scss';
import deDE from './snippet/de-DE.json';
import enGB from './snippet/en-GB.json';
import { DEFAULT_DESIGN } from './constants';
import registerMarker from './marker';

const STORE_ID = 'lmDesign';

Shopware.Locale.extend('de-DE', deDE);
Shopware.Locale.extend('en-GB', enGB);

// Plugin-Markierung (Testmodus, Alt+Umschalt+M) – gemeinsam für alle Lohndruckerei-Plugins.
registerMarker();

// Shopwares Hauptmenü fragt den Shop-Namen (core.basicInformation) ab; ohne system_config:read antwortet die API
// mit 403, und Shopware zeigt „Fehlende Berechtigungen“ – z. B. für Arbeitsplatz-Benutzer nach dem Login.
// Ohne das Recht gleich Shopwares eigenen Rückfallwert nehmen (DESIGN.md 7.12). Nur einmal für alle Plugins.
if (!window.ldAdminShopNameFix) {
    window.ldAdminShopNameFix = true;
    Shopware.Component.override('sw-admin-menu', {
        methods: {
            loadShopName() {
                if (!Shopware.Service('acl')?.can('system_config:read')) {
                    this.shopName = 'Shopware';

                    return;
                }

                this.$super('loadShopName');
            },
        },
    });
}

// Feste Richtung B. Der Store bleibt mit gleicher Form, damit Plugins, die ihn lesen oder
// ensureLoaded()/setDesign() aufrufen, unverändert laufen; es wird nichts mehr geladen oder gespeichert.
Shopware.Store.register({
    id: STORE_ID,

    state: () => ({
        design: DEFAULT_DESIGN,
        defaultDesign: DEFAULT_DESIGN,
        userDesign: null,
    }),

    actions: {
        ensureLoaded() {
            return Promise.resolve();
        },

        /** Veraltet: Es gibt nur noch Richtung B. */
        setDesign() {
            return Promise.resolve();
        },
    },
});

Shopware.Mixin.register('lm-design', {
    computed: {
        lmDesign() {
            return Shopware.Store.get(STORE_ID).design;
        },

        lmDesignClass() {
            return ['lm-design', `lm-design--${this.lmDesign}`];
        },
    },
});

// Tab-Titel zurücksetzen (DESIGN.md 7.12): Shopwares metaInfo() setzt nur document.title und stellt beim Verlassen
// nichts zurück; Seiten ohne eigenes metaInfo behielten sonst den alten Titel (z. B. „Datenprüfung“). Das Mixin merkt
// sich den Titel vor der Seite und setzt ihn beim Verlassen zurück, sofern er noch der eigene ist. Für jede Seite mit
// metaInfo: mixins: [Shopware.Mixin.getByName('lm-page-title')]. lm-workspace-frame nutzt es schon.
const previousTitles = new WeakMap();
Shopware.Mixin.register('lm-page-title', {
    beforeCreate() {
        previousTitles.set(this, document.title);
    },

    beforeUnmount() {
        const own = typeof this.$options.metaInfo === 'function' ? this.$options.metaInfo.call(this)?.title : null;
        if (own && document.title === own && previousTitles.has(this)) {
            document.title = previousTitles.get(this);
        }
        previousTitles.delete(this);
    },
});

Shopware.Component.register('lm-design-switch', () => import('./component/design-switch'));
Shopware.Component.register('lm-status', () => import('./component/status'));
Shopware.Component.register('lm-chip', () => import('./component/chip'));
Shopware.Component.register('lm-transport-chip', () => import('./component/transport-chip'));
Shopware.Component.register('lm-tabs', () => import('./component/tabs'));
Shopware.Component.register('lm-info-card', () => import('./component/info-card'));
Shopware.Component.register('lm-tile-board', () => import('./component/tile-board'));
Shopware.Component.register('lm-picker', () => import('./component/picker'));
Shopware.Component.register('lm-workplace-jump', () => import('./component/workplace-jump'));
// Vollbild-Arbeitsplatz (DESIGN.md 7.12); Routen und Guard: import { registerWorkspace, workspaceRoutes } from './ld-admin-design/workspace'
Shopware.Component.register('lm-workspace-frame', () => import('./component/workspace-frame'));
