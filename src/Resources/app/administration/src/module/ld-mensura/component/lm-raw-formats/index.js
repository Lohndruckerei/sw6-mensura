/**
 * Rohformate eines Materials (Modul Teilung, docs/FOLIEN.md): [{ width, length }] in mm.
 * Rolle = Länge leer (z. B. 1.370 mm breit), Platte = Breite × Länge (z. B. 1.500 × 3.050 mm). v-model:value
 */
export default {
    template: `
<div class="lm-codes lm-raw-formats">
    <div v-for="(row, index) in rows" :key="index" class="lm-codes__row lm-raw-formats__row">
        <mt-number-field
            :model-value="row.width"
            number-type="int"
            :min="1"
            :label="index === 0 ? $tc('ld-mensura.material.detail.rawFormats.width') : undefined"
            :help-text="index === 0 ? $tc('ld-mensura.material.detail.rawFormats.helpWidth') : undefined"
            :disabled="disabled || undefined"
            @update:model-value="update(index, 'width', $event)"
        />
        <mt-number-field
            :model-value="row.length"
            number-type="int"
            :min="1"
            :label="index === 0 ? $tc('ld-mensura.material.detail.rawFormats.length') : undefined"
            :help-text="index === 0 ? $tc('ld-mensura.material.detail.rawFormats.helpLength') : undefined"
            :placeholder="$tc('ld-mensura.material.detail.rawFormats.placeholderRoll')"
            :disabled="disabled || undefined"
            @update:model-value="update(index, 'length', $event)"
        />
        <span class="ldd-muted lm-raw-formats__kind">{{ row.length ? $tc('ld-mensura.material.detail.rawFormats.kindSheet') : $tc('ld-mensura.material.detail.rawFormats.kindRoll') }}</span>
        <mt-button size="small" variant="secondary" square :aria-label="$tc('ld-mensura.components.remove')" :disabled="disabled || undefined" @click="remove(index)">
            <mt-icon name="regular-trash" size="14px" />
        </mt-button>
    </div>
    <p v-if="rows.length === 0" class="ldd-muted">{{ $tc('ld-mensura.material.detail.rawFormats.empty') }}</p>
    <mt-button size="small" variant="secondary" :disabled="disabled || undefined" @click="add">
        <mt-icon name="regular-plus-circle" size="14px" />
        {{ $tc('ld-mensura.material.detail.rawFormats.add') }}
    </mt-button>
</div>`,

    emits: ['update:value'],

    props: {
        value: { type: Array, required: false, default: null },
        disabled: { type: Boolean, required: false, default: false },
    },

    computed: {
        rows() {
            return Array.isArray(this.value) ? this.value : [];
        },
    },

    methods: {
        emit(rows) {
            this.$emit('update:value', rows.length ? rows : null);
        },

        update(index, field, value) {
            const rows = this.rows.map((row) => ({ ...row }));
            const number = value === null || value === '' || Number.isNaN(Number(value)) ? null : Math.round(Number(value));
            rows[index][field] = number !== null && number > 0 ? number : null;
            this.emit(rows);
        },

        add() {
            this.emit([...this.rows.map((row) => ({ ...row })), { width: null, length: null }]);
        },

        remove(index) {
            this.emit(this.rows.filter((_, i) => i !== index));
        },
    },
};
