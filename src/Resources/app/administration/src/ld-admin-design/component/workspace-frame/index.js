/* GENERIERT aus ld-admin-design 1.8.2 (b43b1cc) – nicht hier ändern, sondern in ~/projekte/sw6-entwicklung-lohndruckerei/ld-admin-design/vorlage und ./sync.sh ausführen. */
import { isWorkspaceWindow, openWorkspaceWindow, workspaces } from '../../workspace';

/**
 * Rahmen für Vollbild-Arbeitsplätze (DESIGN.md 7.12): eigene Route ohne Shopware-Menü.
 *
 * Kopfleiste (sticky, Markenbalken) mit Titel, Reitern der Bereiche (lm-tabs, mit Zähler und Warnung je
 * Bereich), Umschalter zu den anderen erlaubten Arbeitsplätzen, Benutzer, „In eigenem Fenster öffnen“,
 * „Zurück zur Administration“ und „Abmelden“. Darunter ein eigener Scroll-Bereich mit Erklärkarte je Bereich
 * und dem Inhalt (Slot). Ist eine Akte offen (`fileTitle`), zeigt der Rahmen „Zurück“ und die Überschrift.
 *
 * Fachliches (Warteschlange, Filter, Aktionen, Akte) bleibt im Plugin.
 *
 *   <lm-workspace-frame
 *       route="ld.proba.workspace"
 *       :title="$tc('ld-proba.workspace.title')"
 *       :areas="[{ name: 'eingang', label: …, icon: 'regular-inbox', count: 12, warn: true, warnText: … }]"
 *       :active="activeArea"
 *       :heading="…" :info="…"
 *       @select="name => $router.push({ name: 'ld.proba.workspace', params: { area: name } })"
 *   >…</lm-workspace-frame>
 *
 * Slots: default (Inhalt), brand (ersetzt Icon + Titel), tabs (ersetzt die Reiter), actions (plugin-eigene
 * Bedienelemente rechts in der Kopfleiste, z. B. Suche), heading-actions (neben der Überschrift).
 * Beim Wechsel von Bereich oder Akte springt der Scroll-Bereich nach oben.
 */
export default {
    template: `
<div class="lm-workspace-frame" :class="lmDesignClass">
    <header class="lm-workspace-frame__bar">
        <slot name="brand">
            <a href="#" class="lm-workspace-frame__brand" @click.prevent="toHome">
                <mt-icon :name="icon" size="20px" />
                {{ title }}
            </a>
        </slot>

        <slot name="tabs">
            <lm-tabs
                v-if="areas.length > 1"
                class="lm-workspace-frame__tabs"
                :items="areas"
                :active="active || ''"
                :aria-label="$tc('lm-design.workspace.areasLabel')"
                @select="$emit('select', $event)"
            />
        </slot>

        <span class="lm-workspace-frame__spacer"></span>

        <slot name="actions" />

        <lm-design-switch v-if="designSwitch" />

        <nav
            v-if="others.length"
            class="lm-workspace-frame__switch"
            :aria-label="$tc('lm-design.workspace.switchLabel')"
        >
            <mt-button
                v-for="workspace in others"
                :key="workspace.route"
                variant="secondary"
                size="small"
                @click="switchTo(workspace)"
            >
                <mt-icon :name="workspace.icon" size="14px" />
                {{ $tc(workspace.title) }}
            </mt-button>
        </nav>

        <span v-if="userName" class="lm-workspace-frame__user">{{ userName }}</span>

        <mt-button
            v-if="!inWindow"
            v-tooltip="$tc('lm-design.workspace.openWindowHelp')"
            class="lm-workspace-frame__window"
            variant="secondary"
            size="small"
            @click="openWindow"
        >
            <mt-icon name="regular-external-link" size="14px" />
            {{ $tc('lm-design.workspace.openWindow') }}
        </mt-button>
        <mt-button v-if="showAdministration" variant="secondary" size="small" @click="toAdministration">
            {{ $tc('lm-design.workspace.toAdministration') }}
        </mt-button>
        <mt-button variant="secondary" size="small" @click="logout">
            {{ $tc('lm-design.workspace.logout') }}
        </mt-button>
    </header>

    <main class="lm-workspace-frame__main">
        <template v-if="fileTitle !== null">
            <mt-button class="lm-workspace-frame__back" variant="secondary" @click="$emit('close-file')">
                <mt-icon name="regular-chevron-left-xs" size="12px" />
                {{ backLabel || $tc('lm-design.workspace.back') }}
            </mt-button>
            <div class="lm-workspace-frame__head">
                <h1 class="lm-workspace-frame__heading">{{ fileTitle }}</h1>
                <slot name="heading-actions" />
            </div>
        </template>

        <template v-else-if="active">
            <div v-if="heading" class="lm-workspace-frame__head">
                <h1 class="lm-workspace-frame__heading">{{ heading }}</h1>
                <slot name="heading-actions" />
            </div>
            <lm-info-card
                v-if="info"
                :key="route + '.' + active"
                :name="'workspace-' + active"
                :title="heading || title"
            >
                {{ info }}
            </lm-info-card>
        </template>

        <mt-empty-state
            v-else-if="!areas.length"
            :headline="$tc('lm-design.workspace.noAreaTitle')"
            :description="$tc('lm-design.workspace.noAreaText')"
            icon="regular-lock"
        />

        <slot />
    </main>
</div>`,

    inject: ['loginService'],

    mixins: [Shopware.Mixin.getByName('lm-design'), Shopware.Mixin.getByName('lm-page-title')],

    emits: ['select', 'close-file'],

    props: {
        /** Routenname dieses Arbeitsplatzes (wie bei registerWorkspace). */
        route: { type: String, required: true },
        title: { type: String, required: true },
        icon: { type: String, required: false, default: 'regular-clipboard' },
        /** Bereiche als Reiter: [{ name, label, icon, count?, warn?, warnText? }] */
        areas: { type: Array, required: false, default: () => [] },
        active: { type: String, required: false, default: null },
        /** Überschrift des aktiven Bereichs */
        heading: { type: String, required: false, default: null },
        /** Erklärtext des aktiven Bereichs (Erklärkarte, schließbar) */
        info: { type: String, required: false, default: null },
        /** Überschrift der offenen Akte; null = keine Akte offen */
        fileTitle: { type: String, required: false, default: null },
        backLabel: { type: String, required: false, default: null },
        /** Route „Zurück zur Administration“; Standard aus registerWorkspace */
        adminRoute: { type: String, required: false, default: null },
        /** Schalter „Design A | B | C“ in der Kopfleiste (entfällt nach der Designentscheidung) */
        designSwitch: { type: Boolean, required: false, default: true },
    },

    watch: {
        // Beim Wechsel von Bereich oder Akte oben beginnen, sonst bleibt die alte Scroll-Position stehen.
        active() {
            this.scrollTop();
        },
        fileTitle(value, old) {
            if ((value === null) !== (old === null)) {
                this.scrollTop();
            }
        },
    },

    metaInfo() {
        return { title: this.title };
    },

    data() {
        return { inWindow: isWorkspaceWindow() };
    },

    computed: {
        registry() {
            return workspaces();
        },

        own() {
            return this.registry?.workspaces.find((workspace) => workspace.route === this.route) || null;
        },

        others() {
            return (this.registry?.allowed() || []).filter((workspace) => workspace.route !== this.route);
        },

        administrationRoute() {
            return this.adminRoute || this.own?.adminRoute || null;
        },

        showAdministration() {
            return !!this.administrationRoute && !this.registry?.isWorkspaceOnly();
        },

        userName() {
            const user = Shopware.Store.get('session').currentUser;

            return user ? (`${user.firstName || ''} ${user.lastName || ''}`.trim() || user.username) : '';
        },
    },

    methods: {
        scrollTop() {
            this.$el?.scrollTo?.({ top: 0 });
        },

        toHome() {
            this.$router.push({ name: this.route });
        },

        switchTo(workspace) {
            this.$router.push({ name: workspace.route });
        },

        openWindow() {
            openWorkspaceWindow(this.$route.name || this.route, this.$route.params);
        },

        toAdministration() {
            this.$router.push({ name: this.administrationRoute });
        },

        logout() {
            this.loginService.logout();
            this.$router.push({ name: 'sw.login.index' });
        },
    },
};
