import{s as r,m as n,a as i}from"./min-format-B1QpT7Dv.js";const l={template:`
<div class="lm-min-format">
    <p v-if="isOverride" class="ldd-muted lm-card-intro">{{ overrideIntro }}</p>
    <sw-container columns="repeat(auto-fit, minmax(220px, 1fr))" gap="0 30px">
        <mt-number-field
            :model-value="current?.width ?? null"
            number-type="int"
            :min="1"
            :label="$tc('ld-mensura.minFormat.labelWidth')"
            :help-text="helpText"
            :placeholder="placeholder('width')"
            :disabled="disabled || undefined"
            @update:model-value="update('width', $event)"
        />
        <mt-number-field
            :model-value="current?.height ?? null"
            number-type="int"
            :min="1"
            :label="$tc('ld-mensura.minFormat.labelHeight')"
            :help-text="helpText"
            :placeholder="placeholder('height')"
            :disabled="disabled || undefined"
            @update:model-value="update('height', $event)"
        />
    </sw-container>
</div>`,emits:["update:value"],props:{value:{type:Object,required:!1,default:null},inherited:{type:Object,required:!1,default:void 0},disabled:{type:Boolean,required:!1,default:!1}},computed:{current(){return i(this.value)},isOverride(){return this.inherited!==void 0},inheritedMin(){return this.isOverride?i(this.inherited):null},helpText(){return this.$tc(this.isOverride?"ld-mensura.minFormat.helpOverride":"ld-mensura.minFormat.help")},overrideIntro(){return this.inheritedMin?this.$tc("ld-mensura.minFormat.introOverride",0,{limit:n(this.inheritedMin,(...e)=>this.$tc(...e))}):this.$tc("ld-mensura.minFormat.introOverrideNone")}},methods:{placeholder(e){var t;return this.isOverride?this.current?this.$tc("ld-mensura.minFormat.placeholderNone"):(t=this.inheritedMin)!=null&&t[e]?String(this.inheritedMin[e]):this.$tc("ld-mensura.minFormat.placeholderNone"):this.$tc("ld-mensura.minFormat.placeholderNone")},update(e,t){this.$emit("update:value",r(this.value,e,t))}}};export{l as default};
