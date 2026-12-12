const s=["plate","flat","roll","parcel"],i={template:`
<div class="lm-shipping-class">
    <sw-single-select
        :value="value || ''"
        :options="options"
        :label="$tc('ld-mensura.shippingClass.label')"
        :help-text="$tc('ld-mensura.shippingClass.help.' + level)"
        :disabled="disabled || undefined"
        @update:value="$emit('update:value', $event || null)"
    />
    <p v-if="!value && inheritedLabel" class="ldd-muted lm-shipping-class__inherit">
        {{ $tc('ld-mensura.shippingClass.inherits', 0, { value: inheritedLabel, source: inheritedSource }) }}
    </p>
</div>`,emits:["update:value"],props:{value:{type:String,required:!1,default:null},level:{type:String,required:!0},inherited:{type:Object,required:!1,default:null},disabled:{type:Boolean,required:!1,default:!1}},computed:{options(){return[{value:"",label:this.$tc("ld-mensura.shippingClass.classes.none")},...s.map(e=>({value:e,label:this.$tc(`ld-mensura.shippingClass.classes.${e}`)}))]},inheritedLabel(){var l;const e=(l=this.inherited)==null?void 0:l.value;return s.includes(e)?this.$tc(`ld-mensura.shippingClass.classes.${e}`):null},inheritedSource(){var e;return((e=this.inherited)==null?void 0:e.source)??""}}};export{s as SHIPPING_CLASSES,i as default};
