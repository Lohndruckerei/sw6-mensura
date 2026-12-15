import{n as t}from"./nav-tabs-dM-VD9WW.js";import{b as i}from"./format-BFfpcyHW.js";import"./ld-mensura-CBQbwmbS.js";const{Criteria:l}=Shopware.Data,m={mixins:[t],template:`
<ldd-entity-list
    privilege-prefix="ld_mensura"
    name-column="technicalName"
    cloneable
    :tabs="lmTabs"
    entity="ld_mensura_calculation"
    area="calculation"
    :title="$tc('ld-mensura.areas.calculation.title')"
    icon="regular-euro"
    snippet="ld-mensura.calculation.list"
    detail-route="ld.mensura.calculationDetail"
    create-route="ld.mensura.calculationCreate"
    default-sort="name"
    :name-of="nameOf"
    :status-of="statusOf"
    :columns="columns"
    :filters="filters"
    :associations="['materials']"
    :clone-overwrites="cloneOverwrites"
>
    <template #column-unit="{ item }">
        {{ $tc('ld-mensura.calculation.units.' + item.unit) }}
    </template>
    <template #column-materials="{ item }">
        <ldd-chip v-for="material in item.materials" :key="material.id" color="c2" icon="regular-layer-group" :label="material.translated?.name || material.technicalName" />
        <span v-if="!item.materials || item.materials.length === 0" class="ldd-muted">–</span>
    </template>
    <template #column-minimumPriceSale="{ item }">
        <span class="lm-num">{{ item.minimumPriceSale === null ? '–' : fmt(item.minimumPriceSale) + ' ' + $tc('ld-mensura.price.unitCurrency') }}</span>
    </template>
    <template #column-saleRule="{ item }">
        {{ $tc('ld-mensura.saleRule.' + item.saleRule) }} {{ item.saleRule === 'free' ? '' : fmt(item.saleRuleValue, 1) }}
    </template>
    <template #column-active="{ item }">
        <ldd-status v-bind="statusOf(item)" />
    </template>
</ldd-entity-list>`,computed:{filters(){return[{name:"all",label:this.$tc("ld-mensura.filter.all")},{name:"active",label:this.$tc("ld-mensura.filter.active"),filters:()=>[l.equals("active",!0)]},{name:"noMaterial",label:this.$tc("ld-mensura.calculation.list.filterNoMaterial"),filters:()=>[l.equals("materials.id",null)]},{name:"inactive",label:this.$tc("ld-mensura.filter.inactive"),filters:()=>[l.equals("active",!1)]}]}},methods:{nameOf(e){return e.name||e.technicalName},statusOf(e){return e.active?!e.materials||e.materials.length===0?{state:"warn",label:this.$tc("ld-mensura.calculation.list.filterNoMaterial")}:{state:"ok",label:this.$tc("ldd-design.states.ok")}:{state:"off",label:this.$tc("ldd-design.states.off")}},cloneOverwrites(e){return{name:`${e.name} (${this.$tc("ld-mensura.general.copySuffix")})`,active:!1}},columns(){return[{property:"technicalName",label:"ld-mensura.calculation.list.columnName",routerLink:"ld.mensura.calculationDetail",primary:!0,allowResize:!0},{property:"unit",label:"ld-mensura.calculation.list.columnUnit",allowResize:!0},{property:"materials",label:"ld-mensura.areas.material.title",sortable:!1,allowResize:!0},{property:"minimumPriceSale",label:"ld-mensura.calculation.list.columnMinimum",align:"right",allowResize:!0},{property:"saleRule",label:"ld-mensura.calculation.list.columnSaleRule",allowResize:!0},{property:"active",label:"ld-mensura.general.columnStatus",allowResize:!0}]},fmt(e,a=2){return i(e,{digits:a})}}};export{m as default};
