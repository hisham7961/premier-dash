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

defineProps({
    label: { type: String, required: true },
    long: { type: Boolean, default: false },
    /** How many lines a long one opens with. */
    lines: { type: Number, default: 3 },
    required: { type: Boolean, default: true },
    /** Said once for the two of them. */
    hint: { type: String, default: null },
});
const english = defineModel('english', { type: String, default: '' });
const arabic = defineModel('arabic', { type: String, default: '' });

const { t, locale } = useI18n();
const id = useId();

const fields = computed(() => {
    const both = [
        { key: 'en', says: t('legal.frame.inEnglish'), model: english },
        { key: 'ar', says: t('legal.frame.inArabic'), model: arabic },
    ];

    return locale.value === 'ar' ? both.reverse() : both;
});
</script>

<template>
  <div class="two">
    <UiField v-for="field in fields" :key="field.key" :label="`${label} (${field.says})`" :for-id="`${id}-${field.key}`" :required="required">
      <UiTextArea v-if="long" :id="`${id}-${field.key}`" v-model="field.model.value" :rows="lines" />
      <UiInput v-else :id="`${id}-${field.key}`" v-model="field.model.value" :dir="field.key === 'ar' ? 'rtl' : 'ltr'" />
    </UiField>
    <p v-if="hint" class="t-body-sm two__hint">{{ hint }}</p>
  </div>
</template>

<style scoped>
.two {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(min(100%, 240px), 1fr));
    gap: 14px;
}
.two__hint { grid-column: 1 / -1; margin: -8px 0 0; color: var(--text-subtle); }
</style>
