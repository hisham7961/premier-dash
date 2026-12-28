<script setup>
/*
 * The legal costs a cash-flow statement knows of: an adviser's fee, a renewal, a court fee somebody
 * agreed to and has not paid, and what is left of a fine an authority set. They are on no bill, so they
 * are counted with the assumptions, and one that is listed and not counted says why.
 */
import { computed } from 'vue';
import FigureStrip from '../FigureStrip.vue';
import FigureTable from './scenario/FigureTable.vue';
import UiCard from '../UiCard.vue';
import { isolateFigures } from '../figureText.js';
import { inLocale } from '../../lib/bilingual.js';
import { formatDate } from '../../lib/format.js';
import { useI18n } from '../../i18n/index.js';

const props = defineProps({
    /** `inputs.legal_costs` of a statement. */
    costs: { type: Object, required: true },
    /** What the server says of them, in the reader's language. */
    said: { type: Array, default: () => [] },
});

const { t, locale } = useI18n();
const word = (key, params) => t(`cashFlow.legal.${key}`, params);

function whenOf({ on, placement }) {
    if (on === null) return t('legal.risk.noDeadline');
    const date = formatDate(on, locale.value);

    return placement === 'before_the_statement_begins' ? t('cashFlow.supposed.before', { date }) : date;
}

const table = computed(() => ({
    columns: [
        { key: 'what', label: word('cost'), primary: true },
        { key: 'when', label: t('cashFlow.tax.due') },
        { key: 'amount', label: t('cashFlow.tax.amount'), kind: 'money' },
        { key: 'counted', label: t('cashFlow.tax.counted'), kind: 'money', none: t('cashFlow.supposed.notCounted') },
    ],
    rows: props.costs.items.map((item) => ({
        key: item.key,
        what: inLocale(item, 'label', locale.value),
        // Two companies may owe the same kind of fee on the same day.
        named: item.entity ? word('item', { cost: inLocale(item, 'label', locale.value), entity: inLocale(item, 'entity', locale.value) }) : undefined,
        under: [inLocale(item, 'entity', locale.value), item.standing !== 'owed' && word(`standing.${item.standing}`)].filter(Boolean),
        to: item.page,
        when: whenOf(item),
        amount: item.amount,
        counted: item.counted,
    })),
    notes: [props.costs.items.some(({ counted, amount }) => counted?.currency && counted.currency !== amount.currency) && t('cashFlow.supposed.rate', { date: formatDate(props.costs.converted_on, locale.value) })],
}));
const totals = computed(() => [{ key: 'counted', label: word('total'), metric: props.costs.in_window }]);
</script>

<template>
  <UiCard :title="word('title')" :subtitle="word('subtitle')" padded>
    <FigureStrip :figures="totals" />
    <FigureTable :table="table" class="payments" />
    <p v-for="sentence in said" :key="sentence" class="said">{{ isolateFigures(sentence) }}</p>
  </UiCard>
</template>

<style scoped>
.said { max-width: 78ch; margin: var(--space-2) 0 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-muted); }
.payments { margin-block-start: var(--space-3); }
</style>
