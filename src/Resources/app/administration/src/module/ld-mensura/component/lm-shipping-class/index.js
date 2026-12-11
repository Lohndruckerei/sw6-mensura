/**
 * Versandklasse (INTEGRATION.md 1, „Versandklasse, längste Seite, Abholung“) an Kalkulation, Material und Optionswert.
 * Vorrang: Optionswert vor Material vor Kalkulation. Leer = nicht gesetzt (null), dann gilt die nächste Ebene.
 * `inherited`: { value, source } der nächsten Ebene, wird bei leerem Feld als „erbt: Rolle (vom Material)“ gezeigt.
 */
export const SHIPPING_CLASSES = ['plate', 'flat', 'roll', 'parcel'];

export default {
    template: `
<div class="lm-shipping-class">
    <sw-single-select
        :value="value || ''"
        :options="options"
        :label="$tc('ld-mensura.shippingClass.label')"
        :help-text="$tc('ld-mensura.shippingClass.help.' + level)"
        :disabled="disabled || undefined"
        @update:value="$emit('update:value', $event || null)"
    />
    <p v-if="!value && inheritedLabel" class="ldd-muted lm-shipping-class__inherit">
        {{ $tc('ld-mensura.shippingClass.inherits', 0, { value: inheritedLabel, source: inheritedSource }) }}
    </p>
</div>`,

    emits: ['update:value'],

    props: {
        value: { type: String, required: false, default: null },
        /** calculation | material | optionValue: steuert den Hilfetext */
        level: { type: String, required: true },
        inherited: { type: Object, required: false, default: null },
        disabled: { type: Boolean, required: false, default: false },
    },

    computed: {
        options() {
            return [
                { value: '', label: this.$tc('ld-mensura.shippingClass.classes.none') },
                ...SHIPPING_CLASSES.map((name) => ({ value: name, label: this.$tc(`ld-mensura.shippingClass.classes.${name}`) })),
            ];
        },

        inheritedLabel() {
            const name = this.inherited?.value;

            return SHIPPING_CLASSES.includes(name) ? this.$tc(`ld-mensura.shippingClass.classes.${name}`) : null;
        },

        inheritedSource() {
            return this.inherited?.source ?? '';
        },
    },
};
