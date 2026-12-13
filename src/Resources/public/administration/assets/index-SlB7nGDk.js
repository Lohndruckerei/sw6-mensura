import{f as i,m as r,e as s,l as n,G as c}from"./margin-B1q5wXoq.js";const{Criteria:a}=Shopware.Data,u={template:`
<lm-entity-list
    entity="ld_mensura_material"
    area="material"
    :title="$tc('ld-mensura.areas.material.title')"
    icon="regular-layer-group"
    snippet="ld-mensura.material.list"
    info-snippet="ld-mensura.material.info"
    detail-route="ld.mensura.materialDetail"
    create-route="ld.mensura.materialCreate"
    default-sort="position"
    :status-of="statusOf"
    :columns="columns"
    :filters="filters"
    :associations="['calculations']"
    :clone-overwrites="cloneOverwrites"
>
    <template #column-priceSale="{ item }">
        <span class="lm-num">{{ priceLabel(item) }}</span>
    </template>
    <template #column-margin="{ item }">
        <ldd-status v-if="marginOf(item)" :state="marginOf(item).state" :label="fmt(marginOf(item).margin, 1) + ' %'" />
        <span v-else class="ldd-muted">–</span>
    </template>
    <template #column-calculations="{ item }">
        <ldd-chip v-for="calculation in item.calculations" :key="calculation.id" color="c1" icon="regular-euro" :label="calculation.name" />
        <span v-if="!item.calculations || item.calculations.length === 0" class="ldd-muted">–</span>
    </template>
    <template #column-active="{ item }">
        <ldd-status v-bind="statusOf(item)" />
    </template>
</lm-entity-list>`,inject:["acl","systemConfigApiService"],data(){return{marginSettings:{...c}}},created(){n(this.systemConfigApiService).then(e=>{this.marginSettings=e})},metaInfo(){return{title:this.$createTitle()}},computed:{showPurchase(){return this.acl.can("ld_mensura.purchase")},filters(){return[{name:"all",label:this.$tc("ld-mensura.filter.all")},{name:"active",label:this.$tc("ld-mensura.filter.active"),filters:()=>[a.equals("active",!0)]},{name:"noPrice",label:this.$tc("ld-mensura.filter.noPrice"),filters:()=>[a.equals("priceSale",null)]},{name:"inactive",label:this.$tc("ld-mensura.filter.inactive"),filters:()=>[a.equals("active",!1)]}]}},methods:{columns(){return[{property:"technicalName",label:"ld-mensura.material.list.columnName",routerLink:"ld.mensura.materialDetail",primary:!0,allowResize:!0},{property:"priceSale",label:"ld-mensura.material.list.columnPrice",align:"right",allowResize:!0},...this.showPurchase?[{property:"margin",label:"ld-mensura.material.list.columnMargin",sortable:!1,allowResize:!0}]:[],{property:"calculations",label:"ld-mensura.material.list.columnCalculations",sortable:!1,allowResize:!0},{property:"active",label:"ld-mensura.general.columnStatus",allowResize:!0}]},statusOf(e){return e.active?e.priceSale===null||e.priceSale===void 0?{state:"warn",label:this.$tc("ld-mensura.material.state.noPrice")}:{state:"ok",label:this.$tc("ldd-design.states.ok")}:{state:"off",label:this.$tc("ldd-design.states.off")}},cloneOverwrites(){return{active:!1}},marginOf(e){var t,l;return r(e.pricePurchase,e.priceSale,s(((l=(t=e.calculations)==null?void 0:t.first)==null?void 0:l.call(t))??null,this.marginSettings))},priceLabel(e){return e.priceSale===null||e.priceSale===void 0?"–":`${i(e.priceSale)} €/m²`},fmt(e,t){return i(e,t)}}};export{u as default};
