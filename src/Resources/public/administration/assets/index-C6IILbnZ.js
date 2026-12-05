import{a as $,f as y,m as v}from"./margin-fIe6izj8.js";const x={template:`
<div class="lm-testcalc">
    <mt-card position-identifier="lm-testcalc-input" :title="$tc('ld-mensura.calculation.test.cardInput')">
        <p class="lm-muted lm-card-intro">{{ $tc('ld-mensura.calculation.test.intro') }}</p>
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
        <span class="lm-muted lm-testcalc__note">{{ $tc('ld-mensura.calculation.test.noteSaved') }}</span>
    </mt-card>

    <mt-card v-if="response" position-identifier="lm-testcalc-result" :title="$tc('ld-mensura.calculation.test.cardResult')">
        <div v-if="!result.valid" class="lm-testcalc__errors">
            <mt-banner v-for="error in result.errors" :key="error.code" variant="critical" :title="error.code">{{ error.message }}</mt-banner>
        </div>
        <template v-else>
            <div class="lm-header__stats lm-testcalc__stats">
                <span class="lm-header__stat"><b>{{ money(result.price.total) }}</b>{{ $tc('ld-mensura.calculation.test.total') }}</span>
                <span class="lm-header__stat"><b>{{ money(result.price.perPiece) }}</b>{{ $tc('ld-mensura.calculation.test.perPiece') }}</span>
                <span class="lm-header__stat"><b>{{ money(result.price.perSqm) }}</b>{{ $tc('ld-mensura.calculation.test.perSqm') }}</span>
                <span v-if="response.purchase" class="lm-header__stat"><b>{{ money(response.purchaseTotal) }}</b>{{ $tc('ld-mensura.calculation.test.purchaseTotal') }}</span>
                <span v-if="response.purchase" class="lm-header__stat" :class="{ 'is--warn': margin && margin.state !== 'ok' }"><b>{{ money(response.contributionMargin) }}</b>{{ $tc('ld-mensura.calculation.test.contributionOnly') }}</span>
                <span v-if="response.purchase" class="lm-header__stat" :class="{ 'is--warn': margin && margin.state !== 'ok' }"><b>{{ response.marginPercent !== null ? num(response.marginPercent, 1) + ' %' : '–' }}</b>{{ $tc('ld-mensura.calculation.test.marginPercent') }}</span>
            </div>
            <mt-banner v-if="response.logistics?.warn" variant="attention" :title="$tc('ld-mensura.calculation.test.logisticsWarnTitle')">
                {{ $tc('ld-mensura.calculation.test.logisticsWarn', { share: num(response.logistics.sharePercent, 1), limit: num(response.logistics.warnPercent, 0) }) }}
            </mt-banner>
            <mt-banner v-for="hint in result.hints" :key="hint.code" variant="info">{{ hint.message }}</mt-banner>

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
                <p class="lm-muted">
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
            <p class="lm-muted">
                {{ $tc('ld-mensura.calculation.test.areaLine', { piece: num(response.areas?.piece, 4), total: num(response.areas?.total, 4), billed: num(response.areas?.billed, 4) }) }}
                <template v-if="response.weight"> · {{ $tc('ld-mensura.calculation.test.weightLine', { total: num(response.weight.total, 2) }) }}</template>
            </p>
        </template>
    </mt-card>
</div>`,inject:["repositoryFactory"],mixins:[Shopware.Mixin.getByName("notification")],props:{source:{type:Object,required:!0},reloadKey:{type:[Number,String],required:!1,default:0}},data(){return{isLoading:!1,configurator:null,loadError:null,response:null,input:{materialId:null,width:1e3,height:500,motifs:1,perMotif:1,customerGroupId:null,options:{},deliveryValue:null,panelization:{direction:"auto",panels:null,overlap:null,comment:""},holes:{count:null,diameterMm:null,edgeMm:null}}}},computed:{httpClient(){return Shopware.Application.getContainer("init").httpClient},requestHeaders(){return{Authorization:`Bearer ${Shopware.Context.api.authToken.access}`}},language(){return Shopware.Store.get("session").currentLocale??"de-DE"},materials(){var e;return((e=this.configurator)==null?void 0:e.materials)??[]},materialOptions(){const e=new Set(this.materials.map(t=>{var a;return(a=t.calculation)==null?void 0:a.technicalName}));return this.materials.map(t=>{var a;return{value:t.id,label:e.size>1?`${t.name} · ${(a=t.calculation)==null?void 0:a.name}`:t.name}})},selectedMaterial(){return this.materials.find(e=>e.id===this.input.materialId)??null},groupChoices(){var l,n,s,r,c,o,m;const e=(l=this.selectedMaterial)==null?void 0:l.technicalName,t=((r=(s=(n=this.response)==null?void 0:n.result)==null?void 0:s.configuration)==null?void 0:r.options)??null,a=((o=(c=this.response)==null?void 0:c.result)==null?void 0:o.activeGroups)??[];return(((m=this.configurator)==null?void 0:m.groups)??[]).filter(i=>i.type!=="format"&&i.mode!=="hidden").filter(i=>i.visibleWhen!=="oversize"||a.includes(i.technicalName)).filter(i=>{var u,d;return!t||i.type==="delivery"||i.technicalName in t||(((d=(u=this.response)==null?void 0:u.result)==null?void 0:d.errors)??[]).some(p=>p.field===`options.${i.technicalName}`)}).map(i=>({technicalName:i.technicalName,type:i.type,label:i.mode==="fixed"?`${i.name} (${this.$tc("ld-mensura.profile.modes.fixed")})`:i.name,options:i.values.filter(u=>!u.availableForMaterials||u.availableForMaterials.includes(e)).map(u=>({value:u.technicalName,label:u.name}))})).filter(i=>i.options.length>0)},result(){var e;return((e=this.response)==null?void 0:e.result)??{}},holePattern(){var n,s;const e=(((n=this.configurator)==null?void 0:n.groups)??[]).find(r=>r.type==="holes"),t=e?this.input.options[e.technicalName]:null,a=(s=e==null?void 0:e.values)==null?void 0:s.find(r=>r.technicalName===t),l=(a==null?void 0:a.holePattern)??null;return l&&l!=="none"?l:null},holeCountByCustomer(){return this.holePattern==="even"||this.holePattern==="contour"},showPanelInputs(){var e,t,a;return((t=(e=this.selectedMaterial)==null?void 0:e.panelization)==null?void 0:t.allowed)===!0&&((a=this.result.panelization)==null?void 0:a.required)===!0},directionOptions(){return["auto","vertical","horizontal"].map(e=>({value:e,label:this.$tc(`ld-mensura.calculation.test.panel.directions.${e}`)}))},panelPlan(){var e;return((e=this.result.panelization)==null?void 0:e.plan)??null},panelSketch(){var l,n;const e=((l=this.result.configuration)==null?void 0:l.format)??{width:1,height:1},t=360/Math.max(e.width,e.height),a=s=>Math.round(s*t*10)/10;return{viewBox:`-2 -2 ${a(e.width)+4} ${a(e.height)+4}`,width:a(e.width),height:a(e.height),pieces:(((n=this.panelPlan)==null?void 0:n.pieces)??[]).map(s=>({x:a(s.x),y:a(s.y),width:a(s.width),height:a(s.height)}))}},margin(){var e;return(e=this.response)!=null&&e.purchase?v(this.response.purchase.total,this.response.sale.total):null},rows(){var o,m,i,u,d;const e=((o=this.response)==null?void 0:o.sale)??{},t=((m=this.response)==null?void 0:m.purchase)??{},a=(p,f)=>(p.lines??[]).find(h=>h.key===f),l=(p,f,h=2,g=` ${this.$tc("ld-mensura.price.unitCurrency")}`)=>{const b=a(p,f);return b&&b.amount!==void 0?`${this.num(b.amount,h)}${g}`:"–"},n=[{key:"material",label:this.$tc("ld-mensura.calculation.test.lineMaterial"),sale:l(e,"material",4,` ${this.$tc("ld-mensura.price.unitPerSqm")}`),purchase:l(t,"material",4,` ${this.$tc("ld-mensura.price.unitPerSqm")}`)}],s=a(e,"tierSource");s&&n.push({key:"tierSource",label:this.$tc("ld-mensura.calculation.test.lineTierSource"),sale:this.tierSourceText(s),purchase:"–"});const r=((i=a(e,"components"))==null?void 0:i.items)??[],c=((u=a(t,"components"))==null?void 0:u.items)??[];return r.forEach((p,f)=>{const h=c.find(g=>g.source===p.source&&g.type===p.type);n.push({key:`component-${f}`,label:`${this.sourceLabel(p.source)} · ${this.$tc(`ld-mensura.components.types.${p.type}`)}`,sale:this.num(p.amount,4),purchase:h?this.num(h.amount,4):"–"})}),n.push({key:"piece",label:this.$tc("ld-mensura.calculation.test.linePiece"),sale:l(e,"piece",4),purchase:l(t,"piece",4)},{key:"quantity",label:this.$tc("ld-mensura.calculation.test.lineQuantity"),sale:this.num(e.quantity,0),purchase:this.num(t.quantity??null,0)},{key:"setup",label:this.$tc("ld-mensura.calculation.test.lineSetup"),sale:l(e,"setup"),purchase:l(t,"setup")},{key:"tier",label:this.$tc("ld-mensura.calculation.test.lineTier"),sale:l(e,"tierDiscountPercent",1," %"),purchase:l(t,"tierDiscountPercent",1," %")},{key:"percent",label:this.$tc("ld-mensura.calculation.test.linePercent"),sale:l(e,"percent",1," %"),purchase:l(t,"percent",1," %")},...(d=this.response)!=null&&d.logistics?[{key:"logistics",label:this.$tc("ld-mensura.calculation.test.lineLogistics",{share:this.num(this.response.logistics.sharePercent,1)}),sale:this.money(this.response.logistics.sale),purchase:"–"}]:[],{key:"subtotal",label:this.$tc("ld-mensura.calculation.test.lineSubtotal"),sale:l(e,"subtotal"),purchase:l(t,"subtotal")},{key:"minimum",label:this.$tc("ld-mensura.calculation.test.lineMinimum"),sale:l(e,"minimum"),purchase:l(t,"minimum")},{key:"group",label:this.$tc("ld-mensura.calculation.test.lineCustomerGroup"),sale:l(e,"customerGroupPercent",1," %"),purchase:"–"},{key:"total",label:this.$tc("ld-mensura.calculation.test.total"),sale:this.money(e.total),purchase:this.money(t.total??null)}),n}},watch:{"input.materialId"(){this.response=null},reloadKey(){this.loadConfigurator()}},created(){this.loadConfigurator()},methods:{tierSourceText(e){const t=l=>{const n=e[l]??{},s=this.$tc(`ld-mensura.calculation.test.tierSources.${n.source??"base"}`),r=n.from!==null&&n.from!==void 0?` ${this.$tc("ld-mensura.calculation.test.tierFrom",{from:this.num(n.from,2)})}`:"";return`${this.$tc(`ld-mensura.calculation.test.tierLevel.${l}`)}: ${s}${r}`},a=[t("material"),t("calculation")];return e.surchargeExempt&&e.rate!==null&&e.rate!==void 0&&a.push(this.$tc("ld-mensura.calculation.test.tierExempt",{rate:this.num(e.rate,4)})),a.join(" · ")},async loadConfigurator(){var e,t,a,l,n,s,r;this.loadError=null;try{const{data:c}=await this.httpClient.post("/_action/ld-mensura/test-configurator",{...this.source,customerGroupId:this.input.customerGroupId,language:this.language},{headers:this.requestHeaders});this.configurator=c;const o=c.defaults??{};this.materials.some(m=>m.id===this.input.materialId)||(this.input.materialId=o.materialId??((e=this.materials[0])==null?void 0:e.id)??null,this.source.productId&&(this.input.width=((t=o.format)==null?void 0:t.width)??this.input.width,this.input.height=((a=o.format)==null?void 0:a.height)??this.input.height),this.input.motifs=o.motifs??1,this.input.perMotif=o.perMotif??1,this.input.options={...o.options??{}},this.input.deliveryValue=o.deliveryValue??null)}catch(c){this.configurator=null,this.loadError=((r=(s=(n=(l=c==null?void 0:c.response)==null?void 0:l.data)==null?void 0:n.errors)==null?void 0:s[0])==null?void 0:r.code)??"error"}},setOption(e,t){if(e.type==="delivery"){this.input.deliveryValue=t;return}this.input.options={...this.input.options,[e.technicalName]:t}},async calculate(){this.isLoading=!0;try{const{data:e}=await this.httpClient.post("/_action/ld-mensura/test-calculate",{...this.source,customerGroupId:this.input.customerGroupId,language:this.language,configuration:{materialId:this.input.materialId,format:{width:this.input.width,height:this.input.height},motifs:this.input.motifs,perMotif:this.input.perMotif,options:this.input.options,deliveryValue:this.input.deliveryValue,panelization:this.panelizationInput(),...this.holesInput()?{holes:this.holesInput()}:{}}},{headers:this.requestHeaders});this.response=e,this.input.options={...e.result.configuration.options},this.input.deliveryValue=e.result.configuration.deliveryValue??this.input.deliveryValue}catch{this.createNotificationError({message:this.$tc("ld-mensura.calculation.test.error")})}finally{this.isLoading=!1}},holesInput(){if(!this.holePattern)return null;const{count:e,diameterMm:t,edgeMm:a}=this.input.holes,l={source:"manual"};return this.holeCountByCustomer&&e&&(l.count=e),t&&(l.diameterMm=t),a&&(l.edgeMm=a),l},panelizationInput(){const{direction:e,panels:t,overlap:a,comment:l}=this.input.panelization,n={direction:e};return t&&(n.panels=t),a!=null&&a!==""&&(n.overlap=a),l&&(n.comment=l),n},sourceLabel(e){return e.startsWith("option:")?e.slice(7):this.$tc(`ld-mensura.calculation.test.sources.${e}`)},num(e,t=2){return y(e,t)},money(e){return $(e)}}};export{x as default};
