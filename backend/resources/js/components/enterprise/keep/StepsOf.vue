<script setup>
/* The steps of a plan or a procedure, in their order. */
import { directionOf } from '../../../lib/bilingual.js';
import { useI18n } from '../../../i18n/index.js';
import { useSpans } from './useSpans.js';

defineProps({ steps: { type: Array, required: true } });

const { t, locale } = useI18n();
const { span } = useSpans();
</script>

<template>
  <ol class="steps">
    <li v-for="(step, index) in steps" :key="index">
      <bdi :dir="directionOf(step.text, locale)">{{ step.text }}</bdi>
      <span v-if="step.who || step.within_minutes" class="quiet">
        <bdi v-if="step.who">{{ step.who }}</bdi><template v-if="step.who && step.within_minutes">{{ locale === 'ar' ? '، ' : ', ' }}</template><template v-if="step.within_minutes">{{ t('enterprise.keep.within', { span: span(step.within_minutes) }) }}</template>
      </span>
      <span v-if="step.is_must === false" class="quiet">{{ t('enterprise.keep.maySkip') }}</span>
    </li>
  </ol>
</template>

<style scoped>
.steps { display: grid; gap: 8px; margin: 0; padding-inline-start: 24px; font-size: 15px; line-height: 1.6; }
.quiet { display: block; font-size: 13px; color: var(--text-muted); }
</style>
