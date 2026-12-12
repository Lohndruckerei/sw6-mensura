const r={template:`
<div class="lm-codes lm-raw-formats">
    <div v-for="(row, index) in rows" :key="index" class="lm-codes__row lm-raw-formats__row">
        <mt-number-field
            :model-value="row.width"
            number-type="int"
            :min="1"
            :label="index === 0 ? $tc('ld-mensura.material.detail.rawFormats.width') : undefined"
            :help-text="index === 0 ? $tc('ld-mensura.material.detail.rawFormats.helpWidth') : undefined"
            :disabled="disabled || undefined"
            @update:model-value="update(index, 'width', $event)"
        />
        <mt-number-field
            :model-value="row.length"
            number-type="int"
            :min="1"
            :label="index === 0 ? $tc('ld-mensura.material.detail.rawFormats.length') : undefined"
            :help-text="index === 0 ? $tc('ld-mensura.material.detail.rawFormats.helpLength') : undefined"
            :placeholder="$tc('ld-mensura.material.detail.rawFormats.placeholderRoll')"
            :disabled="disabled || undefined"
            @update:model-value="update(index, 'length', $event)"
        />
        <span class="ldd-muted lm-raw-formats__kind">{{ row.length ? $tc('ld-mensura.material.detail.rawFormats.kindSheet') : $tc('ld-mensura.material.detail.rawFormats.kindRoll') }}</span>
        <mt-button size="small" variant="secondary" square :aria-label="$tc('ld-mensura.components.remove')" :disabled="disabled || undefined" @click="remove(index)">
            <mt-icon name="regular-trash" size="14px" />
        </mt-button>
    </div>
    <p v-if="rows.length === 0" class="ldd-muted">{{ $tc('ld-mensura.material.detail.rawFormats.empty') }}</p>
    <mt-button size="small" variant="secondary" :disabled="disabled || undefined" @click="add">
        <mt-icon name="regular-plus-circle" size="14px" />
        {{ $tc('ld-mensura.material.detail.rawFormats.add') }}
    </mt-button>
</div>`,emits:["update:value"],props:{value:{type:Array,required:!1,default:null},disabled:{type:Boolean,required:!1,default:!1}},computed:{rows(){return Array.isArray(this.value)?this.value:[]}},methods:{emit(e){this.$emit("update:value",e.length?e:null)},update(e,l,a){const d=this.rows.map(i=>({...i})),t=a===null||a===""||Number.isNaN(Number(a))?null:Math.round(Number(a));d[e][l]=t!==null&&t>0?t:null,this.emit(d)},add(){this.emit([...this.rows.map(e=>({...e})),{width:null,length:null}])},remove(e){this.emit(this.rows.filter((l,a)=>a!==e))}}};export{r as default};
