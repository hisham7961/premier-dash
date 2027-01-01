<script setup>
/*
 * The tax a cash-flow statement knows of: what it comes to, and under it what each authority is owed, for which period and on which day. A
 * payment is counted whole unless its line says otherwise.
 *
 * A return that was handed in and an assessment are commitments. What the rules work out for a period
 * with neither is counted with the assumptions and in no other balance. Each says whether it is on
 * record or estimated, and one that is listed and not counted says why, so that nothing is taken for
 * counted twice.
 */
import { computed } from 'vue';
import DueRows from '../../planning/DueRows.vue';
import FigureText from '../../ui/FigureText.vue';
import NoteLine from '../../ui/NoteLine.vue';
import OpenableLink from '../OpenableLink.vue';
import Tile from '../../layout/Tile.vue';
import { inLocale } from '../../../lib/bilingual.js';
import { formatDate, formatDateRange } from '../../../lib/format.js';
import { decimalSign } from '../../../lib/money.js';
import { whyMissing } from '../../../lib/figureNotes.js';
import { isAvailable } from '../../../lib/metric.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    /** `inputs.taxes` of a statement. */
    taxes: { type: Object, required: true },
    /** What the server says of them, in the reader's language. */
    said: { type: Array, default: () => [] },
    wide: { type: Number, default: 12 },
});

const { t, locale } = useI18n();
const word = (key, params) => t(`cashFlow.tax.${key}`, params);

const ASIDE = { beyond_the_horizon: 'afterIt', before_the_statement_begins: 'beforeIt' };
const items = computed(() => props.taxes.items.map((item) => {
    // Whoever may not see the tax itself is told no place either, and the name then ends with the tax.
    const [tax, place] = ['label', 'place'].map((one) => inLocale(item, one, locale.value));
    const what = place ? word('item', { tax, place }) : tax;
    const period = formatDateRange(item.period.from, item.period.to, locale.value);

    return {
        key: item.key, on: item.on, name: what,
        // One tax is here once for each period it is owed for.
        named: word('named', { what, period }),
        also: item.on === null ? t('legal.scenario.noDate') : ASIDE[item.placement] && t(`cashFlow.due.${ASIDE[item.placement]}`),
        // An amount that is missing brings its own reason, beneath the rows.
        says: [
            period,
            inLocale(item.kind, 'label', locale.value),
            item.standing !== 'owed' && isAvailable(item.amount) && (inLocale(item, 'why', locale.value) ?? word(`standing.${item.standing}`)),
        ],
        metric: item.amount, counted: item.counted,
    };
}));
/** Why a sum is not known, unless a tax it is the sum of says the same. */
const sumsSay = computed(() => whyMissing(
    ['filed', 'worked_out'].map((key) => ({ label: word(key === 'filed' ? 'filed' : 'workedOut'), metric: props.taxes[key].in_window })),
    { t, locale: locale.value }, props.taxes.items.map(({ amount }) => amount),
));
const notes = computed(() => [props.taxes.items.some(({ counted, amount }) => counted && counted.currency !== amount.currency) && t('cashFlow.supposed.rate', { date: formatDate(props.taxes.converted_on, locale.value) }), ...sumsSay.value]);
/** Where neither can be read the rows say it, with the reason once beneath them. */
const totals = computed(() => (![props.taxes.filed, props.taxes.worked_out].some(({ in_window: one }) => isAvailable(one)) ? [] : [
    { key: 'filed', label: word('filed'), metric: props.taxes.filed.in_window },
    { key: 'workedOut', label: word('workedOut'), metric: props.taxes.worked_out.in_window },
// What comes to nothing says nothing, unless both do.
].filter(({ metric }, n, all) => !isAvailable(metric) || decimalSign(metric.value) !== 0 || (n === 0 && all.every(({ metric: one }) => isAvailable(one) && decimalSign(one.value) === 0)))));
</script>

<template>
  <Tile :title="word('title')" :wide="wide">
    <template #acts><OpenableLink class="open" :to="{ name: 'legal.taxLedger' }">{{ t('legal.taxWork.openLedger') }}</OpenableLink></template>
    <dl v-if="totals.length > 0" class="sums">
      <div v-for="one in totals" :key="one.key"><dd class="big"><FigureText :metric="one.metric" /></dd><dt>{{ one.label }}</dt></div>
    </dl>
    <DueRows :label="word('title')" :items="items" :notes="notes" />
    <template v-if="said.length > 0" #foot><NoteLine :notes="said" /></template>
  </Tile>
</template>

<style scoped>
.sums { display: flex; flex-wrap: wrap; gap: var(--space-4) var(--space-6); margin: 0 0 var(--space-4); }
.sums > div { display: flex; flex-direction: column; }
.sums dd { margin: 0; font-size: var(--type-5); font-weight: var(--weight-lead); }
.sums dt { font-size: var(--type-1); color: var(--text-2); }
.open { font-size: var(--type-1); font-weight: var(--weight-word); color: inherit; text-underline-offset: 4px; }
</style>
