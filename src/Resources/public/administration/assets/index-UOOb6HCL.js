import{m as $}from"./margin-JVw6e8kY.js";import{c as y,b as w,l as x}from"./format-Dxp1yOAj.js";import{f as k,g as _}from"./ld-mensura-Cdbg58S0.js";const v=_("/_action/ld-mensura"),S={template:`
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
</div>`,inject:["repositoryFactory"],mixins:[Shopware.Mixin.getByName("notification")],props:{source:{type:Object,required:!0},reloadKey:{type:[Number,String],required:!1,default:0}},data(){return{isLoading:!1,configurator:null,loadError:null,response:null,input:{materialId:null,width:1e3,height:500,motifs:1,perMotif:1,customerGroupId:null,options:{},inputs:{},deliveryValue:null,panelization:{direction:"auto",panels:null,overlap:null,comment:""},holes:{count:null,diameterMm:null,edgeMm:null}}}},computed:{language(){return x()},materials(){var t;return((t=this.configurator)==null?void 0:t.materials)??[]},materialOptions(){const t=new Set(this.materials.map(e=>{var a;return(a=e.calculation)==null?void 0:a.technicalName}));return this.materials.map(e=>{var a;return{value:e.id,label:t.size>1?`${e.name} · ${(a=e.calculation)==null?void 0:a.name}`:e.name}})},selectedMaterial(){return this.materials.find(t=>t.id===this.input.materialId)??null},groupChoices(){var n,s,i,u,c,p,d;const t=(n=this.selectedMaterial)==null?void 0:n.technicalName,e=((u=(i=(s=this.response)==null?void 0:s.result)==null?void 0:i.configuration)==null?void 0:u.options)??null,a=((p=(c=this.response)==null?void 0:c.result)==null?void 0:p.activeGroups)??[];return(((d=this.configurator)==null?void 0:d.groups)??[]).filter(l=>l.type!=="format"&&l.mode!=="hidden").filter(l=>l.visibleWhen!=="oversize"||a.includes(l.technicalName)).filter(l=>{var r,h;return!e||l.type==="delivery"||l.technicalName in e||(((h=(r=this.response)==null?void 0:r.result)==null?void 0:h.errors)??[]).some(o=>o.field===`options.${l.technicalName}`)}).map(l=>({technicalName:l.technicalName,type:l.type,label:l.mode==="fixed"?`${l.name} (${this.$tc("ld-mensura.profile.modes.fixed")})`:l.name,options:l.values.filter(r=>!r.availableForMaterials||r.availableForMaterials.includes(t)).map(r=>({value:r.technicalName,label:r.name}))})).filter(l=>l.options.length>0)},result(){var t;return((t=this.response)==null?void 0:t.result)??{}},inputChoices(){var t;return(((t=this.configurator)==null?void 0:t.groups)??[]).filter(e=>e.type==="standard"&&e.mode!=="hidden").map(e=>{const a=this.input.options[e.technicalName],n=(e.values??[]).find(s=>s.technicalName===a);return n!=null&&n.input?{group:e.technicalName,...n.input}:null}).filter(Boolean)},resultInputs(){var e;const t=((e=this.result.configuration)==null?void 0:e.inputs)??{};return Object.keys(t).map(a=>{var n;return{group:a,label:((n=this.inputChoices.find(s=>s.group===a))==null?void 0:n.label)||a,text:t[a]}})},holePattern(){var s,i;const t=(((s=this.configurator)==null?void 0:s.groups)??[]).find(u=>u.type==="holes"),e=t?this.input.options[t.technicalName]:null,a=(i=t==null?void 0:t.values)==null?void 0:i.find(u=>u.technicalName===e),n=(a==null?void 0:a.holePattern)??null;return n&&n!=="none"?n:null},holeCountByCustomer(){return this.holePattern==="even"||this.holePattern==="contour"},showPanelInputs(){var t,e,a;return((e=(t=this.selectedMaterial)==null?void 0:t.panelization)==null?void 0:e.allowed)===!0&&((a=this.result.panelization)==null?void 0:a.required)===!0},directionOptions(){return["auto","vertical","horizontal"].map(t=>({value:t,label:this.$tc(`ld-mensura.calculation.test.panel.directions.${t}`)}))},panelPlan(){var t;return((t=this.result.panelization)==null?void 0:t.plan)??null},panelSketch(){var n,s;const t=((n=this.result.configuration)==null?void 0:n.format)??{width:1,height:1},e=360/Math.max(t.width,t.height),a=i=>Math.round(i*e*10)/10;return{viewBox:`-2 -2 ${a(t.width)+4} ${a(t.height)+4}`,width:a(t.width),height:a(t.height),pieces:(((s=this.panelPlan)==null?void 0:s.pieces)??[]).map(i=>({x:a(i.x),y:a(i.y),width:a(i.width),height:a(i.height)}))}},margins(){var t;return((t=this.response)==null?void 0:t.margins)??null},hasGroupMargins(){var t;return(((t=this.margins)==null?void 0:t.tiers)??[]).some(e=>!!e.customerGroup)},margin(){var e;if(!((e=this.response)!=null&&e.purchase))return null;const t=this.margins?{marginMin:this.margins.minMargin,marginMax:this.margins.targetMargin}:void 0;return $(this.response.purchase.total,this.response.sale.total,t)},rows(){var p,d,l,r,h;const t=((p=this.response)==null?void 0:p.sale)??{},e=((d=this.response)==null?void 0:d.purchase)??{},a=(o,g)=>(o.lines??[]).find(m=>m.key===g),n=(o,g,m=2,f=` ${this.$tc("ld-mensura.price.unitCurrency")}`)=>{const b=a(o,g);return b&&b.amount!==void 0?`${this.num(b.amount,m)}${f}`:"–"},s=[{key:"material",label:this.$tc("ld-mensura.calculation.test.lineMaterial"),sale:n(t,"material",4,` ${this.$tc("ld-mensura.price.unitPerSqm")}`),purchase:n(e,"material",4,` ${this.$tc("ld-mensura.price.unitPerSqm")}`)}],i=a(t,"tierSource");i&&s.push({key:"tierSource",label:this.$tc("ld-mensura.calculation.test.lineTierSource"),sale:this.tierSourceText(i),purchase:"–"});const u=((l=a(t,"components"))==null?void 0:l.items)??[],c=((r=a(e,"components"))==null?void 0:r.items)??[];return u.forEach((o,g)=>{const m=c.find(f=>f.source===o.source&&f.type===o.type);s.push({key:`component-${g}`,label:`${this.sourceLabel(o.source)} · ${this.$tc(`ld-mensura.components.types.${o.type}`)}`,sale:this.num(o.amount,4),purchase:m?this.num(m.amount,4):"–"})}),s.push({key:"piece",label:this.$tc("ld-mensura.calculation.test.linePiece"),sale:n(t,"piece",4),purchase:n(e,"piece",4)},{key:"quantity",label:this.$tc("ld-mensura.calculation.test.lineQuantity"),sale:this.num(t.quantity,0),purchase:this.num(e.quantity??null,0)},{key:"setup",label:this.$tc("ld-mensura.calculation.test.lineSetup"),sale:n(t,"setup"),purchase:n(e,"setup")},{key:"tier",label:this.$tc("ld-mensura.calculation.test.lineTier"),sale:n(t,"tierDiscountPercent",1," %"),purchase:n(e,"tierDiscountPercent",1," %")},{key:"percent",label:this.$tc("ld-mensura.calculation.test.linePercent"),sale:n(t,"percent",1," %"),purchase:n(e,"percent",1," %")},...(h=this.response)!=null&&h.logistics?[{key:"logistics",label:this.$tc("ld-mensura.calculation.test.lineLogistics",{share:this.num(this.response.logistics.sharePercent,1)}),sale:this.money(this.response.logistics.sale),purchase:"–"}]:[],{key:"subtotal",label:this.$tc("ld-mensura.calculation.test.lineSubtotal"),sale:n(t,"subtotal"),purchase:n(e,"subtotal")},{key:"minimum",label:this.$tc("ld-mensura.calculation.test.lineMinimum"),sale:n(t,"minimum"),purchase:n(e,"minimum")},{key:"group",label:this.$tc("ld-mensura.calculation.test.lineCustomerGroup"),sale:n(t,"customerGroupPercent",1," %"),purchase:"–"},{key:"total",label:this.$tc("ld-mensura.calculation.test.total"),sale:this.money(t.total),purchase:this.money(e.total??null)}),s}},watch:{"input.materialId"(){this.response=null},reloadKey(){this.loadConfigurator()}},created(){this.loadConfigurator()},methods:{stateKey(t){return{red:"err",yellow:"warn",green:"ok"}[t]??"off"},basisList(t){return Object.entries(t).map(([e,a])=>`${this.$tc(`ld-mensura.margin.sides.${e}`)}: ${this.$tc(`ld-mensura.tiers.bases.${a}`)}`).join(" · ")},tierSourceText(t){const e=s=>{const i=t[s]??{},u=this.$tc(`ld-mensura.calculation.test.tierSources.${i.source??"base"}`),c=i.from!==null&&i.from!==void 0?` ${this.$tc("ld-mensura.calculation.test.tierFrom",{from:this.num(i.from,2)})}`:"";return`${this.$tc(`ld-mensura.calculation.test.tierLevel.${s}`)}: ${u}${c}`},a=[e("material"),e("calculation")];t.surchargeExempt&&t.rate!==null&&t.rate!==void 0&&a.push(this.$tc("ld-mensura.calculation.test.tierExempt",{rate:this.num(t.rate,4)}));const n=t.floor;if(n&&n.below){const s={rate:this.num(t.rate,2),floor:this.num(n.floor,2),min:this.num(n.minMargin,0)};a.push(this.$tc(n.applied?"ld-mensura.margin.floorApplied":"ld-mensura.margin.floorInactive",0,s))}return a.join(" · ")},async loadConfigurator(){var t,e,a;this.loadError=null;try{const n=await v.post("/test-configurator",{...this.source,customerGroupId:this.input.customerGroupId,language:this.language});this.configurator=n;const s=n.defaults??{};this.materials.some(i=>i.id===this.input.materialId)||(this.input.materialId=s.materialId??((t=this.materials[0])==null?void 0:t.id)??null,this.source.productId&&(this.input.width=((e=s.format)==null?void 0:e.width)??this.input.width,this.input.height=((a=s.format)==null?void 0:a.height)??this.input.height),this.input.motifs=s.motifs??1,this.input.perMotif=s.perMotif??1,this.input.options={...s.options??{}},this.input.deliveryValue=s.deliveryValue??null)}catch(n){this.configurator=null,this.loadError=k(n).code??"error"}},setOption(t,e){if(t.type==="delivery"){this.input.deliveryValue=e;return}this.input.options={...this.input.options,[t.technicalName]:e}},async calculate(){this.isLoading=!0;try{const t=await v.post("/test-calculate",{...this.source,customerGroupId:this.input.customerGroupId,language:this.language,configuration:{materialId:this.input.materialId,format:{width:this.input.width,height:this.input.height},motifs:this.input.motifs,perMotif:this.input.perMotif,options:this.input.options,...this.inputsInput()?{inputs:this.inputsInput()}:{},deliveryValue:this.input.deliveryValue,panelization:this.panelizationInput(),...this.holesInput()?{holes:this.holesInput()}:{}}});this.response=t,this.input.options={...t.result.configuration.options},this.input.deliveryValue=t.result.configuration.deliveryValue??this.input.deliveryValue}catch{this.createNotificationError({message:this.$tc("ld-mensura.calculation.test.error")})}finally{this.isLoading=!1}},inputsInput(){const t={};return this.inputChoices.forEach(e=>{const a=String(this.input.inputs[e.group]??"").trim();a!==""&&(t[e.group]=a)}),Object.keys(t).length?t:null},inputError(t){const e=(this.result.errors??[]).find(a=>a.field===`inputs.${t}`);return e?{code:e.code,detail:e.message}:null},holesInput(){if(!this.holePattern)return null;const{count:t,diameterMm:e,edgeMm:a}=this.input.holes,n={source:"manual"};return this.holeCountByCustomer&&t&&(n.count=t),e&&(n.diameterMm=e),a&&(n.edgeMm=a),n},panelizationInput(){const{direction:t,panels:e,overlap:a,comment:n}=this.input.panelization,s={direction:t};return e&&(s.panels=e),a!=null&&a!==""&&(s.overlap=a),n&&(s.comment=n),s},sourceLabel(t){return t.startsWith("option:")?t.slice(7):this.$tc(`ld-mensura.calculation.test.sources.${t}`)},num(t,e=2){return w(t,{digits:e})},money(t){return y(t)}}};export{S as default};
