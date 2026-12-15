import { navTabs } from '../../nav-tabs';
import { marginInfo, ruleOf, loadMarginSettings, GLOBAL_MARGINS } from '../../service/margin';
import { formatNumber } from '../../../../ld-admin-design/format';

const { Criteria } = Shopware.Data;

/**
 * Materialien (KONZEPT 3.2) mit VK je m², Marge (nur mit Recht ld_mensura.purchase) und Kalkulationen.
 */
export default {
    mixins: [navTabs],

    template: `
<ldd-entity-list
    privilege-prefix="ld_mensura"
    name-column="technicalName"
    cloneable
    :tabs="lmTabs"
    entity="ld_mensura_material"
    area="material"
    :title="$tc('ld-mensura.areas.material.title')"
    icon="regular-layer-group"
    snippet="ld-mensura.material.list"
    info-snippet="ld-mensura.material.info"
    detail-route="ld.mensura.materialDetail"
    create-route="ld.mensura.materialCreate"
    default-sort="position"
    :status-of="statusOf"
    :columns="columns"
    :filters="filters"
    :associations="['calculations']"
    :clone-overwrites="cloneOverwrites"
>
    <template #column-priceSale="{ item }">
        <span class="lm-num">{{ priceLabel(item) }}</span>
    </template>
    <template #column-margin="{ item }">
        <ldd-status v-if="marginOf(item)" :state="marginOf(item).state" :label="fmt(marginOf(item).margin, 1) + ' %'" />
        <span v-else class="ldd-muted">–</span>
    </template>
    <template #column-calculations="{ item }">
        <ldd-chip v-for="calculation in item.calculations" :key="calculation.id" color="c1" icon="regular-euro" :label="calculation.name" />
        <span v-if="!item.calculations || item.calculations.length === 0" class="ldd-muted">–</span>
    </template>
    <template #column-active="{ item }">
        <ldd-status v-bind="statusOf(item)" />
    </template>
</ldd-entity-list>`,

    inject: ['acl', 'systemConfigApiService'],

    data() {
        return { marginSettings: { ...GLOBAL_MARGINS } };
    },

    created() {
        loadMarginSettings(this.systemConfigApiService).then((settings) => { this.marginSettings = settings; });
    },

    metaInfo() {
        return { title: this.$createTitle() };
    },

    computed: {
        showPurchase() {
            return this.acl.can('ld_mensura.purchase');
        },

        filters() {
            return [
                { name: 'all', label: this.$tc('ld-mensura.filter.all') },
                { name: 'active', label: this.$tc('ld-mensura.filter.active'), filters: () => [Criteria.equals('active', true)] },
                { name: 'noPrice', label: this.$tc('ld-mensura.filter.noPrice'), filters: () => [Criteria.equals('priceSale', null)] },
                { name: 'inactive', label: this.$tc('ld-mensura.filter.inactive'), filters: () => [Criteria.equals('active', false)] },
            ];
        },
    },

    methods: {
        columns() {
            return [
                { property: 'technicalName', label: 'ld-mensura.material.list.columnName', routerLink: 'ld.mensura.materialDetail', primary: true, allowResize: true },
                { property: 'priceSale', label: 'ld-mensura.material.list.columnPrice', align: 'right', allowResize: true },
                ...(this.showPurchase ? [{ property: 'margin', label: 'ld-mensura.material.list.columnMargin', sortable: false, allowResize: true }] : []),
                { property: 'calculations', label: 'ld-mensura.material.list.columnCalculations', sortable: false, allowResize: true },
                { property: 'active', label: 'ld-mensura.general.columnStatus', allowResize: true },
            ];
        },

        statusOf(item) {
            if (!item.active) {
                return { state: 'off', label: this.$tc('ldd-design.states.off') };
            }
            if (item.priceSale === null || item.priceSale === undefined) {
                return { state: 'warn', label: this.$tc('ld-mensura.material.state.noPrice') };
            }

            return { state: 'ok', label: this.$tc('ldd-design.states.ok') };
        },

        /** Kopieren (KONZEPT 3a Punkt 6): gleiche Daten, neuer technischer Name, inaktiv bis zur Prüfung. */
        cloneOverwrites() {
            return { active: false };
        },

        marginOf(item) {
            return marginInfo(item.pricePurchase, item.priceSale, ruleOf(item.calculations?.first?.() ?? null, this.marginSettings));
        },

        priceLabel(item) {
            return item.priceSale === null || item.priceSale === undefined ? '–' : `${formatNumber(item.priceSale, { digits: 2 })} €/m²`;
        },

        fmt(value, digits = 2) {
            return formatNumber(value, { digits });
        },
    },
};
