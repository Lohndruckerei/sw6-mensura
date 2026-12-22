import template from './lm-material-detail.html.twig';
import { marginInfo, ruleOf, loadMarginSettings, GLOBAL_MARGINS } from '../../service/margin';
import { formatNumber } from '../../../../ld-admin-design/format';
import { materialPrices, redLabels } from '../../service/price-list';
import { ensureTechnicalName } from '../../service/technical-name';
import saveErrorMessage from '../../service/save-error';
import { LAYOUTS } from '../../constants';

const { Mixin } = Shopware;
const { Criteria } = Shopware.Data;
const { mapPropertyErrors } = Shopware.Component.getComponentHelper();

/**
 * Material anlegen und bearbeiten (KONZEPT 3.2): Grunddaten, Preise EK/VK mit Margenrechner, Preisanteile,
 * Staffeln, Format und Gewicht, Lieferant. Warnungen beim Speichern statt Fehlern im Shop (KONZEPT 3a Punkt 5).
 */
export default {
    template,

    inject: ['repositoryFactory', 'acl', 'systemConfigApiService'],

    mixins: [
        Mixin.getByName('placeholder'),
        Mixin.getByName('notification'),
        Mixin.getByName('discard-detail-page-changes')('material'),
    ],

    shortcuts: {
        'SYSTEMKEY+S': 'onSave',
        ESCAPE: 'onCancel',
    },

    props: {
        materialId: { type: String, required: false, default: null },
    },

    data() {
        return {
            material: null,
            isLoading: false,
            isSaveSuccessful: false,
            activeTab: 'base',
            /** Plugin-Einstellungen Mindest-/Zielmarge und Untergrenze (KONZEPT 3.5a) */
            marginSettings: { ...GLOBAL_MARGINS },
            suggestOpen: false,
        };
    },

    metaInfo() {
        return { title: this.$createTitle(this.title) };
    },

    computed: {
        materialRepository() {
            return this.repositoryFactory.create('ld_mensura_material');
        },

        title() {
            if (this.materialId && this.material === null) {
                return this.$tc('ld-mensura.areas.material.title');
            }

            return this.material?.translated?.name || this.material?.name || this.$tc('ld-mensura.material.detail.newTitle');
        },

        canEdit() {
            return this.acl.can(this.materialId ? 'ld_mensura.editor' : 'ld_mensura.creator');
        },

        showPurchase() {
            return this.acl.can('ld_mensura.purchase');
        },

        /** Logistikanteil (KONZEPT 3d.6): nur mit eigenem Recht, erst nach dem ersten Speichern. */
        showLogistics() {
            return !!this.materialId && this.acl.can('ld_mensura.logistics');
        },

        /** Gruppenstaffel (KONZEPT 2c): sehen mit ld_mensura.viewer (T20-1), bearbeiten nur mit customer_groups */
        canSeeCustomerGroups() {
            return this.acl.can('ld_mensura.viewer') || this.acl.can('ld_mensura.setup_view');
        },

        canEditCustomerGroups() {
            return this.canEdit && this.acl.can('ld_mensura.customer_groups');
        },

        /** Konfigurator-Darstellung je Material (KONZEPT 3c): geht vor Produktprofil und Plugin-Einstellung; leer = erben. */
        layoutOptions() {
            return [
                { value: '', label: this.$tc('ld-mensura.material.detail.layoutInherit') },
                ...LAYOUTS.map((value) => ({ value, label: this.$tc(`ld-mensura.profile.layouts.${value}`) })),
            ];
        },

        hasLieferLotse() {
            return Shopware.EntityDefinition.has('ld_supplier');
        },

        /**
         * LieferLotse aktiv (gleiche Prüfung wie Vectura, INTEGRATION 7.2): Dann kommt der Lieferant aus dem LieferLotse,
         * `supplierId`/`supplierCodes` werden ausgeblendet, bleiben aber gespeichert.
         */
        lieferLotseActive() {
            return (Shopware.Context.app.config.bundles ?? {}).LdLieferLotse !== undefined;
        },

        /** Versandklasse der ersten zugeordneten Kalkulation, falls am Material keine gesetzt ist („erbt: Platte (von …)“). */
        inheritedShippingClass() {
            const calculation = this.material?.calculations?.first?.();
            if (!calculation?.shippingClass) {
                return null;
            }

            return {
                value: calculation.shippingClass,
                source: this.$tc('ld-mensura.shippingClass.fromCalculation', 0, { name: calculation.translated?.name || calculation.name || '' }),
            };
        },

        /** VK-Regel der ersten zugeordneten Kalkulation (Material kann in mehreren stehen). */
        rule() {
            return ruleOf(this.material?.calculations?.first?.() ?? null, this.marginSettings);
        },

        ruleLabel() {
            const calculation = this.material?.calculations?.first?.();
            if (!calculation) {
                return this.$tc('ld-mensura.material.detail.ruleDefault');
            }

            return `${calculation.name}: ${this.$tc(`ld-mensura.saleRule.${this.rule.saleRule}`)} ${this.rule.saleRuleValue ?? ''} · ${this.$tc('ld-mensura.margin.thresholds', 0, { min: formatNumber(this.rule.marginMin, { digits: 0 }), target: formatNumber(this.rule.marginMax, { digits: 0 }) })}`;
        },

        margin() {
            return marginInfo(this.material?.pricePurchase, this.material?.priceSale, this.rule);
        },

        status() {
            if (!this.material?.active) {
                return { state: 'off', label: this.$tc('ldd-design.states.off') };
            }
            if (this.material.priceSale === null || this.material.priceSale === undefined) {
                return { state: 'warn', label: this.$tc('ld-mensura.material.state.noPrice') };
            }

            return { state: 'ok', label: this.$tc('ldd-design.states.ok') };
        },

        tabItems() {
            return [
                { name: 'base', label: this.$tc('ld-mensura.material.detail.tabBase'), icon: 'regular-file-text' },
                {
                    name: 'prices',
                    label: this.$tc('ld-mensura.material.detail.tabPrices'),
                    icon: 'regular-euro',
                    warn: this.material?.priceSale === null || this.material?.priceSale === undefined,
                    warnText: this.$tc('ld-mensura.material.state.noPrice'),
                },
                { name: 'format', label: this.$tc('ld-mensura.material.detail.tabFormat'), icon: 'regular-crop' },
                { name: 'supplier', label: this.$tc('ld-mensura.material.detail.tabSupplier'), icon: 'regular-truck' },
                ...(this.showLogistics ? [{ name: 'logistics', label: this.$tc('ld-mensura.logistics.tab'), icon: 'regular-truck' }] : []),
            ];
        },


        ...mapPropertyErrors('material', ['name', 'technicalName']),
    },

    watch: {
        materialId() {
            this.createdComponent();
        },
    },

    created() {
        this.createdComponent();
        loadMarginSettings(this.systemConfigApiService).then((settings) => { this.marginSettings = settings; });
    },

    methods: {
        createdComponent() {
            this.activeTab = 'base';
            if (this.materialId) {
                this.load();
                return;
            }
            this.material = this.materialRepository.create();
            this.material.active = true;
            this.material.position = 0;
        },

        async load() {
            this.isLoading = true;
            try {
                const criteria = new Criteria(1, 1);
                criteria.addAssociation('calculations');
                criteria.addAssociation('customerGroupTiers');
                this.material = await this.materialRepository.get(this.materialId, Shopware.Context.api, criteria);
            } catch {
                this.createNotificationError({ message: this.$tc('global.notification.notificationLoadingDataErrorMessage') });
            } finally {
                this.isLoading = false;
            }
        },

        /** Hinweise, die das Speichern nicht verhindern (KONZEPT 3a Punkt 5). */
        warnings() {
            const warnings = [];
            if (this.material.priceSale === null || this.material.priceSale === undefined) {
                warnings.push(this.$tc('ld-mensura.material.warnings.noPrice'));
            }
            if (this.showPurchase) {
                // Margen-Ampel rot (KONZEPT 3.5a): warnen, Speichern bleibt möglich
                const tc = (...args) => this.$tc(...args);
                const red = redLabels(this.suggestionPrices(), [{
                    owner: this.material,
                    basePurchase: this.material.pricePurchase,
                    baseSale: this.material.priceSale,
                    label: `${tc('ld-mensura.material.detail.cardTiers')}: `,
                }], this.rule, marginInfo, tc);
                if (red.length) {
                    warnings.push(this.$tc('ld-mensura.margin.warnRed', 0, { min: formatNumber(this.rule.marginMin, { digits: 0 }), prices: red.join(', ') }));
                }
            }
            if (!this.material.calculations || this.material.calculations.length === 0) {
                warnings.push(this.$tc('ld-mensura.material.warnings.noCalculation'));
            }

            return warnings;
        },

        /** Preise des Materials für Sammelfunktion und Speicher-Warnung (service/price-list.js) */
        suggestionPrices() {
            return materialPrices(this.material, (...args) => this.$tc(...args));
        },

        onSuggestApplied(count) {
            if (count) {
                this.createNotificationInfo({ message: this.$tc('ld-mensura.margin.suggestApplied', count, { count }) });
            }
        },

        async onSave() {
            if (!this.canEdit) {
                return;
            }
            this.isLoading = true;
            ensureTechnicalName(this.material);
            try {
                await this.materialRepository.save(this.material, Shopware.Context.api);
                this.isSaveSuccessful = true;
                this.warnings().forEach((message) => this.createNotificationWarning({ message }));
                if (!this.materialId) {
                    this.$router.push({ name: 'ld.mensura.materialDetail', params: { id: this.material.id } });
                    return;
                }
                await this.load();
            } catch (exception) {
                this.createNotificationError({ message: saveErrorMessage(this, exception, 'uniq.ld_mensura_material.technical_name') });
            } finally {
                this.isLoading = false;
            }
        },

        onCancel() {
            this.$router.push({ name: 'ld.mensura.material' });
        },

        fmt(value, digits = 2) {
            return formatNumber(value, { digits });
        },
    },
};
