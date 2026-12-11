import { formatMoney, formatNumber, marginInfo } from '../../service/margin';

/**
 * Testrechner einer Kalkulation oder eines Produktprofils (KONZEPT 3a Punkt 4, Abschnitt 5).
 * Auswahl kommt vom Server wie im Shop (/_action/ld-mensura/test-configurator), gerechnet wird mit derselben
 * Engine wie Shop und Warenkorb (/_action/ld-mensura/test-calculate) – jeweils gespeicherter Stand. Rechenweg
 * Zeile für Zeile mit VK, EK gesamt, Deckungsbeitrag und Marge (nur mit Recht, serverseitig geprüft) und der
 * Warnung, wenn der Logistikanteil über `logisticsWarnPercent` liegt (nur mit Logistik-Recht).
 *
 * source: { calculationId } oder { productId }; reloadKey ändern lädt die Auswahl neu (z. B. nach dem Speichern).
 */
export default {
    template: `
<div class="lm-testcalc">
    <mt-card position-identifier="lm-testcalc-input" :title="$tc('ld-mensura.calculation.test.cardInput')">
        <p class="ldd-muted lm-card-intro">{{ $tc('ld-mensura.calculation.test.intro') }}</p>
        <mt-banner v-if="loadError" variant="attention">{{ $tc('ld-mensura.calculation.test.notReady') }}</mt-banner>
        <sw-container columns="repeat(auto-fit, minmax(180px, 1fr))" gap="0 24px">
            <sw-single-select v-model:value="input.materialId" :options="materialOptions" :label="$tc('ld-mensura.areas.material.title')" :help-text="$tc('ld-mensura.rowHelp.testField')" />
            <mt-number-field v-model="input.width" number-type="int" :label="$tc('ld-mensura.calculation.test.width')" :help-text="$tc('ld-mensura.rowHelp.testField')" />
            <mt-number-field v-model="input.height" number-type="int" :label="$tc('ld-mensura.calculation.test.height')" :help-text="$tc('ld-mensura.rowHelp.testField')" />
            <mt-number-field v-model="input.motifs" number-type="int" :min="1" :label="$tc('ld-mensura.calculation.test.motifs')" :help-text="$tc('ld-mensura.rowHelp.testField')" />
            <mt-number-field v-model="input.perMotif" number-type="int" :min="1" :label="$tc('ld-mensura.calculation.test.perMotif')" :help-text="$tc('ld-mensura.rowHelp.testField')" />
            <sw-entity-single-select v-model:value="input.customerGroupId" entity="customer_group" label-property="name" :label="$tc('ld-mensura.calculation.test.customerGroup')" :help-text="$tc('ld-mensura.calculation.test.helpCustomerGroup')" />
        </sw-container>
        <sw-container columns="repeat(auto-fit, minmax(180px, 1fr))" gap="0 24px">
            <sw-single-select
                v-for="group in groupChoices"
                :key="group.technicalName"
                :value="(group.type === 'delivery' ? input.deliveryValue : input.options[group.technicalName]) ?? null"
                :options="group.options"
                :label="group.label"
                :help-text="$tc('ld-mensura.rowHelp.testField')"
                @update:value="setOption(group, $event)"
            />
        </sw-container>
        <sw-container v-if="inputChoices.length" columns="repeat(auto-fit, minmax(180px, 1fr))" gap="0 24px">
            <!-- freie Eingabe (Vertrag inputs): Beschriftung und Hilfe kommen aus dem Wert, wie im Shop -->
            <mt-text-field
                v-for="choice in inputChoices"
                :key="'input-' + choice.group"
                :model-value="input.inputs[choice.group] ?? ''"
                :label="choice.label"
                :placeholder="choice.placeholder || ''"
                :help-text="choice.helpText || $tc('ld-mensura.optionInput.test.help')"
                :required="choice.required || undefined"
                :maxlength="choice.maxLength"
                :error="inputError(choice.group)"
                @update:model-value="input.inputs = { ...input.inputs, [choice.group]: $event }"
            />
        </sw-container>
        <template v-if="holePattern">
            <h4 class="lm-tiers__title">{{ $tc('ld-mensura.holes.test.heading') }}</h4>
            <sw-container columns="repeat(auto-fit, minmax(180px, 1fr))" gap="0 24px">
                <mt-number-field v-if="holeCountByCustomer" v-model="input.holes.count" number-type="int" :min="1" :label="$tc('ld-mensura.holes.test.count')" :help-text="$tc('ld-mensura.holes.test.helpCount')" />
                <mt-number-field v-model="input.holes.diameterMm" :digits="1" :label="$tc('ld-mensura.holes.test.diameter')" :help-text="$tc('ld-mensura.holes.test.helpDiameter')" />
                <mt-number-field v-model="input.holes.edgeMm" :digits="1" :label="$tc('ld-mensura.holes.test.edge')" :help-text="$tc('ld-mensura.holes.test.helpEdge')" />
            </sw-container>
        </template>
        <template v-if="showPanelInputs">
            <h4 class="lm-tiers__title">{{ $tc('ld-mensura.calculation.test.panel.heading') }}</h4>
            <sw-container columns="repeat(auto-fit, minmax(180px, 1fr))" gap="0 24px">
                <sw-single-select v-model:value="input.panelization.direction" :options="directionOptions" :label="$tc('ld-mensura.calculation.test.panel.direction')" :help-text="$tc('ld-mensura.calculation.test.panel.helpDirection')" />
                <mt-number-field v-model="input.panelization.panels" number-type="int" :min="1" :label="$tc('ld-mensura.calculation.test.panel.panels')" :help-text="$tc('ld-mensura.calculation.test.panel.helpPanels')" />
                <mt-number-field v-model="input.panelization.overlap" number-type="int" :min="0" :label="$tc('ld-mensura.calculation.test.panel.overlap')" :help-text="$tc('ld-mensura.calculation.test.panel.helpOverlap')" />
            </sw-container>
            <mt-textarea v-model="input.panelization.comment" :label="$tc('ld-mensura.calculation.test.panel.comment')" :help-text="$tc('ld-mensura.calculation.test.panel.helpComment')" />
        </template>
        <mt-button variant="primary" :is-loading="isLoading" :disabled="!configurator || undefined" @click="calculate">
            {{ $tc('ld-mensura.calculation.test.buttonCalculate') }}
        </mt-button>
        <span class="ldd-muted lm-testcalc__note">{{ $tc('ld-mensura.calculation.test.noteSaved') }}</span>
    </mt-card>

    <mt-card v-if="response" position-identifier="lm-testcalc-result" :title="$tc('ld-mensura.calculation.test.cardResult')">
        <div v-if="!result.valid" class="lm-testcalc__errors">
            <mt-banner v-for="error in result.errors" :key="error.code" variant="critical" :title="error.code">{{ error.message }}</mt-banner>
        </div>
        <template v-else>
            <div class="ldd-header__stats lm-testcalc__stats">
                <span class="ldd-header__stat"><b>{{ money(result.price.total) }}</b>{{ $tc('ld-mensura.calculation.test.total') }}</span>
                <span class="ldd-header__stat"><b>{{ money(result.price.perPiece) }}</b>{{ $tc('ld-mensura.calculation.test.perPiece') }}</span>
                <span class="ldd-header__stat"><b>{{ money(result.price.perSqm) }}</b>{{ $tc('ld-mensura.calculation.test.perSqm') }}</span>
                <span v-if="response.purchase" class="ldd-header__stat"><b>{{ money(response.purchaseTotal) }}</b>{{ $tc('ld-mensura.calculation.test.purchaseTotal') }}</span>
                <span v-if="response.purchase" class="ldd-header__stat" :class="{ 'is--warn': margin && margin.state !== 'ok' }"><b>{{ money(response.contributionMargin) }}</b>{{ $tc('ld-mensura.calculation.test.contributionOnly') }}</span>
                <span v-if="response.purchase" class="ldd-header__stat" :class="{ 'is--warn': margin && margin.state !== 'ok' }"><b>{{ response.marginPercent !== null ? num(response.marginPercent, 1) + ' %' : '–' }}</b>{{ $tc('ld-mensura.calculation.test.marginPercent') }}</span>
            </div>
            <mt-banner v-if="response.logistics?.warn" variant="attention" :title="$tc('ld-mensura.calculation.test.logisticsWarnTitle')">
                {{ $tc('ld-mensura.calculation.test.logisticsWarn', { share: num(response.logistics.sharePercent, 1), limit: num(response.logistics.warnPercent, 0) }) }}
            </mt-banner>
            <mt-banner v-for="hint in result.hints" :key="hint.code" variant="info">{{ hint.message }}</mt-banner>
            <p v-if="resultInputs.length" class="lm-testcalc__inputs">
                <mt-icon name="regular-keyboard" size="12px" />
                {{ $tc('ld-mensura.optionInput.test.taken') }}
                <span v-for="entry in resultInputs" :key="entry.group"><b>{{ entry.label }}:</b> {{ entry.text }}</span>
            </p>

            <div v-if="panelPlan" class="lm-panelplan">
                <svg :viewBox="panelSketch.viewBox" class="lm-panelplan__sketch" role="img" :aria-label="$tc('ld-mensura.calculation.test.panel.sketch')">
                    <rect x="0" y="0" :width="panelSketch.width" :height="panelSketch.height" class="lm-panelplan__format" />
                    <rect
                        v-for="(piece, index) in panelSketch.pieces"
                        :key="index"
                        :x="piece.x"
                        :y="piece.y"
                        :width="piece.width"
                        :height="piece.height"
                        class="lm-panelplan__piece"
                    />
                    <text v-for="(piece, index) in panelSketch.pieces" :key="'t' + index" :x="piece.x + piece.width / 2" :y="piece.y + piece.height / 2" class="lm-panelplan__label">{{ index + 1 }}</text>
                </svg>
                <p class="ldd-muted">
                    {{ $tc('ld-mensura.calculation.test.panel.summary', {
                        panels: panelPlan.panels,
                        direction: $tc('ld-mensura.calculation.test.panel.directions.' + panelPlan.direction),
                        raw: panelPlan.rawFormat.length ? num(panelPlan.rawFormat.width, 0) + ' × ' + num(panelPlan.rawFormat.length, 0) : num(panelPlan.rawFormat.width, 0),
                        printable: num(panelPlan.printableWidth, 0),
                        overlap: num(panelPlan.overlap, 0),
                        waste: num(panelPlan.waste, 2),
                    }) }}
                </p>
            </div>

            <table class="lm-breakdown">
                <thead>
                    <tr>
                        <th>{{ $tc('ld-mensura.calculation.test.line') }}</th>
                        <th class="lm-num">{{ $tc('ld-mensura.price.sale') }}</th>
                        <th v-if="response.purchase" class="lm-num">{{ $tc('ld-mensura.price.purchase') }}</th>
                    </tr>
                </thead>
                <tbody>
                    <tr v-for="row in rows" :key="row.key">
                        <td>{{ row.label }}</td>
                        <td class="lm-num">{{ row.sale }}</td>
                        <td v-if="response.purchase" class="lm-num">{{ row.purchase }}</td>
                    </tr>
                </tbody>
            </table>
            <div v-if="margins" class="lm-testcalc__margins">
                <h4 class="lm-tiers__title">{{ $tc('ld-mensura.margin.testTitle') }}</h4>
                <p class="ldd-muted">
                    {{ $tc('ld-mensura.margin.ruleLine', 0, { min: num(margins.minMargin, 0), target: num(margins.targetMargin, 0), minSource: $tc('ld-mensura.margin.sources.' + margins.minSource), targetSource: $tc('ld-mensura.margin.sources.' + margins.targetSource) }) }}
                    <ldd-status :state="margins.floorActive ? 'ok' : 'off'" :label="$tc(margins.floorActive ? 'ld-mensura.margin.floorOn' : 'ld-mensura.margin.floorOff')" />
                </p>
                <p v-if="margins.basisMismatch" class="lm-tiers__warn">
                    <mt-icon name="regular-exclamation-triangle" size="14px" />
                    {{ $tc('ld-mensura.margin.testBasisMismatch', 0, { bases: basisList(margins.basisMismatch) }) }}
                </p>
                <p v-if="margins.level && margins.level !== 'material'" class="ldd-muted">{{ $tc('ld-mensura.margin.testLevel', 0, { level: margins.level }) }}</p>
                <table v-if="margins.tiers && margins.tiers.length" class="lm-breakdown">
                    <thead>
                        <tr>
                            <th>{{ $tc('ld-mensura.tiers.from') }}</th>
                            <th class="lm-num">{{ $tc('ld-mensura.price.purchase') }}</th>
                            <th class="lm-num">{{ $tc('ld-mensura.price.sale') }}</th>
                            <th>{{ $tc('ld-mensura.price.margin') }}</th>
                            <th class="lm-num">{{ $tc('ld-mensura.margin.suggestion') }}</th>
                            <th v-if="hasGroupMargins">{{ $tc('ld-mensura.margin.colGroup') }}</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-for="(tier, index) in margins.tiers" :key="index" :class="{ 'is--current': tier.current }">
                            <td>{{ num(tier.from, 2) }} {{ margins.basis && margins.basis !== 'none' ? $tc('ld-mensura.tiers.bases.' + margins.basis) : '' }}<template v-if="tier.current"> · {{ $tc('ld-mensura.margin.current') }}</template></td>
                            <td class="lm-num">{{ num(tier.purchase, 2) }}</td>
                            <td class="lm-num">{{ num(tier.sale, 2) }}</td>
                            <td>
                                <ldd-status v-if="tier.state" :state="stateKey(tier.state)" :label="num(tier.marginPercent, 1) + ' % · ' + $tc('ld-mensura.margin.states.' + stateKey(tier.state))" />
                                <span v-else class="ldd-muted">–</span>
                            </td>
                            <td class="lm-num">{{ tier.suggestion !== null && tier.suggestion !== tier.sale ? num(tier.suggestion, 2) : '–' }}</td>
                            <td v-if="hasGroupMargins">
                                <template v-if="tier.customerGroup">
                                    {{ num(tier.customerGroup.sale, 2) }}
                                    <ldd-status v-if="tier.customerGroup.state" :state="stateKey(tier.customerGroup.state)" :label="num(tier.customerGroup.marginPercent, 1) + ' %'" />
                                    <ldd-status
                                        v-if="tier.customerGroup.floorApplies"
                                        :state="margins.floorActive ? 'warn' : 'off'"
                                        :label="$tc(margins.floorActive ? 'ld-mensura.margin.floorActive' : 'ld-mensura.margin.floorInactive', 0, { rate: num(tier.customerGroup.sale, 2), floor: num(tier.customerGroup.floor, 2), min: num(margins.minMargin, 0) })"
                                    />
                                </template>
                                <span v-else class="ldd-muted">–</span>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
            <p class="ldd-muted">
                {{ $tc('ld-mensura.calculation.test.areaLine', { piece: num(response.areas?.piece, 4), total: num(response.areas?.total, 4), billed: num(response.areas?.billed, 4) }) }}
                <template v-if="response.weight"> · {{ $tc('ld-mensura.calculation.test.weightLine', { total: num(response.weight.total, 2) }) }}</template>
            </p>
        </template>
    </mt-card>
</div>`,

    inject: ['repositoryFactory'],

    mixins: [Shopware.Mixin.getByName('notification')],

    props: {
        source: { type: Object, required: true },
        reloadKey: { type: [Number, String], required: false, default: 0 },
    },

    data() {
        return {
            isLoading: false,
            configurator: null,
            loadError: null,
            response: null,
            input: {
                materialId: null,
                width: 1000,
                height: 500,
                motifs: 1,
                perMotif: 1,
                customerGroupId: null,
                options: {},
                // freie Eingabe (Vertrag inputs): Gruppe → Text
                inputs: {},
                deliveryValue: null,
                // Modul Teilung: nur wirksam, wenn das Format in kein Rohformat passt
                panelization: { direction: 'auto', panels: null, overlap: null, comment: '' },
                // Bohrungen (I8): configuration.holes, nur wenn ein Wert mit Lage gewählt ist
                holes: { count: null, diameterMm: null, edgeMm: null },
            },
        };
    },

    computed: {
        httpClient() {
            return Shopware.Application.getContainer('init').httpClient;
        },

        requestHeaders() {
            return { Authorization: `Bearer ${Shopware.Context.api.authToken.access}` };
        },

        language() {
            return Shopware.Store.get('session').currentLocale ?? 'de-DE';
        },

        materials() {
            return this.configurator?.materials ?? [];
        },

        materialOptions() {
            const calculations = new Set(this.materials.map((material) => material.calculation?.technicalName));

            return this.materials.map((material) => ({
                value: material.id,
                label: calculations.size > 1 ? `${material.name} · ${material.calculation?.name}` : material.name,
            }));
        },

        selectedMaterial() {
            return this.materials.find((material) => material.id === this.input.materialId) ?? null;
        },

        /**
         * Sichtbare Gruppen wie im Shop (ohne ausgeblendete und Festformate), Werte des gewählten Materials.
         * Nach einer Berechnung nur die Gruppen, die für dieses Material tatsächlich gelten (aktive Optionssets).
         */
        groupChoices() {
            const technicalName = this.selectedMaterial?.technicalName;
            const active = this.response?.result?.configuration?.options ?? null;

            const activeGroups = this.response?.result?.activeGroups ?? [];

            return (this.configurator?.groups ?? [])
                .filter((group) => group.type !== 'format' && group.mode !== 'hidden')
                // „nur bei Übergröße“ (Teilung): erst zeigen, wenn die Berechnung sie aktiv meldet
                .filter((group) => group.visibleWhen !== 'oversize' || activeGroups.includes(group.technicalName))
                .filter((group) => !active || group.type === 'delivery' || group.technicalName in active
                    || (this.response?.result?.errors ?? []).some((error) => error.field === `options.${group.technicalName}`))
                .map((group) => ({
                    technicalName: group.technicalName,
                    type: group.type,
                    label: group.mode === 'fixed' ? `${group.name} (${this.$tc('ld-mensura.profile.modes.fixed')})` : group.name,
                    options: group.values
                        .filter((value) => !value.availableForMaterials || value.availableForMaterials.includes(technicalName))
                        .map((value) => ({ value: value.technicalName, label: value.name })),
                }))
                .filter((group) => group.options.length > 0);
        },

        result() {
            return this.response?.result ?? {};
        },

        /** gewählte Werte mit freier Eingabe (configurator values[].input), in Reihenfolge der Gruppen */
        inputChoices() {
            return (this.configurator?.groups ?? [])
                .filter((group) => group.type === 'standard' && group.mode !== 'hidden')
                .map((group) => {
                    const chosen = this.input.options[group.technicalName];
                    const value = (group.values ?? []).find((entry) => entry.technicalName === chosen);

                    return value?.input ? { group: group.technicalName, ...value.input } : null;
                })
                .filter(Boolean);
        },

        /** vom Backend geprüfte Eingaben (configuration.inputs) mit Beschriftung */
        resultInputs() {
            const inputs = this.result.configuration?.inputs ?? {};

            return Object.keys(inputs).map((group) => ({
                group,
                label: this.inputChoices.find((choice) => choice.group === group)?.label || group,
                text: inputs[group],
            }));
        },

        /** Lage des gewählten Werts einer Gruppe vom Typ holes (I8), null = keine Bohrungen bzw. alter Wert ohne Lage */
        holePattern() {
            const group = (this.configurator?.groups ?? []).find((entry) => entry.type === 'holes');
            const chosen = group ? this.input.options[group.technicalName] : null;
            const value = group?.values?.find((entry) => entry.technicalName === chosen);
            const pattern = value?.holePattern ?? null;

            return pattern && pattern !== 'none' ? pattern : null;
        },

        /** gleichmäßig und Bohrkontur: Anzahl gibt der Kunde an (im Testrechner immer „manual“, ohne Datei) */
        holeCountByCustomer() {
            return this.holePattern === 'even' || this.holePattern === 'contour';
        },

        /** Teilungs-Eingaben nur bei Materialien mit Rohformaten und erlaubter Teilung. */
        showPanelInputs() {
            return this.selectedMaterial?.panelization?.allowed === true && this.result.panelization?.required === true;
        },

        directionOptions() {
            return ['auto', 'vertical', 'horizontal'].map((value) => ({ value, label: this.$tc(`ld-mensura.calculation.test.panel.directions.${value}`) }));
        },

        panelPlan() {
            return this.result.panelization?.plan ?? null;
        },

        /** Skizze: Endformat auf 360 Einheiten Breite skaliert, Teile als Rechtecke (Überlappung scheint durch). */
        panelSketch() {
            const format = this.result.configuration?.format ?? { width: 1, height: 1 };
            const scale = 360 / Math.max(format.width, format.height);
            const box = (value) => Math.round(value * scale * 10) / 10;

            return {
                viewBox: `-2 -2 ${box(format.width) + 4} ${box(format.height) + 4}`,
                width: box(format.width),
                height: box(format.height),
                pieces: (this.panelPlan?.pieces ?? []).map((piece) => ({ x: box(piece.x), y: box(piece.y), width: box(piece.width), height: box(piece.height) })),
            };
        },

        /** Prüfung je Stufe aus dem Kern (KONZEPT 3.5a), nur mit EK-Recht geliefert, sonst null */
        margins() {
            return this.response?.margins ?? null;
        },

        hasGroupMargins() {
            return (this.margins?.tiers ?? []).some((tier) => !!tier.customerGroup);
        },

        margin() {
            if (!this.response?.purchase) {
                return null;
            }

            const rule = this.margins ? { marginMin: this.margins.minMargin, marginMax: this.margins.targetMargin } : undefined;

            return marginInfo(this.response.purchase.total, this.response.sale.total, rule);
        },

        rows() {
            const sale = this.response?.sale ?? {};
            const purchase = this.response?.purchase ?? {};
            const line = (side, key) => (side.lines ?? []).find((entry) => entry.key === key);
            const value = (side, key, digits = 2, suffix = ` ${this.$tc('ld-mensura.price.unitCurrency')}`) => {
                const entry = line(side, key);
                return entry && entry.amount !== undefined ? `${this.num(entry.amount, digits)}${suffix}` : '–';
            };
            const rows = [
                { key: 'material', label: this.$tc('ld-mensura.calculation.test.lineMaterial'), sale: value(sale, 'material', 4, ` ${this.$tc('ld-mensura.price.unitPerSqm')}`), purchase: value(purchase, 'material', 4, ` ${this.$tc('ld-mensura.price.unitPerSqm')}`) },
            ];
            // Herkunft der Staffel (KONZEPT 2c, tierSource): Basis oder Kundengruppe je Ebene, nur VK
            const tierSource = line(sale, 'tierSource');
            if (tierSource) {
                rows.push({ key: 'tierSource', label: this.$tc('ld-mensura.calculation.test.lineTierSource'), sale: this.tierSourceText(tierSource), purchase: '–' });
            }
            const saleComponents = line(sale, 'components')?.items ?? [];
            const purchaseComponents = line(purchase, 'components')?.items ?? [];
            saleComponents.forEach((component, index) => {
                const other = purchaseComponents.find((entry) => entry.source === component.source && entry.type === component.type);
                rows.push({
                    key: `component-${index}`,
                    label: `${this.sourceLabel(component.source)} · ${this.$tc(`ld-mensura.components.types.${component.type}`)}`,
                    sale: this.num(component.amount, 4),
                    purchase: other ? this.num(other.amount, 4) : '–',
                });
            });
            rows.push(
                { key: 'piece', label: this.$tc('ld-mensura.calculation.test.linePiece'), sale: value(sale, 'piece', 4), purchase: value(purchase, 'piece', 4) },
                { key: 'quantity', label: this.$tc('ld-mensura.calculation.test.lineQuantity'), sale: this.num(sale.quantity, 0), purchase: this.num(purchase.quantity ?? null, 0) },
                { key: 'setup', label: this.$tc('ld-mensura.calculation.test.lineSetup'), sale: value(sale, 'setup'), purchase: value(purchase, 'setup') },
                { key: 'tier', label: this.$tc('ld-mensura.calculation.test.lineTier'), sale: value(sale, 'tierDiscountPercent', 1, ' %'), purchase: value(purchase, 'tierDiscountPercent', 1, ' %') },
                { key: 'percent', label: this.$tc('ld-mensura.calculation.test.linePercent'), sale: value(sale, 'percent', 1, ' %'), purchase: value(purchase, 'percent', 1, ' %') },
                // Logistikanteil (KONZEPT 3d.7) nur mit Recht ld_mensura.logistics; steckt in der Zwischensumme
                ...(this.response?.logistics ? [{
                    key: 'logistics',
                    label: this.$tc('ld-mensura.calculation.test.lineLogistics', { share: this.num(this.response.logistics.sharePercent, 1) }),
                    sale: this.money(this.response.logistics.sale),
                    purchase: '–',
                }] : []),
                { key: 'subtotal', label: this.$tc('ld-mensura.calculation.test.lineSubtotal'), sale: value(sale, 'subtotal'), purchase: value(purchase, 'subtotal') },
                { key: 'minimum', label: this.$tc('ld-mensura.calculation.test.lineMinimum'), sale: value(sale, 'minimum'), purchase: value(purchase, 'minimum') },
                { key: 'group', label: this.$tc('ld-mensura.calculation.test.lineCustomerGroup'), sale: value(sale, 'customerGroupPercent', 1, ' %'), purchase: '–' },
                { key: 'total', label: this.$tc('ld-mensura.calculation.test.total'), sale: this.money(sale.total), purchase: this.money(purchase.total ?? null) },
            );

            return rows;
        },
    },

    watch: {
        'input.materialId'() {
            // anderes Material: andere Gruppen – Ergebnis gilt nicht mehr
            this.response = null;
        },

        reloadKey() {
            this.loadConfigurator();
        },
    },

    created() {
        this.loadConfigurator();
    },

    methods: {
        /** Kern-Ampel (red/yellow/green) → Status-Schlüssel des Admin-Designs */
        stateKey(state) {
            return { red: 'err', yellow: 'warn', green: 'ok' }[state] ?? 'off';
        },

        basisList(bases) {
            return Object.entries(bases).map(([side, basis]) => `${this.$tc(`ld-mensura.margin.sides.${side}`)}: ${this.$tc(`ld-mensura.tiers.bases.${basis}`)}`).join(' · ');
        },

        tierSourceText(info) {
            const level = (name) => {
                const entry = info[name] ?? {};
                const source = this.$tc(`ld-mensura.calculation.test.tierSources.${entry.source ?? 'base'}`);
                const from = entry.from !== null && entry.from !== undefined ? ` ${this.$tc('ld-mensura.calculation.test.tierFrom', { from: this.num(entry.from, 2) })}` : '';

                return `${this.$tc(`ld-mensura.calculation.test.tierLevel.${name}`)}: ${source}${from}`;
            };
            const parts = [level('material'), level('calculation')];
            if (info.surchargeExempt && info.rate !== null && info.rate !== undefined) {
                parts.push(this.$tc('ld-mensura.calculation.test.tierExempt', { rate: this.num(info.rate, 4) }));
            }
            // Untergrenze (KONZEPT 3.5a Punkt 4), nur mit EK-Recht im Rechenweg
            const floor = info.floor;
            if (floor && floor.below) {
                const values = { rate: this.num(info.rate, 2), floor: this.num(floor.floor, 2), min: this.num(floor.minMargin, 0) };
                parts.push(this.$tc(floor.applied ? 'ld-mensura.margin.floorApplied' : 'ld-mensura.margin.floorInactive', 0, values));
            }

            return parts.join(' · ');
        },

        async loadConfigurator() {
            this.loadError = null;
            try {
                const { data } = await this.httpClient.post('/_action/ld-mensura/test-configurator', {
                    ...this.source,
                    customerGroupId: this.input.customerGroupId,
                    language: this.language,
                }, { headers: this.requestHeaders });
                this.configurator = data;
                const defaults = data.defaults ?? {};
                if (!this.materials.some((material) => material.id === this.input.materialId)) {
                    this.input.materialId = defaults.materialId ?? this.materials[0]?.id ?? null;
                    // Vorbelegung nur aus einem Produktprofil; eine Kalkulation hat keine (dort käme das Minimalformat)
                    if (this.source.productId) {
                        this.input.width = defaults.format?.width ?? this.input.width;
                        this.input.height = defaults.format?.height ?? this.input.height;
                    }
                    this.input.motifs = defaults.motifs ?? 1;
                    this.input.perMotif = defaults.perMotif ?? 1;
                    this.input.options = { ...(defaults.options ?? {}) };
                    this.input.deliveryValue = defaults.deliveryValue ?? null;
                }
            } catch (error) {
                this.configurator = null;
                this.loadError = error?.response?.data?.errors?.[0]?.code ?? 'error';
            }
        },

        setOption(group, value) {
            if (group.type === 'delivery') {
                this.input.deliveryValue = value;
                return;
            }
            this.input.options = { ...this.input.options, [group.technicalName]: value };
        },

        async calculate() {
            this.isLoading = true;
            try {
                const { data } = await this.httpClient.post('/_action/ld-mensura/test-calculate', {
                    ...this.source,
                    customerGroupId: this.input.customerGroupId,
                    language: this.language,
                    configuration: {
                        materialId: this.input.materialId,
                        format: { width: this.input.width, height: this.input.height },
                        motifs: this.input.motifs,
                        perMotif: this.input.perMotif,
                        options: this.input.options,
                        ...(this.inputsInput() ? { inputs: this.inputsInput() } : {}),
                        deliveryValue: this.input.deliveryValue,
                        panelization: this.panelizationInput(),
                        ...(this.holesInput() ? { holes: this.holesInput() } : {}),
                    },
                }, { headers: this.requestHeaders });
                this.response = data;
                // normalisierte Optionen übernehmen (z. B. Standardwerte)
                this.input.options = { ...data.result.configuration.options };
                this.input.deliveryValue = data.result.configuration.deliveryValue ?? this.input.deliveryValue;
            } catch {
                this.createNotificationError({ message: this.$tc('ld-mensura.calculation.test.error') });
            } finally {
                this.isLoading = false;
            }
        },

        /** nur Eingaben zu gewählten Werten mit Textfeld; leere weglassen (Pflicht meldet das Backend) */
        inputsInput() {
            const out = {};
            this.inputChoices.forEach((choice) => {
                const text = String(this.input.inputs[choice.group] ?? '').trim();
                if (text !== '') {
                    out[choice.group] = text;
                }
            });

            return Object.keys(out).length ? out : null;
        },

        inputError(group) {
            const error = (this.result.errors ?? []).find((entry) => entry.field === `inputs.${group}`);

            return error ? { code: error.code, detail: error.message } : null;
        },

        holesInput() {
            if (!this.holePattern) {
                return null;
            }
            const { count, diameterMm, edgeMm } = this.input.holes;
            const input = { source: 'manual' };
            if (this.holeCountByCustomer && count) {
                input.count = count;
            }
            if (diameterMm) {
                input.diameterMm = diameterMm;
            }
            if (edgeMm) {
                input.edgeMm = edgeMm;
            }

            return input;
        },

        panelizationInput() {
            const { direction, panels, overlap, comment } = this.input.panelization;
            const input = { direction };
            if (panels) {
                input.panels = panels;
            }
            if (overlap !== null && overlap !== undefined && overlap !== '') {
                input.overlap = overlap;
            }
            if (comment) {
                input.comment = comment;
            }

            return input;
        },

        sourceLabel(source) {
            if (source.startsWith('option:')) {
                return source.slice(7);
            }

            return this.$tc(`ld-mensura.calculation.test.sources.${source}`);
        },

        num(value, digits = 2) {
            return formatNumber(value, digits);
        },

        money(value) {
            return formatMoney(value);
        },
    },
};
