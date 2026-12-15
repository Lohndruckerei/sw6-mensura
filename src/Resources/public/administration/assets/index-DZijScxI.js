import{D as m,a as o,r as p,t as h,b}from"./margin-JVw6e8kY.js";import{b as n}from"./format-Dxp1yOAj.js";const f=["none","quantity","total_area","piece_area","total_price"];function g(e,s){var i,a,l,d;const t=()=>({basis:"none",steps:[]});if(!e)return{purchase:t(),sale:t()};if(Array.isArray(e)){const u=c=>({basis:s||"none",steps:e.map(r=>r.discount!==void 0&&r.discount!==null?{from:r.from,discount:r.discount}:{from:r.from,price:r[c]??r.price??null})});return{purchase:u("purchase"),sale:u("sale")}}return{purchase:{basis:((i=e.purchase)==null?void 0:i.basis)??"none",steps:[...((a=e.purchase)==null?void 0:a.steps)??[]]},sale:{basis:((l=e.sale)==null?void 0:l.basis)??"none",steps:[...((d=e.sale)==null?void 0:d.steps)??[]]}}}const $={template:`
<div class="lm-tiers">
    <div v-for="side in sides" :key="side" class="lm-tiers__side">
        <h4 class="lm-tiers__title">{{ $tc('ld-mensura.tiers.' + side) }}</h4>
        <sw-single-select
            :value="tiers[side].basis"
            :options="basisOptions"
            :label="$tc('ld-mensura.tiers.basis')"
            :help-text="$tc('ld-mensura.tiers.helpBasis')"
            :disabled="disabled || undefined"
            @update:value="setBasis(side, $event)"
        />
        <template v-if="tiers[side].basis !== 'none'">
            <div v-for="(step, index) in tiers[side].steps" :key="index" class="lm-tiers__row">
                <mt-number-field
                    :model-value="step.from"
                    :label="index === 0 ? $tc('ld-mensura.tiers.from') : undefined"
                    :help-text="index === 0 ? $tc('ld-mensura.rowHelp.tierFrom') : undefined"
                    :digits="2"
                    :disabled="disabled || undefined"
                    @update:model-value="setStep(side, index, 'from', $event)"
                />
                <sw-single-select
                    :value="step.discount !== undefined ? 'discount' : 'price'"
                    :options="modeOptions"
                    :label="index === 0 ? $tc('ld-mensura.tiers.mode') : undefined"
                    :help-text="index === 0 ? $tc('ld-mensura.rowHelp.tierMode') : undefined"
                    :disabled="disabled || undefined"
                    @update:value="setMode(side, index, $event)"
                />
                <mt-number-field
                    :model-value="step.discount !== undefined ? step.discount : step.price"
                    :label="index === 0 ? $tc('ld-mensura.tiers.value') : undefined"
                    :help-text="index === 0 ? $tc('ld-mensura.rowHelp.tierValue') : undefined"
                    :digits="4"
                    :disabled="disabled || undefined"
                    @update:model-value="setStep(side, index, step.discount !== undefined ? 'discount' : 'price', $event)"
                />
                <mt-button
                    size="small"
                    variant="secondary"
                    square
                    :aria-label="$tc('ld-mensura.tiers.remove')"
                    :disabled="disabled || undefined"
                    @click="removeStep(side, index)"
                >
                    <mt-icon name="regular-trash" size="14px" />
                </mt-button>
            </div>
            <mt-button size="small" variant="secondary" :disabled="disabled || undefined" @click="addStep(side)">
                <mt-icon name="regular-plus-circle" size="14px" />
                {{ $tc('ld-mensura.tiers.add') }}
            </mt-button>
            <p v-if="jumps[side]" class="lm-tiers__warn">
                <mt-icon name="regular-exclamation-triangle" size="14px" />
                {{ $tc('ld-mensura.tiers.warnOrder') }}
            </p>
        </template>
    </div>

    <div v-if="showPurchase && hasTiers" class="lm-tiers__check">
        <h4 class="lm-tiers__title">{{ $tc('ld-mensura.margin.tierTitle') }}</h4>
        <p v-if="check.basisMismatch" class="lm-tiers__warn">
            <mt-icon name="regular-exclamation-triangle" size="14px" />
            {{ $tc('ld-mensura.margin.basisMismatch', { purchase: basisLabel(check.basisMismatch.purchase), sale: basisLabel(check.basisMismatch.sale) }) }}
        </p>
        <p v-else-if="!aligned" class="lm-tiers__warn">
            <mt-icon name="regular-exclamation-triangle" size="14px" />
            {{ $tc('ld-mensura.margin.stepsMismatch') }}
        </p>
        <table v-if="check.tiers.length" class="lm-breakdown lm-tiers__table">
            <thead>
                <tr>
                    <th>{{ $tc('ld-mensura.tiers.from') }}</th>
                    <th class="lm-num">{{ $tc('ld-mensura.price.purchase') }}</th>
                    <th class="lm-num">{{ $tc('ld-mensura.price.sale') }}</th>
                    <th>{{ $tc('ld-mensura.price.margin') }}</th>
                    <th class="lm-num">{{ $tc('ld-mensura.margin.suggestion') }}</th>
                </tr>
            </thead>
            <tbody>
                <tr v-for="row in check.tiers" :key="row.from">
                    <td>{{ fmt(row.from, 2) }} {{ basisLabel(check.basis) }}</td>
                    <td class="lm-num">{{ fmt(row.purchase, 2) }}</td>
                    <td class="lm-num">{{ fmt(row.sale, 2) }}</td>
                    <td>
                        <ldd-status v-if="row.state" :state="row.state" :label="fmt(row.margin, 1) + ' % · ' + $tc('ld-mensura.margin.states.' + row.state)" />
                        <span v-else class="ldd-muted">{{ $tc('ld-mensura.margin.noPurchase') }}</span>
                    </td>
                    <td class="lm-num">{{ row.suggestion !== null && row.suggestion !== row.sale ? fmt(row.suggestion, 2) : '–' }}</td>
                </tr>
            </tbody>
        </table>
        <p v-if="!basePurchase && !baseSale && hasDiscount" class="ldd-muted">{{ $tc('ld-mensura.margin.discountNoBase') }}</p>
        <mt-button
            v-if="canAlign"
            size="small"
            variant="secondary"
            :disabled="disabled || undefined"
            @click="openAlign"
        >
            <mt-icon name="regular-align-left" size="14px" />
            {{ $tc('ld-mensura.margin.alignButton') }}
        </mt-button>
    </div>

    <sw-modal v-if="alignPreview" :title="$tc('ld-mensura.margin.alignTitle')" @modal-close="alignPreview = null">
        <p class="ldd-muted lm-card-intro">{{ $tc(alignPreview.sameBasis ? 'ld-mensura.margin.alignIntro' : 'ld-mensura.margin.alignIntroBasis') }}</p>
        <table class="lm-breakdown">
            <thead>
                <tr>
                    <th>{{ $tc('ld-mensura.tiers.from') }}</th>
                    <th class="lm-num">{{ $tc('ld-mensura.margin.colOld') }}</th>
                    <th class="lm-num">{{ $tc('ld-mensura.margin.colNew') }}</th>
                </tr>
            </thead>
            <tbody>
                <tr v-for="line in alignPreview.lines" :key="line.from">
                    <td>{{ fmt(line.from, 2) }} {{ basisLabel(alignPreview.sale.basis) }}</td>
                    <td class="lm-num">{{ line.old }}</td>
                    <td class="lm-num"><strong>{{ line.new }}</strong></td>
                </tr>
            </tbody>
        </table>
        <template #modal-footer>
            <mt-button size="small" variant="secondary" @click="alignPreview = null">{{ $tc('global.default.cancel') }}</mt-button>
            <mt-button size="small" variant="primary" @click="applyAlign">{{ $tc('ld-mensura.margin.alignApply') }}</mt-button>
        </template>
    </sw-modal>
</div>`,emits:["update:value"],props:{value:{type:[Object,Array],required:!1,default:null},legacyBasis:{type:String,required:!1,default:null},showPurchase:{type:Boolean,required:!1,default:!0},disabled:{type:Boolean,required:!1,default:!1},rule:{type:Object,required:!1,default:()=>m},basePurchase:{type:Number,required:!1,default:null},baseSale:{type:Number,required:!1,default:null}},data(){return{alignPreview:null}},computed:{tiers(){return g(this.value,this.legacyBasis)},sides(){return this.showPurchase?["sale","purchase"]:["sale"]},basisOptions(){return f.map(e=>({value:e,label:this.$tc(`ld-mensura.tiers.bases.${e}`)}))},modeOptions(){return[{value:"price",label:this.$tc("ld-mensura.tiers.modePrice")},{value:"discount",label:this.$tc("ld-mensura.tiers.modeDiscount")}]},hasTiers(){return this.tiers.sale.basis!=="none"||this.tiers.purchase.basis!=="none"},check(){return b(this.basePurchase,this.baseSale,this.tiers,this.rule)},aligned(){return h(this.tiers)},hasDiscount(){return[...this.tiers.sale.steps,...this.tiers.purchase.steps].some(e=>e.discount!==void 0)},canAlign(){return this.tiers.purchase.basis!=="none"&&this.tiers.purchase.steps.length>0&&!this.aligned},jumps(){const e=s=>s.some((t,i)=>i>0&&(Number(t.from)<=Number(s[i-1].from)||t.price!==void 0&&s[i-1].price!==void 0&&Number(t.price)>Number(s[i-1].price)));return{sale:e(this.tiers.sale.steps),purchase:e(this.tiers.purchase.steps)}}},methods:{fmt(e,s=2){return n(e,{digits:s})},basisLabel(e){return e?this.$tc(`ld-mensura.tiers.bases.${e}`):""},stepText(e){return e?e.discount!==void 0?`−${n(e.discount,{digits:1})} %`:n(e.price,{digits:2}):"–"},openAlign(){const e=o(this.tiers,this.baseSale);if(!e)return;const s=this.tiers.sale,t=s.basis===e.basis||s.basis==="none";this.alignPreview={sale:e,sameBasis:t,lines:e.steps.map(i=>{const a=s.basis===e.basis?p(this.baseSale,s,i.from):s.basis==="none"?this.baseSale:null;return{from:i.from,old:n(a,{digits:2}),new:this.stepText(i)}})}},applyAlign(){const e=this.clone();e.sale=this.alignPreview.sale,this.alignPreview=null,this.emit(e)},emit(e){const s=t=>t.basis==="none";this.$emit("update:value",s(e.sale)&&s(e.purchase)?null:e)},clone(){return JSON.parse(JSON.stringify(this.tiers))},setBasis(e,s){const t=this.clone();t[e].basis=s,s==="none"?t[e].steps=[]:t[e].steps.length===0&&t[e].steps.push({from:0,price:null}),this.emit(t)},setStep(e,s,t,i){const a=this.clone();a[e].steps[s][t]=i,this.emit(a)},setMode(e,s,t){const i=this.clone(),a=i[e].steps[s],l=a.discount??a.price??null;i[e].steps[s]=t==="discount"?{from:a.from,discount:l}:{from:a.from,price:l},this.emit(i)},addStep(e){const s=this.clone(),t=s[e].steps[s[e].steps.length-1];s[e].steps.push({from:t?Number(t.from)+1:0,price:null}),this.emit(s)},removeStep(e,s){const t=this.clone();t[e].steps.splice(s,1),this.emit(t)}}};export{f as BASES,$ as default,g as normalizeTiers};
