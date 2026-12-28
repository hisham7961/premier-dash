<script setup>
/*
 * What a rule asks, or how it was answered, as sentences under sentences. A branch that was not
 * settled says what was missing.
 */
import StatusChip from '../../StatusChip.vue';
import { isolateFigures } from '../../figureText.js';
import { ANSWER_TONES } from '../../../lib/legalLaw.js';
import { said } from '../../../lib/legalDuty.js';
import { useI18n } from '../../../i18n/index.js';

defineOptions({ name: 'ConditionTree' });
defineProps({
    /** `{ text, children }`, with `answer`, `said` and `because` where it was answered. */
    node: { type: Object, required: true },
});

const { locale } = useI18n();
</script>

<template>
  <div class="node">
    <p class="node__text">
      <span>{{ isolateFigures(said(node.text, locale)) }}</span>
      <StatusChip v-if="node.answer" :tone="ANSWER_TONES[node.answer] ?? 'neutral'" :label="said(node.said, locale)" />
    </p>
    <p v-if="node.because && said(node.because, locale)" class="node__because">{{ isolateFigures(said(node.because, locale)) }}</p>
    <ul v-if="node.children?.length > 0" class="node__under">
      <li v-for="(child, index) in node.children" :key="index"><ConditionTree :node="child" /></li>
    </ul>
  </div>
</template>

<style scoped>
.node__text { display: flex; flex-wrap: wrap; align-items: center; gap: var(--space-1) var(--space-2); margin: 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text); }
.node__because { margin: 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-muted); }
.node__under { display: grid; gap: var(--space-2); margin: var(--space-2) 0 0; padding: 0; padding-inline-start: var(--space-4); list-style: none; border-inline-start: 2px solid var(--border); }
</style>
