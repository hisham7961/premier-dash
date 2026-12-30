<script setup>
/*
 * Cases line by line: what it is about, what was expected and seen, and for how long.
 *
 * A case is one side of the money having something the other has not, so of the two columns of amounts exactly one
 * carries a figure on most rows, and the other carried the words "nothing yet" twenty-five times over. Those words are
 * said once under the table now and left in the cell for whoever hears it; the eye reads two columns of figures with
 * nothing between them, which is the shape of the question.
 *
 * Likewise the state: a register of open cases is open on nearly every row, and a coloured word on twenty-three of
 * twenty-five says nothing while making the two that differ the hardest rows to find. The usual state is said once;
 * a row that is not in it keeps its word and its colour. What the state is read for -- why the two sides do not
 * agree -- was the grey line beneath it and is now the line itself.
 */
import { computed } from 'vue';
import { useRoute } from 'vue-router';
import DataTable from '../../DataTable.vue';
import NoteLine from '../../ui/NoteLine.vue';
import OpenableLink from '../../legal/OpenableLink.vue';
import StatusChip from '../../StatusChip.vue';
import ViewFigure from '../ViewFigure.vue';
import { CASE_TONES, entityOf } from '../../../lib/enterprise/money.js';
import { comma } from '../../../lib/bilingual.js';
import { formatDate } from '../../../lib/format.js';
import { sentenceOf } from '../../../lib/strategy/words.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    cases: { type: Array, required: true },
    /** How the page was asked to order the cases: '' largest first, 'age' oldest first, 'moved' moved last. */
    order: { type: String, default: '' },
});

/**
 * Which figure a case shows when the register folds to a card on a phone.
 *
 * Expected and Seen are two columns of which exactly one is ever filled, so neither can be the figure of a card: half
 * the cards would carry none. The difference is on every case and is what the register is about, and where the reader
 * asked for the oldest first it is the age they are reading by.
 */
const figure = computed(() => (props.order === 'age' ? 'days' : 'difference'));
const { t, tn, locale } = useI18n();
const route = useRoute();
const word = (key, values) => t(`enterprise.ties.${key}`, values);
const say = (one) => sentenceOf(one, locale.value);
const nameOf = ({ about }) => (about.key ? about.name : tn('enterprise.ties.ofADay', about.number, { day: formatDate(about.day, locale.value) }));
const columns = () => [
    { key: 'about', label: word('what'), primary: true }, { key: 'expected', label: word('expected'), numeric: true }, { key: 'observed', label: word('observed'), numeric: true },
    { key: 'difference', label: word('difference'), numeric: true }, { key: 'state', label: word('state') }, { key: 'days', label: word('age'), numeric: true },
];

/** The least rows, and the least share of them, before one state counts as the usual one of this page of cases. */
const USUAL_LEAST = 4;
const USUAL_SHARE = 0.75;
/** The state nearly every case here is in, where there is one: said once under the table and not on each row. */
const usualState = computed(() => {
    if (props.cases.length < USUAL_LEAST) return null;
    const times = new Map();
    for (const one of props.cases) times.set(one.state.key, (times.get(one.state.key) ?? 0) + 1);
    const [key, count] = [...times].sort((one, other) => other[1] - one[1])[0] ?? [];

    return count / props.cases.length >= USUAL_SHARE ? key : null;
});
const usualSaid = computed(() => (usualState.value === null ? null
    : word('usualState', { state: say(props.cases.find(({ state }) => state.key === usualState.value).state.title) })));
/** Where a side carries no figure the table says nothing in the cell; the line under it says what that means. */
const saysNone = computed(() => props.cases.some(({ expected, observed }) => !expected || !observed));
</script>

<template>
  <div class="cases">
    <DataTable :columns="columns()" :rows="cases" :sort="figure" framed>
      <template #cell-about="{ row }">
        <span class="about">
          <OpenableLink :to="{ path: `/enterprise/cases/${row.id}`, query: entityOf(route) }"><bdi>{{ nameOf(row) }}</bdi></OpenableLink>
          <span>{{ say(row.kind.title) }}<template v-if="row.about.place">{{ comma(locale) }}<bdi>{{ row.about.place }}</bdi></template></span>
        </span>
      </template>
      <template #cell-expected="{ row }"><ViewFigure v-if="row.expected" :metric="row.expected" /><span v-else class="cases__heard">{{ word('none') }}</span></template>
      <template #cell-observed="{ row }"><ViewFigure v-if="row.observed" :metric="row.observed" /><span v-else class="cases__heard">{{ word('none') }}</span></template>
      <template #cell-difference="{ row }"><strong><ViewFigure :metric="row.difference" signed /></strong></template>
      <template #cell-state="{ row }">
        <span class="about">
          <span v-if="row.state.key === usualState" class="cases__heard">{{ say(row.state.title) }}</span>
          <StatusChip v-else :label="say(row.state.title)" :tone="CASE_TONES[row.state.key]" />
          <span class="cases__why">{{ say(row.reason.title) }}</span>
          <span v-if="row.waits_for_a_second">{{ word('waitsForOther') }}</span>
        </span>
      </template>
      <template #cell-days="{ row }">{{ tn('enterprise.ties.days', row.days) }}</template>
    </DataTable>
    <NoteLine v-if="usualSaid || saysNone" class="cases__once" :notes="[usualSaid, saysNone ? word('noneSaidOnce') : null]" />
  </div>
</template>

<style scoped>
.cases { display: grid; grid-template-columns: minmax(0, 1fr); gap: var(--space-2); }
.about { display: grid; justify-items: start; gap: var(--space-1); min-width: 0; }
.about a { display: inline-flex; align-items: center; min-height: 32px; color: var(--brand-ink); text-decoration-line: underline; font-weight: 500; overflow-wrap: anywhere; }
.about > span:not([class]) { font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-muted); }
/* Why the two sides do not agree is what the state column is read for. */
.cases__why { font-size: var(--type-1); line-height: var(--leading-body); color: var(--text); }
.cases__once { color: var(--text-muted); }
/* Said once under the table, so here it is for the ear alone. */
.cases__heard { position: absolute; overflow: hidden; width: 1px; height: 1px; clip-path: inset(50%); }
</style>
