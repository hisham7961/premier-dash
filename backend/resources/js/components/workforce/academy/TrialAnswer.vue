<script setup>
/*
 * One answer of a trial: what was asked, and for each thing that was looked at what had to come beside what came, in
 * plain words, with how the right answer was worked out.
 */
import { computed } from 'vue';
import DataTable from '../../DataTable.vue';
import StateMark from '../shared/StateMark.vue';
import WhatStands from './WhatStands.vue';
import { isolateFigures } from '../../figureText.js';
import { markOf } from '../../../lib/workforce/academy.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({ answer: { type: Object, required: true } });

const { t, locale } = useI18n();
const word = (key) => t(`workforce.academy.trial.${key}`);
/** What was not right first: it is what whoever reads this came for. */
const points = computed(() => [...props.answer.points].sort((one, other) => Number(one.right) - Number(other.right)));
const columns = computed(() => [{ key: 'what', label: word('point') }, { key: 'expected', label: word('expected') }, { key: 'got', label: word('got') }, { key: 'right', label: word('isIt') }]);
const markFor = (point) => { const [tone, icon, key] = point.right ? ['positive', 'check', 'isRight'] : ['danger', 'close', 'isWrong']; return { tone, icon, en: word(key), ar: word(key) }; };
const about = computed(() => [props.answer.skill?.name[locale.value], props.answer.kind[locale.value]].filter(Boolean));
</script>

<template>
  <article class="ans">
    <header>
      <div><h3 dir="auto">{{ isolateFigures(answer.title[locale]) }}</h3><p><span v-for="one in about" :key="one">{{ one }}</span></p></div>
      <StateMark :told="markOf('answer', answer.state)" />
    </header>
    <p v-if="answer.why" class="ans__why">{{ answer.why[locale] }}</p>
    <DataTable v-if="points.length > 0" :columns="columns" :rows="points" row-key="at">
      <template #cell-what="{ row }"><span dir="auto">{{ row.what[locale] }}</span></template>
      <template #cell-expected="{ row }"><WhatStands :is="row.expected" :said="row.expected_said" /></template>
      <template #cell-got="{ row }"><span :class="{ 'is-wrong': !row.right }"><WhatStands :is="row.got" :said="row.got_said" :none="word('nothing')" /></span></template>
      <template #cell-right="{ row }"><StateMark :told="markFor(row)" /></template>
    </DataTable>
    <p v-else-if="answer.state.key !== 'not_run'" class="ans__why">{{ word('noPoints') }}</p>
    <p v-if="answer.reckoning[locale]" class="ans__how"><strong>{{ word('reckoning') }}</strong> <span dir="auto">{{ isolateFigures(answer.reckoning[locale]) }}</span></p>
  </article>
</template>

<style scoped>
.ans { display: grid; grid-template-columns: minmax(0, 1fr); gap: var(--space-2); padding: var(--space-4); border-block-end: 1px solid var(--border); }
.ans:last-child { border-block-end: 0; }
.ans p, .ans h3 { margin: 0; line-height: var(--leading-body); }
.ans h3 { font-size: var(--type-2); font-weight: 500; }
.ans header { display: flex; flex-wrap: wrap; align-items: flex-start; justify-content: space-between; gap: var(--space-1) var(--space-4); }
.ans header p { display: flex; flex-wrap: wrap; gap: 0 var(--space-3); font-size: var(--type-1); color: var(--text-muted); }
.ans__why { font-size: var(--type-1); }
.ans__how { max-width: 76ch; font-size: var(--type-1); color: var(--text-muted); }
.ans__how strong { color: var(--text); font-weight: 500; }
.ans .is-wrong { font-weight: 500; }
@media (max-width: 640px) { .ans { padding-inline: 0; } }
</style>
