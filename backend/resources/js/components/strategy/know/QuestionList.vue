<script setup>
/*
 * The questions about a company by the part of it they ask after: the parts beside each other, each with its questions under its name. A
 * question is opened by a press, and the one that is asked now stands on the chosen ground.
 */
import { computed } from 'vue';
import { isolateFigures } from '../../figureText.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    /** `{ key, part, partName, question, name, isNow, says, stands }`: `says` is what is worth saying of how it stands, `stands` the word for it. */
    rows: { type: Array, required: true },
});
defineEmits(['open']);
const { t } = useI18n();
const parts = computed(() => [...new Set(props.rows.map(({ part }) => part))].map((part) => props.rows.filter((row) => row.part === part)));
</script>

<template>
  <ul class="parts">
    <li v-for="of in parts" :key="of[0].part">
      <span class="parts__name">{{ of[0].partName }}</span>
      <ul class="questions">
        <li v-for="row in of" :key="row.key">
          <p v-if="row.isNow" class="question question--now" aria-current="step"><span>{{ row.name }}</span></p>
          <button v-else type="button" class="question" @click="$emit('open', row.key)">
            <span class="sr-only">{{ t('strategy.know.onboarding.open') }}: </span>
            <span>{{ row.name }}</span>
            <span v-if="row.says" class="question__says">{{ isolateFigures(row.says) }}</span>
            <span v-else class="sr-only">{{ row.stands }}</span>
          </button>
        </li>
      </ul>
    </li>
  </ul>
</template>

<style scoped>
.parts { columns: 17rem auto; column-gap: var(--space-6); margin: 0; padding: 0; list-style: none; }
.parts > li { break-inside: avoid; padding-block-end: var(--space-5); }
.parts__name { font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-3); }
.questions { display: grid; margin: var(--space-1) calc(-1 * var(--space-3)) 0; padding: 0; list-style: none; }
.question { display: grid; align-content: center; width: 100%; min-height: 40px; margin: 0; padding: var(--space-2) var(--space-3); border: 0; border-radius: var(--corner-inner); background: none; font: inherit; font-size: var(--type-2); line-height: var(--leading-head); color: var(--text); text-align: start; overflow-wrap: anywhere; }
button.question { cursor: pointer; }
button.question:hover { background: var(--up); }
.question--now { background: var(--bone); color: var(--on-bone); }
.question__says { margin-block-start: var(--space-1); font-size: var(--type-1); color: var(--text-3); }
</style>
