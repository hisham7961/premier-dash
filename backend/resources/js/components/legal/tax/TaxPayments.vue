<script setup>
/*
 * The tax a cash-flow statement knows of: what each authority is owed, for which period, on which
 * day, and what of it the statement counts.
 *
 * A return that was handed in and an assessment are commitments. What the rules work out for a period
 * with neither is counted with the assumptions and in no other balance. Each says whether it is on
 * record or estimated, and one that is listed and not counted says why, so that nothing is taken for
 * counted twice.
 */
import { computed } from 'vue';
import FigureStrip from '../../FigureStrip.vue';
import FigureTable from '../scenario/FigureTable.vue';
import UiCard from '../../UiCard.vue';
import { isolateFigures } from '../../figureText.js';
import { useAuthStore } from '../../../stores/auth.js';
import { inLocale } from '../../../lib/bilingual.js';
import { formatDate, formatDateRange } from '../../../lib/format.js';
import { isAvailable } from '../../../lib/metric.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    /** `inputs.taxes` of a statement. */
    taxes: { type: Object, required: true },
    /** What the server says of them, in the reader's language. */
    said: { type: Array, default: () => [] },
});

const { t, locale } = useI18n();
const auth = useAuthStore();
const word = (key, params) => t(`cashFlow.tax.${key}`, params);

function whenOf({ on, placement }) {
    if (on === null) return t('legal.scenario.noDate');
    const date = formatDate(on, locale.value);

    return { beyond_the_horizon: t('cashFlow.supposed.after', { date }), before_the_statement_begins: t('cashFlow.supposed.before', { date }) }[placement] ?? date;
}

const table = computed(() => ({
    columns: [
        { key: 'what', label: word('tax'), primary: true },
        { key: 'when', label: word('due') },
        { key: 'amount', label: word('amount'), kind: 'money' },
        { key: 'counted', label: word('counted'), kind: 'money', none: t('cashFlow.supposed.notCounted') },
    ],
    rows: props.taxes.items.map((item) => {
        const what = word('item', { tax: inLocale(item, 'label', locale.value), place: inLocale(item, 'place', locale.value) });
        const period = formatDateRange(item.period.from, item.period.to, locale.value);

        return {
            key: item.key,
            what,
            // One tax is here once for each period it is owed for.
            named: word('named', { what, period }),
            // An amount that is missing brings its own reason, beneath the table.
            under: [
                period,
                inLocale(item.kind, 'label', locale.value),
                item.standing !== 'owed' && isAvailable(item.amount) && (inLocale(item, 'why', locale.value) ?? word(`standing.${item.standing}`)),
            ].filter(Boolean),
            when: whenOf(item),
            amount: item.amount,
            counted: item.counted,
        };
    }),
    notes: [props.taxes.items.some(({ counted, amount }) => counted && counted.currency !== amount.currency) && t('cashFlow.supposed.rate', { date: formatDate(props.taxes.converted_on, locale.value) })],
}));
const totals = computed(() => [
    { key: 'filed', label: word('filed'), metric: props.taxes.filed.in_window },
    { key: 'workedOut', label: word('workedOut'), metric: props.taxes.worked_out.in_window },
]);
</script>

<template>
  <UiCard :title="word('title')" :subtitle="word('subtitle')" padded>
    <template v-if="auth.can('legal.view')" #actions>
      <router-link class="open" :to="{ name: 'legal.taxLedger' }">{{ t('legal.taxWork.openLedger') }}</router-link>
    </template>

    <FigureStrip :figures="totals" />
    <FigureTable :table="table" class="payments" />
    <p v-for="sentence in said" :key="sentence" class="said">{{ isolateFigures(sentence) }}</p>
  </UiCard>
</template>

<style scoped>
.said { max-width: 78ch; margin: 10px 0 0; font-size: 13.5px; line-height: 1.7; color: var(--text-muted); }
.payments { margin-block-start: 12px; }
.open { font-size: 13.5px; font-weight: 600; color: var(--brand-ink); }
</style>
