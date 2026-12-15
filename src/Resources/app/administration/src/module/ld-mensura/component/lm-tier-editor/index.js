/**
 * Staffeln EK und VK getrennt (PRODUKTBEISPIELE Lücke 1), Format wie die Engine (Service\Calculation\Tiers):
 * { purchase: { basis, steps: [{ from, price } | { from, discount }] }, sale: { … } }.
 * Das alte Format (Liste mit purchase/sale, Basis aus `legacyBasis`) wird beim Laden umgewandelt.
 *
 * Beispiel PVC-Banner VK: Basis „Gesamtfläche“, ab 0 m² 5,55 €, ab 10 m² 5,25 €, ab 25 m² 5,05 €.
 * v-model:value
 *
 * Mit EK-Recht (`showPurchase`) darunter die Marge je Stufe als Ampel (KONZEPT 3.5a Punkt 1/3) über die Vereinigung
 * der EK- und VK-Stufen, ein Hinweis, wenn Basis oder Stufen abweichen, und „VK-Stufen an EK-Stufen angleichen“
 * (Vorschau, erst nach Bestätigung ins Formular; gespeichert wird mit der Seite).
 */
import { tierCheck, alignSaleToPurchase, tiersAligned, rateAt, DEFAULT_RULE } from '../../service/margin';
import { formatNumber } from '../../../../ld-admin-design/format';

export const BASES = ['none', 'quantity', 'total_area', 'piece_area', 'total_price'];

export function normalizeTiers(value, legacyBasis) {
    const empty = () => ({ basis: 'none', steps: [] });
    if (!value) {
        return { purchase: empty(), sale: empty() };
    }
    if (Array.isArray(value)) {
        const side = (key) => ({
            basis: legacyBasis || 'none',
            steps: value.map((step) => (step.discount !== undefined && step.discount !== null
                ? { from: step.from, discount: step.discount }
                : { from: step.from, price: step[key] ?? step.price ?? null })),
        });

        return { purchase: side('purchase'), sale: side('sale') };
    }

    return {
        purchase: { basis: value.purchase?.basis ?? 'none', steps: [...(value.purchase?.steps ?? [])] },
        sale: { basis: value.sale?.basis ?? 'none', steps: [...(value.sale?.steps ?? [])] },
    };
}

export default {
    template: `
<div class="lm-tiers">
    <div v-for="side in sides" :key="side" class="lm-tiers__side">
        <h4 class="lm-tiers__title">{{ $tc('ld-mensura.tiers.' + side) }}</h4>
        <sw-single-select
            :value="tiers[side].basis"
            :options="basisOptions"
            :label="$tc('ld-mensura.tiers.basis')"
            :help-text="$tc('ld-mensura.tiers.helpBasis')"
            :disabled="disabled || undefined"
            @update:value="setBasis(side, $event)"
        />
        <template v-if="tiers[side].basis !== 'none'">
            <div v-for="(step, index) in tiers[side].steps" :key="index" class="lm-tiers__row">
                <mt-number-field
                    :model-value="step.from"
                    :label="index === 0 ? $tc('ld-mensura.tiers.from') : undefined"
                    :help-text="index === 0 ? $tc('ld-mensura.rowHelp.tierFrom') : undefined"
                    :digits="2"
                    :disabled="disabled || undefined"
                    @update:model-value="setStep(side, index, 'from', $event)"
                />
                <sw-single-select
                    :value="step.discount !== undefined ? 'discount' : 'price'"
                    :options="modeOptions"
                    :label="index === 0 ? $tc('ld-mensura.tiers.mode') : undefined"
                    :help-text="index === 0 ? $tc('ld-mensura.rowHelp.tierMode') : undefined"
                    :disabled="disabled || undefined"
                    @update:value="setMode(side, index, $event)"
                />
                <mt-number-field
                    :model-value="step.discount !== undefined ? step.discount : step.price"
                    :label="index === 0 ? $tc('ld-mensura.tiers.value') : undefined"
                    :help-text="index === 0 ? $tc('ld-mensura.rowHelp.tierValue') : undefined"
                    :digits="4"
                    :disabled="disabled || undefined"
                    @update:model-value="setStep(side, index, step.discount !== undefined ? 'discount' : 'price', $event)"
                />
                <mt-button
                    size="small"
                    variant="secondary"
                    square
                    :aria-label="$tc('ld-mensura.tiers.remove')"
                    :disabled="disabled || undefined"
                    @click="removeStep(side, index)"
                >
                    <mt-icon name="regular-trash" size="14px" />
                </mt-button>
            </div>
            <mt-button size="small" variant="secondary" :disabled="disabled || undefined" @click="addStep(side)">
                <mt-icon name="regular-plus-circle" size="14px" />
                {{ $tc('ld-mensura.tiers.add') }}
            </mt-button>
            <p v-if="jumps[side]" class="lm-tiers__warn">
                <mt-icon name="regular-exclamation-triangle" size="14px" />
                {{ $tc('ld-mensura.tiers.warnOrder') }}
            </p>
        </template>
    </div>

    <div v-if="showPurchase && hasTiers" class="lm-tiers__check">
        <h4 class="lm-tiers__title">{{ $tc('ld-mensura.margin.tierTitle') }}</h4>
        <p v-if="check.basisMismatch" class="lm-tiers__warn">
            <mt-icon name="regular-exclamation-triangle" size="14px" />
            {{ $tc('ld-mensura.margin.basisMismatch', { purchase: basisLabel(check.basisMismatch.purchase), sale: basisLabel(check.basisMismatch.sale) }) }}
        </p>
        <p v-else-if="!aligned" class="lm-tiers__warn">
            <mt-icon name="regular-exclamation-triangle" size="14px" />
            {{ $tc('ld-mensura.margin.stepsMismatch') }}
        </p>
        <table v-if="check.tiers.length" class="lm-breakdown lm-tiers__table">
            <thead>
                <tr>
                    <th>{{ $tc('ld-mensura.tiers.from') }}</th>
                    <th class="lm-num">{{ $tc('ld-mensura.price.purchase') }}</th>
                    <th class="lm-num">{{ $tc('ld-mensura.price.sale') }}</th>
                    <th>{{ $tc('ld-mensura.price.margin') }}</th>
                    <th class="lm-num">{{ $tc('ld-mensura.margin.suggestion') }}</th>
                </tr>
            </thead>
            <tbody>
                <tr v-for="row in check.tiers" :key="row.from">
                    <td>{{ fmt(row.from, 2) }} {{ basisLabel(check.basis) }}</td>
                    <td class="lm-num">{{ fmt(row.purchase, 2) }}</td>
                    <td class="lm-num">{{ fmt(row.sale, 2) }}</td>
                    <td>
                        <ldd-status v-if="row.state" :state="row.state" :label="fmt(row.margin, 1) + ' % · ' + $tc('ld-mensura.margin.states.' + row.state)" />
                        <span v-else class="ldd-muted">{{ $tc('ld-mensura.margin.noPurchase') }}</span>
                    </td>
                    <td class="lm-num">{{ row.suggestion !== null && row.suggestion !== row.sale ? fmt(row.suggestion, 2) : '–' }}</td>
                </tr>
            </tbody>
        </table>
        <p v-if="!basePurchase && !baseSale && hasDiscount" class="ldd-muted">{{ $tc('ld-mensura.margin.discountNoBase') }}</p>
        <mt-button
            v-if="canAlign"
            size="small"
            variant="secondary"
            :disabled="disabled || undefined"
            @click="openAlign"
        >
            <mt-icon name="regular-align-left" size="14px" />
            {{ $tc('ld-mensura.margin.alignButton') }}
        </mt-button>
    </div>

    <sw-modal v-if="alignPreview" :title="$tc('ld-mensura.margin.alignTitle')" @modal-close="alignPreview = null">
        <p class="ldd-muted lm-card-intro">{{ $tc(alignPreview.sameBasis ? 'ld-mensura.margin.alignIntro' : 'ld-mensura.margin.alignIntroBasis') }}</p>
        <table class="lm-breakdown">
            <thead>
                <tr>
                    <th>{{ $tc('ld-mensura.tiers.from') }}</th>
                    <th class="lm-num">{{ $tc('ld-mensura.margin.colOld') }}</th>
                    <th class="lm-num">{{ $tc('ld-mensura.margin.colNew') }}</th>
                </tr>
            </thead>
            <tbody>
                <tr v-for="line in alignPreview.lines" :key="line.from">
                    <td>{{ fmt(line.from, 2) }} {{ basisLabel(alignPreview.sale.basis) }}</td>
                    <td class="lm-num">{{ line.old }}</td>
                    <td class="lm-num"><strong>{{ line.new }}</strong></td>
                </tr>
            </tbody>
        </table>
        <template #modal-footer>
            <mt-button size="small" variant="secondary" @click="alignPreview = null">{{ $tc('global.default.cancel') }}</mt-button>
            <mt-button size="small" variant="primary" @click="applyAlign">{{ $tc('ld-mensura.margin.alignApply') }}</mt-button>
        </template>
    </sw-modal>
</div>`,

    emits: ['update:value'],

    props: {
        value: { type: [Object, Array], required: false, default: null },
        legacyBasis: { type: String, required: false, default: null },
        showPurchase: { type: Boolean, required: false, default: true },
        disabled: { type: Boolean, required: false, default: false },
        /** Schwellen für die Ampel (ruleOf) */
        rule: { type: Object, required: false, default: () => DEFAULT_RULE },
        /** Grundsätze, auf die Rabattstufen wirken (Material: EK/VK je Einheit; Kalkulation: unbekannt = null) */
        basePurchase: { type: Number, required: false, default: null },
        baseSale: { type: Number, required: false, default: null },
    },

    data() {
        return { alignPreview: null };
    },

    computed: {
        tiers() {
            return normalizeTiers(this.value, this.legacyBasis);
        },

        sides() {
            return this.showPurchase ? ['sale', 'purchase'] : ['sale'];
        },

        basisOptions() {
            return BASES.map((basis) => ({ value: basis, label: this.$tc(`ld-mensura.tiers.bases.${basis}`) }));
        },

        modeOptions() {
            return [
                { value: 'price', label: this.$tc('ld-mensura.tiers.modePrice') },
                { value: 'discount', label: this.$tc('ld-mensura.tiers.modeDiscount') },
            ];
        },

        hasTiers() {
            return this.tiers.sale.basis !== 'none' || this.tiers.purchase.basis !== 'none';
        },

        check() {
            return tierCheck(this.basePurchase, this.baseSale, this.tiers, this.rule);
        },

        aligned() {
            return tiersAligned(this.tiers);
        },

        hasDiscount() {
            return [...this.tiers.sale.steps, ...this.tiers.purchase.steps].some((step) => step.discount !== undefined);
        },

        canAlign() {
            return this.tiers.purchase.basis !== 'none' && this.tiers.purchase.steps.length > 0 && !this.aligned;
        },

        /** Warnung „Staffelsprung“: Schwellen nicht aufsteigend oder höhere Schwelle mit höherem Preis. */
        jumps() {
            const check = (steps) => steps.some((step, i) => i > 0 && (Number(step.from) <= Number(steps[i - 1].from)
                || (step.price !== undefined && steps[i - 1].price !== undefined && Number(step.price) > Number(steps[i - 1].price))));

            return { sale: check(this.tiers.sale.steps), purchase: check(this.tiers.purchase.steps) };
        },
    },

    methods: {
        fmt(value, digits = 2) {
            return formatNumber(value, { digits });
        },

        basisLabel(basis) {
            return basis ? this.$tc(`ld-mensura.tiers.bases.${basis}`) : '';
        },

        stepText(step) {
            if (!step) {
                return '–';
            }

            return step.discount !== undefined ? `−${formatNumber(step.discount, { digits: 1 })} %` : formatNumber(step.price, { digits: 2 });
        },

        openAlign() {
            const sale = alignSaleToPurchase(this.tiers, this.baseSale);
            if (!sale) {
                return;
            }
            const old = this.tiers.sale;
            const sameBasis = old.basis === sale.basis || old.basis === 'none';
            this.alignPreview = {
                sale,
                sameBasis,
                lines: sale.steps.map((step) => {
                    const rate = old.basis === sale.basis ? rateAt(this.baseSale, old, step.from) : (old.basis === 'none' ? this.baseSale : null);

                    return { from: step.from, old: formatNumber(rate, { digits: 2 }), new: this.stepText(step) };
                }),
            };
        },

        applyAlign() {
            const tiers = this.clone();
            tiers.sale = this.alignPreview.sale;
            this.alignPreview = null;
            this.emit(tiers);
        },

        emit(tiers) {
            // leer erst, wenn beide Seiten keine Grundlage haben (Grundlage ohne Stufen bleibt stehen, bis Stufen folgen)
            const isEmpty = (side) => side.basis === 'none';
            this.$emit('update:value', isEmpty(tiers.sale) && isEmpty(tiers.purchase) ? null : tiers);
        },

        clone() {
            return JSON.parse(JSON.stringify(this.tiers));
        },

        setBasis(side, basis) {
            const tiers = this.clone();
            tiers[side].basis = basis;
            if (basis === 'none') {
                tiers[side].steps = [];
            } else if (tiers[side].steps.length === 0) {
                // erste Stufe gleich anlegen: ab 0 gilt der eingetragene Preis
                tiers[side].steps.push({ from: 0, price: null });
            }
            this.emit(tiers);
        },

        setStep(side, index, field, value) {
            const tiers = this.clone();
            tiers[side].steps[index][field] = value;
            this.emit(tiers);
        },

        setMode(side, index, mode) {
            const tiers = this.clone();
            const step = tiers[side].steps[index];
            const amount = step.discount ?? step.price ?? null;
            tiers[side].steps[index] = mode === 'discount' ? { from: step.from, discount: amount } : { from: step.from, price: amount };
            this.emit(tiers);
        },

        addStep(side) {
            const tiers = this.clone();
            const last = tiers[side].steps[tiers[side].steps.length - 1];
            tiers[side].steps.push({ from: last ? Number(last.from) + 1 : 0, price: null });
            this.emit(tiers);
        },

        removeStep(side, index) {
            const tiers = this.clone();
            tiers[side].steps.splice(index, 1);
            this.emit(tiers);
        },
    },
};
