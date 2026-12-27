<script setup>
/*
 * The numbers of a few markets as they were written down, line by line, and beneath each amount the same
 * in one currency with the day of its rate. A measure nobody wrote down for a market stays open.
 */
import { computed } from 'vue';
import CompareTable from '../CompareTable.vue';
import { amountOf } from '../../../lib/strategy/know.js';
import { asWritten, inLocale } from '../../../lib/bilingual.js';
import { formatDate, formatFacts } from '../../../lib/format.js';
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
    same: raw.in_one_currency && raw.facts[0]?.currency !== raw.in_one_currency.currency ? word('inOne', { amount: amountOf(raw.in_one_currency.amount, raw.in_one_currency.currency, locale.value), day: formatDate(raw.in_one_currency.on, locale.value) }) : null,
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

    return [...all.values()];
});
</script>

<template>
  <CompareTable v-if="lines.length > 0" :things="things" :lines="lines" :caption="word('caption')">
    <template v-for="line in lines" :key="line.key" #[`cell-${line.key}`]="{ fact }">
      <div v-if="fact" class="cells">
        <div v-for="thing in fact" :key="thing.key" class="cell">
          <p v-if="thing.disagrees" class="cell__apart">{{ t('strategy.markets.disagree') }}</p>
          <div v-for="one in thing.each" :key="one.key">
            <p class="cell__value">{{ isolateFigures(one.value) }}</p>
            <p class="cell__about">{{ isolateFigures(one.about) }}</p>
            <p v-if="one.definition" class="cell__about"><bdi>{{ one.definition }}</bdi></p>
          </div>
          <p v-if="thing.same" class="cell__same">{{ isolateFigures(thing.same) }}</p>
          <p v-if="thing.why" class="cell__about">{{ isolateFigures(thing.why) }}</p>
        </div>
      </div>
      <span v-else class="cell__none">{{ line.key === 'competitors_seen' ? word('nobodyLooked') : t('strategy.parts.notKnown') }}</span>
    </template>
  </CompareTable>
  <p v-else class="cell__none">{{ word('none') }}</p>
</template>

<style scoped>
.cells { display: grid; grid-template-columns: minmax(0, 1fr); gap: var(--space-3); }
.cell { display: grid; gap: var(--space-2); min-width: 0; }
.cell p { margin: 0; }
.cell__value { font-size: var(--type-2); font-weight: 500; }
.cell__about { font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-muted); overflow-wrap: anywhere; }
.cell__same { font-size: var(--type-1); }
.cell .cell__apart { font-size: var(--type-1); font-weight: 500; color: var(--warning-text); }
.cell__none { font-size: var(--type-1); color: var(--text-muted); }
</style>
