<script setup>
/*
 * The measures of one employee, each with how it is counted, what it came to, its goal and what there is to say about how sure it is. That a measure
 * was verified is the usual thing and is said once under them all; a sample says how much was looked at and by whom.
 */
import { computed } from 'vue';
import DataTable from '../../DataTable.vue';
import StateMark from '../shared/StateMark.vue';
import { countsOf, markOf, measured } from '../../../lib/workforce/quality.js';
import { formatNumber } from '../../../lib/format.js';
import { inLocale, saidIn } from '../../../lib/bilingual.js';
import { isolateFigures } from '../../figureText.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({ measures: { type: Array, required: true } });

const { t, tn, locale } = useI18n();
const word = (key, values) => t(`workforce.quality.measures.${key}`, values);
const rows = computed(() => props.measures.map((one) => ({ ...one, id: one.key })));
const columns = computed(() => [
    { key: 'name', label: word('measure') }, { key: 'value', label: word('value'), numeric: true, sentence: true, align: 'end' }, ...(props.measures.some(({ target }) => target !== null) ? [{ key: 'target', label: word('goal'), sentence: true }] : []),
    ...(props.measures.some(hasMore) ? [{ key: 'state', label: word('state'), sentence: true, nothing: (row) => !hasMore(row) }] : []),
]);
const n = (value) => formatNumber(value, { locale: locale.value });
const goal = (one) => (one.target === null ? word('noGoal') : word(one.more_is_better ? 'atLeast' : 'atMost', { goal: `${Number(one.target)}%` }));
const from = (one) => [
    one.share !== null ? countsOf(one, t, locale.value) : null,
    one.state.code === 'sampled' ? word('sample', { n: n(one.sample), all: n(one.of_all) }) : null,
    one.extra.by_people === undefined ? null : word('byWhom', { people: n(one.extra.by_people), ai: n(one.extra.by_ai) }),
    one.extra.came_to_nought > 0 ? tn('workforce.quality.measures.toNought', one.extra.came_to_nought) : null,
].filter(Boolean);
const USUAL = 'verified';
const hasMore = (one) => one.state.code !== USUAL || why(one) !== null || from(one).length > 0;
const usual = computed(() => props.measures.find(({ state }) => state.code === USUAL)?.state ?? null);
/** That the counts are too few for a share stands once above the table. */
const why = (one) => (one.why === null || one.why.code === 'too_few_to_say' ? null : { text: one.why.en, text_ar: one.why.ar });
</script>

<template>
  <DataTable :columns="columns" :rows="rows">
    <template #cell-name="{ row }"><span class="lines">{{ inLocale(row, 'name', locale) }}<small>{{ inLocale(row, 'how', locale) }}</small></span></template>
    <template #cell-value="{ row }"><strong v-if="measured(row, t, locale)" class="figures">{{ isolateFigures(measured(row, t, locale)) }}</strong><span v-else>{{ t('strategy.parts.notKnown') }}</span></template>
    <template #cell-target="{ row }"><span class="lines">{{ isolateFigures(goal(row)) }}<small v-if="row.reaches !== null">{{ word(row.reaches ? 'reached' : 'short') }}</small></span></template>
    <template #cell-state="{ row }"><span class="lines"><StateMark v-if="row.state.code !== USUAL || why(row)" :told="markOf('measure', row.state)" :why="why(row)" /><small v-for="line in from(row)" :key="line">{{ isolateFigures(line) }}</small></span></template>
  </DataTable>
  <p v-if="usual" class="usual">{{ t('legal.frame.mostRows', { state: saidIn(usual, locale) }) }}</p>
</template>

<style scoped>
.lines { display: grid; }
.usual { margin: var(--space-3) 0 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-muted); }
.lines small { font-size: var(--type-0); line-height: var(--leading-body); color: var(--text-muted); white-space: normal; }
</style>
