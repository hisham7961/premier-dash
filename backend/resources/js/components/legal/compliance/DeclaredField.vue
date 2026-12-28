<script setup>
/*
 * One field of a register or a form, drawn from what it was declared to be.
 *
 * The declaration says the type, the label, the help and the options; nothing here knows a field by
 * its name.
 */
import { computed, useId } from 'vue';
import PickSeveral from '../PickSeveral.vue';
import StepsInput from './StepsInput.vue';
import UiField from '../../UiField.vue';
import UiInput from '../../UiInput.vue';
import UiSelect from '../../UiSelect.vue';
import UiTextArea from '../../UiTextArea.vue';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    /** `{ key, type, label, help?, required? }`, its words already in the reader's language. */
    field: { type: Object, required: true },
    modelValue: { type: [String, Number, Array, Object], default: '' },
    /** `[{ value, label }]` for a type that chooses. */
    options: { type: Array, default: () => [] },
    error: { type: String, default: null },
});
const emit = defineEmits(['update:modelValue']);

const { t } = useI18n();
const id = useId();

const TYPED = { text: 'text', number: 'text', url: 'url', date: 'date', moment: 'datetime-local' };
const ONE_OF = ['choice', 'person', 'document', 'jurisdiction', 'place', 'control', 'duty', 'risk', 'record', 'entry', 'requirement', 'workflow'];
const SEVERAL_OF = ['places', 'records', 'jurisdictions', 'documents', 'words'];

const hint = computed(() => [
    props.field.help,
    props.field.type === 'moment' && t('legal.compliance.form.businessTime'),
].filter(Boolean).join(' ') || null);

/** A blank answer is an answer where the field may stay empty, and only a prompt where it may not. */
const unchosen = computed(() => {
    if (ONE_OF.includes(props.field.type) && props.options.length === 0) return t('legal.compliance.form.nothingToChoose');

    return t(props.field.required ? 'legal.frame.choose' : 'legal.compliance.form.notRecorded');
});

const change = (value) => emit('update:modelValue', value);
const tick = (value, on) => change(on ? [...props.modelValue, value] : props.modelValue.filter((one) => one !== value));
</script>

<template>
  <UiField :label="field.label" :hint="hint" :error="error" :for-id="id" :required="field.required">
    <UiInput
      v-if="field.type in TYPED"
      :id="id"
      :type="TYPED[field.type]"
      :model-value="modelValue"
      :invalid="Boolean(error)"
      :inputmode="field.type === 'number' ? 'numeric' : null"
      :numeric="field.type === 'number'"
      :dir="field.type === 'url' ? 'ltr' : null"
      @update:model-value="change"
    />

    <UiTextArea v-else-if="field.type === 'note'" :id="id" :rows="field.rows ?? 3" :model-value="modelValue" :invalid="Boolean(error)" @update:model-value="change" />

    <UiSelect
      v-else-if="field.type === 'yes_no'"
      :id="id"
      :model-value="modelValue"
      :options="[{ value: 'yes', label: t('legal.compliance.yes') }, { value: 'no', label: t('legal.compliance.no') }]"
      :placeholder="unchosen"
      @update:model-value="change"
    />

    <UiSelect
      v-else-if="ONE_OF.includes(field.type)"
      :id="id"
      :model-value="modelValue"
      :options="options"
      :placeholder="unchosen"
      @update:model-value="change"
    />

    <PickSeveral v-else-if="SEVERAL_OF.includes(field.type)" :id="id" :model-value="modelValue" :options="options" :free="field.type === 'words'" @update:model-value="change" />

    <div v-else-if="field.type === 'choices'" class="ticks" role="group" :aria-label="field.label">
      <label v-for="option in options" :key="option.value" class="ticks__one">
        <input type="checkbox" :checked="modelValue.includes(option.value)" @change="tick(option.value, $event.target.checked)" />
        {{ option.label }}
      </label>
    </div>

    <div v-else-if="field.type === 'amount'" class="amount">
      <UiInput :id="id" :model-value="modelValue.amount" inputmode="decimal" numeric :invalid="Boolean(error)" @update:model-value="change({ ...modelValue, amount: $event })" />
      <UiInput :model-value="modelValue.currency" placeholder="KWD" :aria-label="t('legal.compliance.form.currency')" dir="ltr" @update:model-value="change({ ...modelValue, currency: $event.toUpperCase() })" />
    </div>

    <input v-else-if="field.type === 'file'" :id="id" type="file" class="file" :accept="field.accept" @change="change($event.target.files[0] ?? null)" />

    <StepsInput v-else-if="field.type === 'steps'" :model-value="modelValue" :people="options" @update:model-value="change" />
  </UiField>
</template>

<style scoped>
.ticks { display: grid; grid-template-columns: repeat(auto-fill, minmax(13rem, 1fr)); gap: 0 var(--space-4); }
.ticks__one { display: flex; align-items: center; gap: var(--space-2); min-height: 36px; font-size: var(--type-1); color: var(--text); }
.amount { display: grid; grid-template-columns: minmax(0, 1fr) 5.5rem; gap: var(--space-2); }
.file { max-width: 100%; font: inherit; font-size: var(--type-1); color: var(--text); }
</style>
