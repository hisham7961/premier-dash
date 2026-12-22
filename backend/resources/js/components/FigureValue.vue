<script setup>
/*
 * One metric as a figure: money with its currency, a count, or a percentage. Two bounds where that
 * is all that is known, and two words where there is nothing. Why there is nothing is for the region
 * around it to say (`FigureStrip`, `LeadFigure`).
 */
import { computed } from 'vue';
import MoneyText from './MoneyText.vue';
import { isolate } from './figureText.js';
import { formatNumber } from '../lib/format.js';
import { formatDecimal, formatPercent } from '../lib/money.js';
import { basisText, isAvailable, isEstimate, isRange, rangeOf } from '../lib/metric.js';
import { figuresAreSupposed } from '../composables/useEstimates.js';
import { useI18n } from '../i18n/index.js';

const props = defineProps({
    metric: { type: Object, default: null },
    /** money | count | percent */
    kind: { type: String, default: 'money' },
    signed: { type: Boolean, default: false },
});

const { t, locale } = useI18n();
const saidAlready = figuresAreSupposed();

function printed(value, { decimals, currency } = {}) {
    if (props.kind === 'percent') return formatPercent(value, { locale: locale.value });
    if (props.kind === 'count') return formatNumber(value, { locale: locale.value, decimals: 0 });

    const amount = formatDecimal(value, { decimals, locale: locale.value });

    return currency ? `${amount} ${currency}` : amount;
}

const span = computed(() => {
    const range = rangeOf(props.metric);

    return range && t('metric.rangeSpan', { low: isolate(printed(range.low, range)), high: isolate(printed(range.high, range)) });
});
</script>

<template>
  <MoneyText v-if="kind === 'money' && isAvailable(metric)" :metric="metric" :signed="signed" />
  <span v-else-if="isAvailable(metric)" class="value">
    <span class="num">{{ printed(metric.value) }}</span>
    <span v-if="!saidAlready && isEstimate(metric)" class="value__estimate" :title="basisText(metric, t, locale)">{{ t('metric.estimate') }}</span>
  </span>
  <span v-else-if="isRange(metric)" class="figures">{{ span }}</span>
  <span v-else class="value__none">{{ t('metric.unavailable') }}</span>
</template>

<style scoped>
.value {
    display: inline-flex;
    flex-wrap: wrap;
    align-items: baseline;
    gap: 5px;
}
.value__estimate {
    font-size: clamp(11px, 0.68em, 13px);
    font-weight: 600;
    color: var(--text-muted);
    border: 1px solid var(--border);
    border-radius: 999px;
    padding: 1px 6px;
    cursor: help;
}
.value__none { color: var(--text-muted); }
</style>
