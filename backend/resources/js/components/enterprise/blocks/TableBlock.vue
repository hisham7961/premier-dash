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
import OpenableName from '../../OpenableName.vue';
import RowFacts from './RowFacts.vue';
import RowsAndReading from './RowsAndReading.vue';
import StatusChip from '../../StatusChip.vue';
import TablePager from '../../TablePager.vue';
import ToneMark from '../ToneMark.vue';
import UiSelect from '../../UiSelect.vue';
import ViewFigure from '../ViewFigure.vue';
import WhyMissing from '../WhyMissing.vue';
import { isolateFigures } from '../../figureText.js';
import { runs } from '../../../lib/bilingual.js';
import { countryName } from '../../../lib/countries.js';
import { formatDate, formatDateTime, formatList, formatNumber } from '../../../lib/format.js';
import { chipOf } from '../../../lib/enterprise/tones.js';
import { areAllEstimates, isAlike } from '../../../lib/enterprise/composition.js';
import { NAMES_ON_A_PHONE, READ_ONE_BY_ONE, hueOfFigure } from '../../../lib/enterprise/matters.js';
import { inView } from '../../../lib/share.js';
import { isAvailable, isRange } from '../../../lib/metric.js';
import { placeOf, written } from '../../../lib/enterprise/figures.js';
import { isUsual, sameForAll } from '../../../lib/sameForAll.js';
import { sentenceOf } from '../../../lib/strategy/words.js';
import { useI18n } from '../../../i18n/index.js';
import { useNarrow } from '../../../composables/useNarrow.js';

const props = defineProps({ block: { type: Object, required: true } });
const { t, tn, locale } = useI18n();
/** The page around it: what is asked now, and the way to ask otherwise. A table on a dashboard has none. */
const question = inject('enterprise.question', null);
/** The view it is a part of, and whether there is room for a list and a reading beside it. */
const view = inject('enterprise.view', null);
const sorts = inject('enterprise.sorts', null);
/** A column orders the rows where the server says so of the column and of the view; where the view's orders are not known the column is taken at its word. */
const ordersBy = (column) => question !== null && column.sort !== null && (sorts?.value == null || sorts.value.includes(column.sort));
const [isTight, isPhone] = [inject('enterprise.tight', null), useNarrow()];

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

const COUNTRIES = /^[A-Z]{2}(?:, [A-Z]{2})*$/;
const PLACES = /columns\.(?:country|where)$/;
/** What a cell says, written out: a sentence in the reader's language, a day, a state's word. */
function textOf(column, value) {
    if (value === null || value === undefined) return null;
    if (column.type === 'state') return sentenceOf(value.said, locale.value);
    if (column.type === 'day') return formatDate(value, locale.value);
    if (column.type === 'moment') return formatDateTime(value, locale.value);
    // A country that came as its code is called by its name.
    if (typeof value === 'string' && COUNTRIES.test(value) && PLACES.test(column.title?.key ?? '')) return formatList(value.split(', ').map((code) => countryName(code, locale.value)), locale.value);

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
/** A column nobody knows a single value of says so once, by its name, and leaves the width to what is known. */
const isMissing = (value) => value === null || value === undefined || (typeof value === 'object' && 'state' in value && !isAvailable(value) && !isRange(value));
const unknown = computed(() => (props.block.rows.length < 2 ? [] : grid.value.columns.slice(1).filter(({ key }) => key !== sorted.value.key && props.block.rows.every(({ cells }) => isMissing(cells[key])) && !props.block.sums?.[key])));
const forAll = computed(() => [
    ...grid.value.forAll.map((one) => isolateFigures(one)),
    ...(nothings.value.length > 0 ? [isolateFigures(t('enterprise.ground.noneOf', { names: formatList(nothings.value.map(({ cells }) => nameOf(cells)), locale.value) }))] : []),
    ...(silent.value.length > 0 ? [isolateFigures(silentSays.value ? t('enterprise.ground.theySay', { names: formatList(silent.value.map(({ cells }) => nameOf(cells)), locale.value), says: silentSays.value }) : t('enterprise.ground.notKnownOf', { names: formatList(silent.value.map(({ cells }) => nameOf(cells)), locale.value) }))] : []),
    ...(unknown.value.length > 0 ? [isolateFigures(t('enterprise.ground.unknownHere', { names: formatList(unknown.value.map(({ title }) => sentenceOf(title, locale.value)), locale.value) }))] : []),
    ...(blank.value.length > 0 ? [isolateFigures(t('enterprise.ground.notKnownOf', { names: formatList(blank.value.map(({ title }) => sentenceOf(title, locale.value)), locale.value) }))] : []),
    ...(estimates.value.length > 0 ? [isolateFigures(t('enterprise.ground.estimatedHere', { names: formatList(estimates.value.map(({ title }) => sentenceOf(title, locale.value)), locale.value) }))] : []),
]);
/** A cell that says no more than the usual value of its column is not printed again; it is still there to be heard. */
const isQuiet = (key, value) => isUsual(value, grid.value.usual[key]);

/**
 * A sentence is not a column. Where the server did not mark a column as one of the main ones and its cells are whole
 * sentences rather than a word or two, a column of its own gives it a sixth of the width to wrap in and takes that
 * width from the names the rows are read by. Those cells stand under the name of their row instead, as its notes, in
 * the order the server put the columns in, each with the column's own name, and nothing of them is dropped.
 */
const AS_A_SENTENCE = 48;
/** Among more than eight columns half a line of words has room for one word to a line and makes every row four lines tall. */
const AS_A_LINE = 24;
/** A column the server does call a main one has to be a reading, not a sentence, before it leaves the grid. */
const AS_A_READING = 120;
const lettersOf = (column) => props.block.rows.map((row) => (textOf(column, row.cells[column.key] ?? null) ?? '').length);
/** Words nearly every row shares: the rows where they differ say so under their name, and the column, empty but for them, is not there. */
const asExceptions = computed(() => grid.value.columns.slice(1).filter((column) => column.type === 'words' && !column.is_main && grid.value.usual[column.key] !== undefined && !ordersBy(column)));
/** What has more letters than one line of a phone holds: there it stands in the opened row, and not cut off under the name. A state has its sign beside the word. */
const [A_LINE, A_CHIP] = [28, 16];
/** Names of more than a line, beside columns enough to press them: the name keeps the width of a line, and the table runs sideways before a name stands in six. */
const hasLongNames = computed(() => props.block.columns.length > 4 && Math.max(0, ...lettersOf(props.block.columns[0])) > A_LINE);
const asNotes = computed(() => {
    if (grid.value.columns.length < 4) return [];
    const isCrowded = grid.value.columns.length > 8;
    const moved = grid.value.columns.slice(1).filter((column) => {
        if (column.type !== 'words' || column.key === sorted.value.key) return false;
        const written = lettersOf(column);
        const letters = written.length === 0 ? 0 : written.reduce((sum, one) => sum + one, 0) / written.length;

        return letters > (column.is_main ? AS_A_READING : isCrowded ? AS_A_LINE : AS_A_SENTENCE);
    });

    // A table whose every column but the name would leave is a list of readings and keeps its last column.
    return moved.length >= grid.value.columns.length - 1 ? moved.slice(0, -1) : moved;
});
const notesOf = (row) => [...new Set([...asExceptions.value, ...asNotes.value])]
    .map((column) => [column, isQuiet(column.key, row[column.key]) ? null : textOf(column, row[column.key] ?? null)])
    .filter(([, said]) => said).map(([column, said]) => isolateFigures(`${sentenceOf(column.title, locale.value)}: ${said}`));

/** The first figure the server calls a main one has a bar under it, on one scale and in one currency. */
const measured = computed(() => {
    // Its picture stands over it already.
    if (props.block.isDrawn) return null;
    const column = grid.value.columns.find(({ key, type, is_main: isMain }) => type === 'figure' && isMain && !unknown.value.some((one) => one.key === key));
    if (!column || props.block.rows.length < 3) return null;
    const first = props.block.rows.map(({ cells }) => cells[column.key]).find((metric) => placeOf(metric) !== null);
    const lengths = new Set(props.block.rows.map(({ cells }) => placeOf(cells[column.key])).filter((value) => value !== null));
    // Where all are as long as each other a bar says nothing.
    if (!first || lengths.size < 2 || props.block.rows.some(({ cells }) => placeOf(cells[column.key]) !== null && !isAlike(cells[column.key], first))) return null;

    return { key: column.key, hue: hueOfFigure(column.key), share: inView(rows.value, (row) => placeOf(row[column.key])) };
});
/** A column whose every figure is an estimate says it under the table and not at each of them. */
const estimates = computed(() => props.block.columns.filter(({ key, type }) => type === 'figure' && areAllEstimates(props.block.rows.map(({ cells }) => cells[key]))));
const isEstimated = (key) => estimates.value.some((one) => one.key === key);
const columns = computed(() => grid.value.columns.filter((column) => !asNotes.value.includes(column) && !asExceptions.value.includes(column) && !unknown.value.includes(column)).map((column, at) => ({
    ...(measured.value?.key === column.key ? { share: measured.value.share, hue: measured.value.hue } : {}),
    key: column.key, title: column.title, label: sentenceOf(column.title, locale.value), type: column.type, numeric: column.type === 'figure', sentence: column.type === 'figure', align: column.type === 'figure' ? 'end' : 'start',
    prose: at > 0 && column.type === 'words' && Math.max(0, ...lettersOf(column)) > A_LINE, nowrap: ['day', 'moment'].includes(column.type), sortable: ordersBy(column), primary: at === 0,
    defaultDirection: FROM_THE_TOP.includes(column.type) ? 'desc' : 'asc',
})));
/** Rows of which nothing is known but that there is none of them are named once under the table, two and more of them, where all rows are here. */
const isNothing = ({ cells, link, tone }) => !link && !tone && props.block.columns.slice(1).every(({ key }) => isMissing(cells[key]) || placeOf(cells[key]) === 0) && props.block.columns.slice(1).some(({ key }) => placeOf(cells[key]) === 0);
const nothings = computed(() => {
    const none = (props.block.pages ?? 1) > 1 || sorted.value.key ? [] : props.block.rows.filter(isNothing);

    return none.length > 1 && none.length < props.block.rows.length ? none : [];
});
/** Rows of which nobody knows a figure and that all say the same instead are named once with it, and leave no line of dashes each. */
const silent = computed(() => {
    if ((props.block.pages ?? 1) > 1 || sorted.value.key || question?.asked.value.search) return [];
    const others = props.block.columns.slice(1);
    const saidOf = ({ cells, link, tone }) => (link || tone || !others.some(({ key, type }) => type === 'figure' && key in cells) || others.some(({ key, type }) => type !== 'words' && !isMissing(cells[key]) ) ? null : JSON.stringify(others.map((column) => textOf(column, cells[column.key]))));
    const seen = props.block.rows.map(saidOf);
    const first = seen.find((one) => one !== null);
    const all = props.block.rows.filter((_, at) => first !== undefined && seen[at] === first);

    return all.length > 1 && all.length < props.block.rows.length ? all : [];
});
const silentSays = computed(() => (silent.value.length === 0 ? null : props.block.columns.slice(1).map((column) => textOf(column, silent.value[0].cells[column.key])).filter(Boolean).join(t('enterprise.ground.apart'))));
const rows = computed(() => props.block.rows.filter((row) => !nothings.value.includes(row) && !silent.value.includes(row)).map((row) => ({ ...row.cells, ' key': row.key, ' link': row.link, ' tone': row.tone })));
const totals = computed(() => (Object.keys(props.block.sums ?? {}).length > 0 ? props.block.sums : null));
const meta = computed(() => ({ page: props.block.page, last_page: props.block.pages, per_page: question?.asked.value.size ?? 25, total: props.block.all }));
const figures = computed(() => props.block.columns.filter(({ type }) => type === 'figure').flatMap(({ key }) => props.block.rows.map(({ cells }) => ({ label: nameOf(cells), metric: cells[key] }))).filter(({ metric }) => metric));
/** A single row is read as what it says. What the opening told by the same name and with the same figure is not told again. */
const isOne = computed(() => props.block.rows.length === 1 && (props.block.pages ?? 1) <= 1 && props.block.columns.length > 2 && totals.value === null);
const toldAbove = inject('enterprise.above', null);
const ofOne = computed(() => (isOne.value ? props.block.columns.slice(1).filter(({ key, type }) => {
    const cell = props.block.rows[0].cells[key];
    if (cell === null || cell === undefined) return false;

    return !(type === 'figure' && toldAbove?.value.some((tile) => tile.key === key && isAvailable(cell) && tile.value?.value === cell.value));
}).map((column) => ({ ...column, label: sentenceOf(column.title, locale.value), isLong: ['words', 'state'].includes(column.type) && (textOf(column, props.block.rows[0].cells[column.key]) ?? '').length > (column.type === 'state' ? A_CHIP : A_LINE) })) : []));
/** What the server has no word for of the one row is named under it: a place that is left out would say that there is nothing to know. */
const blank = computed(() => (isOne.value && !isWorked.value ? props.block.columns.slice(1).filter(({ key }) => props.block.rows[0].cells[key] === null) : []));
/** Rows that are worked through one by one are read beside their list, where there is room for both; names with a long reading each open in its place on a phone. */
const isWorked = computed(() => view !== null && (isTight?.value === false ? READ_ONE_BY_ONE : isPhone.value ? NAMES_ON_A_PHONE : []).includes(`${view}/${props.block.key}`));
const orders = computed(() => props.block.columns.filter(ordersBy).flatMap((column) => {
    const [title, isTop] = [sentenceOf(column.title, locale.value), FROM_THE_TOP.includes(column.type)];
    if (column.type === 'words') return [{ value: column.sort, label: t('enterprise.ground.orderFrom', { column: title }) }, { value: `-${column.sort}`, label: t('enterprise.ground.orderBack', { column: title }) }];

    return [{ value: isTop ? column.sort : `-${column.sort}`, label: t('enterprise.ground.orderDown', { column: title }) }, { value: isTop ? `-${column.sort}` : column.sort, label: t('enterprise.ground.orderUp', { column: title }) }];
}));
/** Nothing but names, or names to choose from with one figure each: they stand beside each other, and not one to a line across the whole window. */
const isNames = computed(() => asNotes.value.length === 0 && props.block.rows.length > 5 && totals.value === null
    && (columns.value.length === 1 || (columns.value.length === 2 && columns.value[1].type === 'figure' && measured.value === null && props.block.rows.every(({ link }) => link))));
/** Numbers and names of one word have room for two beside each other on a phone. */
const areShort = computed(() => isNames.value && Math.max(...lettersOf(props.block.columns[0])) <= 12);
/** What every name here has alike is said once over them, and not once beside each. */
const besideNames = computed(() => (isNames.value && columns.value[1] ? new Set(rows.value.map((row) => written(row[columns.value[1].key], { t, tn, locale: locale.value }))) : new Set()));
/** In how many systems a thing is known is no figure about it: said once in words. */
const allNames = computed(() => (/\.origins$/.test(props.block.columns.find(({ key }) => key === columns.value[1]?.key)?.title.key ?? '') && placeOf(rows.value[0]?.[columns.value[1].key]) !== null
    ? tn('enterprise.ground.eachKnownIn', placeOf(rows.value[0][columns.value[1].key]), { n: [...besideNames.value][0] })
    : t('enterprise.ground.everyRow', { label: columns.value[1].label, value: [...besideNames.value][0] })));
const isNought = (column, value) => column.type === 'figure' && placeOf(value) === 0;
/** A row is called by its first cell. */
const nameOf = (cells) => {
    const first = cells[props.block.columns[0].key];

    return (first?.said ? sentenceOf(first.said, locale.value) : textOf(props.block.columns[0], first)) ?? t('enterprise.ground.unnamed');
};
</script>

<template>
  <div class="rows" :class="{ 'rows--longNames': hasLongNames, 'rows--noted': asNotes.length > 0 }">
    <RowsAndReading v-if="isWorked" :columns="grid.columns" :rows="block.rows" :label="sentenceOf(block.title, locale)" :text-of="textOf" :is-missing="isMissing" :sorted="question?.asked.value.sort ?? null" :orders="orders" @order="question.narrow({ sort: $event || null, page: null })" />
    <RowFacts v-else-if="isOne" :name="isolateFigures(textOf(block.columns[0], block.rows[0].cells[block.columns[0].key]) ?? t('enterprise.ground.unnamed'))" :link="block.rows[0].link" :columns="ofOne">
      <template #cell="{ column }">
        <span v-if="column.type === 'figure' && isMissing(block.rows[0].cells[column.key])" class="rows__none">{{ t('metric.unavailable') }}</span>
        <ViewFigure v-else-if="column.type === 'figure'" :metric="block.rows[0].cells[column.key]" />
        <StatusChip v-else-if="column.type === 'state'" :tone="chipOf(block.rows[0].cells[column.key].tone)" :label="textOf(column, block.rows[0].cells[column.key])" />
        <bdi v-else :dir="runs(textOf(column, block.rows[0].cells[column.key]), locale)">{{ isolateFigures(textOf(column, block.rows[0].cells[column.key])) }}</bdi>
      </template>
    </RowFacts>
    <template v-else-if="isNames">
      <div v-if="orders.length > 1 || columns[1]" class="rows__over">
        <UiSelect v-if="orders.length > 1" class="rows__order" :model-value="question.asked.value.sort ?? null" :options="orders" :placeholder="t('enterprise.ground.order')" :aria-label="t('enterprise.ground.order')" @update:model-value="question.narrow({ sort: $event || null, page: null })" />
        <span v-if="columns[1]" :aria-hidden="besideNames.size === 1 ? null : 'true'">{{ besideNames.size === 1 ? isolateFigures(allNames) : columns[1].label }}</span>
      </div>
      <ul class="rows__names" :class="{ 'rows__names--short': areShort }"><li v-for="row in rows" :key="row[' key']"><OpenableName :to="row[' link']"><bdi :dir="runs(textOf(columns[0], row[columns[0].key]), locale)">{{ isolateFigures(textOf(columns[0], row[columns[0].key]) ?? t('enterprise.ground.unnamed')) }}</bdi></OpenableName><span v-if="columns[1] && besideNames.size !== 1 && row[columns[1].key]" class="rows__beside"><span class="sr-only">{{ columns[1].label }}</span>{{ ' ' }}<ViewFigure :metric="row[columns[1].key]" /></span></li></ul>
    </template>
    <template v-else>
      <!-- On a phone a row is its name and one figure, and the heads of the other columns are not there to press: the order is chosen over the rows. -->
      <div v-if="orders.length > 2" class="rows__over rows__over--folded">
        <UiSelect class="rows__order" :model-value="question.asked.value.sort ?? null" :options="orders" :placeholder="t('enterprise.ground.order')" :aria-label="t('enterprise.ground.order')" @update:model-value="question.narrow({ sort: $event || null, page: null })" />
      </div>
    <DataTable :columns="columns" :rows="rows" row-key=" key" :row-to="(row) => row[' link']" :sort="sorted.key" :direction="sorted.direction" :totals="totals" :totals-label="t('enterprise.ground.sum')" :empty-text="t('enterprise.ground.pastTheEnd')" @sort="sortBy">
      <template v-for="(column, at) in columns" :key="column.key" #[`cell-${column.key}`]="{ row, value, isTotal }">
        <ToneMark v-if="at === 0 && row[' tone']" :tone="row[' tone']" class="rows__tone" />
        <!--
            Where the cell says no more than what the line under the table says of its column, it is not printed again.
            It is still read out, so that whoever hears the page hears every row whole and never an empty cell.
        -->
        <span v-if="!isTotal && isQuiet(column.key, value)" class="rows__asUsual">{{ isolateFigures(textOf(column, value)) }}</span>
        <span v-else-if="column.type === 'figure' && value && isMissing(value)" class="rows__none"><span aria-hidden="true">–</span><span class="sr-only">{{ t('metric.unavailable') }}</span></span>
        <ViewFigure v-else-if="column.type === 'figure' && value" :metric="value" :class="{ 'says-once': !isTotal && isEstimated(column.key), 'rows__nought': !isTotal && isNought(column, value) }" />
        <StatusChip v-else-if="column.type === 'state' && value" :tone="chipOf(value.tone)" :label="sentenceOf(value.said, locale)" />
        <span v-else-if="column.type === 'day' && value" class="figures">{{ formatDate(value, locale) }}</span>
        <span v-else-if="column.type === 'moment' && value" class="figures">{{ formatDateTime(value, locale) }}</span>
        <bdi v-else-if="value !== null && value !== undefined" :dir="runs(textOf(column, value), locale)">{{ isolateFigures(textOf(column, value) ?? String(value)) }}</bdi>
        <span v-else-if="!isTotal" class="rows__none"><span aria-hidden="true">–</span><span class="sr-only">{{ t('enterprise.ground.notKnown') }}</span></span>
        <NoteLine v-if="at === 0 && !isTotal && notesOf(row).length > 0" class="rows__notes" :notes="notesOf(row)" />
      </template>
    </DataTable>
    </template>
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
.rows__none { margin: 0; font-size: var(--type-1); color: var(--text-3); }
.rows__nought { color: var(--text-3); }
.rows__names { display: grid; grid-template-columns: repeat(auto-fill, minmax(min(100%, 260px), 1fr)); gap: var(--space-1); margin: 0; padding: 0; list-style: none; }
@media (max-width: 640px) { .rows__names--short { grid-template-columns: repeat(auto-fill, minmax(min(100%, 130px), 1fr)); } }
.rows__over { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: var(--space-2) var(--space-4); color: var(--text-3); font-size: var(--type-1); }
.rows__order { flex: 0 1 260px; }
.rows__over--folded { display: none; }
@media (max-width: 640px) { .rows:has(.table--folded) > .rows__over--folded { display: flex; } .rows__over--folded .rows__order { flex: 1 1 auto; } }
.rows__beside { color: var(--text-2); font-weight: var(--weight-lead); }
.rows__names li { display: flex; align-items: center; justify-content: space-between; gap: var(--space-3); min-block-size: 48px; padding: var(--space-2) var(--space-4); border-radius: var(--corner-inner); background: var(--up); font-size: var(--type-1); line-height: var(--leading-head); }
.rows__forAll { color: var(--text-3); }
/*
 * A reading under a name is one line long and never widens the table: a cell that does not wrap makes the grid as wide
 * as its longest sentence, which pushed a glossary of 25 readings sideways out of its own sheet.
 */
/* Facts that are no sentences follow each other with a point between them, so that the name of the next is not read into the last. */
.rows__notes:not(.note--open) :deep(.note__lines p + p:not(.note__goesOn))::before { content: '·'; margin-inline-end: var(--space-1); }
.rows__notes { max-inline-size: 64ch; margin-block-start: var(--space-1); font-size: var(--type-0); color: var(--text-3); }
/* A name and its notes want the room a sentence was taking in a column of its own. */
@media (min-width: 641px) { .rows--noted :deep(td:first-child) { min-width: 22rem; } }
/* Where the reading is all the row has beside its name, it has the width the columns were taking. */
.rows:has(.rows__notes) :deep(tr > td:first-child:last-child) .rows__notes { max-inline-size: 110ch; }
@media (min-width: 641px) { .rows--longNames :deep(td:first-child) { min-width: 18rem; } }
/* Said under the table, so here it is for the ear alone. */
@media (min-width: 641px) { .rows__asUsual { position: absolute; overflow: hidden; width: 1px; height: 1px; clip-path: inset(50%); } }
/* Such words lie where their cell lies: in a table that runs sideways they run with it and do not widen the page. */
.rows :deep(.table-wrap) { position: relative; }
/* On a phone the name of the column stands beside it, and a name is never without what it says. */
@media (max-width: 640px) { .rows__asUsual { color: var(--text-2); } }
</style>
