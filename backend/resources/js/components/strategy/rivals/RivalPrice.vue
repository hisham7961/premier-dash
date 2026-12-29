<script setup>
/* A price of theirs as it was recorded, what it came to in the money of the company on that day, and whatever limits it. */
import { computed } from 'vue';
import { formatDate, formatNumber } from '../../../lib/format.js';
import { isolateFigures } from '../../figureText.js';
import { moneyOf } from '../../../lib/strategy/rivals.js';
import { sentenceOf, sentencesOf } from '../../../lib/strategy/words.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    /** As `RivalAnswer::price` gives it. */
    price: { type: Object, default: null },
    /** Only the amounts, where the days and terms stand in columns of their own. */
    plain: { type: Boolean, default: false },
});
const { t, locale } = useI18n();
const word = (key, values) => t(`strategy.rivals.price.${key}`, values);
const isConverted = computed(() => props.price?.base && props.price.base.currency !== props.price.amount.currency);
const lines = computed(() => {
    if (!props.price) return [];
    const { price } = props;

    return [
        isConverted.value ? word('worth', { amount: moneyOf(price.base, locale.value) }) : null,
        isConverted.value && price.rate_age_days > 0 ? word('rateAge', { n: formatNumber(price.rate_age_days, { locale: locale.value }) }) : null,
        !price.base ? word('noRate') : null,
        ...(props.plain ? [] : [
            word('seen', { day: formatDate(price.seen_on, locale.value) }),
            price.valid_until ? word('until', { day: formatDate(price.valid_until, locale.value) }) : null,
            [price.tax, price.shipping].filter(({ value }) => value !== 'unknown').map(({ label }) => sentenceOf(label, locale.value)).join('. ') || null,
        ]),
        ...sentencesOf(price.doubts, locale.value),
    ].filter(Boolean);
});
</script>

<template>
  <div v-if="price" class="price">
    <span class="price__amount num">{{ moneyOf(price.amount, locale) }}</span>
    <span v-for="line in lines" :key="line" class="price__line">{{ isolateFigures(line) }}</span>
  </div>
  <span v-else class="price__none">{{ word('none') }}</span>
</template>

<style scoped>
.price { display: grid; align-content: start; justify-items: start; gap: 0; min-width: 0; }
.price__amount { font-weight: 500; white-space: nowrap; }
.price__line { font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-3); white-space: normal; }
.price__none { font-size: var(--type-1); color: var(--text-3); }
</style>
