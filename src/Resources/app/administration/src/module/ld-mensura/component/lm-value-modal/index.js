import { HOLE_PATTERNS, HOLE_FIXED_COUNT } from '../../constants';

/**
 * Optionswert bearbeiten (KONZEPT 3.3): Bibliotheksdaten des Werts. Preise je Kalkulation pflegt man in der Kalkulation.
 * Felder je Gruppentyp: Lieferzeit → Werktage + Verfügbarkeit, Festformat → Breite/Höhe, Standard → Produktion & Teilung
 * (nicht bedruckbarer Rand, Art der Teilung, empfohlene Mindest-Produktionszeit; docs/FOLIEN.md).
 * Für alle Typen: Druckangaben (Seiten, Weißdruck, Reihenfolge; M25-1, docs/INTEGRATION.md §1 „print“).
 * Außer Festformat: Mindestformat (Vertrag `minFormat`, KONZEPT 3.3), je Material in der Kalkulation überschreibbar.
 */
export default {
    template: `
<sw-modal
    :title="value.translated?.name || value.name || $tc('ld-mensura.option.value.newTitle')"
    variant="large"
    @modal-close="$emit('close')"
>
    <sw-container columns="repeat(auto-fit, minmax(220px, 1fr))" gap="0 30px">
        <mt-text-field v-model="value.name" :label="$tc('ld-mensura.option.value.labelName')" :help-text="$tc('ld-mensura.option.value.helpName')" :disabled="disabled || undefined" required />
        <mt-text-field v-model="value.technicalName" :label="$tc('ld-mensura.general.labelTechnicalName')" :help-text="$tc('ld-mensura.option.value.helpTechnicalName')" :disabled="disabled || undefined" required />
        <mt-text-field v-model="value.code" :label="$tc('ld-mensura.option.value.labelCode')" :help-text="$tc('ld-mensura.option.value.helpCode')" :disabled="disabled || undefined" />
        <mt-number-field v-model="value.position" number-type="int" :label="$tc('ld-mensura.general.labelPosition')" :help-text="$tc('ld-mensura.general.helpPosition')" :disabled="disabled || undefined" />
    </sw-container>
    <mt-textarea v-model="value.description" :label="$tc('ld-mensura.option.value.labelDescription')" :help-text="$tc('ld-mensura.option.value.helpDescription')" :disabled="disabled || undefined" />
    <sw-multi-tag-select
        :value="value.badges || []"
        :label="$tc('ld-mensura.material.detail.labelBadges')"
        :help-text="$tc('ld-mensura.option.value.helpBadges')"
        :placeholder="$tc('ld-mensura.material.detail.placeholderBadges')"
        :disabled="disabled || undefined"
        @update:value="value.badges = $event.length ? $event : null"
    />

    <template v-if="groupType === 'delivery'">
        <h4 class="lm-tiers__title">{{ $tc('ld-mensura.option.value.headingDelivery') }}</h4>
        <sw-container columns="repeat(auto-fit, minmax(220px, 1fr))" gap="0 30px">
            <mt-number-field v-model="value.deliveryDays" number-type="int" :label="$tc('ld-mensura.option.value.labelDeliveryDays')" :help-text="$tc('ld-mensura.option.value.helpDeliveryDays')" :disabled="disabled || undefined" />
            <mt-number-field :model-value="availability.maxQuantity ?? null" number-type="int" :label="$tc('ld-mensura.option.value.labelMaxQuantity')" :help-text="$tc('ld-mensura.option.value.helpMaxQuantity')" :disabled="disabled || undefined" @update:model-value="setAvailability('maxQuantity', $event)" />
            <mt-number-field :model-value="availability.maxArea ?? null" :digits="2" :label="$tc('ld-mensura.option.value.labelMaxArea')" :help-text="$tc('ld-mensura.option.value.helpMaxArea')" :disabled="disabled || undefined" @update:model-value="setAvailability('maxArea', $event)" />
        </sw-container>
        <sw-entity-multi-id-select
            :ids="availability.materialIds || []"
            :repository="materialRepository"
            label-property="name"
            :label="$tc('ld-mensura.option.value.labelMaterials')"
            :help-text="$tc('ld-mensura.option.value.helpMaterials')"
            :disabled="disabled || undefined"
            @update:ids="setAvailability('materialIds', $event)"
        />
    </template>

    <template v-if="groupType === 'format'">
        <h4 class="lm-tiers__title">{{ $tc('ld-mensura.option.value.headingFormat') }}</h4>
        <sw-container columns="repeat(auto-fit, minmax(220px, 1fr))" gap="0 30px">
            <mt-number-field v-model="value.width" number-type="int" :label="$tc('ld-mensura.option.value.labelWidth')" :help-text="$tc('ld-mensura.option.value.helpFormat')" :disabled="disabled || undefined" />
            <mt-number-field v-model="value.height" number-type="int" :label="$tc('ld-mensura.option.value.labelHeight')" :help-text="$tc('ld-mensura.option.value.helpFormat')" :disabled="disabled || undefined" />
        </sw-container>
    </template>

    <template v-if="groupType === 'holes'">
        <h4 class="lm-tiers__title">{{ $tc('ld-mensura.holes.headingValue') }}</h4>
        <div class="lm-holes__value">
            <lm-hole-pattern :pattern="value.holePattern" />
            <sw-container columns="repeat(auto-fit, minmax(220px, 1fr))" gap="0 30px">
                <sw-single-select
                    :value="value.holePattern || ''"
                    :options="holePatternOptions"
                    :label="$tc('ld-mensura.holes.labelPattern')"
                    :help-text="$tc('ld-mensura.holes.helpPattern')"
                    :disabled="disabled || undefined"
                    @update:value="value.holePattern = $event || null"
                />
                <mt-number-field
                    v-model="value.holeCount"
                    number-type="int"
                    :min="1"
                    :label="$tc('ld-mensura.holes.labelCount')"
                    :help-text="$tc('ld-mensura.holes.helpCount')"
                    :placeholder="holeCountPlaceholder"
                    :disabled="disabled || !fixedHoleCount || undefined"
                />
            </sw-container>
        </div>
    </template>

    <template v-if="groupType !== 'format'">
        <h4 class="lm-tiers__title">{{ $tc('ld-mensura.minFormat.heading') }}</h4>
        <lm-min-format v-model:value="value.minFormat" :disabled="disabled" />
    </template>

    <h4 class="lm-tiers__title">{{ $tc('ld-mensura.option.value.headingAdditions') }}</h4>
    <sw-container columns="repeat(auto-fit, minmax(180px, 1fr))" gap="0 30px">
        <mt-number-field v-model="value.widthAdd" number-type="int" :label="$tc('ld-mensura.option.value.labelWidthAdd')" :help-text="$tc('ld-mensura.option.value.helpAdd')" :disabled="disabled || undefined" />
        <mt-number-field v-model="value.heightAdd" number-type="int" :label="$tc('ld-mensura.option.value.labelHeightAdd')" :help-text="$tc('ld-mensura.option.value.helpAdd')" :disabled="disabled || undefined" />
        <mt-number-field v-model="value.widthFactor" :digits="3" :label="$tc('ld-mensura.option.value.labelWidthFactor')" :help-text="$tc('ld-mensura.option.value.helpFactor')" :disabled="disabled || undefined" />
        <mt-number-field v-model="value.heightFactor" :digits="3" :label="$tc('ld-mensura.option.value.labelHeightFactor')" :help-text="$tc('ld-mensura.option.value.helpFactor')" :disabled="disabled || undefined" />
    </sw-container>

    <template v-if="groupType === 'standard'">
        <h4 class="lm-tiers__title">{{ $tc('ld-mensura.option.value.headingProduction') }}</h4>
        <sw-container columns="repeat(auto-fit, minmax(220px, 1fr))" gap="0 30px">
            <mt-number-field v-model="value.printMargin" number-type="int" :min="0" :label="$tc('ld-mensura.option.value.labelPrintMargin')" :help-text="$tc('ld-mensura.option.value.helpPrintMargin')" :disabled="disabled || undefined" />
            <sw-single-select
                :value="value.panelMode || null"
                :options="panelModeOptions"
                :label="$tc('ld-mensura.option.value.labelPanelMode')"
                :help-text="$tc('ld-mensura.option.value.helpPanelMode')"
                :disabled="disabled || undefined"
                @update:value="value.panelMode = $event || null"
            />
            <mt-number-field v-model="value.minDeliveryDays" number-type="int" :min="0" :label="$tc('ld-mensura.option.value.labelMinDeliveryDays')" :help-text="$tc('ld-mensura.option.value.helpMinDeliveryDays')" :disabled="disabled || undefined" />
        </sw-container>
    </template>

    <h4 class="lm-tiers__title">{{ $tc('ld-mensura.option.value.headingPrint') }}</h4>
    <sw-container columns="repeat(auto-fit, minmax(220px, 1fr))" gap="0 30px">
        <sw-single-select
            :value="value.printSides ?? ''"
            :options="printSidesOptions"
            :label="$tc('ld-mensura.option.value.labelPrintSides')"
            :help-text="$tc('ld-mensura.option.value.helpPrintSides')"
            :disabled="disabled || undefined"
            @update:value="value.printSides = $event === '' || $event === null || $event === undefined ? null : Number($event)"
        />
        <sw-single-select
            :value="value.printWhite || ''"
            :options="printWhiteOptions"
            :label="$tc('ld-mensura.option.value.labelPrintWhite')"
            :help-text="$tc('ld-mensura.option.value.helpPrintWhite')"
            :disabled="disabled || undefined"
            @update:value="value.printWhite = $event || null"
        />
        <sw-single-select
            :value="value.printWhiteOrder || ''"
            :options="printWhiteOrderOptions"
            :label="$tc('ld-mensura.option.value.labelPrintWhiteOrder')"
            :help-text="$tc('ld-mensura.option.value.helpPrintWhiteOrder')"
            :disabled="disabled || undefined"
            @update:value="value.printWhiteOrder = $event || null"
        />
    </sw-container>

    <h4 class="lm-tiers__title">{{ $tc('ld-mensura.shippingClass.card') }}</h4>
    <lm-shipping-class
        v-model:value="value.shippingClass"
        level="optionValue"
        :disabled="disabled"
    />

    <h4 class="lm-tiers__title">{{ $tc('ld-mensura.option.value.headingFlow') }}</h4>
    <sw-entity-single-select
        v-model:value="value.optionSetId"
        entity="ld_mensura_option_set"
        label-property="name"
        :label="$tc('ld-mensura.material.detail.labelOptionSet')"
        :help-text="$tc('ld-mensura.option.value.helpOptionSet')"
        :disabled="disabled || undefined"
    />
    <sw-entity-multi-id-select
        :ids="value.exclusions || []"
        :repository="valueRepository"
        :criteria="exclusionCriteria"
        label-property="name"
        :label="$tc('ld-mensura.option.value.labelExclusions')"
        :help-text="$tc('ld-mensura.option.value.helpExclusions')"
        :disabled="disabled || undefined"
        @update:ids="value.exclusions = $event.length ? $event : null"
    />
    <!-- sw-media-field kennt kein help-text: Hilfe-Symbol in der Beschriftung (DESIGN 7.9) -->
    <sw-media-field v-model:value="value.mediaId" :disabled="disabled || undefined">
        <template #label>{{ $tc('ld-mensura.general.labelImage') }} <sw-help-text :text="$tc('ld-mensura.general.helpImage')" /></template>
    </sw-media-field>

    <template #modal-footer>
        <mt-button size="small" variant="secondary" @click="$emit('close')">{{ $tc('ld-mensura.option.value.buttonDone') }}</mt-button>
    </template>
</sw-modal>`,

    inject: ['repositoryFactory'],

    emits: ['close'],

    props: {
        value: { type: Object, required: true },
        groupType: { type: String, required: true },
        disabled: { type: Boolean, required: false, default: false },
    },

    computed: {
        materialRepository() {
            return this.repositoryFactory.create('ld_mensura_material');
        },

        valueRepository() {
            return this.repositoryFactory.create('ld_mensura_option_value');
        },

        exclusionCriteria() {
            const criteria = new Shopware.Data.Criteria(1, 25);
            criteria.addFilter(Shopware.Data.Criteria.not('AND', [Shopware.Data.Criteria.equals('id', this.value.id)]));
            criteria.addAssociation('optionGroup');

            return criteria;
        },

        availability() {
            return this.value.availability ?? {};
        },

        /** Bohrungen (I8): Lage; leer = alter Wert ohne Lage (z. B. „bohrung: ja“), rechnet wie bisher */
        holePatternOptions() {
            return [
                { value: '', label: this.$tc('ld-mensura.holes.patterns.unset') },
                ...HOLE_PATTERNS.map((pattern) => ({ value: pattern, label: this.$tc(`ld-mensura.holes.patterns.${pattern}`) })),
            ];
        },

        /** feste Anzahl nur bei Ecken/oben/unten; gleichmäßig und Bohrkontur gibt der Kunde bzw. die Datei an */
        fixedHoleCount() {
            return HOLE_FIXED_COUNT[this.value.holePattern] !== undefined;
        },

        holeCountPlaceholder() {
            const count = HOLE_FIXED_COUNT[this.value.holePattern];

            return count !== undefined
                ? this.$tc('ld-mensura.holes.countDefault', { count })
                : this.$tc(this.value.holePattern === 'contour' ? 'ld-mensura.holes.countFromFileOrCustomer' : 'ld-mensura.holes.countByCustomer');
        },

        /** Druckangaben (M25-1, INTEGRATION §1 „print“): leer = keine Angabe, Standard */
        printSidesOptions() {
            return this.printOptions('printSidesValues', ['1', '2'], (side) => Number(side));
        },

        printWhiteOptions() {
            return this.printOptions('printWhiteValues', ['none', 'partial', 'full']);
        },

        printWhiteOrderOptions() {
            return this.printOptions('printWhiteOrderValues', ['under', 'over', 'only']);
        },

        panelModeOptions() {
            return [
                { value: '', label: this.$tc('ld-mensura.option.value.panelModes.none') },
                ...['auto', 'custom', 'individual'].map((mode) => ({ value: mode, label: this.$tc(`ld-mensura.option.value.panelModes.${mode}`) })),
            ];
        },
    },

    methods: {
        printOptions(key, entries, toValue = (entry) => entry) {
            return [
                { value: '', label: this.$tc('ld-mensura.option.value.printUnset') },
                ...entries.map((entry) => ({ value: toValue(entry), label: this.$tc(`ld-mensura.option.value.${key}.${entry}`) })),
            ];
        },

        setAvailability(key, entry) {
            const next = { ...this.availability, [key]: entry };
            Object.keys(next).forEach((name) => {
                if (next[name] === null || next[name] === undefined || (Array.isArray(next[name]) && next[name].length === 0)) {
                    delete next[name];
                }
            });
            this.value.availability = Object.keys(next).length ? next : null;
        },
    },
};
