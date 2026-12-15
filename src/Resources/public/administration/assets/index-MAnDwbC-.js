import{d as n,e as r}from"./ld-mensura-UwM9CnWp.js";import{n as u,c as o,a as s,s as i,b as d,P as p,M as m,d as c}from"./option-input-qFTn7wR3.js";const b={template:`
<sw-modal
    :title="value.translated?.name || value.name || $tc('ld-mensura.option.value.newTitle')"
    variant="large"
    @modal-close="$emit('close')"
>
    <sw-container columns="repeat(auto-fit, minmax(220px, 1fr))" gap="0 30px">
        <mt-text-field v-model="value.name" :label="$tc('ld-mensura.option.value.labelName')" :help-text="$tc('ld-mensura.option.value.helpName')" :disabled="disabled || undefined" required />
        <mt-text-field v-model="value.technicalName" :label="$tc('ld-mensura.general.labelTechnicalName')" :help-text="$tc('ld-mensura.option.value.helpTechnicalName')" :disabled="disabled || undefined" required />
        <mt-text-field v-model="value.code" :label="$tc('ld-mensura.option.value.labelCode')" :help-text="$tc('ld-mensura.option.value.helpCode')" :disabled="disabled || undefined" />
        <mt-number-field v-model="value.position" number-type="int" :label="$tc('ld-mensura.general.labelPosition')" :help-text="$tc('ld-mensura.general.helpPosition')" :disabled="disabled || undefined" />
    </sw-container>
    <mt-textarea v-model="value.description" :label="$tc('ld-mensura.option.value.labelDescription')" :help-text="$tc('ld-mensura.option.value.helpDescription')" :disabled="disabled || undefined" />
    <sw-multi-tag-select
        :value="value.badges || []"
        :label="$tc('ld-mensura.material.detail.labelBadges')"
        :help-text="$tc('ld-mensura.option.value.helpBadges')"
        :placeholder="$tc('ld-mensura.material.detail.placeholderBadges')"
        :disabled="disabled || undefined"
        @update:value="value.badges = $event.length ? $event : null"
    />

    <template v-if="showSwatch">
        <h4 class="lm-tiers__title">{{ $tc('ld-mensura.optionInput.headingSwatch') }}</h4>
        <sw-container columns="repeat(auto-fit, minmax(220px, 1fr))" gap="0 30px">
            <div class="lm-swatch-field">
                <label class="lm-swatch-field__picker" :style="{ background: colorPreview || undefined }" :class="{ 'is--empty': !colorPreview }" :title="$tc('ld-mensura.optionInput.pickColor')">
                    <input type="color" :value="colorPreview || '#ffffff'" :disabled="disabled || undefined" :aria-label="$tc('ld-mensura.optionInput.pickColor')" @input="value.color = $event.target.value">
                </label>
                <mt-text-field
                    :model-value="value.color || ''"
                    :label="$tc('ld-mensura.optionInput.labelColor')"
                    :help-text="$tc('ld-mensura.optionInput.helpColor')"
                    placeholder="#d4202c"
                    :error="colorError"
                    :disabled="disabled || undefined"
                    @update:model-value="value.color = $event === '' ? null : $event"
                    @change="value.color = normalizeColor(value.color)"
                />
            </div>
            <mt-text-field v-model="value.colorCode" :label="$tc('ld-mensura.optionInput.labelColorCode')" :help-text="$tc('ld-mensura.optionInput.helpColorCode')" :placeholder="$tc('ld-mensura.optionInput.placeholderColorCode')" :disabled="disabled || undefined" />
        </sw-container>
    </template>

    <template v-if="groupType === 'standard'">
        <h4 class="lm-tiers__title">{{ $tc('ld-mensura.optionInput.headingInput') }}</h4>
        <mt-switch :model-value="hasInput" :label="$tc('ld-mensura.optionInput.labelEnabled')" :help-text="$tc('ld-mensura.optionInput.helpEnabled')" :disabled="disabled || undefined" bordered @update:model-value="toggleInput" />
        <template v-if="hasInput">
            <mt-banner variant="info" class="lm-input-note">{{ $tc('ld-mensura.optionInput.notePrice') }}</mt-banner>
            <sw-container columns="repeat(auto-fit, minmax(220px, 1fr))" gap="0 30px">
                <mt-text-field v-model="value.inputLabel" :label="$tc('ld-mensura.optionInput.labelLabel')" :help-text="$tc('ld-mensura.optionInput.helpLabel')" :placeholder="labelPlaceholder" :error="labelError" :disabled="disabled || undefined" required />
                <mt-text-field v-model="value.inputPlaceholder" :label="$tc('ld-mensura.optionInput.labelPlaceholder')" :help-text="$tc('ld-mensura.optionInput.helpPlaceholder')" :disabled="disabled || undefined" />
            </sw-container>
            <mt-textarea v-model="value.inputHelpText" :label="$tc('ld-mensura.optionInput.labelHelpText')" :help-text="$tc('ld-mensura.optionInput.helpHelpText')" :disabled="disabled || undefined" />
            <sw-container columns="repeat(auto-fit, minmax(220px, 1fr))" gap="0 30px">
                <mt-number-field
                    :model-value="value.input.maxLength ?? null"
                    number-type="int"
                    :min="1"
                    :max="maxLengthLimit"
                    :label="$tc('ld-mensura.optionInput.labelMaxLength')"
                    :help-text="$tc('ld-mensura.optionInput.helpMaxLength', { max: maxLengthLimit, default: maxLengthDefault })"
                    :placeholder="String(maxLengthDefault)"
                    :error="maxLengthError"
                    :disabled="disabled || undefined"
                    @update:model-value="setInput('maxLength', $event)"
                />
                <mt-text-field
                    :model-value="value.input.pattern || ''"
                    :label="$tc('ld-mensura.optionInput.labelPattern')"
                    :help-text="$tc('ld-mensura.optionInput.helpPattern', 0, patternTextParams)"
                    placeholder="751-\\d{3}"
                    :error="patternError"
                    :disabled="disabled || undefined"
                    @update:model-value="setInput('pattern', $event)"
                />
            </sw-container>
            <mt-switch :model-value="value.input.required === true" :label="$tc('ld-mensura.optionInput.labelRequired')" :help-text="$tc('ld-mensura.optionInput.helpRequired')" :disabled="disabled || undefined" bordered @update:model-value="setInput('required', $event)" />
            <div class="lm-input-sample">
                <mt-text-field v-model="sample" :label="$tc('ld-mensura.optionInput.labelSample')" :help-text="$tc('ld-mensura.optionInput.helpSample')" :placeholder="value.translated?.inputPlaceholder || value.inputPlaceholder || ''" />
                <ldd-status v-if="sampleState" :state="sampleState.state" :label="sampleState.label" />
            </div>
        </template>
    </template>

    <template v-if="groupType === 'delivery'">
        <h4 class="lm-tiers__title">{{ $tc('ld-mensura.option.value.headingDelivery') }}</h4>
        <sw-container columns="repeat(auto-fit, minmax(220px, 1fr))" gap="0 30px">
            <mt-number-field v-model="value.deliveryDays" number-type="int" :label="$tc('ld-mensura.option.value.labelDeliveryDays')" :help-text="$tc('ld-mensura.option.value.helpDeliveryDays')" :disabled="disabled || undefined" />
            <mt-number-field :model-value="availability.maxQuantity ?? null" number-type="int" :label="$tc('ld-mensura.option.value.labelMaxQuantity')" :help-text="$tc('ld-mensura.option.value.helpMaxQuantity')" :disabled="disabled || undefined" @update:model-value="setAvailability('maxQuantity', $event)" />
            <mt-number-field :model-value="availability.maxArea ?? null" :digits="2" :label="$tc('ld-mensura.option.value.labelMaxArea')" :help-text="$tc('ld-mensura.option.value.helpMaxArea')" :disabled="disabled || undefined" @update:model-value="setAvailability('maxArea', $event)" />
        </sw-container>
        <sw-entity-multi-id-select
            :ids="availability.materialIds || []"
            :repository="materialRepository"
            label-property="name"
            :label="$tc('ld-mensura.option.value.labelMaterials')"
            :help-text="$tc('ld-mensura.option.value.helpMaterials')"
            :disabled="disabled || undefined"
            @update:ids="setAvailability('materialIds', $event)"
        />
    </template>

    <template v-if="groupType === 'format'">
        <h4 class="lm-tiers__title">{{ $tc('ld-mensura.option.value.headingFormat') }}</h4>
        <sw-container columns="repeat(auto-fit, minmax(220px, 1fr))" gap="0 30px">
            <mt-number-field v-model="value.width" number-type="int" :label="$tc('ld-mensura.option.value.labelWidth')" :help-text="$tc('ld-mensura.option.value.helpFormat')" :disabled="disabled || undefined" />
            <mt-number-field v-model="value.height" number-type="int" :label="$tc('ld-mensura.option.value.labelHeight')" :help-text="$tc('ld-mensura.option.value.helpFormat')" :disabled="disabled || undefined" />
        </sw-container>
    </template>

    <template v-if="groupType === 'holes'">
        <h4 class="lm-tiers__title">{{ $tc('ld-mensura.holes.headingValue') }}</h4>
        <div class="lm-holes__value">
            <lm-hole-pattern :pattern="value.holePattern" />
            <sw-container columns="repeat(auto-fit, minmax(220px, 1fr))" gap="0 30px">
                <sw-single-select
                    :value="value.holePattern || ''"
                    :options="holePatternOptions"
                    :label="$tc('ld-mensura.holes.labelPattern')"
                    :help-text="$tc('ld-mensura.holes.helpPattern')"
                    :disabled="disabled || undefined"
                    @update:value="value.holePattern = $event || null"
                />
                <mt-number-field
                    v-model="value.holeCount"
                    number-type="int"
                    :min="1"
                    :label="$tc('ld-mensura.holes.labelCount')"
                    :help-text="$tc('ld-mensura.holes.helpCount')"
                    :placeholder="holeCountPlaceholder"
                    :disabled="disabled || !fixedHoleCount || undefined"
                />
            </sw-container>
        </div>
    </template>

    <template v-if="groupType !== 'format'">
        <h4 class="lm-tiers__title">{{ $tc('ld-mensura.minFormat.heading') }}</h4>
        <lm-min-format v-model:value="value.minFormat" :disabled="disabled" />
    </template>

    <h4 class="lm-tiers__title">{{ $tc('ld-mensura.option.value.headingAdditions') }}</h4>
    <sw-container columns="repeat(auto-fit, minmax(180px, 1fr))" gap="0 30px">
        <mt-number-field v-model="value.widthAdd" number-type="int" :label="$tc('ld-mensura.option.value.labelWidthAdd')" :help-text="$tc('ld-mensura.option.value.helpAdd')" :disabled="disabled || undefined" />
        <mt-number-field v-model="value.heightAdd" number-type="int" :label="$tc('ld-mensura.option.value.labelHeightAdd')" :help-text="$tc('ld-mensura.option.value.helpAdd')" :disabled="disabled || undefined" />
        <mt-number-field v-model="value.widthFactor" :digits="3" :label="$tc('ld-mensura.option.value.labelWidthFactor')" :help-text="$tc('ld-mensura.option.value.helpFactor')" :disabled="disabled || undefined" />
        <mt-number-field v-model="value.heightFactor" :digits="3" :label="$tc('ld-mensura.option.value.labelHeightFactor')" :help-text="$tc('ld-mensura.option.value.helpFactor')" :disabled="disabled || undefined" />
    </sw-container>

    <template v-if="groupType === 'standard'">
        <h4 class="lm-tiers__title">{{ $tc('ld-mensura.option.value.headingProduction') }}</h4>
        <sw-container columns="repeat(auto-fit, minmax(220px, 1fr))" gap="0 30px">
            <mt-number-field v-model="value.printMargin" number-type="int" :min="0" :label="$tc('ld-mensura.option.value.labelPrintMargin')" :help-text="$tc('ld-mensura.option.value.helpPrintMargin')" :disabled="disabled || undefined" />
            <sw-single-select
                :value="value.panelMode || null"
                :options="panelModeOptions"
                :label="$tc('ld-mensura.option.value.labelPanelMode')"
                :help-text="$tc('ld-mensura.option.value.helpPanelMode')"
                :disabled="disabled || undefined"
                @update:value="value.panelMode = $event || null"
            />
            <mt-number-field v-model="value.minDeliveryDays" number-type="int" :min="0" :label="$tc('ld-mensura.option.value.labelMinDeliveryDays')" :help-text="$tc('ld-mensura.option.value.helpMinDeliveryDays')" :disabled="disabled || undefined" />
        </sw-container>
    </template>

    <h4 class="lm-tiers__title">{{ $tc('ld-mensura.option.value.headingPrint') }}</h4>
    <sw-container columns="repeat(auto-fit, minmax(220px, 1fr))" gap="0 30px">
        <sw-single-select
            :value="value.printSides ?? ''"
            :options="printSidesOptions"
            :label="$tc('ld-mensura.option.value.labelPrintSides')"
            :help-text="$tc('ld-mensura.option.value.helpPrintSides')"
            :disabled="disabled || undefined"
            @update:value="value.printSides = $event === '' || $event === null || $event === undefined ? null : Number($event)"
        />
        <sw-single-select
            :value="value.printWhite || ''"
            :options="printWhiteOptions"
            :label="$tc('ld-mensura.option.value.labelPrintWhite')"
            :help-text="$tc('ld-mensura.option.value.helpPrintWhite')"
            :disabled="disabled || undefined"
            @update:value="value.printWhite = $event || null"
        />
        <sw-single-select
            :value="value.printWhiteOrder || ''"
            :options="printWhiteOrderOptions"
            :label="$tc('ld-mensura.option.value.labelPrintWhiteOrder')"
            :help-text="$tc('ld-mensura.option.value.helpPrintWhiteOrder')"
            :disabled="disabled || undefined"
            @update:value="value.printWhiteOrder = $event || null"
        />
    </sw-container>

    <h4 class="lm-tiers__title">{{ $tc('ld-mensura.shippingClass.card') }}</h4>
    <lm-shipping-class
        v-model:value="value.shippingClass"
        level="optionValue"
        :disabled="disabled"
    />

    <h4 class="lm-tiers__title">{{ $tc('ld-mensura.option.value.headingFlow') }}</h4>
    <sw-entity-single-select
        v-model:value="value.optionSetId"
        entity="ld_mensura_option_set"
        label-property="name"
        :label="$tc('ld-mensura.material.detail.labelOptionSet')"
        :help-text="$tc('ld-mensura.option.value.helpOptionSet')"
        :disabled="disabled || undefined"
    />
    <sw-entity-multi-id-select
        :ids="value.exclusions || []"
        :repository="valueRepository"
        :criteria="exclusionCriteria"
        label-property="name"
        :label="$tc('ld-mensura.option.value.labelExclusions')"
        :help-text="$tc('ld-mensura.option.value.helpExclusions')"
        :disabled="disabled || undefined"
        @update:ids="value.exclusions = $event.length ? $event : null"
    />
    <!-- sw-media-field kennt kein help-text: Hilfe-Symbol in der Beschriftung (DESIGN 7.9) -->
    <sw-media-field v-model:value="value.mediaId" :disabled="disabled || undefined">
        <template #label>{{ $tc('ld-mensura.general.labelImage') }} <sw-help-text :text="$tc('ld-mensura.general.helpImage')" /></template>
    </sw-media-field>

    <template #modal-footer>
        <mt-button size="small" variant="secondary" @click="$emit('close')">{{ $tc('ld-mensura.option.value.buttonDone') }}</mt-button>
    </template>
</sw-modal>`,inject:["repositoryFactory"],emits:["close"],props:{value:{type:Object,required:!0},groupType:{type:String,required:!0},displayType:{type:String,required:!1,default:null},disabled:{type:Boolean,required:!1,default:!1}},data(){return{sample:"",maxLengthDefault:c,maxLengthLimit:m,patternTextParams:p}},computed:{showSwatch(){return this.displayType==="swatches"||!!this.value.color||!!this.value.colorCode},colorPreview(){return d(this.value.color)===null&&this.value.color||null},colorError(){return this.fieldError(d(this.value.color))},hasInput(){return this.value.input!==null&&this.value.input!==void 0},labelPlaceholder(){var e;return((e=this.value.translated)==null?void 0:e.inputLabel)||this.$tc("ld-mensura.optionInput.placeholderLabel")},labelError(){var l;const e=this.value.inputLabel??((l=this.value.translated)==null?void 0:l.inputLabel)??"";return String(e).trim()===""?{code:"input-label",detail:this.$tc("ld-mensura.optionInput.errors.label")}:null},maxLengthError(){var l;const e=i({maxLength:((l=this.value.input)==null?void 0:l.maxLength)??null});return this.fieldError(e)},patternError(){var l;const e=((l=this.value.input)==null?void 0:l.pattern)??null;return this.fieldError(i({pattern:e}))},sampleState(){var l;if(this.sample.trim()===""&&!((l=this.value.input)!=null&&l.required))return null;const e=s(this.sample,this.value.input);return e===null?{state:"ok",label:this.$tc("ld-mensura.optionInput.sampleOk")}:{state:"err",label:this.$tc(`ld-mensura.optionInput.sample.${e}`)}},materialRepository(){return this.repositoryFactory.create("ld_mensura_material")},valueRepository(){return this.repositoryFactory.create("ld_mensura_option_value")},exclusionCriteria(){const e=new Shopware.Data.Criteria(1,25);return e.addFilter(Shopware.Data.Criteria.not("AND",[Shopware.Data.Criteria.equals("id",this.value.id)])),e.addAssociation("optionGroup"),e},availability(){return this.value.availability??{}},holePatternOptions(){return[{value:"",label:this.$tc("ld-mensura.holes.patterns.unset")},...r.map(e=>({value:e,label:this.$tc(`ld-mensura.holes.patterns.${e}`)}))]},fixedHoleCount(){return n[this.value.holePattern]!==void 0},holeCountPlaceholder(){const e=n[this.value.holePattern];return e!==void 0?this.$tc("ld-mensura.holes.countDefault",{count:e}):this.$tc(this.value.holePattern==="contour"?"ld-mensura.holes.countFromFileOrCustomer":"ld-mensura.holes.countByCustomer")},printSidesOptions(){return this.printOptions("printSidesValues",["1","2"],e=>Number(e))},printWhiteOptions(){return this.printOptions("printWhiteValues",["none","partial","full"])},printWhiteOrderOptions(){return this.printOptions("printWhiteOrderValues",["under","over","only"])},panelModeOptions(){return[{value:"",label:this.$tc("ld-mensura.option.value.panelModes.none")},...["auto","custom","individual"].map(e=>({value:e,label:this.$tc(`ld-mensura.option.value.panelModes.${e}`)}))]}},methods:{normalizeColor:u,fieldError(e){return e?{code:e.key,detail:this.$tc(`ld-mensura.optionInput.errors.${e.key}`,0,e.params)}:null},toggleInput(e){this.value.input=e?{}:null},setInput(e,l){this.value.input=o({...this.value.input??{},[e]:l})},printOptions(e,l,t=a=>a){return[{value:"",label:this.$tc("ld-mensura.option.value.printUnset")},...l.map(a=>({value:t(a),label:this.$tc(`ld-mensura.option.value.${e}.${a}`)}))]},setAvailability(e,l){const t={...this.availability,[e]:l};Object.keys(t).forEach(a=>{(t[a]===null||t[a]===void 0||Array.isArray(t[a])&&t[a].length===0)&&delete t[a]}),this.value.availability=Object.keys(t).length?t:null}}};export{b as default};
