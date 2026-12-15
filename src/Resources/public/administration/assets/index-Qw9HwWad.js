import{n as a}from"./nav-tabs-B1PDDZBQ.js";import"./ld-mensura-Cdbg58S0.js";const{Criteria:o}=Shopware.Data,r={standard:"regular-sliders-v",delivery:"regular-truck",format:"regular-crop",holes:"regular-crosshair"},i={standard:"c1",delivery:"c3",format:"c2",holes:"c4"},u={mixins:[a],template:`
<ldd-entity-list
    privilege-prefix="ld_mensura"
    name-column="technicalName"
    cloneable
    :tabs="lmTabs"
    entity="ld_mensura_option_group"
    area="option"
    :title="$tc('ld-mensura.areas.option.title')"
    icon="regular-sliders-v"
    snippet="ld-mensura.option.list"
    detail-route="ld.mensura.optionDetail"
    create-route="ld.mensura.optionCreate"
    default-sort="position"
    :columns="columns"
    :filters="filters"
    :associations="['values', 'setGroups.optionSet']"
>
    <template #column-type="{ item }">
        <ldd-chip :color="typeColor(item.type)" :icon="typeIcon(item.type)" :label="$tc('ld-mensura.option.types.' + item.type)" />
    </template>
    <template #column-values="{ item }">
        <span class="lm-num">{{ item.values ? item.values.length : 0 }}</span>
        <span v-if="item.displayType === 'swatches'" class="lm-swatch-row" :title="$tc('ld-mensura.option.displayTypes.swatches')">
            <span v-for="value in swatches(item)" :key="value.id" class="lm-swatch-chip__dot" :style="{ background: value.color }" :title="value.colorCode || value.color" />
        </span>
        <span class="ldd-muted lm-option-list__preview">{{ preview(item) }}</span>
        <ldd-chip v-if="inputCount(item)" color="neutral" icon="regular-keyboard" :label="$tc('ld-mensura.optionInput.chipCount', inputCount(item), { count: inputCount(item) })" :title="$tc('ld-mensura.optionInput.chipTitle')" />
    </template>
    <template #column-sets="{ item }">
        <ldd-chip v-for="row in item.setGroups" :key="row.id" color="c4" icon="regular-list" :label="row.optionSet?.name || ''" />
        <span v-if="!item.setGroups || item.setGroups.length === 0" class="ldd-muted">–</span>
    </template>
    <template #column-required="{ item }">
        {{ item.required ? $tc('ld-mensura.general.yes') : $tc('ld-mensura.general.no') }}
    </template>
</ldd-entity-list>`,computed:{filters(){const e=t=>()=>[o.equals("type",t)];return[{name:"all",label:this.$tc("ld-mensura.filter.all")},{name:"standard",label:this.$tc("ld-mensura.option.types.standard"),filters:e("standard")},{name:"delivery",label:this.$tc("ld-mensura.option.types.delivery"),filters:e("delivery")},{name:"format",label:this.$tc("ld-mensura.option.types.format"),filters:e("format")},{name:"holes",label:this.$tc("ld-mensura.option.types.holes"),filters:e("holes")}]}},methods:{columns(){return[{property:"technicalName",label:"ld-mensura.option.list.columnName",routerLink:"ld.mensura.optionDetail",primary:!0,allowResize:!0},{property:"type",label:"ld-mensura.option.list.columnType",allowResize:!0},{property:"values",label:"ld-mensura.option.list.columnValues",sortable:!1,allowResize:!0},{property:"sets",label:"ld-mensura.option.list.columnSets",sortable:!1,allowResize:!0},{property:"required",label:"ld-mensura.option.list.columnRequired",allowResize:!0}]},typeIcon(e){return r[e]??"regular-sliders-v"},typeColor(e){return i[e]??"c1"},swatches(e){return[...e.values??[]].filter(t=>/^#[0-9a-fA-F]{6}$/.test(t.color??"")).sort((t,l)=>(t.position??0)-(l.position??0)).slice(0,8)},inputCount(e){return e.type==="standard"?[...e.values??[]].filter(t=>!!t.input).length:0},preview(e){const t=[...e.values??[]].sort((l,s)=>(l.position??0)-(s.position??0)).map(l=>{var s;return((s=l.translated)==null?void 0:s.name)||l.name||l.technicalName});return t.slice(0,4).join(", ")+(t.length>4?" …":"")}}};export{u as default};
