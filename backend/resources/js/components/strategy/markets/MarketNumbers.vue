<script setup>
/*
 * What is known of a market in numbers. One of them is read in full: large, with who says it, how it is known, over which time and what it
 * rests on, and drawn where there is something to draw: a range from nought, sources that disagree on one scale, its course over the years.
 * The others stand under it by their figures, and a press reads one in place of the first. Of two sources that disagree neither is chosen.
 */
import { computed, nextTick, ref } from 'vue';
import EvidenceDialog from '../EvidenceDialog.vue';
import FigureText from '../../ui/FigureText.vue';
import MarketSeries from './MarketSeries.vue';
import Stretch from '../../marks/Stretch.vue';
import UiButton from '../../UiButton.vue';
import { asTyped, asWritten, calledBy, inOneLine } from '../../../lib/bilingual.js';
import { formatDate, formatFacts, quantityDecimals } from '../../../lib/format.js';
import { isolateFigures } from '../../figureText.js';
import { known } from '../../charts/scale.js';
import { labelOf, numberOf, timeOf, webAddress } from '../../../lib/strategy/markets.js';
import { placesOf } from '../../../lib/strategy/know.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    /** `[{ measure, sources_disagree, facts }]`, as a market answers. */
    numbers: { type: Array, required: true },
    market: { type: [Number, String], required: true },
    /** What an offer is called, by its key. */
    offerName: { type: Function, default: () => null },
    mayReplace: { type: Boolean, default: false },
});
defineEmits(['replace']);

/** Where two sources disagree that is read first, and else what says most of whether a market is worth going into. */
const FIRST = ['market_size', 'market_growth', 'economy_growth'];
const { t, tn, locale } = useI18n();
const word = (key, values) => t(`strategy.markets.numbers.${key}`, values);
const opened = ref(null);
const chosen = ref(null);
const reading = ref(null);
const keyOf = (one) => one.measure.value;
const read = computed(() => props.numbers.find((one) => keyOf(one) === chosen.value) ?? props.numbers.find((one) => one.sources_disagree) ?? FIRST.map((key) => props.numbers.find((one) => keyOf(one) === key)).find(Boolean) ?? props.numbers[0]);
const others = computed(() => props.numbers.filter((one) => one !== read.value));
const choose = async (one) => { chosen.value = keyOf(one); await nextTick(); reading.value?.focus(); };

const kindOf = (fact) => (fact.currency ? 'money' : fact.unit === 'percent' ? 'percent' : fact.unit === 'count' || !fact.unit ? 'quantity' : null);
const figureOf = (fact) => (kindOf(fact) && !fact.value_to ? { value: fact.value, kind: kindOf(fact), currency: fact.currency, decimals: fact.currency ? placesOf(fact.currency) : quantityDecimals(fact.value) } : null);
const saidOf = (fact) => numberOf(fact, { t, tn, locale: locale.value });
/** What is counted, for which of our offers, and over which time. */
const readOf = (fact) => formatFacts([countsOf(fact), timeOf(fact, locale.value) ?? word('noTime')], locale.value);
/** What is counted, and for which of our offers. */
const countsOf = (fact) => formatFacts([fact.offer_key ? props.offerName(fact.offer_key) : null, fact.definition ? asWritten(fact.definition) : null], locale.value);
const whose = (fact) => fact.source_name ?? fact.entered_by;
const howOf = (fact) => formatFacts([labelOf(fact.basis, locale.value), word(fact.is_official ? 'readOn' : 'seenOn', { day: formatDate(fact.seen_on, locale.value) })], locale.value);

const facts = computed(() => {
    const all = read.value.facts;
    const [low, high] = [all.map((fact) => known(fact.value)), all.map((fact) => known(fact.value_to ?? fact.value))];
    const alike = all.every((fact) => fact.currency === all[0].currency && fact.unit === all[0].unit) && [...low, ...high].every((value) => value !== null && value >= 0);
    const top = Math.max(...high);
    const draws = alike && top > 0 && (all.length > 1 || all.some((fact) => fact.value_to));

    return all.map((fact, at) => ({ fact, counts: readOf(fact), drawn: draws ? { sure: `${(low[at] / top) * 100}%`, open: `${((high[at] - low[at]) / top) * 100}%` } : null }));
});
/** A press is called by its number and what it is, as they are written on it. */
const nameOf = (one) => asTyped(inOneLine([labelOf(one.measure, locale.value), ...one.facts.map(saidOf), one.sources_disagree ? t('strategy.markets.disagree') : null, countsOf(one.facts[0])], locale.value));
const evidenceOf = (fact) => ({ path: `/markets/${props.market}/facts/${fact.id}/evidence`, what: labelOf(read.value.measure, locale.value) });
</script>

<template>
  <div class="known">
    <section ref="reading" class="read" tabindex="-1" :aria-label="labelOf(read.measure, locale)">
      <h3>{{ labelOf(read.measure, locale) }}</h3>
      <p v-if="read.sources_disagree" class="read__apart">{{ t('strategy.markets.disagree') }}</p>
      <article v-for="{ fact, counts, drawn } in facts" :key="fact.id" class="fact" :class="{ 'fact--one': facts.length === 1 }">
        <p class="fact__figure" :class="{ 'fact__figure--range': !figureOf(fact) }"><FigureText v-if="figureOf(fact)" v-bind="figureOf(fact)" /><bdi v-else>{{ isolateFigures(saidOf(fact)) }}</bdi></p>
        <p class="fact__counts">{{ isolateFigures(counts) }}</p>
        <span v-if="drawn" class="fact__bar" aria-hidden="true">
          <Stretch :look="fact.basis.value === 'assumed' ? 'open' : 'full'" hue="sky" :style="{ inlineSize: drawn.sure }" /><Stretch v-if="fact.value_to" look="open" hue="sky" :style="{ inlineSize: drawn.open }" />
        </span>
        <p class="fact__source">
          <a v-if="webAddress(fact.address)" :href="fact.address" target="_blank" rel="noopener noreferrer nofollow"><bdi>{{ whose(fact) }}</bdi></a><b v-else><bdi>{{ whose(fact) ?? word('noSource') }}</bdi></b>
          <span>{{ isolateFigures(howOf(fact)) }}</span>
        </p>
        <span class="fact__acts">
          <UiButton size="sm" :aria-label="t('strategy.parts.evidence.openOf', { what: labelOf(read.measure, locale) })" @click="opened = evidenceOf(fact)">{{ t('strategy.parts.evidence.open') }}</UiButton>
          <UiButton v-if="mayReplace && !fact.is_official" size="sm" variant="ghost" :aria-label="calledBy(word('replace'), word('replace'), labelOf(read.measure, locale))" @click="$emit('replace', fact)">{{ word('replace') }}</UiButton>
        </span>
      </article>
      <MarketSeries :market="market" :measure="read.measure.value" />
    </section>
    <ul v-if="others.length > 0" class="others">
      <li v-for="one in others" :key="keyOf(one)">
        <button type="button" class="other" :aria-label="nameOf(one)" @click="choose(one)">
          <span class="other__name">{{ labelOf(one.measure, locale) }}</span>
          <span v-for="fact in one.facts" :key="fact.id" class="other__figure"><FigureText v-if="figureOf(fact)" v-bind="figureOf(fact)" /><bdi v-else>{{ isolateFigures(saidOf(fact)) }}</bdi></span>
          <small v-if="one.sources_disagree" class="other__apart">{{ t('strategy.markets.disagree') }}</small>
          <small v-else-if="one.facts[0].basis.value === 'assumed'" class="other__apart">{{ labelOf(one.facts[0].basis, locale) }}</small>
          <small v-if="countsOf(one.facts[0])">{{ isolateFigures(countsOf(one.facts[0])) }}</small>
        </button>
      </li>
    </ul>
    <EvidenceDialog :path="opened?.path ?? null" :what="opened?.what ?? null" @close="opened = null" />
  </div>
</template>

<style scoped>
.known { container-type: inline-size; display: flex; flex-direction: column; flex: 1 1 auto; gap: var(--space-6); }
.read { display: grid; grid-template-columns: minmax(0, 1fr); gap: var(--space-2); outline: none; }
.read h3 { margin: 0; font-size: var(--type-2); font-weight: var(--weight-name); line-height: var(--leading-head); color: var(--text-2); }
.read p { margin: 0; line-height: var(--leading-body); }
.read .read__apart { font-size: var(--type-1); font-weight: 500; color: var(--watch); }
.fact { display: grid; grid-template-columns: minmax(0, 1fr); gap: var(--space-2); }
.fact + .fact { margin-block-start: var(--space-4); }
.fact .fact__figure { font-size: var(--type-5); font-weight: var(--weight-figure); line-height: var(--leading-head); overflow-wrap: anywhere; }
.fact--one .fact__figure:not(.fact__figure--range) { font-size: var(--type-7); line-height: var(--leading-tight); }
.fact .fact__counts { font-size: var(--type-2); color: var(--text-2); }
.fact__bar { display: flex; gap: var(--space-1); block-size: 26px; margin-block: var(--space-2); }
.fact--one .fact__bar { block-size: 48px; }
.fact__bar > * { flex: none; block-size: 100%; }
.fact .fact__source { display: flex; flex-wrap: wrap; gap: 0 var(--space-3); font-size: var(--type-1); color: var(--text-3); }
.fact__source a, .fact__source b { font-weight: 500; color: var(--text); }
.fact__source a { text-decoration-line: underline; }
.fact__acts { display: flex; flex-wrap: wrap; gap: var(--space-2); margin-block-start: var(--space-1); }
.others { display: grid; grid-template-columns: repeat(auto-fill, minmax(12rem, 1fr)); gap: var(--space-5) var(--space-5); margin: auto 0 0; padding: 0; list-style: none; }
.other { display: grid; align-content: start; justify-items: start; gap: var(--space-1); inline-size: 100%; min-block-size: 44px; padding: 0; font: inherit; line-height: var(--leading-head); text-align: start; color: var(--text); background: none; border: 0; cursor: pointer; overflow-wrap: anywhere; }
.other__name { font-size: var(--type-1); font-weight: 500; color: var(--text-2); }
.other__figure { font-size: var(--type-4); font-weight: var(--weight-figure); }
.other small { font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-3); }
.other .other__apart { font-weight: 500; color: var(--watch); }
@media (hover: hover) { .other:hover .other__name { color: var(--text); text-decoration: underline; } }
@container (max-width: 440px) {
    .fact .fact__figure, .fact--one .fact__figure.fact__figure--range { font-size: var(--type-4); }
    .fact--one .fact__figure:not(.fact__figure--range) { font-size: var(--type-6); }
    .others { grid-template-columns: repeat(2, minmax(0, 1fr)); }
    .other__figure { font-size: var(--type-3); }
}
</style>
