<script setup>
/* One fact about one company in a line over several: its figure or value, the way into it, or why nothing is known. */
import { computed } from 'vue';
import FigureValue from '../../FigureValue.vue';
import OpenableName from '../../OpenableName.vue';
import { formatDate } from '../../../lib/format.js';
import { isolateFigures } from '../../figureText.js';
import { isTold, pageOf } from '../../../lib/strategy/group.js';
import { pointsOf, sentenceOf, shareOf } from '../../../lib/strategy/words.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    /** `{ company_id, fact, why_none }` */
    of: { type: Object, required: true },
    /** Whether the day it was found out stands with it; where all beside it are of one day, whoever draws the line says it once. */
    day: { type: Boolean, default: true },
    /** The figure alone: it stands in a block that takes its ink from its ground. */
    bare: { type: Boolean, default: false },
});

const { t, locale } = useI18n();
const fact = computed(() => props.of.fact);
const parts = computed(() => fact.value?.figure?.parts ?? []);
const isKnown = computed(() => isTold(props.of));
const written = computed(() => {
    const value = fact.value?.value ?? null;

    return /^-?\d+(\.\d+)?$/.test(value ?? '') ? pointsOf(value, locale.value) : value;
});
const why = computed(() => sentenceOf(fact.value?.why_none ?? props.of.why_none, locale.value)
    ?? (fact.value?.figure && !isKnown.value ? (locale.value === 'ar' ? fact.value.figure.metric.detail_ar : null) ?? fact.value.figure.metric.detail : null) ?? t('strategy.parts.notKnown'));
const about = computed(() => (props.bare ? [] : [
    props.day && fact.value?.as_of ? t('strategy.group.lines.asOf', { day: formatDate(fact.value.as_of, locale.value) }) : null,
    // What has to be known to read the figure, such as what is not in it.
    isKnown.value ? sentenceOf(fact.value?.why_none, locale.value) : null,
    // What is wholly known needs no word about it.
    fact.value?.coverage !== null && Number(fact.value?.coverage) < 100 ? t('strategy.parts.coverage.says', { share: shareOf(fact.value.coverage, locale.value) }) : null,
].filter(Boolean)));
</script>

<template>
  <div class="fact" :class="{ 'fact--bare': bare }">
    <template v-if="isKnown">
      <OpenableName :to="fact.link ? pageOf(fact.link, of.company_id) : null" class="fact__value">
        <template v-if="parts.length > 0"><span v-for="part in parts" :key="part.name" class="fact__part"><bdi>{{ part.name }}</bdi> <FigureValue :metric="part.metric" /></span></template>
        <FigureValue v-else-if="fact.figure" :metric="fact.figure.metric" :kind="fact.figure.kind ?? (fact.figure.metric.currency ? 'money' : 'decimal')" />
        <span v-else>{{ isolateFigures(written) }}</span>
      </OpenableName>
      <small v-for="line in about" :key="line">{{ isolateFigures(line) }}</small>
    </template>
    <span v-else class="fact__why">{{ isolateFigures(why) }}</span>
  </div>
</template>

<style scoped>
.fact { display: grid; justify-items: start; gap: var(--space-1); min-width: 0; }
.fact__value { font-size: var(--type-3); font-weight: var(--weight-figure); line-height: var(--leading-head); color: var(--text); overflow-wrap: anywhere; }
.fact__part { display: block; }
.fact small, .fact__why { font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-3); }
.fact--bare .fact__value, .fact--bare .fact__why { color: inherit; }
</style>
