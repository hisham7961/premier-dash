<script setup>
/*
 * A title or a few sentences that both an Arabic and an English reader will meet.
 *
 * The reader's own language comes first. Neither is filled in from the other: a translation nobody
 * checked is not what somebody wrote.
 */
import { computed, useId } from 'vue';
import UiField from '../UiField.vue';
import UiInput from '../UiInput.vue';
import UiTextArea from '../UiTextArea.vue';
import { useI18n } from '../../i18n/index.js';

const props = defineProps({
    label: { type: String, required: true },
    /** Something is still needed here: the box that holds nothing is marked. */
    wrong: { type: Boolean, default: false },
    long: { type: Boolean, default: false },
    /** How many lines a long one opens with. */
    lines: { type: Number, default: 3 },
    /** In both, in English at least (`'english'`), or in one of the two (`'either'`). */
    required: { type: [Boolean, String], default: true },
    /** Said once for the two of them. */
    hint: { type: String, default: null },
});
const english = defineModel('english', { type: String, default: '' });
const arabic = defineModel('arabic', { type: String, default: '' });

const { t, locale } = useI18n();
const id = useId();

const fields = computed(() => {
    const both = [
        { key: 'en', says: t('legal.frame.inEnglish'), model: english, isNeeded: [true, 'english'].includes(props.required) },
        { key: 'ar', says: t('legal.frame.inArabic'), model: arabic, isNeeded: props.required === true },
    ];

    return locale.value === 'ar' ? both.reverse() : both;
});
</script>

<template>
  <div class="two">
    <UiField v-for="field in fields" :key="field.key" :label="`${label} (${field.says})`" :for-id="`${id}-${field.key}`" :required="field.isNeeded">
      <UiTextArea v-if="long" :id="`${id}-${field.key}`" v-model="field.model.value" :rows="lines" :invalid="wrong && (field.isNeeded || required === 'either') && !field.model.value" />
      <UiInput v-else :id="`${id}-${field.key}`" v-model="field.model.value" :dir="field.key === 'ar' ? 'rtl' : 'ltr'" :invalid="wrong && (field.isNeeded || required === 'either') && !field.model.value" />
    </UiField>
    <p v-if="hint" class="t-body-sm two__below">{{ hint }}</p>
    <p v-if="required === 'either'" class="t-body-sm two__below">{{ t('legal.frame.oneLanguage') }}</p>
  </div>
</template>

<style scoped>
.two { display: grid; grid-template-columns: repeat(auto-fit, minmax(min(100%, max(240px, 40%)), 1fr)); gap: var(--space-3); }
.two__below { grid-column: 1 / -1; margin: calc(-1 * var(--space-2)) 0 0; color: var(--text-3); }
</style>
