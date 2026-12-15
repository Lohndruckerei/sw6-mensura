import{D as t,s,m as l}from"./margin-JVw6e8kY.js";import{b as i}from"./format-BFfpcyHW.js";const d={template:`
<div class="lm-price-pair">
    <div class="lm-price-pair__fields" :class="{ 'is--single': !showPurchase }">
        <mt-number-field
            v-if="showPurchase"
            :model-value="purchase"
            :label="label + ' · ' + $tc('ld-mensura.price.purchase')"
            :help-text="helpPurchase || $tc('ld-mensura.price.helpPurchase')"
            :digits="digits"
            :disabled="disabled || undefined"
            :placeholder="unit"
            @update:model-value="$emit('update:purchase', $event)"
        />
        <mt-number-field
            :model-value="sale"
            :label="label + ' · ' + $tc('ld-mensura.price.sale')"
            :help-text="helpSale || $tc('ld-mensura.price.helpSale')"
            :digits="digits"
            :disabled="disabled || undefined"
            :placeholder="unit"
            @update:model-value="$emit('update:sale', $event)"
        />
    </div>
    <div v-if="showPurchase && (info || suggestion !== null)" class="lm-price-pair__margin">
        <template v-if="info">
            <ldd-status :state="info.state" :label="statusLabel" />
            <span class="ldd-muted">{{ $tc('ld-mensura.price.marginLine', { margin: fmt(info.margin, 1), markup: fmt(info.markup, 1) }) }}</span>
            <span class="ldd-muted">{{ $tc('ld-mensura.margin.thresholds', { min: fmt(rule.marginMin, 0), target: fmt(rule.marginMax, 0) }) }}</span>
        </template>
        <mt-button
            v-if="suggestion !== null && suggestion !== Number(sale)"
            size="small"
            variant="secondary"
            :disabled="disabled || undefined"
            @click="$emit('update:sale', suggestion)"
        >
            {{ $tc('ld-mensura.price.applySuggestion', { price: fmt(suggestion, digits) }) }}
        </mt-button>
    </div>
</div>`,emits:["update:purchase","update:sale"],props:{purchase:{type:Number,required:!1,default:null},sale:{type:Number,required:!1,default:null},label:{type:String,required:!0},unit:{type:String,required:!1,default:""},helpPurchase:{type:String,required:!1,default:""},helpSale:{type:String,required:!1,default:""},rule:{type:Object,required:!1,default:()=>t},showPurchase:{type:Boolean,required:!1,default:!0},disabled:{type:Boolean,required:!1,default:!1},digits:{type:Number,required:!1,default:2}},computed:{info(){return l(this.purchase,this.sale,this.rule)},suggestion(){return s(this.purchase,this.rule,this.sale)},statusLabel(){return this.info?this.$tc(`ld-mensura.margin.states.${this.info.state}`):""}},methods:{fmt(e,a=2){return i(e,{digits:a})}}};export{d as default};
