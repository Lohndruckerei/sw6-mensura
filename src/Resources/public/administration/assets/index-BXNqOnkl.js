const{Criteria:s}=Shopware.Data,a={standard:"regular-sliders-v",delivery:"regular-truck",format:"regular-crop",holes:"regular-crosshair"},o={standard:"c1",delivery:"c3",format:"c2",holes:"c4"},i={template:`
<lm-entity-list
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
        <lm-chip :color="typeColor(item.type)" :icon="typeIcon(item.type)" :label="$tc('ld-mensura.option.types.' + item.type)" />
    </template>
    <template #column-values="{ item }">
        <span class="lm-num">{{ item.values ? item.values.length : 0 }}</span>
        <span class="lm-muted lm-option-list__preview">{{ preview(item) }}</span>
    </template>
    <template #column-sets="{ item }">
        <lm-chip v-for="row in item.setGroups" :key="row.id" color="c4" icon="regular-list" :label="row.optionSet?.name || ''" />
        <span v-if="!item.setGroups || item.setGroups.length === 0" class="lm-muted">–</span>
    </template>
    <template #column-required="{ item }">
        {{ item.required ? $tc('ld-mensura.general.yes') : $tc('ld-mensura.general.no') }}
    </template>
</lm-entity-list>`,computed:{filters(){const e=l=>()=>[s.equals("type",l)];return[{name:"all",label:this.$tc("ld-mensura.filter.all")},{name:"standard",label:this.$tc("ld-mensura.option.types.standard"),filters:e("standard")},{name:"delivery",label:this.$tc("ld-mensura.option.types.delivery"),filters:e("delivery")},{name:"format",label:this.$tc("ld-mensura.option.types.format"),filters:e("format")},{name:"holes",label:this.$tc("ld-mensura.option.types.holes"),filters:e("holes")}]}},methods:{columns(){return[{property:"technicalName",label:"ld-mensura.option.list.columnName",routerLink:"ld.mensura.optionDetail",primary:!0,allowResize:!0},{property:"type",label:"ld-mensura.option.list.columnType",allowResize:!0},{property:"values",label:"ld-mensura.option.list.columnValues",sortable:!1,allowResize:!0},{property:"sets",label:"ld-mensura.option.list.columnSets",sortable:!1,allowResize:!0},{property:"required",label:"ld-mensura.option.list.columnRequired",allowResize:!0}]},typeIcon(e){return a[e]??"regular-sliders-v"},typeColor(e){return o[e]??"c1"},preview(e){const l=[...e.values??[]].sort((t,r)=>(t.position??0)-(r.position??0)).map(t=>{var r;return((r=t.translated)==null?void 0:r.name)||t.name||t.technicalName});return l.slice(0,4).join(", ")+(l.length>4?" …":"")}}};export{i as default};
