<script setup>
/*
 * What it would take out of the bank, and when, with each cost's own parts, who stated it and where
 * it was read.
 *
 * A charge the page has worked out above comes back here only with its day. Without one, a sentence
 * says why there is none. A cost nobody has stated or looked up is named and not drawn: a row of
 * "not available" beside real amounts reads as a small one.
 */
import { computed } from 'vue';
import DueRows from '../../planning/DueRows.vue';
import ListNotes from '../ListNotes.vue';
import SheetPart from '../../layout/SheetPart.vue';
import { figure } from '../../figureText.js';
import { formatDate, formatList } from '../../../lib/format.js';
import { inLanguage, nameIn } from '../../../lib/legalRisk.js';
import { isRange } from '../../../lib/metric.js';
import { formatDecimal } from '../../../lib/money.js';
import { sayOnce } from '../../../lib/scenarioTables.js';
import { useOpenable } from '../../../composables/useOpenable.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    answer: { type: Object, required: true },
    scenario: { type: Object, required: true },
    reader: { type: Object, required: true },
    /** An earlier answer: the cash flow works the scenario out as it stands, which this one may not be. */
    isPast: { type: Boolean, default: false },
});

const { t, locale } = useI18n();
const opens = useOpenable();

const words = (row, key) => inLanguage(locale.value, row[key], row[`${key}_ar`]);
const isACost = ({ key }) => key.startsWith('cost:');
const lacks = (reason, also = () => true) => [...new Set(props.answer.outflows.filter((one) => one.amount.state === 'unavailable' && one.amount.reason === reason && also(one)).map((one) => words(one, 'label')))];

/** What only the author can say, because nobody looks up what it costs. */
const ASKED_OF_THE_AUTHOR = ['cost:licence_fee', 'cost:licence_renewal', 'cost:entry_cost'];
const isAsked = ({ key }) => ASKED_OF_THE_AUTHOR.includes(key);

const amountOf = (metric) => {
    const said = (value) => figure(formatDecimal(value, { decimals: metric.decimals, locale: locale.value }), metric.currency);

    return isRange(metric) ? t('metric.rangeSpan', { low: said(metric.low), high: said(metric.high) }) : said(metric.value);
};

const known = computed(() => props.answer.outflows.filter(({ amount }) => amount.state !== 'unavailable' || !['not_yet_measured', 'not_permitted'].includes(amount.reason)));
const drawn = computed(() => known.value.filter((one) => one.on !== null || isACost(one)));

/** An amount for a year has the first of its days, and how often it comes back. */
function whenOf({ on, every }) {
    if (!on) return t('legal.scenario.noDate');
    const date = formatDate(on, locale.value);

    return every ? t(`legal.scenario.paidFrom.${every}`, { date }) : date;
}

function under(one) {
    const item = isACost(one) && props.answer.costs.items.find((cost) => `cost:${cost.dimension}` === one.key && cost.jurisdiction_id === one.jurisdiction_id);
    if (!item) return [];
    if (item.stated_by === 'rule') return [t('legal.scenario.costOf.rule', { rule: nameIn(words(item.rule, 'title') ?? item.rule.rule_key) })];

    const isTyped = item.stated_by === 'author';

    return [
        isTyped && t('legal.scenario.costOf.author'),
        isTyped && item.found && t('legal.scenario.costOf.found', { amount: amountOf(item.found), date: formatDate(item.found_as_of, locale.value) }),
        ...(isTyped ? [] : [
            ...(item.components ?? []).map((part) => `${nameIn(words(part, 'label'))}: ${amountOf(part.native_figure)}`),
            item.as_of && t(item.source_locator ? 'legal.scenario.readIn' : 'legal.expansion.source.read', { date: formatDate(item.as_of, locale.value), where: nameIn(item.source_locator) }),
            item.needs_expert_verification && t('legal.expansion.unchecked'),
        ]),
    ].filter(Boolean);
}

/** A place is said only where there is more than one to tell apart. */
const isSeveral = computed(() => new Set(drawn.value.map(({ jurisdiction_id: place }) => place)).size > 1);
const rows = computed(() => drawn.value.map((one, at) => ({
    key: at,
    name: words(one, 'label'),
    on: one.on,
    also: one.on && !one.every ? null : whenOf(one),
    says: [isSeveral.value && props.reader.placeOf(one.jurisdiction_id), ...under(one)],
    metric: one.amount,
})));

const notes = computed(() => {
    const [unread, unsaid, withheld] = [lacks('not_yet_measured', (one) => !isAsked(one)), lacks('not_yet_measured', isAsked), lacks('not_permitted')];
    const undated = known.value.filter(({ on }) => on === null);

    return [
        ...sayOnce(undated.map((one) => ({ what: words(one, 'label'), why: words(one, 'why_undated') })), locale.value),
        unread.length > 0 && t('legal.scenario.costsUnread', { costs: formatList(unread, locale.value) }),
        unsaid.length > 0 && t('legal.scenario.costsUnsaid', { costs: formatList(unsaid, locale.value) }),
        withheld.length > 0 && t('legal.expansion.costsWithheld'),
    ].filter(Boolean);
});

const dated = computed(() => known.value.some(({ on, amount }) => on !== null && amount.state !== 'unavailable'));
</script>

<template>
  <SheetPart v-if="drawn.length > 0 || notes.length > 0" :title="t('legal.scenario.costs')">
    <DueRows v-if="drawn.length > 0" :label="t('legal.scenario.costs')" :items="rows" hue="amber" />
    <ListNotes :notes="notes" />
    <p v-if="dated && !isPast && opens('/cash-flow')" class="cash">
      <router-link :to="{ path: '/cash-flow', query: { scenario: scenario.id } }">{{ t('legal.scenario.onCashFlow') }}</router-link>
    </p>
  </SheetPart>
</template>

<style scoped>
.cash { margin: var(--space-3) 0 0; font-size: var(--type-1); }
.cash a { font-weight: var(--weight-word); color: var(--text); text-underline-offset: 4px; }
</style>
