import{n as r}from"./nav-tabs-B1PDDZBQ.js";import"./ld-mensura-Cdbg58S0.js";const{Criteria:o}=Shopware.Data,p={mixins:[r],template:`
<ldd-entity-list
    privilege-prefix="ld_mensura"
    name-column="technicalName"
    cloneable
    :tabs="lmTabs"
    entity="ld_mensura_option_set"
    area="optionSet"
    :title="$tc('ld-mensura.areas.optionSet.title')"
    icon="regular-list"
    snippet="ld-mensura.optionSet.list"
    detail-route="ld.mensura.optionSetDetail"
    create-route="ld.mensura.optionSetCreate"
    default-sort="name"
    :name-of="nameOf"
    :columns="columns"
    :filters="filters"
    :associations="['groups.optionGroup', 'calculations', 'materials', 'optionValues']"
>
    <template #column-groups="{ item }">
        <ldd-chip v-for="row in sortedGroups(item)" :key="row.id" color="c3" icon="regular-sliders-v" :label="row.optionGroup?.translated?.name || row.optionGroup?.technicalName || ''" />
    </template>
    <template #column-usage="{ item }">
        <span class="ldd-muted">{{ usage(item) }}</span>
    </template>
</ldd-entity-list>`,computed:{filters(){const e=()=>[o.equals("calculations.id",null),o.equals("materials.id",null),o.equals("optionValues.id",null)];return[{name:"all",label:this.$tc("ld-mensura.filter.all")},{name:"unused",label:this.$tc("ld-mensura.optionSet.list.filterUnused"),filters:e}]}},methods:{nameOf(e){return e.name||e.technicalName},columns(){return[{property:"technicalName",label:"ld-mensura.optionSet.list.columnName",routerLink:"ld.mensura.optionSetDetail",primary:!0,allowResize:!0},{property:"groups",label:"ld-mensura.optionSet.list.columnGroups",sortable:!1,allowResize:!0},{property:"usage",label:"ld-mensura.optionSet.list.columnUsage",sortable:!1,allowResize:!0}]},sortedGroups(e){return[...e.groups??[]].sort((t,a)=>(t.position??0)-(a.position??0))},usage(e){const t=[],a=(l,n)=>{const s=(l==null?void 0:l.length)??0;s&&t.push(this.$tc(`ld-mensura.optionSet.usage.${n}`,{count:s},s))};return a(e.calculations,"calculations"),a(e.materials,"materials"),a(e.optionValues,"values"),t.length?t.join(" · "):this.$tc("ld-mensura.optionSet.usage.none")}}};export{p as default};
