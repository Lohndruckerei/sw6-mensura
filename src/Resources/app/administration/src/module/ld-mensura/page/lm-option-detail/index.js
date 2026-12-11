import { ensureTechnicalName } from '../../service/technical-name';
import saveErrorMessage from '../../service/save-error';
import { HOLE_FIXED_COUNT } from '../../constants';
import { minFormatOf, minFormatText, unreachableMinFormats } from '../../service/min-format';
import { colorViolation, normalizeColor, settingsViolation } from '../../service/option-input';

const { Mixin } = Shopware;
const { Criteria } = Shopware.Data;

const TYPES = ['standard', 'delivery', 'format', 'holes'];
const SCOPES = ['position', 'supplier'];
const DISPLAY_TYPES = ['select', 'tiles', 'radio', 'checkbox', 'number', 'multi', 'swatches'];

/**
 * Optionsgruppe mit ihren Werten (KONZEPT 3.3, Bibliothek). Preise je Wert stehen in der Kalkulation.
 * Farbfelder und freie Eingabe (Vertrag swatches/input): Farbe, Nummer und Eingabe-Chip in der Werteliste; beim Speichern
 * werden Farbe, Beschriftung, max. Zeichen und Muster geprüft wie im Kern, damit kein Fehler erst von der API kommt.
 */
export default {
    template: `
<lm-detail-page
    :title="title"
    icon="regular-sliders-v"
    :tabs="tabs"
    v-model:active="activeTab"
    v-model:save-success="isSaveSuccessful"
    :ready="group !== null"
    :is-loading="isLoading"
    :can-edit="canEdit"
    :is-new="!groupId"
    @language-change="load"
    @save="onSave"
    @cancel="onCancel"
>
    <template #header-meta>
        <span>{{ group.technicalName }}</span>
        <span>{{ $tc('ld-mensura.option.types.' + group.type) }}</span>
    </template>
    <template #header-chips>
        <ldd-chip v-for="row in group.setGroups" :key="row.id" color="c4" icon="regular-list" :label="row.optionSet?.name || ''" />
    </template>
    <template #header-stats>
        <span class="ldd-header__stat"><b>{{ group.values ? group.values.length : 0 }}</b>{{ $tc('ld-mensura.option.detail.tabValues') }}</span>
        <span class="ldd-header__stat"><b>{{ group.setGroups ? group.setGroups.length : 0 }}</b>{{ $tc('ld-mensura.areas.optionSet.title') }}</span>
    </template>

    <template #default="{ active }">
        <template v-if="active === 'base'">
            <mt-card position-identifier="lm-option-base" :title="$tc('ld-mensura.option.detail.cardBase')">
                <sw-container columns="repeat(auto-fit, minmax(250px, 1fr))" gap="0 30px">
                    <mt-text-field v-model="group.name" :label="$tc('ld-mensura.option.detail.labelName')" :help-text="$tc('ld-mensura.option.detail.helpName')" :disabled="!canEdit || undefined" required />
                    <mt-text-field v-model="group.technicalName" :label="$tc('ld-mensura.general.labelTechnicalName')" :help-text="$tc('ld-mensura.option.detail.helpTechnicalName')" :disabled="!canEdit || undefined" required />
                    <sw-single-select v-model:value="group.type" :options="typeOptions" :label="$tc('ld-mensura.option.detail.labelType')" :help-text="$tc('ld-mensura.option.detail.helpType')" :disabled="!canEdit || undefined" />
                    <sw-single-select v-model:value="group.displayType" :options="displayOptions" :label="$tc('ld-mensura.option.detail.labelDisplayType')" :help-text="$tc('ld-mensura.option.detail.helpDisplayType')" :disabled="!canEdit || undefined" />
                    <sw-single-select v-model:value="group.scope" :options="scopeOptions" :label="$tc('ld-mensura.option.detail.labelScope')" :help-text="$tc('ld-mensura.option.detail.helpScope')" :disabled="!canEdit || undefined" />
                    <mt-number-field v-model="group.position" number-type="int" :label="$tc('ld-mensura.general.labelPosition')" :help-text="$tc('ld-mensura.option.detail.helpPosition')" :disabled="!canEdit || undefined" />
                    <sw-single-select
                        :value="group.visibleWhen || ''"
                        :options="visibleWhenOptions"
                        :label="$tc('ld-mensura.option.detail.labelVisibleWhen')"
                        :help-text="$tc('ld-mensura.option.detail.helpVisibleWhen')"
                        :disabled="!canEdit || group.type !== 'standard' || undefined"
                        @update:value="group.visibleWhen = $event || null"
                    />
                </sw-container>
                <mt-textarea v-model="group.helpText" :label="$tc('ld-mensura.option.detail.labelHelpText')" :help-text="$tc('ld-mensura.option.detail.helpHelpText')" :disabled="!canEdit || undefined" />
                <mt-textarea v-model="group.description" :label="$tc('ld-mensura.option.detail.labelDescription')" :help-text="$tc('ld-mensura.option.detail.helpDescription')" :disabled="!canEdit || undefined" />
                <mt-switch v-model="group.required" :label="$tc('ld-mensura.option.detail.labelRequired')" :help-text="$tc('ld-mensura.option.detail.helpRequired')" :disabled="!canEdit || undefined" bordered />
                <mt-switch v-model="group.showPriceHint" :label="$tc('ld-mensura.option.detail.labelShowPriceHint')" :help-text="$tc('ld-mensura.option.detail.helpShowPriceHint')" :disabled="!canEdit || undefined" bordered />
            </mt-card>
        </template>

        <template v-if="active === 'base' && group.type === 'holes'">
            <mt-card position-identifier="lm-option-holes" :title="$tc('ld-mensura.holes.card')">
                <p class="ldd-muted lm-card-intro">{{ $tc('ld-mensura.holes.introGroup') }}</p>
                <lm-hole-settings v-model:value="group.holeSettings" level="group" :disabled="!canEdit" />
            </mt-card>
        </template>

        <template v-if="active === 'values'">
            <mt-card position-identifier="lm-option-values" :title="$tc('ld-mensura.option.detail.cardValues')">
                <p class="ldd-muted lm-card-intro">{{ $tc('ld-mensura.option.detail.introValues') }}</p>
                <sw-data-grid
                    v-if="sortedValues.length"
                    :data-source="sortedValues"
                    :columns="valueColumns"
                    :show-selection="false"
                    :show-actions="true"
                    :allow-inline-edit="false"
                    plain-appearance
                >
                    <template #column-name="{ item }">
                        <a href="#" @click.prevent="editValue = item">{{ item.translated?.name || item.name || item.technicalName }}</a>
                    </template>
                    <template #column-detail="{ item }">
                        <span v-if="group.type === 'holes'" class="lm-holes__detail">
                            <template v-if="item.holePattern">
                                <lm-hole-pattern class="lm-hole-pattern--small" :pattern="item.holePattern" />
                                <span>{{ holeDetail(item) }}</span>
                            </template>
                            <ldd-status v-else state="warn" :label="$tc('ld-mensura.holes.legacyChip')" />
                        </span>
                        <template v-else>
                            <span v-if="item.color || item.colorCode" class="lm-swatch-chip" :title="item.color || ''">
                                <span class="lm-swatch-chip__dot" :class="{ 'is--empty': !swatchColor(item) }" :style="{ background: swatchColor(item) || undefined }" />
                                <span>{{ item.colorCode || item.color }}</span>
                            </span>
                            <span class="ldd-muted">{{ valueDetail(item) }}</span>
                        </template>
                        <ldd-chip v-if="group.type === 'standard' && item.input" color="neutral" icon="regular-keyboard" :label="inputChip(item)" :title="$tc('ld-mensura.optionInput.chipTitle')" />
                        <ldd-chip v-if="minFormatChip(item)" color="c3" icon="regular-crop" :label="minFormatChip(item)" :title="$tc('ld-mensura.minFormat.chipTitle')" />
                    </template>
                    <template #column-optionSet="{ item }">
                        <span>{{ setName(item.optionSetId) }}</span>
                    </template>
                    <template #actions="{ item }">
                        <sw-context-menu-item @click="editValue = item">{{ $tc('global.default.edit') }}</sw-context-menu-item>
                        <sw-context-menu-item variant="danger" :disabled="!canEdit || undefined" @click="deleteValue = item">{{ $tc('global.default.delete') }}</sw-context-menu-item>
                    </template>
                </sw-data-grid>
                <sw-empty-state v-else :title="$tc('ld-mensura.option.detail.emptyValuesTitle')" :subline="$tc('ld-mensura.option.detail.emptyValuesSubline')" icon="regular-sliders-v" :absolute="false" />
                <mt-button size="small" variant="secondary" :disabled="!canEdit || undefined" @click="addValue">
                    <mt-icon name="regular-plus-circle" size="14px" />
                    {{ $tc('ld-mensura.option.detail.buttonAddValue') }}
                </mt-button>
            </mt-card>
        </template>

        <template v-if="active === 'logistics' && showLogistics">
            <mt-card position-identifier="lm-option-logistics-value" :title="$tc('ld-mensura.logistics.cardValue')">
                <p class="ldd-muted lm-card-intro">{{ $tc('ld-mensura.logistics.introValue') }}</p>
                <sw-single-select
                    v-model:value="logisticsValueId"
                    :options="valueOptions"
                    :label="$tc('ld-mensura.logistics.labelValueChoice')"
                    :help-text="$tc('ld-mensura.logistics.helpValueChoice')"
                />
            </mt-card>
            <lm-logistics-card
                v-if="logisticsValue"
                :target="{ optionValueId: logisticsValue.id }"
                :sample="logisticsSample"
                :option-info="{ groupType: group.type, showPriceHint: group.showPriceHint !== false }"
                :keys="{ valueKey: logisticsValue.technicalName }"
            />
        </template>

        <lm-value-modal v-if="editValue" :value="editValue" :group-type="group.type" :display-type="group.displayType" :disabled="!canEdit" @close="editValue = null" />

        <sw-modal v-if="deleteValue" :title="$tc('global.default.warning')" variant="small" @modal-close="deleteValue = null">
            <p>{{ $tc('ld-mensura.option.detail.confirmDeleteValue', { name: deleteValue.translated?.name || deleteValue.name || deleteValue.technicalName }) }}</p>
            <template #modal-footer>
                <mt-button size="small" variant="secondary" @click="deleteValue = null">{{ $tc('global.default.cancel') }}</mt-button>
                <mt-button size="small" variant="critical" @click="removeValue(deleteValue); deleteValue = null">{{ $tc('global.default.delete') }}</mt-button>
            </template>
        </sw-modal>
    </template>
</lm-detail-page>`,

    inject: ['repositoryFactory', 'acl'],

    mixins: [Mixin.getByName('notification'), Mixin.getByName('discard-detail-page-changes')('group')],

    shortcuts: { 'SYSTEMKEY+S': 'onSave', ESCAPE: 'onCancel' },

    props: {
        groupId: { type: String, required: false, default: null },
    },

    data() {
        return { group: null, isLoading: false, isSaveSuccessful: false, activeTab: 'base', editValue: null, deleteValue: null, sets: [], logisticsValueId: null };
    },

    metaInfo() {
        return { title: this.$createTitle(this.title) };
    },

    computed: {
        repository() {
            return this.repositoryFactory.create('ld_mensura_option_group');
        },

        valueRepository() {
            return this.repositoryFactory.create('ld_mensura_option_value');
        },

        title() {
            if (this.groupId && this.group === null) {
                return this.$tc('ld-mensura.areas.option.title');
            }

            return this.group?.translated?.name || this.group?.name || this.$tc('ld-mensura.option.detail.newTitle');
        },

        canEdit() {
            return this.acl.can(this.groupId ? 'ld_mensura.editor' : 'ld_mensura.creator');
        },

        tabs() {
            return [
                { name: 'base', label: this.$tc('ld-mensura.option.detail.tabBase'), icon: 'regular-file-text' },
                {
                    name: 'values',
                    label: this.$tc('ld-mensura.option.detail.tabValues'),
                    icon: 'regular-list',
                    count: this.group?.values?.length ?? 0,
                    warn: (this.group?.values?.length ?? 0) === 0,
                    warnText: this.$tc('ld-mensura.option.detail.emptyValuesTitle'),
                },
                ...(this.showLogistics ? [{ name: 'logistics', label: this.$tc('ld-mensura.logistics.tab'), icon: 'regular-truck' }] : []),
            ];
        },

        /** Logistikanteil (KONZEPT 3d.6): nur mit eigenem Recht, nur für gespeicherte Werte. */
        showLogistics() {
            return !!this.groupId && this.group?.type !== 'format' && this.acl.can('ld_mensura.logistics');
        },

        valueOptions() {
            return this.sortedValues
                .filter((value) => !value.isNew?.())
                .map((value) => ({ value: value.id, label: value.translated?.name || value.name || value.technicalName }));
        },

        logisticsValue() {
            return this.sortedValues.find((value) => value.id === this.logisticsValueId) ?? null;
        },

        /** Beispielkonfiguration der Vorschau mit diesem Wert (Lieferzeit oder Option). */
        logisticsSample() {
            if (!this.logisticsValue) {
                return {};
            }
            if (this.group.type === 'delivery') {
                return { deliveryValue: this.logisticsValue.technicalName };
            }

            return { options: { [this.group.technicalName]: this.logisticsValue.technicalName } };
        },


        typeOptions() {
            return TYPES.map((value) => ({ value, label: this.$tc(`ld-mensura.option.types.${value}`) }));
        },

        scopeOptions() {
            return SCOPES.map((value) => ({ value, label: this.$tc(`ld-mensura.option.scopes.${value}`) }));
        },

        displayOptions() {
            return DISPLAY_TYPES.map((value) => ({ value, label: this.$tc(`ld-mensura.option.displayTypes.${value}`) }));
        },

        visibleWhenOptions() {
            return ['', 'oversize'].map((value) => ({ value, label: this.$tc(`ld-mensura.option.detail.visibleWhen_${value || 'always'}`) }));
        },

        sortedValues() {
            return [...(this.group?.values ?? [])].sort((a, b) => (a.position ?? 0) - (b.position ?? 0));
        },

        valueColumns() {
            return [
                { property: 'name', label: this.$tc('ld-mensura.option.value.labelName'), primary: true },
                { property: 'technicalName', label: this.$tc('ld-mensura.general.labelTechnicalName') },
                { property: 'detail', label: this.$tc('ld-mensura.option.detail.columnDetail') },
                { property: 'optionSet', label: this.$tc('ld-mensura.material.detail.labelOptionSet') },
                { property: 'position', label: this.$tc('ld-mensura.general.labelPosition'), align: 'right' },
            ];
        },
    },

    watch: {
        groupId() {
            this.createdComponent();
        },
    },

    created() {
        this.createdComponent();
        this.loadSets();
    },

    methods: {
        createdComponent() {
            this.activeTab = 'base';
            if (this.groupId) {
                this.load();
                return;
            }
            this.group = this.repository.create();
            Object.assign(this.group, { type: 'standard', scope: 'position', displayType: 'select', required: true, showPriceHint: true, position: 0 });
        },

        async load() {
            this.isLoading = true;
            try {
                const criteria = new Criteria(1, 1);
                criteria.addAssociation('values');
                criteria.addAssociation('setGroups.optionSet');
                this.group = await this.repository.get(this.groupId, Shopware.Context.api, criteria);
            } catch {
                this.createNotificationError({ message: this.$tc('global.notification.notificationLoadingDataErrorMessage') });
            } finally {
                this.isLoading = false;
            }
        },

        async loadSets() {
            const result = await this.repositoryFactory.create('ld_mensura_option_set').search(new Criteria(1, 500));
            this.sets = [...result];
        },

        setName(id) {
            return this.sets.find((set) => set.id === id)?.name ?? '–';
        },

        valueDetail(item) {
            if (this.group.type === 'delivery') {
                return item.deliveryDays !== null && item.deliveryDays !== undefined
                    ? this.$tc('ld-mensura.option.detail.days', { days: item.deliveryDays }, item.deliveryDays) : '–';
            }
            if (this.group.type === 'format') {
                return item.width && item.height ? `${item.width} × ${item.height} mm` : '–';
            }

            return item.code || '';
        },

        /** Bohrungen (I8): „4 Ecken · 4 je Stk“; bei gleichmäßig/Bohrkontur gibt der Kunde bzw. die Datei die Anzahl an */
        holeDetail(item) {
            const pattern = this.$tc(`ld-mensura.holes.patterns.${item.holePattern}`);
            if (item.holePattern === 'none') {
                return pattern;
            }
            const fixed = HOLE_FIXED_COUNT[item.holePattern];
            const count = fixed !== undefined
                ? this.$tc('ld-mensura.holes.perPiece', { count: item.holeCount || fixed })
                : this.$tc(item.holePattern === 'contour' ? 'ld-mensura.holes.countFromFileOrCustomer' : 'ld-mensura.holes.countByCustomer');

            return `${pattern} · ${count}`;
        },

        swatchColor(item) {
            return item.color && colorViolation(item.color) === null ? item.color : null;
        },

        /** Chip „Eingabe: Farbnummer · Pflicht“ */
        inputChip(item) {
            const label = item.translated?.inputLabel || item.inputLabel || '';
            const parts = [label, item.input?.required ? this.$tc('ld-mensura.optionInput.chipRequired') : ''].filter(Boolean);

            return parts.length
                ? this.$tc('ld-mensura.optionInput.chipWith', 0, { text: parts.join(' · ') })
                : this.$tc('ld-mensura.optionInput.chip');
        },

        /**
         * Fehler an Farbfeld und freier Eingabe (wie OptionInputValidator im Kern): erster Fehler mit Wert, sonst null.
         * Die Beschriftung ist im Arbeitsplatz Pflicht (Vertrag: label), der Kern fiele sonst auf den Namen des Werts zurück.
         */
        valueProblem() {
            const values = this.sortedValues;
            for (let i = 0; i < values.length; i += 1) {
                const value = values[i];
                // „D4202C“ oder „#fff“ wie beim Verlassen des Felds vereinheitlichen
                if (value.color) {
                    value.color = normalizeColor(value.color);
                }
                const name = value.translated?.name || value.name || value.technicalName || '';
                const violation = colorViolation(value.color) ?? settingsViolation(value.input ?? null);
                if (violation) {
                    return { value, message: this.$tc('ld-mensura.optionInput.errors.onSave', 0, { name, error: this.$tc(`ld-mensura.optionInput.errors.${violation.key}`, 0, violation.params) }) };
                }
                const label = value.inputLabel ?? value.translated?.inputLabel ?? '';
                if (this.group.type === 'standard' && value.input && String(label).trim() === '') {
                    return { value, message: this.$tc('ld-mensura.optionInput.errors.onSave', 0, { name, error: this.$tc('ld-mensura.optionInput.errors.label') }) };
                }
            }

            return null;
        },

        /** Chip „ab 100 × 100“ (Vertrag minFormat) */
        minFormatChip(item) {
            return minFormatText(minFormatOf(item.minFormat), (...args) => this.$tc(...args));
        },

        /**
         * Hinweis wie der Import-Probelauf: Mindestformat eines Werts über dem größten Format einer Kalkulation bzw. eines
         * Materials, in dem der Wert angeboten wird (Zuordnungen aus der Datenbank, Werte wie gerade gespeichert).
         */
        async minFormatWarnings() {
            const values = [...(this.group.values ?? [])];
            if (!values.length) {
                return [];
            }
            const criteria = new Criteria(1, 500);
            criteria.addFilter(Criteria.equalsAny('optionValueId', values.map((value) => value.id)));
            criteria.addAssociation('calculation.materials');
            criteria.addAssociation('material');
            const assignments = [...(await this.repositoryFactory.create('ld_mensura_calculation_option_value').search(criteria))];
            const calculations = new Map(assignments.filter((row) => row.calculation).map((row) => [row.calculationId, row.calculation]));
            const materials = new Map();
            calculations.forEach((calculation) => [...(calculation.materials ?? [])].forEach((material) => materials.set(material.id, material)));
            assignments.filter((row) => row.material).forEach((row) => materials.set(row.materialId, row.material));
            const found = unreachableMinFormats({
                assignments,
                calculation: (id) => {
                    const calculation = calculations.get(id);

                    return calculation ? { ...calculation, materialIds: [...(calculation.materials ?? [])].map((material) => material.id) } : null;
                },
                material: (id) => materials.get(id) ?? null,
                value: (id) => values.find((value) => value.id === id) ?? null,
            });
            const label = (entity) => entity?.translated?.name || entity?.name || entity?.technicalName || '';
            const items = [...new Set(found.map((entry) => this.$tc('ld-mensura.minFormat.warnItem', 0, {
                value: [
                    label(values.find((value) => value.id === entry.assignment.optionValueId)),
                    label(calculations.get(entry.assignment.calculationId)),
                    entry.materialId ? label(materials.get(entry.materialId)) : null,
                ].filter(Boolean).join(' · '),
                limit: minFormatText(entry.min, (...args) => this.$tc(...args)),
                width: entry.maxWidth,
                height: entry.maxHeight,
            })))];

            return items.length ? [this.$tc('ld-mensura.minFormat.warnUnreachable', 0, { items: items.join('; ') })] : [];
        },

        addValue() {
            const value = this.valueRepository.create();
            const max = Math.max(0, ...this.sortedValues.map((entry) => entry.position ?? 0));
            Object.assign(value, { optionGroupId: this.group.id, position: max + 1, widthAdd: 0, heightAdd: 0, widthFactor: 1, heightFactor: 1 });
            this.group.values.add(value);
            this.editValue = value;
        },

        removeValue(item) {
            this.group.values.remove(item.id);
        },

        warnings() {
            const warnings = [];
            if ((this.group.values?.length ?? 0) === 0) {
                warnings.push(this.$tc('ld-mensura.option.warnings.noValues'));
            }
            if (this.group.type === 'delivery' && [...(this.group.values ?? [])].some((value) => value.deliveryDays === null || value.deliveryDays === undefined)) {
                warnings.push(this.$tc('ld-mensura.option.warnings.noDays'));
            }
            if (this.group.type === 'format' && [...(this.group.values ?? [])].some((value) => !value.width || !value.height)) {
                warnings.push(this.$tc('ld-mensura.option.warnings.noFormat'));
            }
            if (this.group.displayType === 'swatches' && [...(this.group.values ?? [])].some((value) => !value.color && !value.input)) {
                warnings.push(this.$tc('ld-mensura.optionInput.warnNoColor'));
            }

            return warnings;
        },

        async onSave() {
            if (!this.canEdit) {
                return;
            }
            const problem = this.valueProblem();
            if (problem) {
                this.createNotificationError({ message: problem.message });
                this.activeTab = 'values';
                this.editValue = problem.value;
                return;
            }
            this.isLoading = true;
            ensureTechnicalName(this.group);
            try {
                await this.repository.save(this.group, Shopware.Context.api);
                this.isSaveSuccessful = true;
                const minFormat = await this.minFormatWarnings().catch(() => []);
                [...this.warnings(), ...minFormat].forEach((message) => this.createNotificationWarning({ message }));
                if (!this.groupId) {
                    this.$router.push({ name: 'ld.mensura.optionDetail', params: { id: this.group.id } });
                    return;
                }
                await this.load();
            } catch (exception) {
                this.createNotificationError({ message: saveErrorMessage(this, exception) });
            } finally {
                this.isLoading = false;
            }
        },

        onCancel() {
            this.$router.push({ name: 'ld.mensura.option' });
        },
    },
};
