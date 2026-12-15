import { collectSuggestions, DEFAULT_RULE } from '../../service/margin';
import { formatNumber } from '../../../../ld-admin-design/format';

/**
 * Sammelfunktion „VK neu vorschlagen“ (KONZEPT 3.5a Punkt 2) für eine Kalkulation oder ein Material:
 * Vorschau aller Preise mit EK, deren VK unter MAX(VK; EK ÷ (1 − Zielmarge)) liegt (alt → neu, Marge alt → neu).
 * Übernommen wird nur, was angehakt ist, und erst nach „Übernehmen“ – und auch dann nur ins Formular:
 * gespeichert wird mit der Seite. Nur mit EK-Recht einbinden (KONZEPT 3b).
 */
export default {
    template: `
<sw-modal :title="$tc('ld-mensura.margin.suggestTitle')" variant="large" @modal-close="$emit('close')">
    <p class="ldd-muted lm-card-intro">{{ $tc('ld-mensura.margin.suggestIntro', { target: fmt(rule.marginMax, 0) }) }}</p>
    <p v-if="note" class="ldd-muted">{{ note }}</p>
    <sw-empty-state
        v-if="!entries.length"
        :title="$tc('ld-mensura.margin.suggestEmptyTitle')"
        :subline="$tc('ld-mensura.margin.suggestEmptySubline', { target: fmt(rule.marginMax, 0) })"
        icon="regular-checkmark-s"
        :absolute="false"
    />
    <table v-else class="lm-breakdown lm-suggest">
        <thead>
            <tr>
                <th><mt-checkbox :checked="allChecked" :aria-label="$tc('ld-mensura.margin.selectAll')" @update:checked="toggleAll" /></th>
                <th>{{ $tc('ld-mensura.margin.colPrice') }}</th>
                <th class="lm-num">{{ $tc('ld-mensura.price.purchase') }}</th>
                <th class="lm-num">{{ $tc('ld-mensura.margin.colOld') }}</th>
                <th class="lm-num">{{ $tc('ld-mensura.margin.colNew') }}</th>
                <th>{{ $tc('ld-mensura.price.margin') }}</th>
            </tr>
        </thead>
        <tbody>
            <tr v-for="entry in entries" :key="entry.key">
                <td><mt-checkbox :checked="selected[entry.key] !== false" :aria-label="entry.label" @update:checked="selected[entry.key] = $event" /></td>
                <td>{{ entry.label }}</td>
                <td class="lm-num">{{ fmt(entry.purchase, 2) }}</td>
                <td class="lm-num">{{ fmt(entry.old, 2) }}</td>
                <td class="lm-num"><strong>{{ fmt(entry.suggestion, 2) }}</strong></td>
                <td class="lm-suggest__margin">
                    <ldd-status v-if="entry.stateOld" :state="entry.stateOld" :label="fmt(entry.marginOld, 1) + ' %'" />
                    <span v-else class="ldd-muted">–</span>
                    <mt-icon name="regular-long-arrow-right" size="12px" />
                    <ldd-status v-if="entry.stateNew" :state="entry.stateNew" :label="fmt(entry.marginNew, 1) + ' %'" />
                </td>
            </tr>
        </tbody>
    </table>
    <template #modal-footer>
        <mt-button size="small" variant="secondary" @click="$emit('close')">{{ $tc('global.default.cancel') }}</mt-button>
        <mt-button size="small" variant="primary" :disabled="!count || undefined" @click="apply">
            {{ $tc('ld-mensura.margin.suggestApply', count, { count }) }}
        </mt-button>
    </template>
</sw-modal>`,

    emits: ['close', 'applied'],

    props: {
        /** Einträge aus service/price-list.js */
        prices: { type: Array, required: true },
        rule: { type: Object, required: false, default: () => DEFAULT_RULE },
        note: { type: String, required: false, default: '' },
    },

    data() {
        return { selected: {} };
    },

    computed: {
        /** einmal beim Öffnen berechnet: die Vorschau ändert sich nicht, während man anhakt */
        entries() {
            return collectSuggestions(this.prices, this.rule);
        },

        count() {
            return this.entries.filter((entry) => this.selected[entry.key] !== false).length;
        },

        allChecked() {
            return this.count === this.entries.length;
        },
    },

    methods: {
        fmt(value, digits = 2) {
            return formatNumber(value, { digits });
        },

        toggleAll(checked) {
            this.entries.forEach((entry) => { this.selected[entry.key] = checked; });
        },

        apply() {
            const chosen = this.entries.filter((entry) => this.selected[entry.key] !== false);
            chosen.forEach((entry) => entry.apply(entry.suggestion));
            this.$emit('applied', chosen.length);
            this.$emit('close');
        },
    },
};
