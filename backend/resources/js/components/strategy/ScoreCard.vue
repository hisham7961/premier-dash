<script setup>
/*
 * A score, how much of what counts is known, what stands in the way whatever it came to, and the parts
 * it is made of. One that cannot be worked out is no nought: the reason stands in its place.
 *
 * The bar is the whole of what counts, a piece for each part, as wide as the part weighs: what it was given is solid, what
 * it was not is empty, and a part nobody knows is hatched. The figures of it are in the table, one press away.
 */
import { computed } from 'vue';
import ConfidenceNote from './ConfidenceNote.vue';
import CoverageNote from './CoverageNote.vue';
import DataTable from '../DataTable.vue';
import ExplainNotes from '../ExplainNotes.vue';
import FreshNote from './FreshNote.vue';
import SaidLines from './SaidLines.vue';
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
const pieces = computed(() => rows.value.map((part) => ({ key: part.id, weight: Math.max(0, Number(part.weight) || 0), given: part.value === null || part.value === undefined ? null : Math.min(100, Math.max(0, Number(part.value))) })).filter(({ weight }) => weight > 0));
</script>

<template>
  <section class="score">
    <div v-if="!partsOnly" class="score__answer">
      <h3>{{ title }}</h3>
      <p v-if="value !== null" class="score__value">{{ isolateFigures(word('of', { value })) }}</p>
      <p v-else class="score__none">{{ isolateFigures(sentenceOf(score.why_none, locale) ?? word('none')) }}</p>
      <div v-if="pieces.length > 1" class="score__bar" aria-hidden="true">
        <span v-for="piece in pieces" :key="piece.key" :class="{ 'is-unknown': piece.given === null }" :style="{ flexGrow: piece.weight }"><i v-if="piece.given" :style="{ inlineSize: `${piece.given}%` }" /></span>
      </div>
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
.score__value { margin: 0; font-size: var(--type-5); line-height: var(--leading-tight); font-weight: 300; color: var(--text); font-variant-numeric: tabular-nums; }
.score__none { margin: 0; max-width: 60ch; font-size: var(--type-2); line-height: var(--leading-body); color: var(--text-2); }
.score__bar { display: flex; gap: var(--space-1); block-size: 12px; max-inline-size: 28rem; }
.score__bar span { flex: 1 1 0; min-inline-size: 4px; overflow: hidden; border-radius: var(--corner-mark); background: var(--up); }
.score__bar i { display: block; block-size: 100%; background: var(--text-3); }
.score__bar .is-unknown { background: repeating-linear-gradient(135deg, var(--edge) 0 1.5px, transparent 1.5px 6px); }
.score__parts :deep(.mark__body) { max-width: none; }
</style>
