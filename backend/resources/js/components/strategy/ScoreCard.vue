<script setup>
/*
 * A score, how much of what counts is known, what stands in the way whatever it came to, and the parts
 * it is made of. One that cannot be worked out is no nought: the reason stands in its place.
 * The bar (`ScoreBar`) is the whole of what counts; the figures of it are in the table, one press away.
 */
import { computed } from 'vue';
import ConfidenceNote from './ConfidenceNote.vue';
import CoverageNote from './CoverageNote.vue';
import DataTable from '../DataTable.vue';
import ExplainNotes from '../ExplainNotes.vue';
import FreshNote from './FreshNote.vue';
import SaidLines from './SaidLines.vue';
import ScoreBar from './ScoreBar.vue';
import { isolateFigures } from '../figureText.js';
import { pointsOf, sentenceOf } from '../../lib/strategy/words.js';
import { useI18n } from '../../i18n/index.js';

const props = defineProps({
    title: { type: String, required: true },
    /** `{ value, coverage, parts: [{ key, weight, value, contribution, missing }], blockers, why_none }`, as `ScoreDesk` works it out. */
    score: { type: Object, required: true },
    /** What a part of this score is called, by its key. */
    nameOf: { type: Function, required: true },
    confidence: { type: Object, default: null },
    asOf: { type: String, default: null },
    stale: { type: [String, Boolean], default: null },
    /** What it came to is said beside it already: only how it was made is left to say. */
    partsOnly: { type: Boolean, default: false },
});

const { t, locale } = useI18n();
const word = (key, values) => t(`strategy.parts.score.${key}`, values);
const value = computed(() => pointsOf(props.score.value, locale.value));
const columns = computed(() => [
    { key: 'name', label: word('part'), primary: true },
    { key: 'value', label: word('value'), numeric: true },
    { key: 'weight', label: word('weightIs'), numeric: true },
    { key: 'contribution', label: word('gives'), numeric: true },
]);
/** Below the table and not in it: a sentence in the narrow first column would stand a word to a line. */
const missing = computed(() => (props.score.parts ?? []).filter((part) => part.missing).map((part) => `${props.nameOf(part.key)}: ${sentenceOf(part.missing, locale.value)}`).map((line) => ({ text: line, text_ar: line })));
const rows = computed(() => (props.score.parts ?? []).map((part) => ({ ...part, id: part.key, name: props.nameOf(part.key) })));
</script>

<template>
  <section class="score">
    <div v-if="!partsOnly" class="score__answer">
      <h3>{{ title }}</h3>
      <p v-if="value !== null" class="score__value">{{ isolateFigures(word('of', { value })) }}</p>
      <p v-else class="score__none">{{ isolateFigures(sentenceOf(score.why_none, locale) ?? word('none')) }}</p>
      <ScoreBar :parts="score.parts ?? []" />
      <CoverageNote v-if="value !== null || !score.why_none" :percent="score.coverage" plain />
      <FreshNote v-if="asOf || stale" :as-of="asOf" :stale="stale" />
      <ConfidenceNote v-if="confidence" :confidence="confidence" />
      <slot />
    </div>
    <SaidLines :said="score.blockers ?? []" :title="word('blockers')" tone="danger" />
    <ExplainNotes v-if="rows.length > 0" class="score__parts" :title="word('parts')" :notes="[word('note')]">
      <DataTable :columns="columns" :rows="rows">
        <template #cell-value="{ row }">{{ pointsOf(row.value, locale) ?? word('notKnown') }}</template>
        <template #cell-weight="{ row }">{{ pointsOf(row.weight, locale) }}</template>
        <template #cell-contribution="{ row }">{{ pointsOf(row.contribution, locale) ?? word('notKnown') }}</template>
      </DataTable>
      <SaidLines :said="missing" :title="t('strategy.parts.gaps')" />
    </ExplainNotes>
  </section>
</template>

<style scoped>
.score { display: grid; align-content: start; gap: var(--space-3); min-width: 0; padding: var(--box-inset, var(--space-5)); background: var(--box-ground, var(--tile)); border-radius: var(--corner-tile); }
.score__answer { display: grid; gap: var(--space-2); }
.score h3 { margin: 0; font-size: var(--type-2); line-height: var(--leading-head); font-weight: 500; color: var(--text); }
.score__value { margin: 0; font-size: var(--type-5); line-height: var(--leading-tight); font-weight: var(--weight-figure); color: var(--text); font-variant-numeric: tabular-nums; }
.score__none { margin: 0; max-width: 60ch; font-size: var(--type-2); line-height: var(--leading-body); color: var(--text-2); }
.score__parts :deep(.mark__body) { max-width: none; }
</style>
