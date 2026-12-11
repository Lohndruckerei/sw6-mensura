import { minFormatOf, setMinFormat, minFormatText } from '../../service/min-format';

/**
 * Mindestformat (B × H mm) eines Optionswerts bzw. abweichend an der Zuordnung Kalkulation × Wert × Material
 * (Vertrag `minFormat`, KONZEPT 3.3). Leer = keine Grenze, ein Maß leer = nur das andere zählt.
 * Mit `inherited` (Grenze am Wert) ist das Feld eine Überschreibung: leer = die Grenze am Wert gilt.
 */
export default {
    template: `
<div class="lm-min-format">
    <p v-if="isOverride" class="ldd-muted lm-card-intro">{{ overrideIntro }}</p>
    <sw-container columns="repeat(auto-fit, minmax(220px, 1fr))" gap="0 30px">
        <mt-number-field
            :model-value="current?.width ?? null"
            number-type="int"
            :min="1"
            :label="$tc('ld-mensura.minFormat.labelWidth')"
            :help-text="helpText"
            :placeholder="placeholder('width')"
            :disabled="disabled || undefined"
            @update:model-value="update('width', $event)"
        />
        <mt-number-field
            :model-value="current?.height ?? null"
            number-type="int"
            :min="1"
            :label="$tc('ld-mensura.minFormat.labelHeight')"
            :help-text="helpText"
            :placeholder="placeholder('height')"
            :disabled="disabled || undefined"
            @update:model-value="update('height', $event)"
        />
    </sw-container>
</div>`,

    emits: ['update:value'],

    props: {
        value: { type: Object, required: false, default: null },
        /** Grenze am Optionswert, wenn hier die Zuordnung gepflegt wird (undefined = Pflege am Wert) */
        inherited: { type: Object, required: false, default: undefined },
        disabled: { type: Boolean, required: false, default: false },
    },

    computed: {
        current() {
            return minFormatOf(this.value);
        },

        isOverride() {
            return this.inherited !== undefined;
        },

        inheritedMin() {
            return this.isOverride ? minFormatOf(this.inherited) : null;
        },

        helpText() {
            return this.$tc(this.isOverride ? 'ld-mensura.minFormat.helpOverride' : 'ld-mensura.minFormat.help');
        },

        overrideIntro() {
            return this.inheritedMin
                ? this.$tc('ld-mensura.minFormat.introOverride', 0, { limit: minFormatText(this.inheritedMin, (...args) => this.$tc(...args)) })
                : this.$tc('ld-mensura.minFormat.introOverrideNone');
        },
    },

    methods: {
        /** leer: am Wert „keine Grenze“, an der Zuordnung die Grenze des Werts (nur ohne eigene Grenze) */
        placeholder(key) {
            if (!this.isOverride) {
                return this.$tc('ld-mensura.minFormat.placeholderNone');
            }
            if (this.current) {
                return this.$tc('ld-mensura.minFormat.placeholderNone');
            }

            return this.inheritedMin?.[key] ? String(this.inheritedMin[key]) : this.$tc('ld-mensura.minFormat.placeholderNone');
        },

        update(key, entry) {
            this.$emit('update:value', setMinFormat(this.value, key, entry));
        },
    },
};
