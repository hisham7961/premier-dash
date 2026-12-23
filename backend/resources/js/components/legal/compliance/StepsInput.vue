<script setup>
/* The steps of a workflow, in the order they are carried out, each with who does it. */
import UiButton from '../../UiButton.vue';
import UiInput from '../../UiInput.vue';
import UiSelect from '../../UiSelect.vue';
import { useI18n } from '../../../i18n/index.js';
import { blankStep } from '../../../lib/compliance.js';

const props = defineProps({
    modelValue: { type: Array, required: true },
    /** Who a step can be given to: `[{ value, label }]`. */
    people: { type: Array, default: () => [] },
});
const emit = defineEmits(['update:modelValue']);

const { t } = useI18n();

const change = (index, key, value) => emit('update:modelValue', props.modelValue.map((step, at) => (at === index ? { ...step, [key]: value } : step)));
const drop = (index) => emit('update:modelValue', props.modelValue.filter((step, at) => at !== index));

function lift(index) {
    const steps = [...props.modelValue];
    steps.splice(index - 1, 0, ...steps.splice(index, 1));
    emit('update:modelValue', steps);
}
</script>

<template>
  <div>
    <ol class="steps">
      <li v-for="(step, index) in modelValue" :key="index" class="step">
        <div class="step__names">
          <UiInput :model-value="step.title" :placeholder="t('legal.compliance.workflow.stepInEnglish')" :aria-label="t('legal.compliance.workflow.stepNamed', { n: index + 1, language: 'English' })" @update:model-value="change(index, 'title', $event)" />
          <UiInput :model-value="step.title_ar" :placeholder="t('legal.compliance.workflow.stepInArabic')" :aria-label="t('legal.compliance.workflow.stepNamed', { n: index + 1, language: 'العربية' })" @update:model-value="change(index, 'title_ar', $event)" />
        </div>
        <UiSelect class="step__who" :model-value="step.owner_user_id ?? ''" :options="people" :placeholder="t('legal.compliance.workflow.stepOwnerAll')" :aria-label="t('legal.compliance.workflow.stepOwner')" @update:model-value="change(index, 'owner_user_id', $event)" />
        <UiInput class="step__evidence" :model-value="step.evidence_wanted" :placeholder="t('legal.compliance.workflow.evidenceWanted')" :aria-label="t('legal.compliance.workflow.evidenceWanted')" @update:model-value="change(index, 'evidence_wanted', $event)" />
        <div class="step__terms">
          <label class="step__days">
            <UiInput :model-value="step.due_offset_days" inputmode="numeric" numeric @update:model-value="change(index, 'due_offset_days', $event)" />
            <span>{{ t('legal.compliance.workflow.daysAfterStart') }}</span>
          </label>
          <label class="step__tick"><input type="checkbox" :checked="step.needs_approval" @change="change(index, 'needs_approval', $event.target.checked)" /> {{ t('legal.compliance.workflow.needsApproval') }}</label>
          <span class="step__order">
            <UiButton v-if="index > 0" size="sm" variant="ghost" @click="lift(index)">{{ t('legal.compliance.workflow.earlier') }}</UiButton>
            <UiButton size="sm" variant="ghost" @click="drop(index)">{{ t('legal.compliance.form.removeStep') }}</UiButton>
          </span>
        </div>
      </li>
    </ol>
    <UiButton size="sm" @click="emit('update:modelValue', [...modelValue, blankStep()])">{{ t('legal.compliance.workflow.addStep') }}</UiButton>
  </div>
</template>

<style scoped>
.steps { display: grid; gap: 12px; margin: 0 0 12px; padding-inline-start: 1.5rem; list-style: decimal; }
.step { padding-inline-start: 4px; }
.step::marker { font-weight: 600; color: var(--text-muted); }
.step__names { display: grid; gap: 8px; }
.step__who, .step__evidence { margin-block-start: 8px; }
.step__terms { display: flex; flex-wrap: wrap; align-items: center; gap: 8px 16px; margin-block-start: 8px; font-size: 13.5px; color: var(--text-muted); }
.step__days { display: inline-flex; align-items: center; gap: 8px; }
.step__days :deep(.input) { width: 4.5rem; }
.step__tick { display: inline-flex; align-items: center; gap: 8px; min-height: 32px; }
.step__order { display: inline-flex; margin-inline-start: auto; }
@media (min-width: 640px) { .step__names { grid-template-columns: 1fr 1fr; } }
</style>
