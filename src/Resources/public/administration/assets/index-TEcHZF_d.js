const a={template:`
<div class="lm-group-tiers">
    <sw-empty-state
        v-if="!rows.length"
        :title="$tc('ld-mensura.groupTiers.emptyTitle')"
        :subline="$tc('ld-mensura.groupTiers.emptySubline')"
        icon="regular-users"
        :absolute="false"
    >
        <template #actions>
            <mt-button variant="secondary" :disabled="disabled || undefined" @click="add">
                {{ $tc('ld-mensura.groupTiers.add') }}
            </mt-button>
        </template>
    </sw-empty-state>
    <template v-else>
        <div v-for="row in rows" :key="row.id" class="lm-group-tiers__item">
            <div class="lm-group-tiers__head" :class="{ 'is--material': level === 'material' }">
                <sw-entity-single-select
                    v-model:value="row.customerGroupId"
                    entity="customer_group"
                    label-property="name"
                    :criteria="groupCriteria(row)"
                    :label="$tc('ld-mensura.groupTiers.group')"
                    :help-text="$tc('ld-mensura.groupTiers.helpGroup')"
                    :disabled="disabled || undefined"
                />
                <mt-number-field
                    v-if="level === 'material'"
                    v-model="row.priceSale"
                    :digits="4"
                    :label="$tc('ld-mensura.groupTiers.priceSale', { unit })"
                    :help-text="$tc('ld-mensura.groupTiers.helpPriceSale')"
                    :placeholder="basePrice !== null && basePrice !== undefined ? $tc('ld-mensura.groupTiers.placeholderBase', { price: basePrice }) : undefined"
                    :disabled="disabled || undefined"
                />
                <mt-button
                    size="small"
                    variant="secondary"
                    square
                    :aria-label="$tc('ld-mensura.groupTiers.remove')"
                    :disabled="disabled || undefined"
                    @click="tiers.remove(row.id)"
                >
                    <mt-icon name="regular-trash" size="14px" />
                </mt-button>
            </div>
            <lm-tier-editor
                :value="row.tiers ? { sale: row.tiers } : null"
                :show-purchase="false"
                :disabled="disabled"
                @update:value="row.tiers = $event && $event.sale && $event.sale.basis !== 'none' ? $event.sale : null"
            />
        </div>
        <mt-button size="small" variant="secondary" :disabled="disabled || undefined" @click="add">
            <mt-icon name="regular-plus-circle" size="14px" /> {{ $tc('ld-mensura.groupTiers.add') }}
        </mt-button>
    </template>
</div>`,inject:["repositoryFactory"],props:{tiers:{type:Object,required:!0},level:{type:String,required:!0},ownerId:{type:String,required:!0},basePrice:{type:Number,required:!1,default:null},unit:{type:String,required:!1,default:"€/m²"},disabled:{type:Boolean,required:!1,default:!1}},computed:{rows(){return[...this.tiers]}},methods:{groupCriteria(e){const t=Shopware.Data.Criteria,i=new t(1,25),l=this.rows.filter(r=>r.id!==e.id&&r.customerGroupId).map(r=>r.customerGroupId);return l.length&&i.addFilter(t.not("AND",[t.equalsAny("id",l)])),i},add(){const e=this.repositoryFactory.create("ld_mensura_customer_group_tier").create();Object.assign(e,{customerGroupId:null,materialId:this.level==="material"?this.ownerId:null,calculationId:this.level==="calculation"?this.ownerId:null,priceSale:null,tiers:null}),this.tiers.add(e)}}};export{a as default};
