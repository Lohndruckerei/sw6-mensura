/**
 * Eigene VK-Staffel je Kundengruppe (KONZEPT 2c, vorläufig „erstmal“): Zeilen aus `ld_mensura_customer_group_tier`
 * an Material oder Kalkulation, gespeichert mit der Seite (Assoziation `customerGroupTiers`).
 * Material: VK je Einheit + Staffel; Kalkulation: nur Staffel. Nur VK, kein EK.
 * Zum Herausnehmen: diese Komponente, ihre Registrierung, die beiden Karten und `addAssociation('customerGroupTiers')`.
 *
 * Assistent „Gewerbe = Wiederverkäufer + x %“ (G13-W c): füllt die Staffel einer Gruppe (Vorgabe Gewerbe) aus der
 * Wiederverkäufer-Staffel plus Prozentsatz. Quelle ist eine eigene Zeile der Gruppe „Wiederverkäufer“, sonst der
 * Basis-VK (Material: VK je Einheit + Staffel, Kalkulation: Staffel im Reiter Preise). Preise werden auf Cent
 * gerundet, Rabattstufen (%) bleiben gleich. Vorschau vor dem Übernehmen; vorhandene Werte nur nach Bestätigung.
 * Danach bleibt die Zeile normal editierbar.
 *
 * Untergrenze (KONZEPT 3.5a Punkt 4, nur mit EK-Recht `showPurchase`): je Zeile, wo der Gruppensatz unter
 * EK ÷ (1 − Mindestmarge) derselben Stufe liegt. Schalter `minMarginFloorActive` aus: „würde heben“, an: „hebt“.
 * Nur Anzeige – der Shop rechnet die Untergrenze serverseitig, hier wird kein Preis geändert.
 */
import { normalizeTiers } from '../lm-tier-editor';
import { groupFloorCheck, DEFAULT_RULE } from '../../service/margin';
import { formatMoney, formatNumber } from '../../../../ld-admin-design/format';

/** Nachkommastellen eines Werts, mindestens `min`, höchstens 4 */
const decimals = (value, min) => {
    const text = Number.isFinite(Number(value)) ? String(Math.round(Number(value) * 10000) / 10000) : '';

    return Math.min(4, Math.max(min, text.includes('.') ? text.split('.')[1].length : 0));
};

/** Namen der Gruppen in allen Sprachen, klein geschrieben */
const GROUP_NAMES = {
    business: ['gewerbe', 'business'],
    reseller: ['wiederverkäufer', 'reseller'],
};

/** klein, ohne Leerraum am Rand; falsch kodiertes UTF-8 („WiederverkÃ¤ufer“) wird repariert */
export function normalizeName(name) {
    if (typeof name !== 'string') {
        return '';
    }
    let value = name.trim();
    if (/[\u00c2-\u00c3][\u0080-\u00bf]/.test(value)) {
        try {
            value = new TextDecoder('utf-8', { fatal: true }).decode(Uint8Array.from([...value].map((char) => char.charCodeAt(0))));
        } catch (e) {
            // kein reparierbares Muster: Wert bleibt
        }
    }

    return value.toLowerCase();
}

export default {
    template: `
<div class="lm-group-tiers">
    <sw-empty-state
        v-if="!rows.length"
        :title="$tc('ld-mensura.groupTiers.emptyTitle')"
        :subline="$tc('ld-mensura.groupTiers.emptySubline')"
        icon="regular-users"
        :absolute="false"
    >
        <template #actions>
            <mt-button variant="secondary" :disabled="disabled || undefined" @click="add">
                {{ $tc('ld-mensura.groupTiers.add') }}
            </mt-button>
            <mt-button variant="secondary" :disabled="disabled || undefined" @click="openWizard">
                <mt-icon name="regular-calculator" size="14px" /> {{ $tc('ld-mensura.groupTiers.wizard.open') }}
            </mt-button>
        </template>
    </sw-empty-state>
    <template v-else>
        <div v-for="row in rows" :key="row.id" class="lm-group-tiers__item">
            <div class="lm-group-tiers__head" :class="{ 'is--material': level === 'material' }">
                <sw-entity-single-select
                    v-model:value="row.customerGroupId"
                    entity="customer_group"
                    label-property="name"
                    :criteria="groupCriteria(row)"
                    :label="$tc('ld-mensura.groupTiers.group')"
                    :help-text="$tc('ld-mensura.groupTiers.helpGroup')"
                    :disabled="disabled || undefined"
                />
                <mt-number-field
                    v-if="level === 'material'"
                    v-model="row.priceSale"
                    :digits="4"
                    :label="$tc('ld-mensura.groupTiers.priceSale', { unit })"
                    :help-text="$tc('ld-mensura.groupTiers.helpPriceSale')"
                    :placeholder="basePrice !== null && basePrice !== undefined ? $tc('ld-mensura.groupTiers.placeholderBase', { price: basePrice }) : undefined"
                    :disabled="disabled || undefined"
                />
                <mt-button
                    size="small"
                    variant="secondary"
                    square
                    :aria-label="$tc('ld-mensura.groupTiers.remove')"
                    :disabled="disabled || undefined"
                    @click="tiers.remove(row.id)"
                >
                    <mt-icon name="regular-trash" size="14px" />
                </mt-button>
            </div>
            <lm-tier-editor
                :value="row.tiers ? { sale: row.tiers } : null"
                :show-purchase="false"
                :disabled="disabled"
                @update:value="row.tiers = $event && $event.sale && $event.sale.basis !== 'none' ? $event.sale : null"
            />
            <div v-if="showPurchase && floorCheck(row)" class="lm-group-tiers__floor">
                <p v-if="floorCheck(row).basisMismatch" class="lm-tiers__warn">
                    <mt-icon name="regular-exclamation-triangle" size="14px" />
                    {{ $tc('ld-mensura.margin.floorBasisMismatch') }}
                </p>
                <template v-for="line in floorCheck(row).lines" :key="line.from">
                    <ldd-status
                        v-if="line.below"
                        :state="rule.floorActive ? 'warn' : 'off'"
                        :label="floorText(line, row)"
                    />
                </template>
                <ldd-status
                    v-if="!floorCheck(row).basisMismatch && floorCheck(row).lines.length && !floorCheck(row).lines.some((line) => line.below)"
                    state="ok"
                    :label="$tc('ld-mensura.margin.floorNone', { min: fmt(rule.marginMin, 0) })"
                />
            </div>
        </div>
        <div class="lm-group-tiers__actions">
            <mt-button size="small" variant="secondary" :disabled="disabled || undefined" @click="add">
                <mt-icon name="regular-plus-circle" size="14px" /> {{ $tc('ld-mensura.groupTiers.add') }}
            </mt-button>
            <mt-button size="small" variant="secondary" :disabled="disabled || undefined" @click="openWizard">
                <mt-icon name="regular-calculator" size="14px" /> {{ $tc('ld-mensura.groupTiers.wizard.open') }}
            </mt-button>
        </div>
    </template>

    <sw-modal
        v-if="wizard"
        :title="$tc('ld-mensura.groupTiers.wizard.title')"
        variant="large"
        @modal-close="wizard = null"
    >
        <p class="ldd-muted lm-card-intro">{{ $tc('ld-mensura.groupTiers.wizard.intro') }}</p>
        <sw-container columns="repeat(auto-fit, minmax(220px, 1fr))" gap="0 30px">
            <sw-entity-single-select
                v-model:value="wizard.targetGroupId"
                entity="customer_group"
                label-property="name"
                :label="$tc('ld-mensura.groupTiers.wizard.target')"
                :help-text="$tc('ld-mensura.groupTiers.wizard.helpTarget')"
            />
            <mt-number-field
                v-model="wizard.percent"
                :digits="2"
                :label="$tc('ld-mensura.groupTiers.wizard.percent')"
                :help-text="$tc('ld-mensura.groupTiers.wizard.helpPercent')"
                :placeholder="$tc('ld-mensura.groupTiers.wizard.placeholderPercent')"
            />
        </sw-container>
        <p class="ldd-muted">
            <mt-icon name="regular-info-circle" size="14px" />
            {{ preview.sourceLabel }}
        </p>

        <mt-banner v-if="!preview.hasSource" variant="attention">
            {{ $tc('ld-mensura.groupTiers.wizard.noSource') }}
        </mt-banner>
        <template v-else>
            <table class="lm-breakdown lm-group-tiers__preview">
                <thead>
                    <tr>
                        <th>{{ $tc('ld-mensura.groupTiers.wizard.colStep') }}</th>
                        <th>{{ $tc('ld-mensura.groupTiers.wizard.colSource') }}</th>
                        <th>{{ $tc('ld-mensura.groupTiers.wizard.colNew', { group: targetName }) }}</th>
                        <th v-if="targetRow">{{ $tc('ld-mensura.groupTiers.wizard.colOld') }}</th>
                    </tr>
                </thead>
                <tbody>
                    <tr v-for="(line, index) in preview.lines" :key="index">
                        <td>{{ line.label }}</td>
                        <td>{{ line.source }}</td>
                        <td><strong>{{ line.result }}</strong></td>
                        <td v-if="targetRow">{{ line.old }}</td>
                    </tr>
                </tbody>
            </table>
            <p v-if="preview.hasDiscount" class="ldd-muted">{{ $tc('ld-mensura.groupTiers.wizard.hintDiscount') }}</p>
        </template>

        <template v-if="targetHasValues">
            <mt-banner variant="attention">
                {{ $tc('ld-mensura.groupTiers.wizard.warnOverwrite', { group: targetName }) }}
            </mt-banner>
            <mt-checkbox
                :checked="wizard.confirmOverwrite"
                :label="$tc('ld-mensura.groupTiers.wizard.confirmOverwrite', { group: targetName })"
                :help-text="$tc('ld-mensura.groupTiers.wizard.helpConfirmOverwrite')"
                @update:checked="wizard.confirmOverwrite = $event"
            />
        </template>

        <template #modal-footer>
            <mt-button variant="secondary" @click="wizard = null">
                {{ $tc('global.default.cancel') }}
            </mt-button>
            <mt-button variant="primary" :disabled="!canApply || undefined" @click="applyWizard">
                {{ $tc('ld-mensura.groupTiers.wizard.apply', { group: targetName }) }}
            </mt-button>
        </template>
    </sw-modal>
</div>`,

    inject: ['repositoryFactory'],

    props: {
        /** EntityCollection `customerGroupTiers` der Seite */
        tiers: { type: Object, required: true },
        /** material | calculation */
        level: { type: String, required: true },
        ownerId: { type: String, required: true },
        basePrice: { type: Number, required: false, default: null },
        /** Staffel der Seite (Wiederverkäufer = Basis), Format wie lm-tier-editor */
        baseTiers: { type: [Object, Array], required: false, default: null },
        baseLegacyBasis: { type: String, required: false, default: null },
        unit: { type: String, required: false, default: '€/m²' },
        disabled: { type: Boolean, required: false, default: false },
        /** Untergrenze anzeigen (Recht ld_mensura.purchase) */
        showPurchase: { type: Boolean, required: false, default: false },
        /** Schwellen und Schalter (ruleOf mit Einstellungen) */
        rule: { type: Object, required: false, default: () => DEFAULT_RULE },
        /** EK je Einheit der Seite (Material: pricePurchase; Kalkulation: null) */
        basePurchase: { type: Number, required: false, default: null },
    },

    data() {
        return {
            /** offener Assistent: { targetGroupId, percent, confirmOverwrite } */
            wizard: null,
            /** id → Name der Kundengruppen (für Vorschau und Quelle) */
            groupNames: {},
            resellerGroupId: null,
        };
    },

    computed: {
        rows() {
            return [...this.tiers];
        },

        targetRow() {
            return this.wizard?.targetGroupId
                ? this.rows.find((row) => row.customerGroupId === this.wizard.targetGroupId) || null
                : null;
        },

        targetName() {
            return this.groupNames[this.wizard?.targetGroupId] || this.$tc('ld-mensura.groupTiers.wizard.targetFallback');
        },

        targetHasValues() {
            const row = this.targetRow;

            return !!row && ((row.priceSale !== null && row.priceSale !== undefined) || !!row.tiers?.steps?.length);
        },

        /** Quelle: eigene Zeile „Wiederverkäufer“, sonst Basis der Seite */
        source() {
            const own = this.resellerGroupId ? this.rows.find((row) => row.customerGroupId === this.resellerGroupId) : null;
            const sale = normalizeTiers(this.baseTiers, this.baseLegacyBasis).sale;
            const base = sale.basis !== 'none' ? sale : null;
            if (own && own.customerGroupId !== this.wizard?.targetGroupId) {
                // leere Felder der eigenen Zeile erben wie im Shop die Basis
                return {
                    own: true,
                    price: own.priceSale ?? this.basePrice,
                    tiers: own.tiers && own.tiers.basis !== 'none' ? own.tiers : base,
                };
            }

            return { own: false, price: this.basePrice, tiers: base };
        },

        preview() {
            const factor = this.factor;
            const lines = [];
            const fmt = (value) => this.formatPrice(value);
            const old = this.targetRow;
            const oldSteps = old?.tiers?.steps || [];
            let hasDiscount = false;
            let price = null;
            let tiers = null;

            if (this.level === 'material' && this.source.price !== null && this.source.price !== undefined) {
                price = this.round(this.source.price * factor);
                lines.push({
                    label: this.$tc('ld-mensura.groupTiers.priceSale', { unit: this.unit }),
                    source: fmt(this.source.price),
                    result: factor === null ? '–' : fmt(price),
                    old: old ? fmt(old.priceSale) : '',
                });
            }
            if (this.source.tiers) {
                const basis = this.$tc(`ld-mensura.tiers.bases.${this.source.tiers.basis}`);
                tiers = {
                    basis: this.source.tiers.basis,
                    steps: this.source.tiers.steps.map((step, index) => {
                        const discount = step.discount !== undefined && step.discount !== null;
                        hasDiscount = hasDiscount || discount;
                        const result = discount
                            ? { from: step.from, discount: step.discount }
                            : { from: step.from, price: step.price === null || step.price === undefined ? null : this.round(step.price * factor) };
                        const oldStep = oldSteps[index];
                        lines.push({
                            label: this.$tc('ld-mensura.groupTiers.wizard.stepLabel', { from: this.quantity(step.from), basis }),
                            source: discount ? `−${this.quantity(step.discount)} %` : fmt(step.price),
                            result: factor === null ? '–' : (discount ? `−${this.quantity(step.discount)} %` : fmt(result.price)),
                            old: oldStep ? (oldStep.discount !== undefined && oldStep.discount !== null
                                ? `−${this.quantity(oldStep.discount)} %` : fmt(oldStep.price)) : '',
                        });

                        return result;
                    }),
                };
            }

            const sourceLabel = this.source.own
                ? this.$tc('ld-mensura.groupTiers.wizard.sourceOwn', { group: this.groupNames[this.resellerGroupId] || '' })
                : this.$tc(this.level === 'material' ? 'ld-mensura.groupTiers.wizard.sourceBaseMaterial' : 'ld-mensura.groupTiers.wizard.sourceBaseCalculation');

            return { lines, hasDiscount, hasSource: lines.length > 0, price, tiers, sourceLabel };
        },

        factor() {
            const percent = this.wizard?.percent;

            return percent === null || percent === undefined || percent === '' ? null : 1 + Number(percent) / 100;
        },

        canApply() {
            return !!this.wizard
                && !!this.wizard.targetGroupId
                && this.wizard.targetGroupId !== this.resellerGroupId
                && this.factor !== null
                && this.factor > 0
                && this.preview.hasSource
                && (!this.targetHasValues || this.wizard.confirmOverwrite);
        },
    },

    methods: {
        /** Untergrenze der Zeile; null, wenn es keinen EK gibt (dann gibt es auch keine Untergrenze) */
        floorCheck(row) {
            const purchaseTier = normalizeTiers(this.baseTiers, this.baseLegacyBasis).purchase;
            const check = groupFloorCheck({ priceSale: row.priceSale, tiers: row.tiers }, this.basePurchase, purchaseTier, this.rule);

            return check.basisMismatch || check.lines.length ? check : null;
        },

        floorText(line, row) {
            const values = {
                from: this.quantity(line.from),
                rate: this.fmt(line.rate, 2),
                floor: this.fmt(line.floor, 2),
                min: this.fmt(this.rule.marginMin, 0),
            };

            const text = this.$tc(this.rule.floorActive ? 'ld-mensura.margin.floorActive' : 'ld-mensura.margin.floorInactive', 0, values);
            // mit Gruppenstaffel die Stufe nennen („ab 20: …“), sonst gilt der Satz für alle Mengen
            const basis = row.tiers?.basis && row.tiers.basis !== 'none' ? ` ${this.$tc(`ld-mensura.tiers.bases.${row.tiers.basis}`)}` : '';

            return row.tiers?.steps?.length ? `${this.$tc('ld-mensura.tiers.from')} ${values.from}${basis}: ${text}` : text;
        },

        fmt(value, digits = 2) {
            return formatNumber(value, { digits });
        },

        /** je Gruppe und Ebene höchstens eine Zeile: schon vergebene Gruppen ausblenden */
        groupCriteria(row) {
            const Criteria = Shopware.Data.Criteria;
            const criteria = new Criteria(1, 25);
            const used = this.rows.filter((entry) => entry.id !== row.id && entry.customerGroupId).map((entry) => entry.customerGroupId);
            if (used.length) {
                criteria.addFilter(Criteria.not('AND', [Criteria.equalsAny('id', used)]));
            }

            return criteria;
        },

        async openWizard() {
            this.wizard = { targetGroupId: null, percent: null, confirmOverwrite: false };
            const Criteria = Shopware.Data.Criteria;
            const criteria = new Criteria(1, 100);
            criteria.addAssociation('translations');
            const groups = await this.repositoryFactory.create('customer_group').search(criteria);
            const names = {};
            let business = null;
            this.resellerGroupId = null;
            groups.forEach((group) => {
                names[group.id] = group.translated?.name || group.name || '';
                // sprachunabhängig: Namen aller Übersetzungen prüfen
                const all = [group.translated?.name, group.name, ...[...(group.translations || [])].map((tr) => tr.name)];
                if (!business && all.some((name) => GROUP_NAMES.business.includes(normalizeName(name)))) {
                    business = group.id;
                }
                if (!this.resellerGroupId && all.some((name) => GROUP_NAMES.reseller.includes(normalizeName(name)))) {
                    this.resellerGroupId = group.id;
                }
            });
            this.groupNames = names;
            if (this.wizard && !this.wizard.targetGroupId) {
                this.wizard.targetGroupId = business;
            }
        },

        applyWizard() {
            if (!this.canApply) {
                return;
            }
            const row = this.targetRow || this.add();
            row.customerGroupId = this.wizard.targetGroupId;
            if (this.level === 'material') {
                row.priceSale = this.preview.price;
            }
            row.tiers = this.preview.tiers;
            this.wizard = null;
        },

        /** auf Cent runden */
        round(value) {
            return Math.round(Number(value) * 100) / 100;
        },

        /** Zahl mit so vielen Nachkommastellen wie nötig (höchstens 4), Sprache des Benutzers (DESIGN 7.26) */
        quantity(value) {
            return formatNumber(value, { digits: decimals(value, 0) });
        },

        /** Preis mit 2–4 Nachkommastellen (Staffelpreise je m² haben oft 3–4), Systemwährung */
        formatPrice(value) {
            return formatMoney(value, { digits: decimals(value, 2) });
        },

        add() {
            const row = this.repositoryFactory.create('ld_mensura_customer_group_tier').create();
            Object.assign(row, {
                customerGroupId: null,
                materialId: this.level === 'material' ? this.ownerId : null,
                calculationId: this.level === 'calculation' ? this.ownerId : null,
                priceSale: null,
                tiers: null,
            });
            this.tiers.add(row);

            return row;
        },
    },
};
