<script setup>
/*
 * The statement of a group as an accountant reads it: what the companies come to together, what was taken out between them, what the group
 * entered, and what is left, line by line. A column that would be nought on every line is not there.
 *
 * A line opens in its place and shows what it was added up from; its own page has all of it. In a small window one column stands beside the
 * total, and the reader says which.
 */
import { computed, reactive, ref } from 'vue';
import FigureText from '../ui/FigureText.vue';
import LineParts from './LineParts.vue';
import SegmentedTabs from '../SegmentedTabs.vue';
import Sheet from '../layout/Sheet.vue';
import UiIcon from '../UiIcon.vue';
import { asWritten, inLocale } from '../../lib/bilingual.js';
import { statementColumns, statementRows } from '../../lib/consolidation.js';
import { decimalSign, decimalsOf } from '../../lib/money.js';
import { useNarrow } from '../../composables/useNarrow.js';
import { useI18n } from '../../i18n/index.js';

const props = defineProps({ report: { type: Object, required: true } });

const { t, locale } = useI18n();
const narrow = useNarrow();
const word = (key) => t(`consolidation.statement.${key}`);

const HUES = { assets: 'azure', liabilities: 'coral', equity: 'violet', income: 'violet', cost_of_sales: 'amber', expenses: 'coral', differences: 'graphite', unplaced: 'graphite', owners: 'orchid' };
const MONEY = ['companies', 'eliminations', 'adjustments', 'amount'];
const ANSWERS = ['net_worth', 'result'];

const all = computed(() => statementColumns(props.report, t).filter(({ type }) => type === 'money'));
const sides = computed(() => all.value.filter(({ id }) => id !== 'amount'));
const beside = ref(null);
/** In a small window: the one beside the total. */
const shown = computed(() => (sides.value.some(({ id }) => id === beside.value) ? beside.value : sides.value[0]?.id ?? null));
const columns = computed(() => (narrow.value ? all.value.filter(({ id }) => id === 'amount' || id === shown.value) : all.value));

/** The bar of a line is measured against the largest under the same heading, whichever way that one runs. */
const rows = computed(() => {
    const section = new Map(props.report.lines.map((line) => [line.id, line.section.code]));
    const total = new Map((props.report.totals ?? []).map((one) => [one.what.en, one.what.code]));
    const found = statementRows(props.report, { company: asWritten(inLocale(props.report.group, 'name', locale.value)), t });
    const size = (row) => Math.abs(Number(row.amount)) || 0;
    const top = new Map();
    const many = new Map();
    for (const row of found) if (row.level === 'line') { const of = section.get(row.id); top.set(of, Math.max(top.get(of) ?? 0, size(row))); many.set(of, (many.get(of) ?? 0) + 1); }

    // A heading over one line says its name again, and so does a total that adds up nothing but that line.
    const isAlone = (at) => found[at].level === 'heading' && found[at + 1]?.level === 'line' && found[at + 2]?.level !== 'line';
    const kept = found.filter((row, at) => !isAlone(at) && !(row.level === 'total' && at > 1 && isAlone(at - 2) && MONEY.every((side) => (row[side] ?? null) === (found[at - 1][side] ?? null))));

    return kept.map((row, key) => {
        const of = section.get(row.id);

        return {
            ...row, key,
            name: inLocale(row, 'line', locale.value),
            why: inLocale(row, 'note', locale.value),
            hue: HUES[of] ?? 'violet',
            wide: row.level === 'line' && many.get(of) > 1 && top.get(of) > 0 ? (size(row) / top.get(of)) * 100 : null,
            // What the equity ends in is the result once more; the answer stands where the statement of income ends.
            isAnswer: row.level === 'total' && ANSWERS.includes(total.get(row.line)) && !(total.get(row.line) === 'result' && kept[key + 1]?.level === 'total' && total.get(kept[key + 1].line) === 'net_worth'),
        };
    });
});

const open = reactive(new Set());
const turn = (id) => { if (open.has(id)) open.delete(id); else open.add(id); };
const isNought = (row, id) => id !== 'amount' && row.level !== 'total' && row[id] != null && decimalSign(row[id]) === 0;
</script>

<template>
  <Sheet :title="word('title')" :period="report.currency">
    <template v-if="narrow && sides.length > 1" #acts><SegmentedTabs :model-value="shown" :options="sides.map(({ id, label }) => ({ value: id, label }))" :aria-label="word('side')" @update:model-value="beside = $event" /></template>
    <table class="paper" :class="{ 'paper--one': columns.length === 1 }">
      <caption class="sr-only">{{ word('title') }}</caption>
      <thead>
        <tr>
          <th scope="col" class="paper__name">{{ word('line') }}</th>
          <th v-for="column in columns" :key="column.id" scope="col" class="paper__figure">{{ column.label }}</th>
        </tr>
      </thead>
      <tbody>
        <template v-for="row in rows" :key="row.key">
          <tr :class="[`is-${row.level}`, { 'is-answer': row.isAnswer, 'is-open': row.id && open.has(row.id) }]">
            <th :scope="row.level === 'heading' ? 'colgroup' : 'row'" :colspan="row.level === 'heading' ? columns.length + 1 : null" class="paper__name">
              <button v-if="row.id" type="button" class="line" :aria-expanded="open.has(row.id)" @click="turn(row.id)">
                <UiIcon name="down" :size="16" class="line__mark" />
                <span class="line__says"><span v-if="row.account" class="line__code num">{{ row.account }}</span><span>{{ row.name }}</span></span>
              </button>
              <template v-else>{{ row.name }}</template>
              <i v-if="row.wide !== null" class="line__bed" :class="`hue-${row.hue}`" aria-hidden="true"><i :style="{ inlineSize: `${row.wide}%` }" /></i>
              <span v-if="row.why" class="line__why">{{ row.why }}</span>
            </th>
            <template v-if="row.level !== 'heading'">
              <td v-for="column in columns" :key="column.id" class="paper__figure" :class="{ 'is-whole': column.id === 'amount', 'is-taken': column.id !== 'amount' && column.id !== 'companies' }">
                <span v-if="isNought(row, column.id)" class="nought num">0</span>
                <FigureText v-else-if="row[column.id] != null" :value="row[column.id]" :decimals="decimalsOf(row[column.id], 0)" />
                <template v-else-if="column.id === 'amount'">{{ t('metric.unavailable') }}</template>
              </td>
            </template>
          </tr>
          <tr v-if="row.id && open.has(row.id)" class="is-parts"><td :colspan="columns.length + 1"><LineParts :report="report.id" :line="row.id" :hue="row.hue" :count="row.parts" /></td></tr>
        </template>
      </tbody>
    </table>
  </Sheet>
</template>

<style scoped>
.paper { inline-size: 100%; border-collapse: separate; border-spacing: 0; padding: 0 var(--space-3) var(--space-4); font-size: var(--type-2); }
.paper :is(th, td) { padding: var(--space-2) var(--space-3); text-align: start; vertical-align: middle; font-weight: var(--weight-text); }
.paper thead th { position: sticky; inset-block-start: 0; font-size: var(--type-1); color: var(--text-3); border-block-end: 1px solid var(--line); padding-block: var(--space-2) var(--space-3); }
.paper__name { inline-size: 44%; }
.paper--one .paper__name { inline-size: 74%; }
.paper .paper__figure { text-align: var(--side-of-figures); white-space: nowrap; color: var(--text-2); }
.paper .is-whole { color: var(--text); font-weight: var(--weight-figure); }
.nought { color: var(--text-3); }

.is-heading .paper__name { padding-block: var(--space-5) var(--space-2); font-size: var(--type-3); font-weight: var(--weight-name); }
.line { display: inline-flex; align-items: center; gap: var(--space-2); min-block-size: 36px; padding: 0; border: 0; background: none; color: inherit; font: inherit; text-align: start; cursor: pointer; }
.line:hover .line__says { text-decoration: underline; text-underline-offset: 4px; }
.line__mark { flex: none; color: var(--text-3); rotate: -90deg; transition: rotate var(--time-quick) var(--spring); }
html[dir='rtl'] .line__mark { rotate: 90deg; }
.line[aria-expanded='true'] .line__mark { rotate: 0deg; }
.line__says { display: inline-flex; flex-wrap: wrap; align-items: baseline; gap: 0 var(--space-3); }
.line__code { font-size: var(--type-1); color: var(--text-3); }
.line__bed { display: block; block-size: 8px; margin-inline-start: var(--space-5); border-radius: var(--corner-pill); background: var(--ring-rest); }
.line__bed i { display: block; min-inline-size: 3px; block-size: 100%; border-radius: var(--corner-pill); background: linear-gradient(90deg, var(--hue-lit), var(--hue)); }
.line__why { display: block; max-inline-size: 60ch; margin-inline-start: var(--space-5); font-size: var(--type-1); color: var(--text-3); }

.is-total > * { font-weight: var(--weight-name) !important; border-block-start: 1px solid var(--edge); padding-block: var(--space-3) !important; }
.is-total .paper__name { font-size: var(--type-2); }
/* What stands on the dark band is all in its ink, the end of a figure too. */
.is-answer { --text-2: var(--on-bone); --text-3: color-mix(in srgb, var(--on-bone) 80%, var(--bone)); }
.is-answer > * { border: 0; background: var(--bone); color: var(--on-bone) !important; }
.is-answer > :first-child { border-start-start-radius: var(--corner-inner); border-end-start-radius: var(--corner-inner); padding-inline-start: var(--space-4); }
.is-answer > :last-child { border-start-end-radius: var(--corner-inner); border-end-end-radius: var(--corner-inner); padding-inline-end: var(--space-4); }
.is-answer .is-whole { font-size: var(--type-4); font-weight: var(--weight-lead) !important; }
.is-open > * { background: var(--up); }
.is-open > :first-child { border-start-start-radius: var(--corner-inner); }
.is-open > :last-child { border-start-end-radius: var(--corner-inner); }
.is-parts > td { padding: 0 var(--space-3) var(--space-3) !important; border-end-start-radius: var(--corner-inner); border-end-end-radius: var(--corner-inner); background: var(--up); }

/* In a small window the name has a line of its own, and under it stand the column that was chosen and the total. */
@media (max-width: 640px) {
    .paper, .paper tbody, .paper thead, .is-parts > td { display: block; }
    .paper { padding-inline: var(--space-2); }
    .paper tr { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); padding: var(--space-2); }
    .paper thead tr { border-block-end: 1px solid var(--line); }
    .paper :is(th, td), .paper thead th, .is-total > * { padding: 0 !important; border: 0 !important; border-radius: 0 !important; background: none !important; }
    .paper .paper__name { grid-column: 1 / -1; inline-size: auto; }
    .paper thead .paper__name { display: none; }
    .paper td:only-of-type, .paper thead th:nth-child(2):last-child { grid-column: 2; }
    .line__code { display: none; }
    .line__bed { margin-block: var(--space-1) var(--space-2); }
    .is-heading .paper__name { padding-block-start: var(--space-4) !important; }
    .is-total { padding-block: var(--space-3) !important; border-block-start: 1px solid var(--edge); }
    .is-open, .is-parts { background: var(--up); }
    .paper .is-parts { display: block; padding-block-end: var(--space-3); border-end-start-radius: var(--corner-inner); border-end-end-radius: var(--corner-inner); }
    .is-open { border-start-start-radius: var(--corner-inner); border-start-end-radius: var(--corner-inner); }
    .is-answer { border: 0; border-radius: var(--corner-inner); background: var(--bone); }
    .is-answer .is-whole { font-size: var(--type-3); }
}
</style>
