import{a as $,f as v,m as y}from"./margin-B1q5wXoq.js";const x={template:`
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
</div>`,inject:["repositoryFactory"],mixins:[Shopware.Mixin.getByName("notification")],props:{source:{type:Object,required:!0},reloadKey:{type:[Number,String],required:!1,default:0}},data(){return{isLoading:!1,configurator:null,loadError:null,response:null,input:{materialId:null,width:1e3,height:500,motifs:1,perMotif:1,customerGroupId:null,options:{},inputs:{},deliveryValue:null,panelization:{direction:"auto",panels:null,overlap:null,comment:""},holes:{count:null,diameterMm:null,edgeMm:null}}}},computed:{httpClient(){return Shopware.Application.getContainer("init").httpClient},requestHeaders(){return{Authorization:`Bearer ${Shopware.Context.api.authToken.access}`}},language(){return Shopware.Store.get("session").currentLocale??"de-DE"},materials(){var e;return((e=this.configurator)==null?void 0:e.materials)??[]},materialOptions(){const e=new Set(this.materials.map(t=>{var a;return(a=t.calculation)==null?void 0:a.technicalName}));return this.materials.map(t=>{var a;return{value:t.id,label:e.size>1?`${t.name} · ${(a=t.calculation)==null?void 0:a.name}`:t.name}})},selectedMaterial(){return this.materials.find(e=>e.id===this.input.materialId)??null},groupChoices(){var n,s,i,r,o,u,p;const e=(n=this.selectedMaterial)==null?void 0:n.technicalName,t=((r=(i=(s=this.response)==null?void 0:s.result)==null?void 0:i.configuration)==null?void 0:r.options)??null,a=((u=(o=this.response)==null?void 0:o.result)==null?void 0:u.activeGroups)??[];return(((p=this.configurator)==null?void 0:p.groups)??[]).filter(l=>l.type!=="format"&&l.mode!=="hidden").filter(l=>l.visibleWhen!=="oversize"||a.includes(l.technicalName)).filter(l=>{var c,h;return!t||l.type==="delivery"||l.technicalName in t||(((h=(c=this.response)==null?void 0:c.result)==null?void 0:h.errors)??[]).some(m=>m.field===`options.${l.technicalName}`)}).map(l=>({technicalName:l.technicalName,type:l.type,label:l.mode==="fixed"?`${l.name} (${this.$tc("ld-mensura.profile.modes.fixed")})`:l.name,options:l.values.filter(c=>!c.availableForMaterials||c.availableForMaterials.includes(e)).map(c=>({value:c.technicalName,label:c.name}))})).filter(l=>l.options.length>0)},result(){var e;return((e=this.response)==null?void 0:e.result)??{}},inputChoices(){var e;return(((e=this.configurator)==null?void 0:e.groups)??[]).filter(t=>t.type==="standard"&&t.mode!=="hidden").map(t=>{const a=this.input.options[t.technicalName],n=(t.values??[]).find(s=>s.technicalName===a);return n!=null&&n.input?{group:t.technicalName,...n.input}:null}).filter(Boolean)},resultInputs(){var t;const e=((t=this.result.configuration)==null?void 0:t.inputs)??{};return Object.keys(e).map(a=>{var n;return{group:a,label:((n=this.inputChoices.find(s=>s.group===a))==null?void 0:n.label)||a,text:e[a]}})},holePattern(){var s,i;const e=(((s=this.configurator)==null?void 0:s.groups)??[]).find(r=>r.type==="holes"),t=e?this.input.options[e.technicalName]:null,a=(i=e==null?void 0:e.values)==null?void 0:i.find(r=>r.technicalName===t),n=(a==null?void 0:a.holePattern)??null;return n&&n!=="none"?n:null},holeCountByCustomer(){return this.holePattern==="even"||this.holePattern==="contour"},showPanelInputs(){var e,t,a;return((t=(e=this.selectedMaterial)==null?void 0:e.panelization)==null?void 0:t.allowed)===!0&&((a=this.result.panelization)==null?void 0:a.required)===!0},directionOptions(){return["auto","vertical","horizontal"].map(e=>({value:e,label:this.$tc(`ld-mensura.calculation.test.panel.directions.${e}`)}))},panelPlan(){var e;return((e=this.result.panelization)==null?void 0:e.plan)??null},panelSketch(){var n,s;const e=((n=this.result.configuration)==null?void 0:n.format)??{width:1,height:1},t=360/Math.max(e.width,e.height),a=i=>Math.round(i*t*10)/10;return{viewBox:`-2 -2 ${a(e.width)+4} ${a(e.height)+4}`,width:a(e.width),height:a(e.height),pieces:(((s=this.panelPlan)==null?void 0:s.pieces)??[]).map(i=>({x:a(i.x),y:a(i.y),width:a(i.width),height:a(i.height)}))}},margins(){var e;return((e=this.response)==null?void 0:e.margins)??null},hasGroupMargins(){var e;return(((e=this.margins)==null?void 0:e.tiers)??[]).some(t=>!!t.customerGroup)},margin(){var t;if(!((t=this.response)!=null&&t.purchase))return null;const e=this.margins?{marginMin:this.margins.minMargin,marginMax:this.margins.targetMargin}:void 0;return y(this.response.purchase.total,this.response.sale.total,e)},rows(){var u,p,l,c,h;const e=((u=this.response)==null?void 0:u.sale)??{},t=((p=this.response)==null?void 0:p.purchase)??{},a=(m,g)=>(m.lines??[]).find(d=>d.key===g),n=(m,g,d=2,f=` ${this.$tc("ld-mensura.price.unitCurrency")}`)=>{const b=a(m,g);return b&&b.amount!==void 0?`${this.num(b.amount,d)}${f}`:"–"},s=[{key:"material",label:this.$tc("ld-mensura.calculation.test.lineMaterial"),sale:n(e,"material",4,` ${this.$tc("ld-mensura.price.unitPerSqm")}`),purchase:n(t,"material",4,` ${this.$tc("ld-mensura.price.unitPerSqm")}`)}],i=a(e,"tierSource");i&&s.push({key:"tierSource",label:this.$tc("ld-mensura.calculation.test.lineTierSource"),sale:this.tierSourceText(i),purchase:"–"});const r=((l=a(e,"components"))==null?void 0:l.items)??[],o=((c=a(t,"components"))==null?void 0:c.items)??[];return r.forEach((m,g)=>{const d=o.find(f=>f.source===m.source&&f.type===m.type);s.push({key:`component-${g}`,label:`${this.sourceLabel(m.source)} · ${this.$tc(`ld-mensura.components.types.${m.type}`)}`,sale:this.num(m.amount,4),purchase:d?this.num(d.amount,4):"–"})}),s.push({key:"piece",label:this.$tc("ld-mensura.calculation.test.linePiece"),sale:n(e,"piece",4),purchase:n(t,"piece",4)},{key:"quantity",label:this.$tc("ld-mensura.calculation.test.lineQuantity"),sale:this.num(e.quantity,0),purchase:this.num(t.quantity??null,0)},{key:"setup",label:this.$tc("ld-mensura.calculation.test.lineSetup"),sale:n(e,"setup"),purchase:n(t,"setup")},{key:"tier",label:this.$tc("ld-mensura.calculation.test.lineTier"),sale:n(e,"tierDiscountPercent",1," %"),purchase:n(t,"tierDiscountPercent",1," %")},{key:"percent",label:this.$tc("ld-mensura.calculation.test.linePercent"),sale:n(e,"percent",1," %"),purchase:n(t,"percent",1," %")},...(h=this.response)!=null&&h.logistics?[{key:"logistics",label:this.$tc("ld-mensura.calculation.test.lineLogistics",{share:this.num(this.response.logistics.sharePercent,1)}),sale:this.money(this.response.logistics.sale),purchase:"–"}]:[],{key:"subtotal",label:this.$tc("ld-mensura.calculation.test.lineSubtotal"),sale:n(e,"subtotal"),purchase:n(t,"subtotal")},{key:"minimum",label:this.$tc("ld-mensura.calculation.test.lineMinimum"),sale:n(e,"minimum"),purchase:n(t,"minimum")},{key:"group",label:this.$tc("ld-mensura.calculation.test.lineCustomerGroup"),sale:n(e,"customerGroupPercent",1," %"),purchase:"–"},{key:"total",label:this.$tc("ld-mensura.calculation.test.total"),sale:this.money(e.total),purchase:this.money(t.total??null)}),s}},watch:{"input.materialId"(){this.response=null},reloadKey(){this.loadConfigurator()}},created(){this.loadConfigurator()},methods:{stateKey(e){return{red:"err",yellow:"warn",green:"ok"}[e]??"off"},basisList(e){return Object.entries(e).map(([t,a])=>`${this.$tc(`ld-mensura.margin.sides.${t}`)}: ${this.$tc(`ld-mensura.tiers.bases.${a}`)}`).join(" · ")},tierSourceText(e){const t=s=>{const i=e[s]??{},r=this.$tc(`ld-mensura.calculation.test.tierSources.${i.source??"base"}`),o=i.from!==null&&i.from!==void 0?` ${this.$tc("ld-mensura.calculation.test.tierFrom",{from:this.num(i.from,2)})}`:"";return`${this.$tc(`ld-mensura.calculation.test.tierLevel.${s}`)}: ${r}${o}`},a=[t("material"),t("calculation")];e.surchargeExempt&&e.rate!==null&&e.rate!==void 0&&a.push(this.$tc("ld-mensura.calculation.test.tierExempt",{rate:this.num(e.rate,4)}));const n=e.floor;if(n&&n.below){const s={rate:this.num(e.rate,2),floor:this.num(n.floor,2),min:this.num(n.minMargin,0)};a.push(this.$tc(n.applied?"ld-mensura.margin.floorApplied":"ld-mensura.margin.floorInactive",0,s))}return a.join(" · ")},async loadConfigurator(){var e,t,a,n,s,i,r;this.loadError=null;try{const{data:o}=await this.httpClient.post("/_action/ld-mensura/test-configurator",{...this.source,customerGroupId:this.input.customerGroupId,language:this.language},{headers:this.requestHeaders});this.configurator=o;const u=o.defaults??{};this.materials.some(p=>p.id===this.input.materialId)||(this.input.materialId=u.materialId??((e=this.materials[0])==null?void 0:e.id)??null,this.source.productId&&(this.input.width=((t=u.format)==null?void 0:t.width)??this.input.width,this.input.height=((a=u.format)==null?void 0:a.height)??this.input.height),this.input.motifs=u.motifs??1,this.input.perMotif=u.perMotif??1,this.input.options={...u.options??{}},this.input.deliveryValue=u.deliveryValue??null)}catch(o){this.configurator=null,this.loadError=((r=(i=(s=(n=o==null?void 0:o.response)==null?void 0:n.data)==null?void 0:s.errors)==null?void 0:i[0])==null?void 0:r.code)??"error"}},setOption(e,t){if(e.type==="delivery"){this.input.deliveryValue=t;return}this.input.options={...this.input.options,[e.technicalName]:t}},async calculate(){this.isLoading=!0;try{const{data:e}=await this.httpClient.post("/_action/ld-mensura/test-calculate",{...this.source,customerGroupId:this.input.customerGroupId,language:this.language,configuration:{materialId:this.input.materialId,format:{width:this.input.width,height:this.input.height},motifs:this.input.motifs,perMotif:this.input.perMotif,options:this.input.options,...this.inputsInput()?{inputs:this.inputsInput()}:{},deliveryValue:this.input.deliveryValue,panelization:this.panelizationInput(),...this.holesInput()?{holes:this.holesInput()}:{}}},{headers:this.requestHeaders});this.response=e,this.input.options={...e.result.configuration.options},this.input.deliveryValue=e.result.configuration.deliveryValue??this.input.deliveryValue}catch{this.createNotificationError({message:this.$tc("ld-mensura.calculation.test.error")})}finally{this.isLoading=!1}},inputsInput(){const e={};return this.inputChoices.forEach(t=>{const a=String(this.input.inputs[t.group]??"").trim();a!==""&&(e[t.group]=a)}),Object.keys(e).length?e:null},inputError(e){const t=(this.result.errors??[]).find(a=>a.field===`inputs.${e}`);return t?{code:t.code,detail:t.message}:null},holesInput(){if(!this.holePattern)return null;const{count:e,diameterMm:t,edgeMm:a}=this.input.holes,n={source:"manual"};return this.holeCountByCustomer&&e&&(n.count=e),t&&(n.diameterMm=t),a&&(n.edgeMm=a),n},panelizationInput(){const{direction:e,panels:t,overlap:a,comment:n}=this.input.panelization,s={direction:e};return t&&(s.panels=t),a!=null&&a!==""&&(s.overlap=a),n&&(s.comment=n),s},sourceLabel(e){return e.startsWith("option:")?e.slice(7):this.$tc(`ld-mensura.calculation.test.sources.${e}`)},num(e,t=2){return v(e,t)},money(e){return $(e)}}};export{x as default};
