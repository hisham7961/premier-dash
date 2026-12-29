<script setup>
/*
 * Rows with columns of one kind each. Order and page are the server's: a browser that sorted the page it holds would
 * put twenty-five rows out of a thousand in order.
 *
 * A column that carries one and the same value on every row of this page leaves the grid and is said once under it
 * (`lib/sameForAll.js`): the eighteen connected systems all began on the same day and all lack nothing, and eighteen
 * repetitions of that take the room the names need. The value and the column's own name are kept, so nothing is lost;
 * a state that is the usual one here loses its colour with its column, because a colour every row carries says nothing.
 */
import { computed, inject } from 'vue';
import DataTable from '../../DataTable.vue';
import NoteLine from '../../ui/NoteLine.vue';
import StatusChip from '../../StatusChip.vue';
import TablePager from '../../TablePager.vue';
import ToneMark from '../ToneMark.vue';
import ViewFigure from '../ViewFigure.vue';
import WhyMissing from '../WhyMissing.vue';
import { isolateFigures } from '../../figureText.js';
import { formatDate, formatDateTime, formatNumber } from '../../../lib/format.js';
import { chipOf } from '../../../lib/enterprise/tones.js';
import { isUsual, sameForAll } from '../../../lib/sameForAll.js';
import { sentenceOf } from '../../../lib/strategy/words.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({ block: { type: Object, required: true } });
const { t, locale } = useI18n();
/** The page around it: what is asked now, and the way to ask otherwise. A table on a dashboard has none. */
const question = inject('enterprise.question', null);

/** A sort is named as it is usual for its column, days and figures from the top, and with a minus turned round. */
const FROM_THE_TOP = ['figure', 'day', 'moment'];
const sorted = computed(() => {
    const said = question?.asked.value.sort ?? null;
    const key = said?.replace(/^-/, '') ?? null;
    const column = props.block.columns.find(({ sort }) => sort !== null && sort === key);
    if (!column) return { key: null, direction: 'desc' };

    return { key: column.key, direction: FROM_THE_TOP.includes(column.type) !== said.startsWith('-') ? 'desc' : 'asc' };
});
function sortBy({ sort: key, direction }) {
    const column = props.block.columns.find((one) => one.key === key);
    const isUsual = (direction === 'desc') === FROM_THE_TOP.includes(column.type);
    question.narrow({ sort: `${isUsual ? '' : '-'}${column.sort}`, page: null });
}

/** Back from beyond the last page is to the last one. */
function goTo(page) {
    const there = Math.min(page, props.block.pages);
    question.narrow({ page: there === 1 ? null : there });
}

/** What a cell says, written out: a sentence in the reader's language, a day, a state's word. */
function textOf(column, value) {
    if (value === null || value === undefined) return null;
    if (column.type === 'state') return sentenceOf(value.said, locale.value);
    if (column.type === 'day') return formatDate(value, locale.value);
    if (column.type === 'moment') return formatDateTime(value, locale.value);

    return sentenceOf(value, locale.value) ?? (typeof value === 'object' ? null : String(value));
}
/**
 * What a cell says in words, for the line that stands in the place of a column every row agrees on. A figure never
 * leaves the grid: an amount is read against the amounts beside it, and a sum below it must still have its column.
 * Nor do the words the server calls a main one, which are what the rows are told apart by.
 */
function writtenCell(column, value) {
    if (column.type === 'figure' || (column.type === 'words' && column.is_main)) return null;

    return textOf(column, value);
}
/** Columns that tell the rows apart, and what the rows here share, said once. */
const grid = computed(() => sameForAll(props.block.columns, props.block.rows, {
    of: (row, key) => row.cells[key] ?? null,
    said: (column, value, isUsualOne) => {
        const written = writtenCell(column, value);

        return written === null ? null : t(isUsualOne ? 'enterprise.ground.usualRow' : 'enterprise.ground.everyRow', { label: sentenceOf(column.title, locale.value), value: written });
    },
    // The column the rows are in the order of stays, so that whoever set it sees where it acts.
    keep: (column) => column.key === sorted.value.key,
}));
const forAll = computed(() => grid.value.forAll.map((one) => isolateFigures(one)));
/** A cell that says no more than the usual value of its column is not printed again; it is still there to be heard. */
const isQuiet = (key, value) => isUsual(value, grid.value.usual[key]);

/**
 * A sentence is not a column. Where the server did not mark a column as one of the main ones and its cells are whole
 * sentences rather than a word or two, a column of its own gives it a sixth of the width to wrap in and takes that
 * width from the names the rows are read by. Those cells stand under the name of their row instead, as its notes, in
 * the order the server put the columns in, each with the column's own name, and nothing of them is dropped.
 */
const AS_A_SENTENCE = 48;
/** A column the server does call a main one has to be a reading, not a sentence, before it leaves the grid. */
const AS_A_READING = 120;
const asNotes = computed(() => {
    if (grid.value.columns.length < 4) return [];
    const moved = grid.value.columns.slice(1).filter((column) => {
        if (column.type !== 'words' || column.key === sorted.value.key) return false;
        const written = props.block.rows.map((row) => textOf(column, row.cells[column.key] ?? null) ?? '');
        const letters = written.length === 0 ? 0 : written.reduce((sum, one) => sum + one.length, 0) / written.length;

        return letters > (column.is_main ? AS_A_READING : AS_A_SENTENCE);
    });

    // A table whose every column but the name would leave is a list of readings and keeps its last column.
    return moved.length >= grid.value.columns.length - 1 ? moved.slice(0, -1) : moved;
});
const notesOf = (row) => asNotes.value
    .map((column) => (isQuiet(column.key, row[column.key]) ? null : textOf(column, row[column.key] ?? null)))
    .filter(Boolean).map((one) => isolateFigures(one));

const columns = computed(() => grid.value.columns.filter((column) => !asNotes.value.includes(column)).map((column, at) => ({
    key: column.key, label: sentenceOf(column.title, locale.value), type: column.type, numeric: column.type === 'figure', sentence: column.type === 'figure', align: column.type === 'figure' ? 'end' : 'start',
    nowrap: ['day', 'moment'].includes(column.type), sortable: question !== null && column.sort !== null, primary: at === 0,
    defaultDirection: FROM_THE_TOP.includes(column.type) ? 'desc' : 'asc',
})));
const rows = computed(() => props.block.rows.map((row) => ({ ...row.cells, ' key': row.key, ' link': row.link, ' tone': row.tone })));
const totals = computed(() => (Object.keys(props.block.sums ?? {}).length > 0 ? props.block.sums : null));
const meta = computed(() => ({ page: props.block.page, last_page: props.block.pages, per_page: question?.asked.value.size ?? 25, total: props.block.all }));
const figures = computed(() => props.block.columns.filter(({ type }) => type === 'figure').flatMap(({ key }) => props.block.rows.map(({ cells }) => ({ label: nameOf(cells), metric: cells[key] })))
    .filter(({ metric }) => metric));
/** A row is called by its first cell. */
const nameOf = (cells) => {
    const first = cells[props.block.columns[0].key];

    return sentenceOf(first?.said ?? first, locale.value) ?? t('enterprise.ground.unnamed');
};
</script>

<template>
  <div class="rows">
    <DataTable :columns="columns" :rows="rows" row-key=" key" framed :row-to="(row) => row[' link']" :sort="sorted.key" :direction="sorted.direction" :totals="totals" :totals-label="t('enterprise.ground.sum')" :empty-text="t('enterprise.ground.pastTheEnd')" @sort="sortBy">
      <template v-for="(column, at) in columns" :key="column.key" #[`cell-${column.key}`]="{ row, value, isTotal }">
        <ToneMark v-if="at === 0 && row[' tone']" :tone="row[' tone']" class="rows__tone" />
        <!--
            Where the cell says no more than what the line under the table says of its column, it is not printed again.
            It is still read out, so that whoever hears the page hears every row whole and never an empty cell.
        -->
        <span v-if="!isTotal && isQuiet(column.key, value)" class="rows__asUsual">{{ isolateFigures(textOf(column, value)) }}</span>
        <ViewFigure v-else-if="column.type === 'figure' && value" :metric="value" />
        <StatusChip v-else-if="column.type === 'state' && value" :tone="chipOf(value.tone)" :label="sentenceOf(value.said, locale)" />
        <span v-else-if="column.type === 'day' && value" class="figures">{{ formatDate(value, locale) }}</span>
        <span v-else-if="column.type === 'moment' && value" class="figures">{{ formatDateTime(value, locale) }}</span>
        <bdi v-else-if="value !== null && value !== undefined">{{ isolateFigures(sentenceOf(value, locale) ?? String(value)) }}</bdi>
        <span v-else-if="!isTotal" class="rows__none">{{ t('enterprise.ground.notKnown') }}</span>
        <NoteLine v-if="at === 0 && !isTotal && notesOf(row).length > 0" class="rows__notes" :notes="notesOf(row)" />
      </template>
    </DataTable>
    <NoteLine v-if="forAll.length > 0" class="rows__forAll" :notes="forAll" />
    <WhyMissing :figures="figures" />
    <TablePager v-if="question && (block.pages > 1 || block.page > 1)" :meta="meta" @page="goTo" @per-page="question.narrow({ size: $event, page: null })" />
    <p v-else-if="block.pages > 1" class="rows__none">{{ t('enterprise.ground.firstOnly') }} {{ isolateFigures(t('table.total', { n: formatNumber(block.all, { locale }) })) }}</p>
  </div>
</template>

<style scoped>
.rows { display: grid; grid-template-columns: minmax(0, 1fr); gap: var(--space-2); }
/* What a row is about is read first, and is not the column that gives way. */
@media (min-width: 641px) { .rows :deep(td:first-child) { min-width: 9.5rem; } }
.rows__tone { margin-inline-end: var(--space-2); vertical-align: middle; }
.rows__none { margin: 0; font-size: var(--type-1); color: var(--text-muted); }
.rows__forAll { color: var(--text-muted); }
/*
 * A reading under a name is one line long and never widens the table: a cell that does not wrap makes the grid as wide
 * as its longest sentence, which pushed a glossary of 25 readings sideways out of its own sheet.
 */
.rows__notes { max-inline-size: 64ch; margin-block-start: var(--space-1); font-size: var(--type-0); color: var(--text-muted); }
/* A name and its notes want the room a sentence was taking in a column of its own. */
@media (min-width: 641px) { .rows:has(.rows__notes) :deep(td:first-child) { min-width: 22rem; } }
/* Where the reading is all the row has beside its name, it has the width the columns were taking. */
.rows:has(.rows__notes) :deep(tr > td:first-child:last-child) .rows__notes { max-inline-size: 110ch; }
/* Said under the table, so here it is for the ear alone. */
@media (min-width: 641px) { .rows__asUsual { position: absolute; overflow: hidden; width: 1px; height: 1px; clip-path: inset(50%); } }
/* On a phone the name of the column stands beside it, and a name is never without what it says. */
@media (max-width: 640px) { .rows__asUsual { color: var(--text-2); } }
</style>
