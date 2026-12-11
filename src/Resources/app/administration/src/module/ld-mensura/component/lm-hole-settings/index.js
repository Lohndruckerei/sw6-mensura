import { HOLE_DEFAULTS } from '../../constants';

/**
 * Einstellungen der Bohrungen `holeSettings` (I8, docs/contract/README.md „Bohrungen“) an Optionsgruppe, Kalkulation
 * und Material. Reihenfolge wie Service\Calculation\Holes::settings: Grundwerte ⊕ Gruppe ⊕ Kalkulation ⊕ Material,
 * gesetzte Schlüssel gewinnen. Leeres Feld = erbt; daneben steht, was gilt und woher („erbt: 10 (Optionsgruppe Bohrung)“).
 * Auf Kalkulation und Material lädt die Komponente die Gruppe vom Typ `holes` selbst (die erste nach Position).
 * v-model:value
 */
const NUMBER_KEYS = ['defaultDiameterMm', 'minDiameterMm', 'edgeMm', 'edgeMinFactor'];
const BOOL_KEYS = ['freeDiameter', 'autoRequiresFile'];

export default {
    template: `
<div class="lm-holes">
    <p v-if="level !== 'group' && !isLoading && !group" class="ldd-muted">
        {{ $tc('ld-mensura.holes.noGroup') }}
    </p>

    <h4 class="lm-tiers__title">{{ $tc('ld-mensura.holes.headingDiameters') }}</h4>
    <p v-if="!ownDiameters.length" class="ldd-muted lm-holes__inherit">
        {{ $tc('ld-mensura.holes.inherits', { value: diameterText(effective.diameters.value), source: effective.diameters.source }) }}
    </p>
    <div v-for="(row, index) in ownDiameters" :key="index" class="lm-holes__row">
        <mt-number-field
            :model-value="row.mm"
            :digits="1"
            :label="index === 0 ? $tc('ld-mensura.holes.labelMm') : undefined"
            :help-text="index === 0 ? $tc('ld-mensura.holes.helpMm') : undefined"
            :disabled="disabled || undefined"
            @update:model-value="setDiameter(index, 'mm', $event)"
        />
        <mt-text-field
            :model-value="row.label || ''"
            :label="index === 0 ? $tc('ld-mensura.holes.labelLabel') : undefined"
            :help-text="index === 0 ? $tc('ld-mensura.holes.helpLabel') : undefined"
            :placeholder="row.mm ? defaultLabel(row.mm) : ''"
            :disabled="disabled || undefined"
            @update:model-value="setDiameter(index, 'label', $event)"
        />
        <mt-button size="small" variant="secondary" square :aria-label="$tc('ld-mensura.holes.removeDiameter')" :disabled="disabled || undefined" @click="removeDiameter(index)">
            <mt-icon name="regular-trash" size="14px" />
        </mt-button>
    </div>
    <mt-button size="small" variant="secondary" :disabled="disabled || undefined" @click="addDiameter">
        <mt-icon name="regular-plus-circle" size="14px" /> {{ $tc('ld-mensura.holes.addDiameter') }}
    </mt-button>

    <h4 class="lm-tiers__title">{{ $tc('ld-mensura.holes.headingRules') }}</h4>
    <sw-container columns="repeat(auto-fit, minmax(200px, 1fr))" gap="0 30px">
        <div v-for="key in numberKeys" :key="key">
            <mt-number-field
                :model-value="own[key] ?? null"
                :digits="key === 'edgeMinFactor' ? 2 : 1"
                :label="$tc('ld-mensura.holes.label.' + key)"
                :help-text="$tc('ld-mensura.holes.help.' + key)"
                :placeholder="inheritText(key)"
                :disabled="disabled || undefined"
                @update:model-value="set(key, $event)"
            />
        </div>
        <mt-number-field
            :model-value="own.evenCount?.min ?? null"
            number-type="int"
            :min="1"
            :label="$tc('ld-mensura.holes.label.evenMin')"
            :help-text="$tc('ld-mensura.holes.help.evenCount')"
            :placeholder="inheritText('evenCount', 'min')"
            :disabled="disabled || undefined"
            @update:model-value="setEven('min', $event)"
        />
        <mt-number-field
            :model-value="own.evenCount?.max ?? null"
            number-type="int"
            :min="1"
            :label="$tc('ld-mensura.holes.label.evenMax')"
            :help-text="$tc('ld-mensura.holes.help.evenCount')"
            :placeholder="inheritText('evenCount', 'max')"
            :disabled="disabled || undefined"
            @update:model-value="setEven('max', $event)"
        />
        <sw-single-select
            v-for="key in boolKeys"
            :key="key"
            :value="own[key] === true ? 'yes' : (own[key] === false ? 'no' : '')"
            :options="boolOptions(key)"
            :label="$tc('ld-mensura.holes.label.' + key)"
            :help-text="$tc('ld-mensura.holes.help.' + key)"
            :disabled="disabled || undefined"
            @update:value="set(key, $event === 'yes' ? true : ($event === 'no' ? false : null))"
        />
    </sw-container>
</div>`,

    inject: ['repositoryFactory'],

    emits: ['update:value'],

    props: {
        value: { type: Object, required: false, default: null },
        /** group | calculation | material */
        level: { type: String, required: true },
        /** nur Material: Kalkulation, deren holeSettings dazwischen liegen (erste zugeordnete) */
        calculation: { type: Object, required: false, default: null },
        disabled: { type: Boolean, required: false, default: false },
    },

    data() {
        return { group: null, isLoading: false };
    },

    computed: {
        numberKeys() {
            return NUMBER_KEYS;
        },

        boolKeys() {
            return BOOL_KEYS;
        },

        own() {
            return this.value ?? {};
        },

        ownDiameters() {
            return (Array.isArray(this.own.diameters) ? this.own.diameters : [])
                .map((entry) => (typeof entry === 'object' && entry !== null ? { mm: entry.mm ?? null, label: entry.label ?? '' } : { mm: entry, label: '' }));
        },

        /** Ebenen über dieser, schwächste zuerst */
        layers() {
            const layers = [];
            if (this.level !== 'group' && this.group) {
                layers.push({ settings: this.group.holeSettings, source: this.$tc('ld-mensura.holes.fromGroup', { name: this.group.translated?.name || this.group.name || this.group.technicalName || '' }) });
            }
            if (this.level === 'material' && this.calculation) {
                layers.push({ settings: this.calculation.holeSettings, source: this.$tc('ld-mensura.holes.fromCalculation', { name: this.calculation.translated?.name || this.calculation.name || '' }) });
            }

            return layers;
        },

        /** je Schlüssel: geerbter Wert und Herkunft (ohne die eigene Ebene) */
        effective() {
            const base = this.$tc('ld-mensura.holes.fromDefault');
            const result = {};
            Object.keys(HOLE_DEFAULTS).forEach((key) => {
                result[key] = { value: HOLE_DEFAULTS[key], source: base };
            });
            result.evenCount = {
                value: { ...HOLE_DEFAULTS.evenCount },
                source: { min: base, max: base },
            };
            this.layers.forEach(({ settings, source }) => {
                Object.entries(settings ?? {}).forEach(([key, entry]) => {
                    if (entry === null || entry === undefined || !(key in HOLE_DEFAULTS)) {
                        return;
                    }
                    if (key === 'evenCount') {
                        ['min', 'max'].forEach((side) => {
                            if (entry[side] !== null && entry[side] !== undefined) {
                                result.evenCount.value[side] = entry[side];
                                result.evenCount.source[side] = source;
                            }
                        });

                        return;
                    }
                    if (key === 'diameters' && (!Array.isArray(entry) || entry.length === 0)) {
                        return;
                    }
                    result[key] = { value: entry, source };
                });
            });

            return result;
        },
    },

    watch: {
        level: {
            immediate: true,
            handler() {
                this.loadGroup();
            },
        },
    },

    methods: {
        async loadGroup() {
            if (this.level === 'group') {
                return;
            }
            this.isLoading = true;
            try {
                const criteria = new Shopware.Data.Criteria(1, 1);
                criteria.addFilter(Shopware.Data.Criteria.equals('type', 'holes'));
                criteria.addSorting(Shopware.Data.Criteria.sort('position', 'ASC'));
                const result = await this.repositoryFactory.create('ld_mensura_option_group').search(criteria, Shopware.Context.api);
                this.group = result.first() ?? null;
            } catch {
                this.group = null;
            } finally {
                this.isLoading = false;
            }
        },

        number(value) {
            return String(value).replace('.', ',');
        },

        defaultLabel(mm) {
            return `Ø ${this.number(mm)} mm`;
        },

        diameterText(list) {
            return (list ?? []).map((entry) => (typeof entry === 'object' && entry !== null ? (entry.label || this.defaultLabel(entry.mm)) : this.defaultLabel(entry))).join(', ');
        },

        inheritText(key, side = null) {
            const entry = this.effective[key];
            const value = side ? entry.value[side] : entry.value;
            const source = side ? entry.source[side] : entry.source;

            return this.$tc('ld-mensura.holes.inherits', { value: this.number(value), source });
        },

        boolOptions(key) {
            const entry = this.effective[key];
            const current = this.$tc(entry.value ? 'ld-mensura.general.yes' : 'ld-mensura.general.no');

            return [
                { value: '', label: this.$tc('ld-mensura.holes.inherits', { value: current, source: entry.source }) },
                { value: 'yes', label: this.$tc('ld-mensura.general.yes') },
                { value: 'no', label: this.$tc('ld-mensura.general.no') },
            ];
        },

        emit(next) {
            const clean = {};
            Object.entries(next).forEach(([key, entry]) => {
                if (entry === null || entry === undefined || entry === '') {
                    return;
                }
                if (Array.isArray(entry) && entry.length === 0) {
                    return;
                }
                if (key === 'evenCount') {
                    const even = {};
                    ['min', 'max'].forEach((side) => {
                        if (entry[side] !== null && entry[side] !== undefined && entry[side] !== '') {
                            even[side] = entry[side];
                        }
                    });
                    if (Object.keys(even).length) {
                        clean.evenCount = even;
                    }

                    return;
                }
                clean[key] = entry;
            });
            this.$emit('update:value', Object.keys(clean).length ? clean : null);
        },

        set(key, entry) {
            this.emit({ ...this.own, [key]: entry });
        },

        setEven(side, entry) {
            this.emit({ ...this.own, evenCount: { ...(this.own.evenCount ?? {}), [side]: entry } });
        },

        /** Durchmesser als { mm, label } speichern; ohne Label reicht die Zahl (Anzeige „Ø 5 mm“ macht der Kern) */
        writeDiameters(rows) {
            const list = rows.map((row) => (row.label ? { mm: row.mm, label: row.label } : row.mm));
            this.set('diameters', list.length ? list : null);
        },

        setDiameter(index, key, entry) {
            const rows = this.ownDiameters.map((row) => ({ ...row }));
            rows[index][key] = entry;
            this.writeDiameters(rows);
        },

        addDiameter() {
            const rows = this.ownDiameters.length ? this.ownDiameters.map((row) => ({ ...row })) : this.inheritedRows();
            rows.push({ mm: null, label: '' });
            this.writeDiameters(rows);
        },

        removeDiameter(index) {
            const rows = this.ownDiameters.filter((row, position) => position !== index);
            this.writeDiameters(rows);
        },

        /** erste eigene Zeile: geerbte Liste als Ausgangspunkt übernehmen, damit man nur ergänzt */
        inheritedRows() {
            return (this.effective.diameters.value ?? []).map((entry) => (typeof entry === 'object' && entry !== null
                ? { mm: entry.mm, label: entry.label ?? '' }
                : { mm: entry, label: '' }));
        },
    },
};
