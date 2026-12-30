<script setup>
/*
 * One fact in one place: a figure of the books, a count, a score, a sentence, or words somebody wrote.
 * Where there is none it says so and why, and never shows a nought or an empty cell.
 *
 * It takes the facts of the server as they arrive: those of the portfolio, of a brief, of a card.
 */
import { computed } from 'vue';
import FigureValue from '../FigureValue.vue';
import FreshNote from './FreshNote.vue';
import SaidLines from './SaidLines.vue';
import StandingChip from './StandingChip.vue';
import { figureNotes } from '../../lib/figureNotes.js';
import { formatNumber } from '../../lib/format.js';
import { pointsOf, sentenceOf, shareOf } from '../../lib/strategy/words.js';
import { useI18n } from '../../i18n/index.js';
import { useUsual } from '../../composables/useUsual.js';

const props = defineProps({
    /** `{ figure?, count?, value?, said?, text?, why_none?, standing?, as_of?, stale?, coverage? }`, or null where nothing is known. */
    fact: { type: Object, default: null },
});

const { t, locale } = useI18n();
/** The day most of the list is from is said once under it. One that is out of date says its own. */
const usual = useUsual();
const isUsualDay = computed(() => !props.fact?.stale && usual.value.as_of !== null && props.fact?.as_of === usual.value.as_of);

const figure = computed(() => props.fact?.figure ?? null);
const words = computed(() => {
    const { count, value, text, said } = props.fact ?? {};
    if (count !== null && count !== undefined) return { figure: formatNumber(count, { locale: locale.value }) };
    if (value !== null && value !== undefined) return { figure: pointsOf(value, locale.value) };
    if (text) return { typed: text };

    return { said: sentenceOf(said, locale.value) };
});
/** Said once: that nobody knows it, and not again as what it rests on. */
const isUnknown = computed(() => figure.value === null && !words.value.figure && !words.value.typed && !words.value.said);
const reasons = computed(() => (figure.value
    ? figureNotes([{ label: '', metric: figure.value.metric }], { t, locale: locale.value, basis: true }).map(({ text }) => text)
    : [props.fact?.why_none]));
/** Said only where something is missing: a line under every cell that all is known would hide the one that is not. */
const known = computed(() => (Number(props.fact?.coverage ?? 100) < 100 ? shareOf(props.fact.coverage, locale.value) : null));
</script>

<template>
  <div class="fact">
    <div class="fact__value">
      <FigureValue v-if="figure" :metric="figure.metric" :kind="figure.kind ?? (figure.metric?.currency ? 'money' : 'count')" />
      <span v-else-if="words.figure" class="num">{{ words.figure }}</span>
      <bdi v-else-if="words.typed" class="fact__words">{{ words.typed }}</bdi>
      <SaidLines v-else-if="words.said" :said="words.said" />
      <span v-else class="fact__none">{{ t('strategy.parts.notKnown') }}</span>
    </div>
    <SaidLines :said="reasons" class="fact__why" />
    <StandingChip v-if="fact?.standing && !(isUnknown && fact.standing === 'unknown')" :standing="fact.standing" />
    <FreshNote v-if="fact?.as_of || fact?.stale" :class="{ 'sr-only': isUsualDay }" :as-of="fact.as_of" :stale="fact.stale" />
    <span v-if="known" class="fact__known">{{ t('strategy.parts.coverage.says', { share: known }) }}</span>
  </div>
</template>

<style scoped>
.fact { display: grid; justify-items: start; gap: var(--space-1); min-width: 0; }
.fact__value { max-width: 100%; font-size: var(--type-2); line-height: var(--leading-body); font-weight: 500; color: var(--text); font-variant-numeric: tabular-nums; }
.fact__words, .fact__value :deep(.said-lines) { font-size: var(--type-2); font-weight: 400; color: var(--text); overflow-wrap: anywhere; }
.fact__none { font-weight: 400; color: var(--text-3); }
.fact__why, .fact__known { font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-3); }
</style>
