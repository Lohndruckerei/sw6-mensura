import{normalizeTiers as f}from"./index-DZijScxI.js";import{D as y,g as $}from"./margin-JVw6e8kY.js";import{c as T,b as g}from"./format-Dxp1yOAj.js";const w=(e,r)=>{const t=Number.isFinite(Number(e))?String(Math.round(Number(e)*1e4)/1e4):"";return Math.min(4,Math.max(r,t.includes(".")?t.split(".")[1].length:0))},b={business:["gewerbe","business"],reseller:["wiederverkäufer","reseller"]};function v(e){if(typeof e!="string")return"";let r=e.trim();if(/[\u00c2-\u00c3][\u0080-\u00bf]/.test(r))try{r=new TextDecoder("utf-8",{fatal:!0}).decode(Uint8Array.from([...r].map(t=>t.charCodeAt(0))))}catch{}return r.toLowerCase()}const k={template:`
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
            <div v-if="showPurchase && floorCheck(row)" class="lm-group-tiers__floor">
                <p v-if="floorCheck(row).basisMismatch" class="lm-tiers__warn">
                    <mt-icon name="regular-exclamation-triangle" size="14px" />
                    {{ $tc('ld-mensura.margin.floorBasisMismatch') }}
                </p>
                <template v-for="line in floorCheck(row).lines" :key="line.from">
                    <ldd-status
                        v-if="line.below"
                        :state="rule.floorActive ? 'warn' : 'off'"
                        :label="floorText(line, row)"
                    />
                </template>
                <ldd-status
                    v-if="!floorCheck(row).basisMismatch && floorCheck(row).lines.length && !floorCheck(row).lines.some((line) => line.below)"
                    state="ok"
                    :label="$tc('ld-mensura.margin.floorNone', { min: fmt(rule.marginMin, 0) })"
                />
            </div>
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
        <p class="ldd-muted lm-card-intro">{{ $tc('ld-mensura.groupTiers.wizard.intro') }}</p>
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
        <p class="ldd-muted">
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
            <p v-if="preview.hasDiscount" class="ldd-muted">{{ $tc('ld-mensura.groupTiers.wizard.hintDiscount') }}</p>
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
</div>`,inject:["repositoryFactory"],props:{tiers:{type:Object,required:!0},level:{type:String,required:!0},ownerId:{type:String,required:!0},basePrice:{type:Number,required:!1,default:null},baseTiers:{type:[Object,Array],required:!1,default:null},baseLegacyBasis:{type:String,required:!1,default:null},unit:{type:String,required:!1,default:"€/m²"},disabled:{type:Boolean,required:!1,default:!1},showPurchase:{type:Boolean,required:!1,default:!1},rule:{type:Object,required:!1,default:()=>y},basePurchase:{type:Number,required:!1,default:null}},data(){return{wizard:null,groupNames:{},resellerGroupId:null}},computed:{rows(){return[...this.tiers]},targetRow(){var e;return(e=this.wizard)!=null&&e.targetGroupId&&this.rows.find(r=>r.customerGroupId===this.wizard.targetGroupId)||null},targetName(){var e;return this.groupNames[(e=this.wizard)==null?void 0:e.targetGroupId]||this.$tc("ld-mensura.groupTiers.wizard.targetFallback")},targetHasValues(){var r,t;const e=this.targetRow;return!!e&&(e.priceSale!==null&&e.priceSale!==void 0||!!((t=(r=e.tiers)==null?void 0:r.steps)!=null&&t.length))},source(){var i;const e=this.resellerGroupId?this.rows.find(a=>a.customerGroupId===this.resellerGroupId):null,r=f(this.baseTiers,this.baseLegacyBasis).sale,t=r.basis!=="none"?r:null;return e&&e.customerGroupId!==((i=this.wizard)==null?void 0:i.targetGroupId)?{own:!0,price:e.priceSale??this.basePrice,tiers:e.tiers&&e.tiers.basis!=="none"?e.tiers:t}:{own:!1,price:this.basePrice,tiers:t}},preview(){var u;const e=this.factor,r=[],t=p=>this.formatPrice(p),i=this.targetRow,a=((u=i==null?void 0:i.tiers)==null?void 0:u.steps)||[];let s=!1,n=null,o=null;if(this.level==="material"&&this.source.price!==null&&this.source.price!==void 0&&(n=this.round(this.source.price*e),r.push({label:this.$tc("ld-mensura.groupTiers.priceSale",{unit:this.unit}),source:t(this.source.price),result:e===null?"–":t(n),old:i?t(i.priceSale):""})),this.source.tiers){const p=this.$tc(`ld-mensura.tiers.bases.${this.source.tiers.basis}`);o={basis:this.source.tiers.basis,steps:this.source.tiers.steps.map((l,z)=>{const m=l.discount!==void 0&&l.discount!==null;s=s||m;const h=m?{from:l.from,discount:l.discount}:{from:l.from,price:l.price===null||l.price===void 0?null:this.round(l.price*e)},d=a[z];return r.push({label:this.$tc("ld-mensura.groupTiers.wizard.stepLabel",{from:this.quantity(l.from),basis:p}),source:m?`−${this.quantity(l.discount)} %`:t(l.price),result:e===null?"–":m?`−${this.quantity(l.discount)} %`:t(h.price),old:d?d.discount!==void 0&&d.discount!==null?`−${this.quantity(d.discount)} %`:t(d.price):""}),h})}}const c=this.source.own?this.$tc("ld-mensura.groupTiers.wizard.sourceOwn",{group:this.groupNames[this.resellerGroupId]||""}):this.$tc(this.level==="material"?"ld-mensura.groupTiers.wizard.sourceBaseMaterial":"ld-mensura.groupTiers.wizard.sourceBaseCalculation");return{lines:r,hasDiscount:s,hasSource:r.length>0,price:n,tiers:o,sourceLabel:c}},factor(){var r;const e=(r=this.wizard)==null?void 0:r.percent;return e==null||e===""?null:1+Number(e)/100},canApply(){return!!this.wizard&&!!this.wizard.targetGroupId&&this.wizard.targetGroupId!==this.resellerGroupId&&this.factor!==null&&this.factor>0&&this.preview.hasSource&&(!this.targetHasValues||this.wizard.confirmOverwrite)}},methods:{floorCheck(e){const r=f(this.baseTiers,this.baseLegacyBasis).purchase,t=$({priceSale:e.priceSale,tiers:e.tiers},this.basePurchase,r,this.rule);return t.basisMismatch||t.lines.length?t:null},floorText(e,r){var s,n,o;const t={from:this.quantity(e.from),rate:this.fmt(e.rate,2),floor:this.fmt(e.floor,2),min:this.fmt(this.rule.marginMin,0)},i=this.$tc(this.rule.floorActive?"ld-mensura.margin.floorActive":"ld-mensura.margin.floorInactive",0,t),a=(s=r.tiers)!=null&&s.basis&&r.tiers.basis!=="none"?` ${this.$tc(`ld-mensura.tiers.bases.${r.tiers.basis}`)}`:"";return(o=(n=r.tiers)==null?void 0:n.steps)!=null&&o.length?`${this.$tc("ld-mensura.tiers.from")} ${t.from}${a}: ${i}`:i},fmt(e,r=2){return g(e,{digits:r})},groupCriteria(e){const r=Shopware.Data.Criteria,t=new r(1,25),i=this.rows.filter(a=>a.id!==e.id&&a.customerGroupId).map(a=>a.customerGroupId);return i.length&&t.addFilter(r.not("AND",[r.equalsAny("id",i)])),t},async openWizard(){this.wizard={targetGroupId:null,percent:null,confirmOverwrite:!1};const e=Shopware.Data.Criteria,r=new e(1,100);r.addAssociation("translations");const t=await this.repositoryFactory.create("customer_group").search(r),i={};let a=null;this.resellerGroupId=null,t.forEach(s=>{var o,c;i[s.id]=((o=s.translated)==null?void 0:o.name)||s.name||"";const n=[(c=s.translated)==null?void 0:c.name,s.name,...[...s.translations||[]].map(u=>u.name)];!a&&n.some(u=>b.business.includes(v(u)))&&(a=s.id),!this.resellerGroupId&&n.some(u=>b.reseller.includes(v(u)))&&(this.resellerGroupId=s.id)}),this.groupNames=i,this.wizard&&!this.wizard.targetGroupId&&(this.wizard.targetGroupId=a)},applyWizard(){if(!this.canApply)return;const e=this.targetRow||this.add();e.customerGroupId=this.wizard.targetGroupId,this.level==="material"&&(e.priceSale=this.preview.price),e.tiers=this.preview.tiers,this.wizard=null},round(e){return Math.round(Number(e)*100)/100},quantity(e){return g(e,{digits:w(e,0)})},formatPrice(e){return T(e,{digits:w(e,2)})},add(){const e=this.repositoryFactory.create("ld_mensura_customer_group_tier").create();return Object.assign(e,{customerGroupId:null,materialId:this.level==="material"?this.ownerId:null,calculationId:this.level==="calculation"?this.ownerId:null,priceSale:null,tiers:null}),this.tiers.add(e),e}}};export{k as default,v as normalizeName};
