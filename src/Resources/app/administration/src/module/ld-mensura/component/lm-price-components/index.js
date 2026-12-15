import { marginInfo, AMOUNT_COMPONENTS, DEFAULT_RULE } from '../../service/margin';
import { formatNumber } from '../../../../ld-admin-design/format';

/**
 * Preisanteile (KONZEPT 3.3): beliebig kombinierbar, je mit EK und VK, z. B. Konturschnitt = 3 €/m² + 0,50 €/Stk.
 * Wert: [{ type, purchase, sale }]; v-model:value
 * Mit EK-Recht (`showPurchase`) steht an jedem Betrag die Margen-Ampel (KONZEPT 3.5a), nicht bei Prozent und Faktor.
 */
export const COMPONENT_TYPES = ['per_area', 'per_area_net', 'per_piece', 'per_motif', 'per_order', 'per_perimeter', 'per_hole', 'percent', 'factor', 'base_area'];

export default {
    template: `
<div class="lm-components">
    <div v-if="rows.length === 0" class="ldd-muted lm-components__empty">
        {{ emptyText || $tc('ld-mensura.components.empty') }}
    </div>
    <div v-for="(row, index) in rows" :key="index" class="lm-components__row" :class="{ 'is--single': !showPurchase }">
        <sw-single-select
            :value="row.type"
            :options="typeOptions"
            :label="index === 0 ? $tc('ld-mensura.components.type') : undefined"
            :help-text="index === 0 ? $tc('ld-mensura.rowHelp.componentType') : undefined"
            :disabled="disabled || undefined"
            @update:value="update(index, 'type', $event)"
        />
        <mt-number-field
            v-if="showPurchase"
            :model-value="row.purchase"
            :label="index === 0 ? $tc('ld-mensura.price.purchase') : undefined"
            :help-text="index === 0 ? $tc('ld-mensura.rowHelp.purchase') : undefined"
            :digits="4"
            :disabled="disabled || undefined"
            @update:model-value="update(index, 'purchase', $event)"
        />
        <mt-number-field
            :model-value="row.sale"
            :label="index === 0 ? $tc('ld-mensura.price.sale') : undefined"
            :help-text="index === 0 ? $tc('ld-mensura.rowHelp.sale') : undefined"
            :digits="4"
            :disabled="disabled || undefined"
            @update:model-value="update(index, 'sale', $event)"
        />
        <span v-if="showPurchase" class="lm-components__margin">
            <ldd-status
                v-if="margin(row)"
                :state="margin(row).state"
                :label="fmt(margin(row).margin, 1) + ' %'"
                :title="$tc('ld-mensura.margin.states.' + margin(row).state)"
            />
        </span>
        <mt-button
            class="lm-components__remove"
            size="small"
            variant="secondary"
            square
            :aria-label="$tc('ld-mensura.components.remove')"
            :disabled="disabled || undefined"
            @click="remove(index)"
        >
            <mt-icon name="regular-trash" size="14px" />
        </mt-button>
    </div>
    <mt-button size="small" variant="secondary" :disabled="disabled || undefined" @click="add">
        <mt-icon name="regular-plus-circle" size="14px" />
        {{ $tc('ld-mensura.components.add') }}
    </mt-button>
    <p class="ldd-muted lm-components__hint">{{ $tc('ld-mensura.components.hint') }}</p>
</div>`,

    emits: ['update:value'],

    props: {
        value: { type: Array, required: false, default: null },
        showPurchase: { type: Boolean, required: false, default: true },
        disabled: { type: Boolean, required: false, default: false },
        emptyText: { type: String, required: false, default: '' },
        rule: { type: Object, required: false, default: () => DEFAULT_RULE },
    },

    computed: {
        rows() {
            return Array.isArray(this.value) ? this.value : [];
        },

        typeOptions() {
            return COMPONENT_TYPES.map((type) => ({ value: type, label: this.$tc(`ld-mensura.components.types.${type}`) }));
        },
    },

    methods: {
        margin(row) {
            return AMOUNT_COMPONENTS.includes(row.type) ? marginInfo(row.purchase, row.sale, this.rule) : null;
        },

        fmt(value, digits = 2) {
            return formatNumber(value, { digits });
        },

        emit(rows) {
            this.$emit('update:value', rows.length ? rows : null);
        },

        update(index, field, value) {
            const rows = this.rows.map((row) => ({ ...row }));
            rows[index][field] = value;
            this.emit(rows);
        },

        add() {
            this.emit([...this.rows.map((row) => ({ ...row })), { type: 'per_piece', purchase: null, sale: null }]);
        },

        remove(index) {
            this.emit(this.rows.filter((_, i) => i !== index));
        },
    },
};
