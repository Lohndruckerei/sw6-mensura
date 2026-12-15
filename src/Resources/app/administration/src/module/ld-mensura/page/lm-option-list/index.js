import { navTabs } from '../../nav-tabs';
const { Criteria } = Shopware.Data;

const TYPE_ICONS = { standard: 'regular-sliders-v', delivery: 'regular-truck', format: 'regular-crop', holes: 'regular-crosshair' };
const TYPE_COLORS = { standard: 'c1', delivery: 'c3', format: 'c2', holes: 'c4' };

/**
 * Optionsgruppen (Bibliothek): Farbigkeit, Veredelung, Lieferzeit, Festformate … mit Anzahl der Werte und Typ.
 */
export default {
    mixins: [navTabs],

    template: `
<ldd-entity-list
    privilege-prefix="ld_mensura"
    name-column="technicalName"
    cloneable
    :tabs="lmTabs"
    entity="ld_mensura_option_group"
    area="option"
    :title="$tc('ld-mensura.areas.option.title')"
    icon="regular-sliders-v"
    snippet="ld-mensura.option.list"
    detail-route="ld.mensura.optionDetail"
    create-route="ld.mensura.optionCreate"
    default-sort="position"
    :columns="columns"
    :filters="filters"
    :associations="['values', 'setGroups.optionSet']"
>
    <template #column-type="{ item }">
        <ldd-chip :color="typeColor(item.type)" :icon="typeIcon(item.type)" :label="$tc('ld-mensura.option.types.' + item.type)" />
    </template>
    <template #column-values="{ item }">
        <span class="lm-num">{{ item.values ? item.values.length : 0 }}</span>
        <span v-if="item.displayType === 'swatches'" class="lm-swatch-row" :title="$tc('ld-mensura.option.displayTypes.swatches')">
            <span v-for="value in swatches(item)" :key="value.id" class="lm-swatch-chip__dot" :style="{ background: value.color }" :title="value.colorCode || value.color" />
        </span>
        <span class="ldd-muted lm-option-list__preview">{{ preview(item) }}</span>
        <ldd-chip v-if="inputCount(item)" color="neutral" icon="regular-keyboard" :label="$tc('ld-mensura.optionInput.chipCount', inputCount(item), { count: inputCount(item) })" :title="$tc('ld-mensura.optionInput.chipTitle')" />
    </template>
    <template #column-sets="{ item }">
        <ldd-chip v-for="row in item.setGroups" :key="row.id" color="c4" icon="regular-list" :label="row.optionSet?.name || ''" />
        <span v-if="!item.setGroups || item.setGroups.length === 0" class="ldd-muted">–</span>
    </template>
    <template #column-required="{ item }">
        {{ item.required ? $tc('ld-mensura.general.yes') : $tc('ld-mensura.general.no') }}
    </template>
</ldd-entity-list>`,

    computed: {
        filters() {
            const byType = (type) => () => [Criteria.equals('type', type)];

            return [
                { name: 'all', label: this.$tc('ld-mensura.filter.all') },
                { name: 'standard', label: this.$tc('ld-mensura.option.types.standard'), filters: byType('standard') },
                { name: 'delivery', label: this.$tc('ld-mensura.option.types.delivery'), filters: byType('delivery') },
                { name: 'format', label: this.$tc('ld-mensura.option.types.format'), filters: byType('format') },
                { name: 'holes', label: this.$tc('ld-mensura.option.types.holes'), filters: byType('holes') },
            ];
        },
    },

    methods: {
        columns() {
            return [
                { property: 'technicalName', label: 'ld-mensura.option.list.columnName', routerLink: 'ld.mensura.optionDetail', primary: true, allowResize: true },
                { property: 'type', label: 'ld-mensura.option.list.columnType', allowResize: true },
                { property: 'values', label: 'ld-mensura.option.list.columnValues', sortable: false, allowResize: true },
                { property: 'sets', label: 'ld-mensura.option.list.columnSets', sortable: false, allowResize: true },
                { property: 'required', label: 'ld-mensura.option.list.columnRequired', allowResize: true },
            ];
        },

        typeIcon(type) {
            return TYPE_ICONS[type] ?? 'regular-sliders-v';
        },

        typeColor(type) {
            return TYPE_COLORS[type] ?? 'c1';
        },

        /** bis zu 8 Farbfelder der Gruppe (Darstellung „Farbfelder“) */
        swatches(item) {
            return [...(item.values ?? [])]
                .filter((value) => /^#[0-9a-fA-F]{6}$/.test(value.color ?? ''))
                .sort((a, b) => (a.position ?? 0) - (b.position ?? 0))
                .slice(0, 8);
        },

        /** Werte mit freier Eingabe (nur Standard-Gruppen) */
        inputCount(item) {
            return item.type === 'standard' ? [...(item.values ?? [])].filter((value) => !!value.input).length : 0;
        },

        preview(item) {
            const names = [...(item.values ?? [])]
                .sort((a, b) => (a.position ?? 0) - (b.position ?? 0))
                .map((value) => value.translated?.name || value.name || value.technicalName);

            return names.slice(0, 4).join(', ') + (names.length > 4 ? ' …' : '');
        },
    },
};
