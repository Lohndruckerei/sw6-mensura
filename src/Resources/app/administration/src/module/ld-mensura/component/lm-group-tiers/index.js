/**
 * Eigene VK-Staffel je Kundengruppe (KONZEPT 2c, vorläufig „erstmal“): Zeilen aus `ld_mensura_customer_group_tier`
 * an Material oder Kalkulation, gespeichert mit der Seite (Assoziation `customerGroupTiers`).
 * Material: VK je Einheit + Staffel; Kalkulation: nur Staffel. Nur VK, kein EK.
 * Zum Herausnehmen: diese Komponente, ihre Registrierung, die beiden Karten und `addAssociation('customerGroupTiers')`.
 */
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
        </div>
        <mt-button size="small" variant="secondary" :disabled="disabled || undefined" @click="add">
            <mt-icon name="regular-plus-circle" size="14px" /> {{ $tc('ld-mensura.groupTiers.add') }}
        </mt-button>
    </template>
</div>`,

    inject: ['repositoryFactory'],

    props: {
        /** EntityCollection `customerGroupTiers` der Seite */
        tiers: { type: Object, required: true },
        /** material | calculation */
        level: { type: String, required: true },
        ownerId: { type: String, required: true },
        basePrice: { type: Number, required: false, default: null },
        unit: { type: String, required: false, default: '€/m²' },
        disabled: { type: Boolean, required: false, default: false },
    },

    computed: {
        rows() {
            return [...this.tiers];
        },
    },

    methods: {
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
        },
    },
};
