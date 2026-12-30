<script setup>
/* The questions about a company under one heading: each is opened by a press, and the one that is open stands on the chosen ground. */
import { isolateFigures } from '../../figureText.js';
import { useI18n } from '../../../i18n/index.js';

defineProps({
    /** `{ key, question, name, isNow, says, stands }`: `says` is what is worth saying of how it stands, `stands` the word for it. */
    rows: { type: Array, required: true },
});
defineEmits(['open']);
const { t } = useI18n();
</script>

<template>
  <ul class="questions">
    <li v-for="row in rows" :key="row.key">
      <p v-if="row.isNow" class="question question--now" aria-current="step"><span class="question__name">{{ row.name }}</span></p>
      <button v-else type="button" class="question" @click="$emit('open', row.question)">
        <span class="sr-only">{{ t('strategy.know.onboarding.open') }}: </span>
        <span class="question__name">{{ row.name }}</span>
        <span v-if="row.says" class="question__says">{{ isolateFigures(row.says) }}</span>
        <span v-else class="sr-only">{{ row.stands }}</span>
      </button>
    </li>
  </ul>
</template>

<style scoped>
.questions { display: grid; gap: var(--space-1); margin: 0 calc(-1 * var(--space-3)); padding: 0; list-style: none; }
.question { display: flex; flex-wrap: wrap; align-items: baseline; justify-content: space-between; gap: 0 var(--space-4); width: 100%; min-height: 40px; margin: 0; padding: var(--space-2) var(--space-3); border: 0; border-radius: var(--corner-inner); background: none; font: inherit; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text); text-align: start; }
button.question { cursor: pointer; }
button.question:hover { background: var(--up); }
.question--now { background: var(--bone); color: var(--on-bone); }
.question__name { flex: 1 1 12rem; min-width: 0; overflow-wrap: anywhere; }
.question__says { color: var(--text-3); }
</style>
