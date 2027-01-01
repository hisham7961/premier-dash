<script setup>
/*
 * The numbers of a few markets as they were written down, a line for each measure and in it only the markets it is known of, and beneath an
 * amount the same in one currency with the day of its rate. The markets a measure is not known of are named at its end in one sentence.
 */
import { computed } from 'vue';
import OpenableName from '../../OpenableName.vue';
import { amountOf } from '../../../lib/strategy/know.js';
import { asWritten, inLocale } from '../../../lib/bilingual.js';
import { formatDate, formatFacts, formatList } from '../../../lib/format.js';
import { isolateFigures } from '../../figureText.js';
import { labelOf, numberOf, timeOf } from '../../../lib/strategy/markets.js';
import { sentenceOf } from '../../../lib/strategy/words.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    /** `[{ market, raw }]`. */
    markets: { type: Array, required: true },
    currency: { type: String, default: null },
});
const { t, tn, locale } = useI18n();
const word = (key, values) => t(`strategy.markets.beside.${key}`, values);
const things = computed(() => props.markets.map(({ market }) => ({ key: market.id, name: inLocale(market, 'name', locale.value), to: `/strategy/markets/${market.id}` })));

const cellOf = (raw) => ({
    key: raw.facts[0]?.id,
    disagrees: raw.sources_disagree,
    each: raw.facts.map((fact) => ({
        key: fact.id, value: numberOf(fact, { t, tn, locale: locale.value }), about: formatFacts([timeOf(fact, locale.value), labelOf(fact.basis, locale.value), fact.source_name ? asWritten(fact.source_name) : null], locale.value), definition: fact.definition,
    })),
    same: raw.in_one_currency && raw.facts[0]?.currency !== raw.in_one_currency.currency ? word('inOne', { amount: amountOf(raw.in_one_currency.amount, raw.in_one_currency.currency, locale.value, { isWorkedOut: true }), day: formatDate(raw.in_one_currency.on, locale.value) }) : null,
    // That two sources disagree is said once.
    why: raw.sources_disagree ? null : sentenceOf(raw.why_not, locale.value),
});
const lines = computed(() => {
    const all = new Map();
    for (const { market, raw } of props.markets) {
        for (const one of raw) {
            const key = one.measure.value;
            if (!all.has(key)) all.set(key, { key, label: labelOf(one.measure, locale.value), facts: {} });
            all.get(key).facts[market.id] = [...(all.get(key).facts[market.id] ?? []), cellOf(one)];
        }
    }

    // What is known of most of them is where they can be held against each other, so it comes first.
    return [...all.values()].map((line) => {
        const without = things.value.filter(({ key }) => !line.facts[key]);

        return { ...line, of: things.value.filter(({ key }) => line.facts[key]), without: without.length > 0 ? word(line.key === 'competitors_seen' ? 'nobodyLookedAt' : 'notKnownOf', { markets: formatList(without.map(({ name }) => asWritten(name)), locale.value) }) : null };
    }).sort((one, other) => other.of.length - one.of.length);
});
</script>

<template>
  <dl v-if="lines.length > 0" class="raw" :aria-label="word('caption')">
    <div v-for="line in lines" :key="line.key" class="raw__line" :class="{ 'raw__line--one': line.of.length === 1 }">
      <dt>{{ line.label }}</dt>
      <dd v-for="market in line.of" :key="market.key" class="cells">
        <p class="cell__of"><OpenableName :to="market.to"><bdi>{{ market.name }}</bdi></OpenableName></p>
        <div v-for="thing in line.facts[market.key]" :key="thing.key" class="cell">
          <p v-if="thing.disagrees" class="cell__apart">{{ t('strategy.markets.disagree') }}</p>
          <div v-for="one in thing.each" :key="one.key">
            <p class="cell__value">{{ isolateFigures(one.value) }}</p>
            <p class="cell__about">{{ isolateFigures(one.about) }}</p>
            <p v-if="one.definition" class="cell__about"><bdi>{{ one.definition }}</bdi></p>
          </div>
          <p v-if="thing.same" class="cell__same">{{ isolateFigures(thing.same) }}</p>
          <p v-if="thing.why" class="cell__about">{{ isolateFigures(thing.why) }}</p>
        </div>
      </dd>
      <dd v-if="line.without" class="raw__none">{{ isolateFigures(line.without) }}</dd>
    </div>
  </dl>
  <p v-else class="cell__none">{{ word('none') }}</p>
</template>

<style scoped>
.raw { display: grid; grid-template-columns: minmax(0, 1fr); column-gap: var(--space-6); margin: 0; }
.raw__line { align-content: start; }
.raw__line { display: flex; flex-wrap: wrap; gap: var(--space-2) var(--space-5); padding-block: var(--space-4); }
.raw__line dt { flex: 0 0 11rem; font-size: var(--type-2); font-weight: 600; }
.raw__line dd { flex: 1 1 0; min-width: 0; max-width: 22rem; margin: 0; }
.raw__line .raw__none { max-width: 24rem; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-3); }
.cell__of { margin: 0; font-size: var(--type-1); color: var(--text-2); }
@media (min-width: 1100px) { .raw { grid-template-columns: repeat(2, minmax(0, 1fr)); } .raw__line:not(.raw__line--one) { grid-column: 1 / -1; } }
.raw__line--one dt { flex-basis: 8rem; }
@media (max-width: 719px) { .raw__line { flex-direction: column; } .raw__line dt, .raw__line dd { flex: none; max-width: none; } }
.cells { display: grid; grid-template-columns: minmax(0, 1fr); gap: var(--space-1); }
.cell { display: grid; gap: var(--space-1); min-width: 0; }
.cell p { margin: 0; }
.cell .cell__value { font-size: var(--type-4); font-weight: var(--weight-figure); }
.cell__about { font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-3); overflow-wrap: anywhere; }
.cell__same { font-size: var(--type-1); }
.cell .cell__apart { font-size: var(--type-1); font-weight: 500; color: var(--watch); }
.cell__none { font-size: var(--type-1); color: var(--text-3); }
</style>
