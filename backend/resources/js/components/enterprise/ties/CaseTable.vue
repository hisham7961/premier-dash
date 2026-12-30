<script setup>
/*
 * Cases line by line: what it is about, what was expected and seen, and for how long.
 *
 * A case is one side of the money having something the other has not, so of the two columns of amounts exactly one
 * carries a figure on most rows, and the other carried the words "nothing yet" twenty-five times over. Those words are
 * said once under the table now and left in the cell for whoever hears it; the eye reads two columns of figures with
 * nothing between them, which is the shape of the question.
 *
 * And where one side alone stands, its amount is the difference to the last digit. It stood in both columns; now it stands once, under
 * Difference, and a bar in the hue of the drawing above says which side has it. A card on a phone opens to the amounts themselves.
 *
 * Likewise the state and why the two sides do not agree: nearly every open case says the same of itself, so that stands under the
 * table once, and a row that says something else says it under its name.
 */
import { computed } from 'vue';
import { useRoute } from 'vue-router';
import DataTable from '../../DataTable.vue';
import NoteLine from '../../ui/NoteLine.vue';
import OpenableLink from '../../legal/OpenableLink.vue';
import StatusChip from '../../StatusChip.vue';
import ViewFigure from '../ViewFigure.vue';
import { CASE_TONES, entityOf } from '../../../lib/enterprise/money.js';
import { amidLine, asWritten, inOneLine } from '../../../lib/bilingual.js';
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
const near = defineModel('near', { type: Array, default: () => [] });
/** The row that is pointed at stands out in the drawing over it. */
const point = ({ target }) => { const row = target.closest?.('tbody tr'); if (row) near.value = [props.cases[[...row.parentElement.children].indexOf(row)]?.id].filter(Boolean); };
const leave = () => { near.value = []; };
const pointedAt = { pointerover: point, focusin: point, pointerleave: leave, focusout: leave };
const { t, tn, locale } = useI18n();
const route = useRoute();
const word = (key, values) => t(`enterprise.ties.${key}`, values);
const say = (one) => sentenceOf(one, locale.value);
const nameOf = ({ about }) => (about.key ? about.name : tn('enterprise.ties.ofADay', about.number, { day: formatDate(about.day, locale.value) }));
const columns = () => [
    { key: 'about', label: word('what'), primary: true }, { key: 'expected', label: word('expected'), numeric: true }, { key: 'observed', label: word('observed'), numeric: true },
    { key: 'difference', label: word('difference'), numeric: true }, { key: 'days', label: word('age'), numeric: true, sentence: true },
];

/** What nearly every case here says of itself, its state with why: said once under the table, and beside a name only where it differs. */
const stands = (one) => inOneLine([say(one.state.title), amidLine(say(one.reason.title))], locale.value);
const usual = computed(() => {
    const said = props.cases.map(stands);
    const times = (one) => said.filter((other) => other === one).length;
    const most = [...new Set(said)].sort((one, other) => times(other) - times(one))[0];

    return times(most) >= 3 ? most : null;
});
const usualSaid = computed(() => (usual.value === null ? null : word('usualState', { state: usual.value })));
/** Where a side carries no figure the table says nothing in the cell; the line under it says what that means. */
const saysNone = computed(() => props.cases.some(({ expected, observed }) => !expected || !observed));
</script>

<template>
  <div class="cases" v-on="pointedAt">
    <DataTable :columns="columns()" :rows="cases" :sort="figure" framed>
      <template #cell-about="{ row }">
        <span class="about">
          <OpenableLink :to="{ path: `/enterprise/cases/${row.id}`, query: entityOf(route) }"><bdi>{{ nameOf(row) }}</bdi></OpenableLink>
          <span>{{ inOneLine([say(row.kind.title), asWritten(row.about.place)], locale) }}</span>
          <span v-if="stands(row) === usual" class="sr-only">{{ usual }}</span>
          <span v-else class="about__stands"><StatusChip :label="say(row.state.title)" :tone="CASE_TONES[row.state.key]" />{{ say(row.reason.title) }}</span>
          <span v-if="row.waits_for_a_second" class="about__waits">{{ word('waitsForOther') }}</span>
        </span>
      </template>
      <template #cell-expected="{ row }"><span v-if="row.expected" :class="{ 'alone hue-coral': !row.observed }"><ViewFigure :metric="row.expected" /></span><span v-else class="sr-only">{{ word('none') }}</span></template>
      <template #cell-observed="{ row }"><span v-if="row.observed" :class="{ 'alone hue-azure': !row.expected }"><ViewFigure :metric="row.observed" /></span><span v-else class="sr-only">{{ word('none') }}</span></template>
      <template #cell-difference="{ row }"><strong><ViewFigure :metric="row.difference" signed /></strong></template>
      <template #cell-days="{ row }">{{ tn('enterprise.ties.days', row.days) }}</template>
    </DataTable>
    <NoteLine v-if="usualSaid || saysNone" class="cases__once" :notes="[usualSaid, saysNone ? word('noneSaidOnce') : null]" />
  </div>
</template>

<style scoped>
.cases { display: grid; grid-template-columns: minmax(0, 1fr); gap: var(--space-2); }
.about { display: grid; justify-items: start; min-width: 0; }
.about a { display: inline-flex; align-items: center; min-height: 32px; color: var(--text); text-decoration-line: underline; text-decoration-color: var(--line); text-underline-offset: 4px; font-weight: var(--weight-name); overflow-wrap: anywhere; }
.about > span { font-size: var(--type-1); font-weight: 400; line-height: var(--leading-body); color: var(--text-2); }
.about > .about__stands { display: flex; flex-wrap: wrap; align-items: center; gap: var(--space-1) var(--space-2); margin-block-start: var(--space-1); }
.about > .about__waits { font-weight: var(--weight-name); color: var(--text); }
@media (min-width: 641px) {
    .alone { display: inline-flex; align-items: center; justify-content: end; position: relative; inline-size: var(--space-8); block-size: 10px; border-radius: var(--corner-mark); background: var(--hue); vertical-align: middle; }
    .alone > * { position: absolute; inline-size: 1px; block-size: 1px; overflow: hidden; clip-path: inset(50%); }
}
.cases__once { padding: var(--space-1) var(--space-5) var(--space-3); color: var(--text-2); }
</style>
