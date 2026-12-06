import{normalizeTiers as g}from"./index-tzq2Ol5I.js";const f={template:`
<div class="lm-group-tiers">
    <sw-empty-state
        v-if="!rows.length"
        :title="$tc('ld-mensura.groupTiers.emptyTitle')"
        :subline="$tc('ld-mensura.groupTiers.emptySubline')"
        icon="regular-users"
        :absolute="false"
    >
        <template #actions>
            <mt-button variant="secondary" :disabled="disabled || undefined" @click="add">
                {{ $tc('ld-mensura.groupTiers.add') }}
            </mt-button>
            <mt-button variant="secondary" :disabled="disabled || undefined" @click="openWizard">
                <mt-icon name="regular-calculator" size="14px" /> {{ $tc('ld-mensura.groupTiers.wizard.open') }}
            </mt-button>
        </template>
    </sw-empty-state>
    <template v-else>
        <div v-for="row in rows" :key="row.id" class="lm-group-tiers__item">
            <div class="lm-group-tiers__head" :class="{ 'is--material': level === 'material' }">
                <sw-entity-single-select
                    v-model:value="row.customerGroupId"
                    entity="customer_group"
                    label-property="name"
                    :criteria="groupCriteria(row)"
                    :label="$tc('ld-mensura.groupTiers.group')"
                    :help-text="$tc('ld-mensura.groupTiers.helpGroup')"
                    :disabled="disabled || undefined"
                />
                <mt-number-field
                    v-if="level === 'material'"
                    v-model="row.priceSale"
                    :digits="4"
                    :label="$tc('ld-mensura.groupTiers.priceSale', { unit })"
                    :help-text="$tc('ld-mensura.groupTiers.helpPriceSale')"
                    :placeholder="basePrice !== null && basePrice !== undefined ? $tc('ld-mensura.groupTiers.placeholderBase', { price: basePrice }) : undefined"
                    :disabled="disabled || undefined"
                />
                <mt-button
                    size="small"
                    variant="secondary"
                    square
                    :aria-label="$tc('ld-mensura.groupTiers.remove')"
                    :disabled="disabled || undefined"
                    @click="tiers.remove(row.id)"
                >
                    <mt-icon name="regular-trash" size="14px" />
                </mt-button>
            </div>
            <lm-tier-editor
                :value="row.tiers ? { sale: row.tiers } : null"
                :show-purchase="false"
                :disabled="disabled"
                @update:value="row.tiers = $event && $event.sale && $event.sale.basis !== 'none' ? $event.sale : null"
            />
        </div>
        <div class="lm-group-tiers__actions">
            <mt-button size="small" variant="secondary" :disabled="disabled || undefined" @click="add">
                <mt-icon name="regular-plus-circle" size="14px" /> {{ $tc('ld-mensura.groupTiers.add') }}
            </mt-button>
            <mt-button size="small" variant="secondary" :disabled="disabled || undefined" @click="openWizard">
                <mt-icon name="regular-calculator" size="14px" /> {{ $tc('ld-mensura.groupTiers.wizard.open') }}
            </mt-button>
        </div>
    </template>

    <sw-modal
        v-if="wizard"
        :title="$tc('ld-mensura.groupTiers.wizard.title')"
        variant="large"
        @modal-close="wizard = null"
    >
        <p class="lm-muted lm-card-intro">{{ $tc('ld-mensura.groupTiers.wizard.intro') }}</p>
        <sw-container columns="repeat(auto-fit, minmax(220px, 1fr))" gap="0 30px">
            <sw-entity-single-select
                v-model:value="wizard.targetGroupId"
                entity="customer_group"
                label-property="name"
                :label="$tc('ld-mensura.groupTiers.wizard.target')"
                :help-text="$tc('ld-mensura.groupTiers.wizard.helpTarget')"
            />
            <mt-number-field
                v-model="wizard.percent"
                :digits="2"
                :label="$tc('ld-mensura.groupTiers.wizard.percent')"
                :help-text="$tc('ld-mensura.groupTiers.wizard.helpPercent')"
                :placeholder="$tc('ld-mensura.groupTiers.wizard.placeholderPercent')"
            />
        </sw-container>
        <p class="lm-muted">
            <mt-icon name="regular-info-circle" size="14px" />
            {{ preview.sourceLabel }}
        </p>

        <mt-banner v-if="!preview.hasSource" variant="attention">
            {{ $tc('ld-mensura.groupTiers.wizard.noSource') }}
        </mt-banner>
        <template v-else>
            <table class="lm-breakdown lm-group-tiers__preview">
                <thead>
                    <tr>
                        <th>{{ $tc('ld-mensura.groupTiers.wizard.colStep') }}</th>
                        <th>{{ $tc('ld-mensura.groupTiers.wizard.colSource') }}</th>
                        <th>{{ $tc('ld-mensura.groupTiers.wizard.colNew', { group: targetName }) }}</th>
                        <th v-if="targetRow">{{ $tc('ld-mensura.groupTiers.wizard.colOld') }}</th>
                    </tr>
                </thead>
                <tbody>
                    <tr v-for="(line, index) in preview.lines" :key="index">
                        <td>{{ line.label }}</td>
                        <td>{{ line.source }}</td>
                        <td><strong>{{ line.result }}</strong></td>
                        <td v-if="targetRow">{{ line.old }}</td>
                    </tr>
                </tbody>
            </table>
            <p v-if="preview.hasDiscount" class="lm-muted">{{ $tc('ld-mensura.groupTiers.wizard.hintDiscount') }}</p>
        </template>

        <template v-if="targetHasValues">
            <mt-banner variant="attention">
                {{ $tc('ld-mensura.groupTiers.wizard.warnOverwrite', { group: targetName }) }}
            </mt-banner>
            <mt-checkbox
                :checked="wizard.confirmOverwrite"
                :label="$tc('ld-mensura.groupTiers.wizard.confirmOverwrite', { group: targetName })"
                :help-text="$tc('ld-mensura.groupTiers.wizard.helpConfirmOverwrite')"
                @update:checked="wizard.confirmOverwrite = $event"
            />
        </template>

        <template #modal-footer>
            <mt-button variant="secondary" @click="wizard = null">
                {{ $tc('global.default.cancel') }}
            </mt-button>
            <mt-button variant="primary" :disabled="!canApply || undefined" @click="applyWizard">
                {{ $tc('ld-mensura.groupTiers.wizard.apply', { group: targetName }) }}
            </mt-button>
        </template>
    </sw-modal>
</div>`,inject:["repositoryFactory"],props:{tiers:{type:Object,required:!0},level:{type:String,required:!0},ownerId:{type:String,required:!0},basePrice:{type:Number,required:!1,default:null},baseTiers:{type:[Object,Array],required:!1,default:null},baseLegacyBasis:{type:String,required:!1,default:null},unit:{type:String,required:!1,default:"€/m²"},disabled:{type:Boolean,required:!1,default:!1}},data(){return{wizard:null,groupNames:{},resellerGroupId:null}},computed:{rows(){return[...this.tiers]},targetRow(){var e;return(e=this.wizard)!=null&&e.targetGroupId&&this.rows.find(r=>r.customerGroupId===this.wizard.targetGroupId)||null},targetName(){var e;return this.groupNames[(e=this.wizard)==null?void 0:e.targetGroupId]||this.$tc("ld-mensura.groupTiers.wizard.targetFallback")},targetHasValues(){var r,t;const e=this.targetRow;return!!e&&(e.priceSale!==null&&e.priceSale!==void 0||!!((t=(r=e.tiers)==null?void 0:r.steps)!=null&&t.length))},source(){var i;const e=this.resellerGroupId?this.rows.find(a=>a.customerGroupId===this.resellerGroupId):null,r=g(this.baseTiers,this.baseLegacyBasis).sale,t=r.basis!=="none"?r:null;return e&&e.customerGroupId!==((i=this.wizard)==null?void 0:i.targetGroupId)?{own:!0,price:e.priceSale??this.basePrice,tiers:e.tiers&&e.tiers.basis!=="none"?e.tiers:t}:{own:!1,price:this.basePrice,tiers:t}},preview(){var p;const e=this.factor,r=[],t=c=>this.formatPrice(c),i=this.targetRow,a=((p=i==null?void 0:i.tiers)==null?void 0:p.steps)||[];let l=!1,n=null,o=null;if(this.level==="material"&&this.source.price!==null&&this.source.price!==void 0&&(n=this.round(this.source.price*e),r.push({label:this.$tc("ld-mensura.groupTiers.priceSale",{unit:this.unit}),source:t(this.source.price),result:e===null?"–":t(n),old:i?t(i.priceSale):""})),this.source.tiers){const c=this.$tc(`ld-mensura.tiers.bases.${this.source.tiers.basis}`);o={basis:this.source.tiers.basis,steps:this.source.tiers.steps.map((s,w)=>{const d=s.discount!==void 0&&s.discount!==null;l=l||d;const m=d?{from:s.from,discount:s.discount}:{from:s.from,price:s.price===null||s.price===void 0?null:this.round(s.price*e)},u=a[w];return r.push({label:this.$tc("ld-mensura.groupTiers.wizard.stepLabel",{from:this.formatNumber(s.from),basis:c}),source:d?`−${this.formatNumber(s.discount)} %`:t(s.price),result:e===null?"–":d?`−${this.formatNumber(s.discount)} %`:t(m.price),old:u?u.discount!==void 0&&u.discount!==null?`−${this.formatNumber(u.discount)} %`:t(u.price):""}),m})}}const h=this.source.own?this.$tc("ld-mensura.groupTiers.wizard.sourceOwn",{group:this.groupNames[this.resellerGroupId]||""}):this.$tc(this.level==="material"?"ld-mensura.groupTiers.wizard.sourceBaseMaterial":"ld-mensura.groupTiers.wizard.sourceBaseCalculation");return{lines:r,hasDiscount:l,hasSource:r.length>0,price:n,tiers:o,sourceLabel:h}},factor(){var r;const e=(r=this.wizard)==null?void 0:r.percent;return e==null||e===""?null:1+Number(e)/100},canApply(){return!!this.wizard&&!!this.wizard.targetGroupId&&this.wizard.targetGroupId!==this.resellerGroupId&&this.factor!==null&&this.factor>0&&this.preview.hasSource&&(!this.targetHasValues||this.wizard.confirmOverwrite)}},methods:{groupCriteria(e){const r=Shopware.Data.Criteria,t=new r(1,25),i=this.rows.filter(a=>a.id!==e.id&&a.customerGroupId).map(a=>a.customerGroupId);return i.length&&t.addFilter(r.not("AND",[r.equalsAny("id",i)])),t},async openWizard(){this.wizard={targetGroupId:null,percent:null,confirmOverwrite:!1};const e=Shopware.Data.Criteria,r=new e(1,100),t=await this.repositoryFactory.create("customer_group").search(r),i={};let a=null;t.forEach(l=>{var o;const n=((o=l.translated)==null?void 0:o.name)||l.name||"";i[l.id]=n,n==="Gewerbe"&&(a=l.id),n==="Wiederverkäufer"&&(this.resellerGroupId=l.id)}),this.groupNames=i,this.wizard&&!this.wizard.targetGroupId&&(this.wizard.targetGroupId=a)},applyWizard(){if(!this.canApply)return;const e=this.targetRow||this.add();e.customerGroupId=this.wizard.targetGroupId,this.level==="material"&&(e.priceSale=this.preview.price),e.tiers=this.preview.tiers,this.wizard=null},round(e){return Math.round(Number(e)*100)/100},formatNumber(e){return e==null||e===""?"–":Number(e).toLocaleString("de-DE",{maximumFractionDigits:4})},formatPrice(e){return e==null||e===""?"–":`${Number(e).toLocaleString("de-DE",{minimumFractionDigits:2,maximumFractionDigits:4})} €`},add(){const e=this.repositoryFactory.create("ld_mensura_customer_group_tier").create();return Object.assign(e,{customerGroupId:null,materialId:this.level==="material"?this.ownerId:null,calculationId:this.level==="calculation"?this.ownerId:null,priceSale:null,tiers:null}),this.tiers.add(e),e}}};export{f as default};
