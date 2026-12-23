<script setup>
/*
 * What it would take out of the bank, and when, with each cost's own parts and where it was read.
 *
 * A charge the page has worked out above comes back here only with its day. Without one, a sentence
 * says why there is none. A cost nobody has looked up is named and not drawn: a row of "not
 * available" beside real amounts reads as a small one.
 */
import { computed } from 'vue';
import FigureTable from './FigureTable.vue';
import ListNotes from '../ListNotes.vue';
import PageSection from '../../PageSection.vue';
import { figure } from '../../figureText.js';
import { formatDate, formatList } from '../../../lib/format.js';
import { inLanguage, nameIn } from '../../../lib/legalRisk.js';
import { formatDecimal } from '../../../lib/money.js';
import { sayOnce } from '../../../lib/scenarioTables.js';
import { useAuthStore } from '../../../stores/auth.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    answer: { type: Object, required: true },
    scenario: { type: Object, required: true },
    reader: { type: Object, required: true },
    /** An earlier answer: the cash flow works the scenario out as it stands, which this one may not be. */
    isPast: { type: Boolean, default: false },
});

const { t, locale } = useI18n();
const auth = useAuthStore();

const words = (row, key) => inLanguage(locale.value, row[key], row[`${key}_ar`]);
const isResearched = ({ key }) => key.startsWith('cost:');
const lacks = (reason) => props.answer.outflows.filter(({ amount }) => amount.state === 'unavailable' && amount.reason === reason).map((one) => words(one, 'label'));

const known = computed(() => props.answer.outflows.filter(({ amount }) => amount.state !== 'unavailable' || !['not_yet_measured', 'not_permitted'].includes(amount.reason)));
const drawn = computed(() => known.value.filter((one) => one.on !== null || isResearched(one)));

/** An amount for a year has the first of its days, and how often it comes back. */
function whenOf({ on, every }) {
    if (!on) return t('legal.scenario.noDate');
    const date = formatDate(on, locale.value);

    return every ? t(`legal.scenario.paidFrom.${every}`, { date }) : date;
}

function under(one) {
    const item = isResearched(one) && props.answer.costs.items.find((cost) => `cost:${cost.dimension}` === one.key && cost.jurisdiction_id === one.jurisdiction_id);
    if (!item) return [];

    return [
        ...(item.components ?? []).map((part) => `${nameIn(words(part, 'label'))}: ${figure(formatDecimal(part.native_figure.value, { decimals: part.native_figure.decimals, locale: locale.value }), part.native_figure.currency)}`),
        item.as_of && t(item.source_locator ? 'legal.scenario.readIn' : 'legal.expansion.source.read', { date: formatDate(item.as_of, locale.value), where: nameIn(item.source_locator) }),
        item.needs_expert_verification && t('legal.expansion.unchecked'),
    ].filter(Boolean);
}

const table = computed(() => ({
    columns: [
        { key: 'what', label: t('legal.scenario.payment'), primary: true },
        ...(new Set(drawn.value.map(({ jurisdiction_id: place }) => place)).size > 1 ? [{ key: 'place', label: t('legal.scenario.where') }] : []),
        ...(drawn.value.some(({ on }) => on) ? [{ key: 'on', label: t('legal.scenario.when') }] : []),
        { key: 'amount', label: t('legal.scenario.amount'), kind: 'money' },
    ],
    rows: drawn.value.map((one, at) => ({
        key: at,
        what: words(one, 'label'),
        under: under(one),
        place: props.reader.placeOf(one.jurisdiction_id),
        on: whenOf(one),
        amount: one.amount,
    })),
}));

const notes = computed(() => {
    const [unread, withheld] = [lacks('not_yet_measured'), lacks('not_permitted')];
    const undated = known.value.filter(({ on }) => on === null);

    return [
        ...sayOnce(undated.map((one) => ({ what: words(one, 'label'), why: words(one, 'why_undated') })), locale.value),
        unread.length > 0 && t('legal.scenario.costsUnread', { costs: formatList(unread, locale.value) }),
        withheld.length > 0 && t('legal.expansion.costsWithheld'),
    ].filter(Boolean);
});

const dated = computed(() => known.value.some(({ on, amount }) => on !== null && amount.state !== 'unavailable'));
</script>

<template>
  <PageSection v-if="drawn.length > 0 || notes.length > 0" :title="t('legal.scenario.costs')">
    <FigureTable v-if="drawn.length > 0" :table="table" />
    <ListNotes :notes="notes" />
    <p v-if="dated && !isPast && auth.can('finance.view')" class="cash">
      <router-link :to="{ path: '/cash-flow', query: { scenario: scenario.id } }">{{ t('legal.scenario.onCashFlow') }}</router-link>
    </p>
  </PageSection>
</template>

<style scoped>
.cash { margin: 10px 4px 0; font-size: 13.5px; }
.cash a { font-weight: 600; color: var(--brand-ink); }
</style>
