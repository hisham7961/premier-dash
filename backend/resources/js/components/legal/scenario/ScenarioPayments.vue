<script setup>
/*
 * A scenario of the compliance simulator laid beside the bills of the cash-flow statement: what it
 * would have the business pay, on which day, and what of it this statement counts.
 *
 * What is counted is in the balances with assumptions and in no other. What is in none of them has a
 * line of its own with its amount and the reason: a payment without a day, and whatever the scenario
 * is about and says no payment for.
 */
import { computed } from 'vue';
import FigureTable from './FigureTable.vue';
import UiButton from '../../UiButton.vue';
import UiCard from '../../UiCard.vue';
import { isolateFigures } from '../../figureText.js';
import { sayFiguresAreSupposed } from '../../../composables/useEstimates.js';
import { formatDate } from '../../../lib/format.js';
import { inLanguage, nameIn } from '../../../lib/legalRisk.js';
import { sayOnce } from '../../../lib/scenarioTables.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    /** `inputs.legal_scenario` of a statement. */
    supposed: { type: Object, required: true },
    /** What the server says of it, in the reader's language. */
    said: { type: Array, default: () => [] },
    /** The statement's currency. */
    currency: { type: String, required: true },
});
defineEmits(['leave']);

const { t, tn, locale } = useI18n();

sayFiguresAreSupposed();

const items = computed(() => [
    ...props.supposed.items.map((item) => ({ ...item, why: item.on === null && inLanguage(locale.value, item.why_undated, item.why_undated_ar) })),
    ...(props.supposed.left_out ?? []).map((part) => ({ ...part, on: null, placement: 'left_out', why: inLanguage(locale.value, part.why, part.why_ar) })),
].map((item) => ({ ...item, what: inLanguage(locale.value, item.label, item.label_ar) })));
const counted = computed(() => items.value.filter(({ placement }) => placement === 'in_window'));
const isConverted = computed(() => counted.value.some(({ amount }) => amount.currency && amount.currency !== props.currency));
const isARange = computed(() => counted.value.some((item) => item.counted_at_the_top_of_its_range));
/**
 * The amount supposed and the amount counted are two figures where a rate, a range or a part of a
 * year parts them, and where a line that is not counted stands beside one that is.
 */
const isApart = computed(() => isConverted.value || isARange.value || counted.value.some(({ every }) => every)
    || (counted.value.length > 0 && counted.value.length < items.value.length));

function whenOf({ on, placement, every, times }) {
    if (on === null) return t('legal.scenario.noDate');
    const date = formatDate(on, locale.value);
    if (every && placement === 'in_window') return t(`cashFlow.supposed.every.${every}`, { date, times: tn('cashFlow.supposed.times', times) });

    return { beyond_the_horizon: t('cashFlow.supposed.after', { date }), before_the_statement_begins: t('cashFlow.supposed.before', { date }) }[placement] ?? date;
}

const table = computed(() => ({
    columns: [
        { key: 'what', label: t('legal.scenario.payment'), primary: true },
        ...(items.value.some(({ on }) => on) ? [{ key: 'when', label: t('legal.scenario.when') }] : []),
        { key: 'amount', label: t('legal.scenario.amount'), kind: 'money' },
        ...(isApart.value ? [{ key: 'counted', label: t('cashFlow.supposed.counted'), kind: 'money', none: t('cashFlow.supposed.notCounted') }] : []),
    ],
    rows: items.value.map((item, at) => ({
        key: at, what: item.what, when: whenOf(item), amount: item.amount, counted: item.placement === 'in_window' ? item.counted : null,
    })),
    total: counted.value.length > 1 ? {
        what: t('cashFlow.supposed.total'), when: '', amount: null, [isApart.value ? 'counted' : 'amount']: props.supposed.expected_out,
    } : null,
    notes: [
        ...sayOnce(items.value, locale.value),
        isARange.value && t('cashFlow.supposed.highest'),
        isConverted.value && t('cashFlow.supposed.rate', { date: formatDate(props.supposed.converted_on, locale.value) }),
    ],
}));
</script>

<template>
  <UiCard :title="nameIn(supposed.name)" :subtitle="t('cashFlow.supposed.subtitle')" padded>
    <template #actions>
      <router-link class="open" :to="{ name: 'legal.scenario', params: { scenario: supposed.id } }">{{ t('cashFlow.supposed.open') }}</router-link>
      <UiButton variant="ghost" size="sm" @click="$emit('leave')">{{ t('cashFlow.supposed.leave') }}</UiButton>
    </template>

    <p v-for="sentence in said" :key="sentence" class="said">{{ isolateFigures(sentence) }}</p>
    <FigureTable v-if="items.length > 0" :table="table" class="payments" />
  </UiCard>
</template>

<style scoped>
.said { max-width: 78ch; margin: 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-muted); }
.payments { margin-block-start: var(--space-3); }
.open { font-size: var(--type-1); font-weight: 500; color: var(--brand-ink); text-decoration-line: underline; }
</style>
