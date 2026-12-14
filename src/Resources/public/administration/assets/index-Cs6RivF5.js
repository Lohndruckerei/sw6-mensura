import{H as r}from"./ld-mensura-8_uJZfjW.js";const u=["defaultDiameterMm","minDiameterMm","edgeMm","edgeMinFactor"],o=["freeDiameter","autoRequiresFile"],d={template:`
<div class="lm-holes">
    <p v-if="level !== 'group' && !isLoading && !group" class="ldd-muted">
        {{ $tc('ld-mensura.holes.noGroup') }}
    </p>

    <h4 class="lm-tiers__title">{{ $tc('ld-mensura.holes.headingDiameters') }}</h4>
    <p v-if="!ownDiameters.length" class="ldd-muted lm-holes__inherit">
        {{ $tc('ld-mensura.holes.inherits', { value: diameterText(effective.diameters.value), source: effective.diameters.source }) }}
    </p>
    <div v-for="(row, index) in ownDiameters" :key="index" class="lm-holes__row">
        <mt-number-field
            :model-value="row.mm"
            :digits="1"
            :label="index === 0 ? $tc('ld-mensura.holes.labelMm') : undefined"
            :help-text="index === 0 ? $tc('ld-mensura.holes.helpMm') : undefined"
            :disabled="disabled || undefined"
            @update:model-value="setDiameter(index, 'mm', $event)"
        />
        <mt-text-field
            :model-value="row.label || ''"
            :label="index === 0 ? $tc('ld-mensura.holes.labelLabel') : undefined"
            :help-text="index === 0 ? $tc('ld-mensura.holes.helpLabel') : undefined"
            :placeholder="row.mm ? defaultLabel(row.mm) : ''"
            :disabled="disabled || undefined"
            @update:model-value="setDiameter(index, 'label', $event)"
        />
        <mt-button size="small" variant="secondary" square :aria-label="$tc('ld-mensura.holes.removeDiameter')" :disabled="disabled || undefined" @click="removeDiameter(index)">
            <mt-icon name="regular-trash" size="14px" />
        </mt-button>
    </div>
    <mt-button size="small" variant="secondary" :disabled="disabled || undefined" @click="addDiameter">
        <mt-icon name="regular-plus-circle" size="14px" /> {{ $tc('ld-mensura.holes.addDiameter') }}
    </mt-button>

    <h4 class="lm-tiers__title">{{ $tc('ld-mensura.holes.headingRules') }}</h4>
    <sw-container columns="repeat(auto-fit, minmax(200px, 1fr))" gap="0 30px">
        <div v-for="key in numberKeys" :key="key">
            <mt-number-field
                :model-value="own[key] ?? null"
                :digits="key === 'edgeMinFactor' ? 2 : 1"
                :label="$tc('ld-mensura.holes.label.' + key)"
                :help-text="$tc('ld-mensura.holes.help.' + key)"
                :placeholder="inheritText(key)"
                :disabled="disabled || undefined"
                @update:model-value="set(key, $event)"
            />
        </div>
        <mt-number-field
            :model-value="own.evenCount?.min ?? null"
            number-type="int"
            :min="1"
            :label="$tc('ld-mensura.holes.label.evenMin')"
            :help-text="$tc('ld-mensura.holes.help.evenCount')"
            :placeholder="inheritText('evenCount', 'min')"
            :disabled="disabled || undefined"
            @update:model-value="setEven('min', $event)"
        />
        <mt-number-field
            :model-value="own.evenCount?.max ?? null"
            number-type="int"
            :min="1"
            :label="$tc('ld-mensura.holes.label.evenMax')"
            :help-text="$tc('ld-mensura.holes.help.evenCount')"
            :placeholder="inheritText('evenCount', 'max')"
            :disabled="disabled || undefined"
            @update:model-value="setEven('max', $event)"
        />
        <sw-single-select
            v-for="key in boolKeys"
            :key="key"
            :value="own[key] === true ? 'yes' : (own[key] === false ? 'no' : '')"
            :options="boolOptions(key)"
            :label="$tc('ld-mensura.holes.label.' + key)"
            :help-text="$tc('ld-mensura.holes.help.' + key)"
            :disabled="disabled || undefined"
            @update:value="set(key, $event === 'yes' ? true : ($event === 'no' ? false : null))"
        />
    </sw-container>
</div>`,inject:["repositoryFactory"],emits:["update:value"],props:{value:{type:Object,required:!1,default:null},level:{type:String,required:!0},calculation:{type:Object,required:!1,default:null},disabled:{type:Boolean,required:!1,default:!1}},data(){return{group:null,isLoading:!1}},computed:{numberKeys(){return u},boolKeys(){return o},own(){return this.value??{}},ownDiameters(){return(Array.isArray(this.own.diameters)?this.own.diameters:[]).map(e=>typeof e=="object"&&e!==null?{mm:e.mm??null,label:e.label??""}:{mm:e,label:""})},layers(){var t,l;const e=[];return this.level!=="group"&&this.group&&e.push({settings:this.group.holeSettings,source:this.$tc("ld-mensura.holes.fromGroup",{name:((t=this.group.translated)==null?void 0:t.name)||this.group.name||this.group.technicalName||""})}),this.level==="material"&&this.calculation&&e.push({settings:this.calculation.holeSettings,source:this.$tc("ld-mensura.holes.fromCalculation",{name:((l=this.calculation.translated)==null?void 0:l.name)||this.calculation.name||""})}),e},effective(){const e=this.$tc("ld-mensura.holes.fromDefault"),t={};return Object.keys(r).forEach(l=>{t[l]={value:r[l],source:e}}),t.evenCount={value:{...r.evenCount},source:{min:e,max:e}},this.layers.forEach(({settings:l,source:a})=>{Object.entries(l??{}).forEach(([i,n])=>{if(!(n==null||!(i in r))){if(i==="evenCount"){["min","max"].forEach(s=>{n[s]!==null&&n[s]!==void 0&&(t.evenCount.value[s]=n[s],t.evenCount.source[s]=a)});return}i==="diameters"&&(!Array.isArray(n)||n.length===0)||(t[i]={value:n,source:a})}})}),t}},watch:{level:{immediate:!0,handler(){this.loadGroup()}}},methods:{async loadGroup(){if(this.level!=="group"){this.isLoading=!0;try{const e=new Shopware.Data.Criteria(1,1);e.addFilter(Shopware.Data.Criteria.equals("type","holes")),e.addSorting(Shopware.Data.Criteria.sort("position","ASC"));const t=await this.repositoryFactory.create("ld_mensura_option_group").search(e,Shopware.Context.api);this.group=t.first()??null}catch{this.group=null}finally{this.isLoading=!1}}},number(e){return String(e).replace(".",",")},defaultLabel(e){return`Ø ${this.number(e)} mm`},diameterText(e){return(e??[]).map(t=>typeof t=="object"&&t!==null?t.label||this.defaultLabel(t.mm):this.defaultLabel(t)).join(", ")},inheritText(e,t=null){const l=this.effective[e],a=t?l.value[t]:l.value,i=t?l.source[t]:l.source;return this.$tc("ld-mensura.holes.inherits",{value:this.number(a),source:i})},boolOptions(e){const t=this.effective[e],l=this.$tc(t.value?"ld-mensura.general.yes":"ld-mensura.general.no");return[{value:"",label:this.$tc("ld-mensura.holes.inherits",{value:l,source:t.source})},{value:"yes",label:this.$tc("ld-mensura.general.yes")},{value:"no",label:this.$tc("ld-mensura.general.no")}]},emit(e){const t={};Object.entries(e).forEach(([l,a])=>{if(!(a==null||a==="")&&!(Array.isArray(a)&&a.length===0)){if(l==="evenCount"){const i={};["min","max"].forEach(n=>{a[n]!==null&&a[n]!==void 0&&a[n]!==""&&(i[n]=a[n])}),Object.keys(i).length&&(t.evenCount=i);return}t[l]=a}}),this.$emit("update:value",Object.keys(t).length?t:null)},set(e,t){this.emit({...this.own,[e]:t})},setEven(e,t){this.emit({...this.own,evenCount:{...this.own.evenCount??{},[e]:t}})},writeDiameters(e){const t=e.map(l=>l.label?{mm:l.mm,label:l.label}:l.mm);this.set("diameters",t.length?t:null)},setDiameter(e,t,l){const a=this.ownDiameters.map(i=>({...i}));a[e][t]=l,this.writeDiameters(a)},addDiameter(){const e=this.ownDiameters.length?this.ownDiameters.map(t=>({...t})):this.inheritedRows();e.push({mm:null,label:""}),this.writeDiameters(e)},removeDiameter(e){const t=this.ownDiameters.filter((l,a)=>a!==e);this.writeDiameters(t)},inheritedRows(){return(this.effective.diameters.value??[]).map(e=>typeof e=="object"&&e!==null?{mm:e.mm,label:e.label??""}:{mm:e,label:""})}}};export{d as default};
