import template from './lm-calculation-detail.html.twig';
import { marginInfo, ruleOf, loadMarginSettings, AMOUNT_COMPONENTS, GLOBAL_MARGINS } from '../../service/margin';
import { formatNumber } from '../../../../ld-admin-design/format';
import { calculationPrices, redLabels } from '../../service/price-list';
import { ensureTechnicalName } from '../../service/technical-name';
import saveErrorMessage from '../../service/save-error';
import { effectiveMinFormat, minFormatOf, minFormatText, unreachableMinFormats } from '../../service/min-format';

const { Mixin } = Shopware;
const { Criteria } = Shopware.Data;

/** Vorlagen für „Neue Kalkulation“ (KONZEPT 3a Punkt 3) – füllen nur Felder vor, Preise trägt man selbst ein. */
const TEMPLATES = [
    {
        name: 'board', icon: 'regular-layer-group',
        values: {
            unit: 'area', formatMode: 'free', widthMin: 100, widthMax: 1500, heightMin: 100, heightMax: 3000, allowRotation: true,
            motifMode: 'multiply', tierScope: 'total', bestPriceMode: 'hint', areaScope: 'total', minArea: null, areaRounding: null,
            priceComponents: [{ type: 'per_piece', purchase: null, sale: 0.5 }], minimumPriceSale: 12.5, tierBasis: 'none', tiers: null,
            quantitySteps: [1, 2, 5, 10, 25, 50, 100],
        },
    },
    {
        name: 'banner', icon: 'regular-crop',
        values: {
            unit: 'area', formatMode: 'free', widthMin: 100, widthMax: 5000, heightMin: 100, heightMax: 50000, allowRotation: true,
            motifMode: 'multiply', tierScope: 'total', bestPriceMode: 'hint', areaScope: 'total', minArea: null, areaRounding: null,
            priceComponents: null, minimumPriceSale: 7.0, tierBasis: 'none',
            tiers: { sale: { basis: 'total_area', steps: [{ from: 10, discount: 5 }, { from: 25, discount: 9 }, { from: 50, discount: 15 }] }, purchase: { basis: 'none', steps: [] } },
            quantitySteps: [1, 2, 5, 10, 25, 50],
        },
    },
    {
        name: 'label', icon: 'regular-products',
        values: {
            unit: 'area', formatMode: 'free', widthMin: 10, widthMax: 500, heightMin: 10, heightMax: 500, allowRotation: true,
            motifMode: 'split', tierScope: 'total', bestPriceMode: 'apply', areaScope: 'total', minArea: null, areaRounding: null,
            priceComponents: null, minimumPriceSale: 11.45, tierBasis: 'none',
            tiers: { sale: { basis: 'total_area', steps: [{ from: 1, discount: 40 }, { from: 10, discount: 80 }] }, purchase: { basis: 'none', steps: [] } },
            quantitySteps: [250, 500, 1000, 2500, 5000],
        },
    },
    {
        name: 'flyer', icon: 'regular-file-text',
        values: {
            unit: 'piece', formatMode: 'fixed', widthMin: 50, widthMax: 420, heightMin: 50, heightMax: 594, allowRotation: true,
            motifMode: 'multiply', tierScope: 'total', bestPriceMode: 'hint', areaScope: 'total', minArea: null, areaRounding: null,
            priceComponents: null, minimumPriceSale: null, tierBasis: 'none', tiers: null,
            quantitySteps: [100, 250, 500, 1000, 2500, 5000],
        },
    },
];

/**
 * Kalkulation (KONZEPT 3.1, 3.3, 3.5): Grunddaten, Format und Fläche, Preise und VK-Regel, Materialien, Optionspreise je
 * Wert (+ je Material), Kundengruppen, Preistabellen, Testrechner. Warnungen beim Speichern (KONZEPT 3a Punkt 5).
 */
export default {
    template,

    inject: ['repositoryFactory', 'acl', 'systemConfigApiService'],

    mixins: [Mixin.getByName('notification'), Mixin.getByName('discard-detail-page-changes')('calculation')],

    shortcuts: { 'SYSTEMKEY+S': 'onSave', ESCAPE: 'onCancel' },

    props: {
        calculationId: { type: String, required: false, default: null },
    },

    data() {
        return {
            calculation: null,
            groups: null,
            isLoading: false,
            isSaveSuccessful: false,
            activeTab: 'base',
            editRow: null,
            chosenTemplate: null,
            testKey: 0,
            units: ['area', 'piece', 'length', 'weight', 'volume'],
            formatModes: ['free', 'fixed', 'both', 'none'],
            motifModes: ['multiply', 'split'],
            tierScopes: ['total', 'per_motif'],
            bestPriceModes: ['none', 'hint', 'apply'],
            areaScopes: ['total', 'piece'],
            saleRules: ['margin', 'markup', 'factor', 'free'],
            templates: TEMPLATES,
            /** Plugin-Einstellungen Mindest-/Zielmarge und Untergrenze (KONZEPT 3.5a) */
            marginSettings: { ...GLOBAL_MARGINS },
            suggestOpen: false,
        };
    },

    metaInfo() {
        return { title: this.$createTitle(this.title) };
    },

    computed: {
        repository() {
            return this.repositoryFactory.create('ld_mensura_calculation');
        },

        title() {
            if (this.calculationId && this.calculation === null) {
                return this.$tc('ld-mensura.areas.calculation.title');
            }

            return this.calculation?.name || this.$tc('ld-mensura.calculation.detail.newTitle');
        },

        canEdit() {
            return this.acl.can(this.calculationId ? 'ld_mensura.editor' : 'ld_mensura.creator');
        },

        showPurchase() {
            return this.acl.can('ld_mensura.purchase');
        },

        /** Kundengruppen (KONZEPT 3b): sehen mit ld_mensura.viewer (T20-1), bearbeiten nur mit customer_groups */
        canSeeCustomerGroups() {
            return this.acl.can('ld_mensura.viewer') || this.acl.can('ld_mensura.setup_view');
        },

        canEditCustomerGroups() {
            return this.canEdit && this.acl.can('ld_mensura.customer_groups');
        },

        /** Logistikanteil (KONZEPT 3d.6): nur mit eigenem Recht, erst nach dem ersten Speichern. */
        showLogistics() {
            return !!this.calculationId && this.acl.can('ld_mensura.logistics');
        },

        /** VK-Regel und Schwellen: Kalkulation vor Plugin-Einstellung (leer = global) */
        rule() {
            return ruleOf(this.calculation, this.marginSettings);
        },

        status() {
            if (!this.calculation) {
                return null;
            }
            if (!this.calculation.active) {
                return { state: 'off', label: this.$tc('ldd-design.states.off') };
            }
            if (!this.calculation.materials || this.calculation.materials.length === 0) {
                return { state: 'warn', label: this.$tc('ld-mensura.calculation.list.filterNoMaterial') };
            }

            return { state: 'ok', label: this.$tc('ldd-design.states.ok') };
        },

        materialList() {
            return [...(this.calculation?.materials ?? [])];
        },

        sortedGroups() {
            return [...(this.groups ?? [])].sort((a, b) => (a.position ?? 0) - (b.position ?? 0));
        },

        offeredCount() {
            return [...(this.calculation?.optionValues ?? [])].filter((row) => row.materialId === null && row.active !== false).length;
        },

        missingDefaults() {
            return this.sortedGroups.filter((group) => {
                const rows = this.sortedValues(group).map((value) => this.generalRow(value)).filter(Boolean);
                return group.required && rows.length > 0 && !rows.some((row) => row.isDefault);
            });
        },

        tabs() {
            const noMaterial = !this.calculation?.materials || this.calculation.materials.length === 0;

            return [
                { name: 'base', label: this.$tc('ld-mensura.calculation.detail.tabBase'), icon: 'regular-file-text' },
                { name: 'format', label: this.$tc('ld-mensura.calculation.detail.tabFormat'), icon: 'regular-crop' },
                { name: 'prices', label: this.$tc('ld-mensura.calculation.detail.tabPrices'), icon: 'regular-euro' },
                { name: 'materials', label: this.$tc('ld-mensura.areas.material.title'), icon: 'regular-layer-group', count: this.calculation?.materials?.length ?? 0, warn: noMaterial, warnText: this.$tc('ld-mensura.calculation.list.filterNoMaterial') },
                { name: 'options', label: this.$tc('ld-mensura.areas.option.title'), icon: 'regular-sliders-v', count: this.offeredCount, warn: this.missingDefaults.length > 0, warnText: this.$tc('ld-mensura.calculation.warnings.noDefault', { groups: this.missingDefaults.map((group) => group.translated?.name).join(', ') }) },
                // Kundengruppen-Aufschläge: sehen mit viewer, bearbeiten mit ld_mensura.customer_groups (KONZEPT 3b, T20-1)
                ...(this.canSeeCustomerGroups ? [{ name: 'customerGroups', label: this.$tc('ld-mensura.calculation.detail.tabCustomerGroups'), icon: 'regular-users', count: this.calculation?.customerGroups?.length ?? 0 }] : []),
                { name: 'priceTables', label: this.$tc('ld-mensura.calculation.detail.tabPriceTables'), icon: 'regular-list', count: this.calculation?.priceTables?.length ?? 0 },
                ...(this.showLogistics ? [{ name: 'logistics', label: this.$tc('ld-mensura.logistics.tab'), icon: 'regular-truck' }] : []),
                { name: 'test', label: this.$tc('ld-mensura.calculation.detail.tabTest'), icon: 'regular-play' },
            ];
        },

    },

    watch: {
        calculationId() {
            this.createdComponent();
        },

        activeTab(tab) {
            if (tab === 'test') {
                this.testKey += 1;
            }
        },
    },

    created() {
        this.createdComponent();
        this.loadGroups();
        loadMarginSettings(this.systemConfigApiService).then((settings) => { this.marginSettings = settings; });
    },

    methods: {
        createdComponent() {
            this.activeTab = 'base';
            this.chosenTemplate = null;
            if (this.calculationId) {
                this.load();
                return;
            }
            this.calculation = this.repository.create();
            Object.assign(this.calculation, {
                // Mindest-/Zielmarge leer = Shop-Vorgabe (KONZEPT 3.5a)
                active: true, saleRule: 'margin', saleRuleValue: 25, marginMin: null, marginMax: null,
                ...TEMPLATES[0].values,
            });
        },

        async load() {
            this.isLoading = true;
            try {
                const criteria = new Criteria(1, 1);
                criteria.addAssociation('materials');
                criteria.addAssociation('optionValues');
                criteria.addAssociation('customerGroups');
                criteria.addAssociation('customerGroupTiers');
                criteria.addAssociation('priceTables.rows');
                criteria.getAssociation('optionValues').setLimit(500);
                this.calculation = await this.repository.get(this.calculationId, Shopware.Context.api, criteria);
            } catch {
                this.createNotificationError({ message: this.$tc('global.notification.notificationLoadingDataErrorMessage') });
            } finally {
                this.isLoading = false;
            }
        },

        async loadGroups() {
            const criteria = new Criteria(1, 500);
            criteria.addAssociation('values');
            criteria.getAssociation('values').setLimit(500);
            this.groups = [...(await this.repositoryFactory.create('ld_mensura_option_group').search(criteria))];
        },

        options(key, list, base = 'ld-mensura.calculation.') {
            return list.map((value) => ({ value, label: this.$tc(`${base}${key}.${value}`) }));
        },

        applyTemplate(template) {
            this.chosenTemplate = template.name;
            Object.assign(this.calculation, JSON.parse(JSON.stringify(template.values)));
        },

        setQuantitySteps(list) {
            const steps = [...new Set(list.map((entry) => parseInt(entry, 10)).filter((entry) => entry > 0))].sort((a, b) => a - b);
            this.calculation.quantitySteps = steps.length ? steps : null;
        },

        sortedValues(group) {
            return [...(group.values ?? [])].sort((a, b) => (a.position ?? 0) - (b.position ?? 0));
        },

        generalRow(value) {
            return [...(this.calculation?.optionValues ?? [])].find((row) => row.optionValueId === value.id && row.materialId === null) ?? null;
        },

        materialRows(value) {
            return [...(this.calculation?.optionValues ?? [])].filter((row) => row.optionValueId === value.id && row.materialId !== null);
        },

        isOffered(value) {
            const row = this.generalRow(value);
            return (row !== null && row.active !== false) || this.materialRows(value).length > 0;
        },

        /** Zuordnung vorhanden, aber abgeschaltet (z. B. alter Wert „bohrung: ja“ aus dem Import): sichtbar, aber grau */
        isInactive(row) {
            return !!row && row.active === false;
        },

        createRow(value, materialId = null) {
            const row = this.repositoryFactory.create('ld_mensura_calculation_option_value').create();
            Object.assign(row, {
                calculationId: this.calculation.id,
                optionValueId: value.id,
                materialId,
                active: true,
                isDefault: false,
                position: value.position ?? 0,
                priceComponents: null,
                tiers: null,
                conditions: null,
            });
            this.calculation.optionValues.add(row);

            return row;
        },

        toggleOffered(value, offered) {
            const row = this.generalRow(value);
            if (offered && !row) {
                const group = this.groups.find((entry) => entry.id === value.optionGroupId);
                const created = this.createRow(value);
                // erster Wert einer Gruppe wird Standardwert
                created.isDefault = !this.sortedValues(group).some((entry) => this.generalRow(entry)?.isDefault && entry.id !== value.id);
            } else if (offered && row) {
                row.active = true;
            } else if (!offered) {
                [row, ...this.materialRows(value)].filter(Boolean).forEach((entry) => this.calculation.optionValues.remove(entry.id));
            }
        },

        setDefault(group, value) {
            this.sortedValues(group).forEach((entry) => {
                const row = this.generalRow(entry);
                if (row) {
                    row.isDefault = entry.id === value.id;
                }
            });
        },

        /** Vorauswahl je Gruppe (Kalkulation `preselect` {groupId: false}; fehlt = vorauswählen). */
        preselects(group) {
            return this.calculation?.preselect?.[group.id] !== false;
        },

        setPreselect(group, on) {
            const preselect = { ...(this.calculation.preselect ?? {}) };
            if (on) {
                delete preselect[group.id];
            } else {
                preselect[group.id] = false;
            }
            this.calculation.preselect = Object.keys(preselect).length ? preselect : null;
        },

        addMaterialRow(value) {
            const used = this.materialRows(value).map((row) => row.materialId);
            const material = this.materialList.find((entry) => !used.includes(entry.id));
            if (!material) {
                this.createNotificationInfo({ message: this.$tc('ld-mensura.calculation.options.allMaterialsUsed') });
                return;
            }
            const row = this.createRow(value, material.id);
            row.priceComponents = this.generalRow(value)?.priceComponents ? JSON.parse(JSON.stringify(this.generalRow(value).priceComponents)) : null;
            this.openRow(row, value);
        },

        openRow(row, value) {
            this.editRow = { row, name: value.translated?.name || value.technicalName, minFormat: value.minFormat ?? null };
        },

        materialName(id) {
            const material = this.materialList.find((entry) => entry.id === id);
            return material ? material.translated?.name || material.technicalName : id;
        },

        materialMargin(material) {
            return marginInfo(material.pricePurchase, material.priceSale, this.rule);
        },

        /** Ampel eines Optionspreises (KONZEPT 3.5a): schlechteste Marge der Beträge, null ohne EK */
        rowMargin(row) {
            const order = { err: 0, warn: 1, ok: 2 };
            const infos = (Array.isArray(row?.priceComponents) ? row.priceComponents : [])
                .filter((component) => AMOUNT_COMPONENTS.includes(component.type))
                .map((component) => marginInfo(component.purchase, component.sale, this.rule))
                .filter(Boolean)
                .sort((a, b) => order[a.state] - order[b.state] || a.margin - b.margin);
            if (!infos.length) {
                return null;
            }

            return { state: infos[0].state, label: `${this.fmt(infos[0].margin, 1)} %` };
        },

        /** Chip „ab 100 × 100“ (Vertrag minFormat): Grenze der Zeile, sonst die des Werts */
        rowMinFormat(row, value) {
            return minFormatText(row ? effectiveMinFormat(row, value) : minFormatOf(value?.minFormat), (...args) => this.$tc(...args));
        },

        valueById(id) {
            return (this.groups ?? []).flatMap((group) => [...(group.values ?? [])]).find((entry) => entry.id === id) ?? null;
        },

        /** Hinweis wie der Import-Probelauf: Mindestformat über dem größten Format der Kalkulation bzw. des Materials */
        unreachableMinFormatItems() {
            const calculation = this.calculation;
            const found = unreachableMinFormats({
                assignments: [...(calculation.optionValues ?? [])],
                calculation: () => ({
                    widthMax: calculation.widthMax,
                    heightMax: calculation.heightMax,
                    allowRotation: calculation.allowRotation,
                    materialIds: this.materialList.map((material) => material.id),
                }),
                material: (id) => this.materialList.find((material) => material.id === id) ?? null,
                value: (id) => this.valueById(id),
            });

            return [...new Set(found.map((entry) => this.$tc('ld-mensura.minFormat.warnItem', 0, {
                value: `${this.valueName(entry.assignment.optionValueId)}${entry.materialId ? ` · ${this.materialName(entry.materialId)}` : ''}`,
                limit: minFormatText(entry.min, (...args) => this.$tc(...args)),
                width: entry.maxWidth,
                height: entry.maxHeight,
            })))];
        },

        valueName(id) {
            const value = (this.groups ?? []).flatMap((group) => [...(group.values ?? [])]).find((entry) => entry.id === id);

            return value ? value.translated?.name || value.technicalName : id;
        },

        /** Preise der Kalkulation für Sammelfunktion und Speicher-Warnung (service/price-list.js) */
        suggestionPrices() {
            return calculationPrices(this.calculation, (id) => this.valueName(id), (id) => this.materialName(id), (...args) => this.$tc(...args));
        },

        onSuggestApplied(count) {
            if (count) {
                this.createNotificationInfo({ message: this.$tc('ld-mensura.margin.suggestApplied', count, { count }) });
            }
        },

        /** Kurzfassung der Preisanteile wie im Shop („+ 9,00 €/m²“), EK in Klammern mit Recht. */
        priceSummary(row) {
            if (!row) {
                return '';
            }
            const components = Array.isArray(row.priceComponents) ? row.priceComponents : [];
            if (!components.length) {
                return this.$tc('ld-mensura.calculation.options.noSurcharge');
            }

            return components.map((component) => {
                const unit = this.$tc(`ld-mensura.components.types.${component.type}`);
                const sale = component.sale === null || component.sale === undefined ? '–' : formatNumber(component.sale, { digits: 2 });
                const purchase = this.showPurchase && component.purchase !== null && component.purchase !== undefined ? ` (EK ${formatNumber(component.purchase, { digits: 2 })})` : '';

                return `${sale} ${unit}${purchase}`;
            }).join(' + ');
        },

        addCustomerGroupRule() {
            const rule = this.repositoryFactory.create('ld_mensura_customer_group_rule').create();
            Object.assign(rule, { calculationId: this.calculation.id, customerGroupId: null, surchargePercent: 10, minimumPriceSale: null });
            this.calculation.customerGroups.add(rule);
        },

        warnings() {
            const warnings = [];
            if (!this.calculation.materials || this.calculation.materials.length === 0) {
                warnings.push(this.$tc('ld-mensura.calculation.warnings.noMaterial'));
            }
            if (this.missingDefaults.length) {
                warnings.push(this.$tc('ld-mensura.calculation.warnings.noDefault', { groups: this.missingDefaults.map((group) => group.translated?.name).join(', ') }));
            }
            if (this.showPurchase) {
                // Margen-Ampel rot (KONZEPT 3.5a): warnen, Speichern bleibt möglich
                const tc = (...args) => this.$tc(...args);
                const owners = [
                    { owner: this.calculation, basePurchase: null, baseSale: null, label: `${tc('ld-mensura.material.detail.cardTiers')}: ` },
                    ...[...(this.calculation.optionValues ?? [])].map((row) => ({
                        owner: row, basePurchase: null, baseSale: null,
                        label: `${this.valueName(row.optionValueId)}${row.materialId ? ` · ${this.materialName(row.materialId)}` : ''}: `,
                    })),
                ];
                const red = redLabels(this.suggestionPrices(), owners, this.rule, marginInfo, tc);
                this.materialList.filter((material) => this.materialMargin(material)?.state === 'err')
                    .forEach((material) => red.push(material.translated?.name || material.technicalName));
                if (red.length) {
                    warnings.push(this.$tc('ld-mensura.margin.warnRed', 0, { min: this.fmt(this.rule.marginMin, 0), prices: red.join(', ') }));
                }
            }
            const materialWithoutPrice = this.materialList.filter((material) => material.priceSale === null || material.priceSale === undefined);
            if (materialWithoutPrice.length && this.calculation.unit === 'area' && !(this.calculation.priceTables?.length)) {
                warnings.push(this.$tc('ld-mensura.calculation.warnings.materialNoPrice', { materials: materialWithoutPrice.map((material) => material.translated?.name).join(', ') }));
            }
            if ([...(this.calculation.priceTables ?? [])].some((table) => !table.rows || table.rows.length === 0)) {
                warnings.push(this.$tc('ld-mensura.calculation.warnings.tableNoRows'));
            }
            const unreachable = this.unreachableMinFormatItems();
            if (unreachable.length) {
                warnings.push(this.$tc('ld-mensura.minFormat.warnUnreachable', 0, { items: unreachable.join('; ') }));
            }

            return warnings;
        },

        async onSave() {
            if (!this.canEdit) {
                return;
            }
            this.isLoading = true;
            ensureTechnicalName(this.calculation);
            try {
                await this.repository.save(this.calculation, Shopware.Context.api);
                this.isSaveSuccessful = true;
                this.warnings().forEach((message) => this.createNotificationWarning({ message }));
                if (!this.calculationId) {
                    this.$router.push({ name: 'ld.mensura.calculationDetail', params: { id: this.calculation.id } });
                    return;
                }
                await this.load();
                this.testKey += 1;
            } catch (exception) {
                this.createNotificationError({ message: saveErrorMessage(this, exception) });
            } finally {
                this.isLoading = false;
            }
        },

        onCancel() {
            this.$router.push({ name: 'ld.mensura.calculation' });
        },

        fmt(value, digits = 2) {
            return formatNumber(value, { digits });
        },
    },
};
