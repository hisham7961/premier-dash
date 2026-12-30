<script setup>
/*
 * The one table in the app.
 *
 * Sorting is server-side by design: the browser holds one page, so sorting what it holds
 * would reorder 25 rows out of 1,179 and look like a bug. A click on a sortable header
 * emits the field and lets the page re-query.
 *
 * Columns are declared by the page as
 *   { key, label, sortable, align, width, mono, numeric, sentence, prose, under, pick, nothing, share, hue }
 *
 * `numeric` says a column holds figures: it right-aligns, stops the cell wrapping, and
 * gives it lining digits through `.num`. `.num` also forces the run left to right, which is
 * right for a bare figure and wrong for a sentence with one in it — /finance's "average days
 * late" column renders "3 days late" through `delayText()`, and under `.num` an Arabic
 * reader got the words in the wrong order with the figure at the wrong end. A numeric column
 * whose cells are sentences declares `sentence: true` and takes the digits without the
 * direction.
 *
 * `under` is a column of remarks: it stands as a line under its row with its name over it, so that the figures keep the width. On a phone it is
 * one of the lines of the opened row, like any other.
 *
 * `pick` is the column of boxes that choose rows: on a phone the box stands in the corner of the card.
 * `figure` names the one that stands beside the name on a phone: the day a duty is due on, what a line comes to. `beside` names the one under it:
 * how many of them.
 * `nothing` says of a row that the column does not apply to it or was left empty, `(row) => boolean`:
 * its card on a phone leaves the line out. What is not known is not nothing, and stays.
 *
 * `share` draws a bar under a figure, `(row) => 0…1`, or null where there is nothing to measure; `hue` is its colour. The page measures it
 * on the rows in view and in one currency only: `inView(rows, (row) => …)` of `lib/share.js`.
 *
 * and the row cell is rendered by a named slot `cell-<key>` when the page needs more than
 * plain text.
 */
import { computed, inject, onBeforeUnmount, onMounted, reactive, ref, unref, useSlots, watch } from 'vue';
import { useCloseRows } from '../composables/useCloseRows.js';
import { rememberList } from '../composables/useTurns.js';
import { useNarrow } from '../composables/useNarrow.js';
import { useNarrowing } from '../composables/useNarrowing.js';
import { useOpenable } from '../composables/useOpenable.js';
import { useI18n } from '../i18n/index.js';
import MoreRows from './MoreRows.vue';
import Share from './records/Share.vue';
import StateBlock from './StateBlock.vue';
import { useFirstFew } from '../composables/useFirstFew.js';
import UiButton from './UiButton.vue';
import UiIcon from './UiIcon.vue';

const props = defineProps({
    columns: { type: Array, required: true },
    rows: { type: Array, default: () => [] },
    rowKey: { type: String, default: 'id' },
    sort: { type: String, default: null },
    direction: { type: String, default: 'desc' },
    loading: { type: Boolean, default: false },
    /*
     * Which refusal, not whether there was one.
     *
     * `useResource` already tells three states apart — `forbidden` for a 403, `offline` for a
     * request that never reached the server, `error` for everything else — and this component
     * funnelled all three through `error: Boolean` and rendered the most generic of them. A
     * reader whose connection dropped on a list screen was told the system had gone wrong and
     * offered a Try again that could not work; a reader arriving at a screen their role does
     * not cover was told to report a bug rather than to ask for a permission. /finance,
     * /sales and /admin/thresholds already passed the state through to `StateBlock` on their
     * own panels, so the right behaviour was visible one component away the whole time.
     */
    state: { type: String, default: null }, // ready | loading | empty | error | forbidden | offline
    /**
     * @deprecated Pass `state`. Kept for one release so a caller outside this repository does
     *   not break; it renders the generic error, which is what it always did.
     */
    error: { type: Boolean, default: false },
    emptyText: { type: String, default: null },
    rowTo: { type: Function, default: null },
    /*
     * An optional summary row rendered in a `tfoot`. It belongs inside the table rather than
     * above it: a total that is not in the same column as the figures it totals has to be
     * read twice. Cells come from the same `cell-<key>` slots as the body, so a page does not
     * format a figure twice; `totalsLabel` names the row in the first column.
     */
    totals: { type: Object, default: null },
    totalsLabel: { type: String, default: null },
    /** Which rows add others up, where a report puts its totals among its rows: `(row) => boolean`. */
    addsUp: { type: Function, default: null },
    /** How many rows are in view until somebody asks for the others. What decides is to be among the first. */
    most: { type: Number, default: null },
    /** In a frame of its own, where nothing round it has drawn one. On a phone each card has its own. */
    framed: { type: Boolean, default: false },
    /** Few columns that need no heading on a phone, a number, a day, a state and an amount: two lines there, and nothing to open. */
    short: { type: Boolean, default: false },
});
const emit = defineEmits(['sort', 'retry']);
const drawnBy = useSlots();
/** What stands round a cell that has no bar: nothing. */
const Plain = (_, { slots }) => slots.default?.();

const { t } = useI18n();
/** What a screen reader calls the table by: the heading of its section, or else the page. */
const named = inject('table.named', null);
const opens = useOpenable();
/** Where a row leads its reader, or null: a record whose page is not theirs is a line of text. */
const leads = (row) => (props.rowTo ? opens(props.rowTo(row)) : null);
const { shown, isLong, all, toggle } = useFirstFew(() => props.rows, () => props.most);

const { isClose } = useCloseRows();

/** The records these rows lead to are each other's neighbours, for whoever opens one of them. */
watch(() => props.rows.map(leads), (addresses) => rememberList(addresses.filter((to) => typeof to === 'string').map((to) => to.split('?')[0].split('/').pop())), { immediate: true });

/*
 * A table that fits its place is not a window within the page: its head then stays at the top of the page while the rows run under it.
 * One that is wider runs sideways in its own place, and there the column that names the row stays.
 */
const wrap = ref(null);
const runs = ref(false);
let watching = null;
onMounted(() => {
    if (typeof ResizeObserver === 'undefined' || !wrap.value) return;
    watching = new ResizeObserver(() => {
        const table = wrap.value?.querySelector('table');
        runs.value = Boolean(table) && table.scrollWidth > wrap.value.clientWidth + 1;
    });
    watching.observe(wrap.value);
});
onBeforeUnmount(() => watching?.disconnect());

/** A row that opens at a press opens by a key as well. Where a cell holds a link of its own, that link is the way in. */
function withinReach(row) {
    if (row?.dataset?.leads && !row.querySelector('a, button:not(.td__open), input')) row.setAttribute('tabindex', '0');
}

/*
 * On a phone a row is two lines and opens. In the first stand its name and its figure, in the second whose or when it is
 * and how it stands; the rest comes one under another, each with its heading, for the row that is opened. The page may say
 * which column is the name with `primary: true`; otherwise it is the first that holds a name rather than a reference or a
 * figure. The figure is the one the rows are sorted by, or else the first. Four columns and fewer need no opening.
 */
const primaryKey = computed(() => {
    const declared = props.columns.find((column) => column.primary);
    const named = props.columns.find((column) => !column.mono && !column.numeric);
    return (declared ?? named ?? props.columns[0])?.key ?? null;
});

const isSmall = useNarrow('row');
const across = computed(() => props.columns.filter((column) => isSmall.value || !column.under));
const beneath = computed(() => (isSmall.value ? [] : props.columns.filter(({ under }) => under)));
const tells = (row, key) => ![null, undefined, ''].includes(row[key]);
/** The remarks of one row, each over its part of the columns. One that says nothing leaves its room to the others. */
function remarksOf(row) {
    const said = beneath.value.filter(({ key }) => tells(row, key));
    const [each, over] = [Math.max(1, Math.floor(across.value.length / said.length)), across.value.length % said.length];

    return said.map((column, at) => ({ column, span: each + (at < over ? 1 : 0) }));
}
const hasMore = computed(() => props.columns.filter(({ pick }) => !pick).length > 4);
const isFolded = computed(() => isSmall.value && (hasMore.value || props.short));
const places = computed(() => {
    if (!isFolded.value) return {};
    const others = props.columns.filter(({ key, pick }) => key !== primaryKey.value && !pick);
    const figures = others.filter(({ numeric }) => numeric);
    const figure = others.find((column) => column.figure) ?? figures.find(({ key }) => key === props.sort) ?? figures[0];
    const state = others.find((column) => column !== figure && column.beside) ?? others.find((column) => column !== figure && !column.numeric && /state|status/.test(column.key));
    const second = others.find((column) => !column.numeric && !column.prose && column !== state && column !== figure);

    return { [primaryKey.value]: 'name', [figure?.key]: 'figure', [state?.key]: 'state', [second?.key]: 'second' };
});
/** A name the page draws itself, out of several fields or under a key of its own, is a name: only a field the server left empty says nothing. */
const isNamed = (row) => tells(row, primaryKey.value) || (row[primaryKey.value] === undefined && Boolean(drawnBy[`cell-${primaryKey.value}`]));
/** What names a row on a phone. A row that only says there is nothing has no name of its own: it goes by the first word it has, and its remark stands under that. */
function placesOf(row) {
    if (!isFolded.value || isNamed(row) || props.addsUp?.(row)) return places.value;
    const name = props.columns.find(({ key, numeric, under }) => !numeric && !under && tells(row, key));
    const remark = props.columns.find(({ key, under }) => under && tells(row, key));

    return name ? { [name.key]: 'name', [remark?.key]: 'second' } : places.value;
}
const nameOf = (row) => Object.entries(placesOf(row)).find(([, place]) => place === 'name')?.[0] ?? primaryKey.value;
const opened = reactive(new Set());
const turn = (key) => (opened.has(key) ? opened.delete(key) : opened.add(key));

/** What was chosen above keeps the rows away, and can be taken off from here. */
const narrowing = useNarrowing();

function onSort(column) {
    if (!column.sortable) return;
    const nextDirection = props.sort === column.key && props.direction === 'desc' ? 'asc' : 'desc';
    emit('sort', { sort: column.key, direction: props.sort === column.key ? nextDirection : column.defaultDirection ?? 'desc' });
}

/**
 * The refusal to render, or null when there is nothing to refuse.
 *
 * `state` wins where a page passes it; `error` is the old boolean and means the generic one.
 */
const refusal = computed(() => {
    if (['forbidden', 'off', 'offline', 'error'].includes(props.state)) return props.state;

    return props.error ? 'error' : null;
});

function ariaSort(column) {
    if (!column.sortable) return undefined;
    if (props.sort !== column.key) return 'none';
    return props.direction === 'asc' ? 'ascending' : 'descending';
}
</script>

<template>
    <div ref="wrap" class="table-wrap" :class="{ 'table-wrap--framed': framed, 'table-wrap--runs': runs, 'table-wrap--close': isClose }">
        <StateBlock v-if="loading" state="loading" :rows="6" />
        <!-- `:retryable` follows the state: there is nothing to try again for a permission
             the reader has not been granted, and offering it is how a refusal reads as a
             fault. `StateBlock` already withholds the button for `forbidden`; this says so. -->
        <StateBlock v-else-if="refusal" :state="refusal" @retry="$emit('retry')" />
        <slot v-else-if="!rows.length && $slots.nothing" name="nothing" />
        <StateBlock v-else-if="!rows.length" state="empty" :body="emptyText ?? t('table.noResults')" :retryable="false">
            <UiButton v-if="narrowing.isNarrowed.value" size="sm" @click="narrowing.clear()">{{ t('app.letAllIn') }}</UiButton>
        </StateBlock>

        <table v-else class="table" :class="{ 'table--folded': isFolded, 'table--short': isFolded && !hasMore }" v-bind="unref(named)">
            <thead>
                <tr>
                    <th
                        v-for="column in across"
                        :key="column.key"
                        scope="col"
                        :style="column.width ? { width: column.width } : undefined"
                        :class="[
                            `align-${column.align ?? 'start'}`,
                            {
                                'th--sortable': column.sortable,
                                'th--num': column.numeric,
                                'td--prose': column.prose,
                            },
                            places[column.key] ? `th--${places[column.key]}` : null,
                        ]"
                        :aria-sort="ariaSort(column)"
                    >
                        <button v-if="column.sortable" type="button" class="th__button" @click="onSort(column)">
                            {{ column.label }}
                            <span v-if="sort === column.key" aria-hidden="true" class="th__arrow">
                                <UiIcon :name="direction === 'asc' ? 'sortUp' : 'sortDown'" :size="14" />
                            </span>
                        </button>
                        <template v-else-if="column.label">{{ column.label }}</template>
                        <span v-else class="sr-only">{{ t('table.acts') }}</span>
                    </th>
                </tr>
            </thead>
            <tbody>
                <template v-for="row in shown" :key="row[rowKey]">
                <tr
                    :ref="withinReach"
                    :data-leads="leads(row) ? 'yes' : null"
                    :class="{ 'tr--link': leads(row), 'tr--total': addsUp?.(row), 'tr--open': opened.has(row[rowKey]) }"
                    @click="leads(row) ? $router.push(leads(row)) : null"
                    @keydown.enter.self="leads(row) ? $router.push(leads(row)) : null"
                >
                    <td
                        v-for="column in across"
                        :key="column.key"
                        :data-label="column.label"
                        :class="[
                            `align-${column.align ?? 'start'}`,
                            {
                                // A total is called by a word, where the rows over it have a reference.
                                mono: column.mono && !addsUp?.(row),
                                num: column.numeric && !column.sentence,
                                figures: column.numeric && column.sentence,
                                'td--nowrap': column.nowrap || column.numeric,
                                'td--prose': column.prose,
                                'td--primary': column.key === nameOf(row),
                                'td--pick': column.pick,
                                'td--nothing': (addsUp?.(row) && row[column.key] == null) || column.nothing?.(row),
                            },
                            placesOf(row)[column.key] ? `td--${placesOf(row)[column.key]}` : null,
                        ]"
                    >
                        <component :is="column.share && !addsUp?.(row) ? Share : Plain" v-bind="column.share && !addsUp?.(row) ? { of: column.share(row), hue: column.hue ?? 'violet' } : {}"><slot :name="`cell-${column.key}`" :row="row" :value="row[column.key]">
                            <!--
                                A cell with nothing in it is left empty. A dash printed in its place is read as a
                                value — in a column of money as a minus sign — and eighteen of them down one table
                                read as data where there is none. A column where "not known" differs from "does not
                                apply" says so in its own `cell-` slot, in the server's words.
                                bdi, because a cell often holds a name in the other script.
                            -->
                            <bdi v-if="row[column.key] !== null && row[column.key] !== undefined">{{ row[column.key] }}</bdi>
                        </slot></component>
                        <button
                            v-if="isFolded && hasMore && column.key === nameOf(row)"
                            type="button"
                            class="td__open"
                            :aria-expanded="opened.has(row[rowKey]) ? 'true' : 'false'"
                            :aria-label="t('app.openRow')"
                            @click.stop="turn(row[rowKey])"
                        ><UiIcon name="down" :size="18" /></button>
                    </td>
                </tr>
                <tr v-if="beneath.length > 0 && remarksOf(row).length > 0" class="tr--under">
                    <td v-for="{ column, span } in remarksOf(row)" :key="column.key" :colspan="span" :data-label="column.label">
                        <span class="under__name">{{ column.label }}</span>
                        <slot :name="`cell-${column.key}`" :row="row" :value="row[column.key]"><bdi>{{ row[column.key] }}</bdi></slot>
                    </td>
                </tr>
                </template>
            </tbody>
            <tfoot v-if="totals">
                <tr>
                    <td
                        v-for="(column, index) in across"
                        :key="column.key"
                        :data-label="column.label"
                        :class="[
                            `align-${column.align ?? 'start'}`,
                            {
                                mono: column.mono,
                                num: column.numeric && !column.sentence,
                                figures: column.numeric && column.sentence,
                                'td--nowrap': column.nowrap || column.numeric,
                                'td--primary': index === 0 && totalsLabel,
                                'td--nothing': ['', null, undefined].includes(totals[column.key]),
                            },
                        ]"
                    >
                        <template v-if="index === 0 && totalsLabel">{{ totalsLabel }}</template>
                        <slot v-else :name="`cell-${column.key}`" :row="totals" :value="totals[column.key]" :is-total="true">
                            <bdi v-if="totals[column.key] != null">{{ totals[column.key] }}</bdi>
                        </slot>
                    </td>
                </tr>
            </tfoot>
        </table>
        <MoreRows v-if="isLong && !loading && !refusal" :all="all" :count="rows.length" inset @toggle="toggle" />
    </div>
</template>

<style scoped>
/*
 * A panel's table: one ground, no ruling between the rows. Space and alignment hold them apart, and the row under the pointer is a block of
 * its own with the corners of what lies inside a piece. The head is quieter than the rows and stays while they run under it; a total stands
 * under a stronger line. Where the table is wider than its place it runs sideways within it, the naming column stays, and a shade at the
 * edge says that there is more. What stands round a table says how far its text keeps from the edge (`--table-inset`) and on which ground
 * it lies (`--table-ground`).
 */
.table-wrap {
    --inset: var(--table-inset, var(--space-4));
    --ground: var(--table-ground, var(--surface));
    width: 100%;
    overflow-x: clip;
    border-radius: var(--corner-tile);
    background: var(--ground);
}
.table-wrap--runs {
    overflow-x: auto;
    background:
        linear-gradient(to right, var(--ground) 30%, transparent) left / 32px 100% no-repeat local,
        linear-gradient(to left, var(--ground) 30%, transparent) right / 32px 100% no-repeat local,
        radial-gradient(farthest-side at 0 50%, var(--edge-shade), transparent) left / 14px 100% no-repeat scroll,
        radial-gradient(farthest-side at 100% 50%, var(--edge-shade), transparent) right / 14px 100% no-repeat scroll,
        var(--ground);
}
.table-wrap--framed { --inset: var(--space-5); }
/* Inside a piece the ground is the piece's own, and the names stand under its title. */
.tile .table-wrap { --ground: var(--table-ground, var(--tile)); border-radius: 0; }
.tile .table-wrap:not(.table-wrap--runs) { background: none; }
.tile .table-wrap:not(.table-wrap--runs) .table thead th { background: none; }
.table {
    width: 100%;
    border-collapse: separate;
    border-spacing: 0;
    font-size: var(--type-1);
    line-height: var(--leading-head);
}
.table th {
    padding: var(--space-4) var(--space-3) var(--space-3);
    border-block-end: 1px solid var(--line);
    font-size: var(--type-1);
    font-weight: var(--weight-text);
    text-align: start;
    vertical-align: bottom;
    color: var(--text-3);
    /*
     * Headings wrap; figures do not. A heading held on one line is what pushes the last
     * column of a wide report off the card — "Average selling price (KWD)" alone demands
     * about 190px — and a column a reader cannot see reads as a column that is missing.
     * Two lines of heading cost one row of height once; a clipped column costs every row.
     */
    white-space: normal;
    text-wrap: balance;
}
/*
 * A row is held apart from the next by the space around it, not by a line between them. Twenty-five hairlines are the
 * ruled paper of a ledger, and they make a reader work down a wall of rules rather than down one column of figures.
 */
.table td {
    /*
     * Deeper than it is wide: a row of two lines has to read as one thing, so the room above and below it is plainly
     * greater than the room between its own lines, which is what a rule used to do and now nothing has to.
     */
    height: 60px;
    padding: var(--space-2) var(--space-3);
    border-block: 0;
    color: var(--text);
    vertical-align: middle;
}
.table td.td--primary { font-size: var(--type-2); font-weight: var(--weight-name); }
.table-wrap--close .table td { height: 40px; padding-block: var(--space-1); }
.table tfoot td,
.table .tr--total td {
    border-block-start: 1px solid var(--edge);
    border-block-end: 0;
    font-weight: var(--weight-name);
}
/* A date is a unit; breaking "Dec 13, 2026" over three lines doubles the row height. */
.table td.td--nowrap { white-space: nowrap; }
/*
 * A column holding a sentence rather than a value.
 *
 * Auto table layout divides the width by content, so a report with nine columns and two of
 * prose gave each sentence about 90px and wrapped it one word to a line: five findings filled
 * four screens, and the severity beside them was off the top by the time the sentence ended.
 * A floor and a ceiling in `ch` — the reading measure, not a pixel count — turn that back into
 * three or four lines, and the table scrolls sideways in the wrapper that already allows it.
 */
.table .td--prose {
    min-width: 24ch;
    max-width: 46ch;
    white-space: normal;
    text-wrap: pretty;
}
.tr--link { cursor: pointer; }
/* Drawn inside the row: the frame round the table cuts off what stands out of it. */
/* A remark belongs to the row over it: it stands close under it, begins where the row begins and is quieter. */
.table .tr--under > td { padding-block-start: 0; vertical-align: top; color: var(--text-2); font-size: var(--type-1); line-height: var(--leading-body); }
.under__name { display: block; color: var(--text-3); font-size: var(--type-0); }
.tr--link:focus-visible { outline-offset: -2px; }
.table .align-start { text-align: start; }
.table .align-end { text-align: end; }
.table .align-center { text-align: center; }

/*
 * A column of figures and its heading keep to the right in both languages: digits run left to right in both, so that is the
 * side their points stand under each other on (`FigureText` keeps free what a row lacks).
 */
.table th.th--num,
.table td.num,
.table td.figures { text-align: var(--side-of-figures); }
.th__button {
    display: inline-flex;
    align-items: center;
    gap: var(--space-1);
    padding: 0;
    border: 0;
    background: transparent;
    font: inherit;
    color: inherit;
    text-align: inherit;
    cursor: pointer;
}
.th__button:hover,
.th--sortable[aria-sort$='ending'] { color: var(--text); }
.th__arrow { display: grid; place-items: center; inline-size: 20px; block-size: 20px; border-radius: var(--corner-pill); background: var(--bone); color: var(--on-bone); }
.th--sortable[aria-sort$='ending'] { font-weight: var(--weight-name); }

@media (min-width: 641px) {
    .table thead th { position: sticky; inset-block-start: 0; z-index: 2; background: var(--ground); }
    .table thead th:first-child { border-start-start-radius: var(--corner-tile); }
    .table thead th:last-child { border-start-end-radius: var(--corner-tile); }
    .table-wrap--runs .table tr:not(.tr--under) > :first-child { position: sticky; inset-inline-start: 0; z-index: 1; background: var(--ground); }
    .table-wrap--runs .table thead tr > :first-child { z-index: 3; }
    .table tbody tr:hover > td, .table tbody tr:hover + .tr--under > td, .table tbody tr:has(+ .tr--under:hover) > td { background: var(--up); }
    .table tbody tr:hover > :first-child { border-start-start-radius: var(--corner-inner); border-end-start-radius: var(--corner-inner); }
    .table tbody tr:hover > :last-child { border-start-end-radius: var(--corner-inner); border-end-end-radius: var(--corner-inner); }
    .table tbody tr:last-child > :first-child { border-end-start-radius: var(--corner-tile); }
    .table tbody tr:last-child > :last-child { border-end-end-radius: var(--corner-tile); }
    .table tr > :first-child { padding-inline-start: var(--inset); }
    .table tr > :last-child { padding-inline-end: var(--inset); }
    /* A cell of figures runs left to right in Arabic too, so its own start is the wrong edge there. */
    html[dir='rtl'] .table tr > .num:first-child { padding-inline: var(--space-3) var(--inset); }
    html[dir='rtl'] .table tr > .num:last-child { padding-inline: var(--inset) var(--space-3); }
}

/*
 * A phone is not a narrow desktop.
 *
 * A seven-column table on a 390-pixel screen gives a product name about 170 pixels, so one name becomes nine lines, and the
 * figure the reader came for sits past the right edge. So below 640 the same markup is read as a list. A row of up to four
 * columns is its name with every other column as a labelled line; one of more is two lines, and opens into the same. The
 * labels come from `data-label`, the heading the table would have shown. The heading row stays in the document, so that
 * sorting stays within reach of whoever hears the page.
 */
@media (max-width: 640px) {
    .table-wrap { overflow-x: visible; background: none; }
    .table { line-height: var(--leading-body); }
    .table-wrap--close .table td { height: auto; }
    .table,
    .table tbody,
    .table tfoot { display: block; }
    .table thead {
        /* Hidden from sight, kept for the accessibility tree and the sort controls. */
        position: absolute;
        width: 1px;
        height: 1px;
        overflow: hidden;
        clip-path: inset(50%);
        white-space: nowrap;
    }
    .table tr {
        /* A column, so the record's name can be lifted to the top whatever position its column holds in the table. */
        position: relative;
        display: flex;
        flex-direction: column;
        padding: var(--space-4) var(--inset);
        background: var(--ground);
    }
    /* In a piece it lies on the piece itself, whose ground may run from one tone to another. */
    .tile .table tr { background: none; }
    /* Folded, a row is a block of its own and the space between two blocks is what tells them apart. */
    .table tbody tr + tr { padding-block-start: var(--space-5); }
    .table tbody tr:first-child { border-start-start-radius: var(--corner-tile); border-start-end-radius: var(--corner-tile); }
    .table tbody:last-child tr:last-child,
    .table tfoot tr { border-end-start-radius: var(--corner-tile); border-end-end-radius: var(--corner-tile); }
    .table td {
        height: auto;
        display: flex;
        align-items: baseline;
        justify-content: space-between;
        gap: var(--space-3);
        min-width: 0;
        padding: var(--space-1) 0;
        border-block: 0;
        text-align: start;
    }
    /* A figure's cell is left to right in both languages, so in Arabic its label would lead from
       the wrong edge and read as the value of the row above. */
    html[dir='rtl'] .table td.num { flex-direction: row-reverse; }
    html[dir='rtl'] .table td.num::before { direction: rtl; }
    .table td::before {
        content: attr(data-label);
        flex: 0 0 auto;
        max-width: 45%;
        /* The page's own text face, not the cell's: a face of even widths has no joined Arabic. */
        font-family: var(--font-sans);
        font-size: var(--type-0);
        /* A long label wraps from its own edge, not from the figure's. */
        text-align: start;
        color: var(--text-3);
    }
    /* A cell of several parts, such as a state and what is missing: one that has no room beside the
       others takes a line of its own, and a state longer than the row goes on in a second line. */
    .table td:has(> * + *) { flex-wrap: wrap; row-gap: var(--space-1); }
    .table td:not(.td--primary) > :deep(:not(:only-child)) { margin-inline-start: auto; }
    /* A figure and its unit keep together at the far end. */
    .table td.num:not(.td--primary) > :deep(*) { margin-inline: 0; }
    .table td.num:not(.td--primary)::before { margin-inline-end: auto; }
    /* A value and the words under it stand at the same edge as the values above and below them. */
    .table td:not(.td--primary, .num) > :deep(div:has(> *)),
    html:not([dir='rtl']) .table td.num:not(.td--primary) > :deep(div:has(> *)) { text-align: end; }
    .table td :deep(.chip) { white-space: normal; }
    /* The name leads: no label, the whole width, a little larger. */
    .table td.td--primary {
        order: -1;
        display: block;
        padding-block-end: var(--space-1);
        font-size: var(--type-2);
        font-weight: var(--weight-word);
    }
    .table td.td--primary::before { content: none; }
    .table td.td--pick { position: absolute; inset-block-start: 8px; inset-inline-end: 12px; }
    .table td.td--pick::before { content: none; }
    .table td.td--pick > :deep(input) { width: 24px; height: 24px; }
    .table tr:has(> .td--pick) > .td--primary { padding-inline-end: var(--space-7); }
    /* A total under some of the columns: a heading of one of the others names nothing. */
    .table td.td--nothing:not(.td--primary) { display: none; }
    /* A reference is one token. Shrink it before breaking it, unless it is what tells the rows apart. */
    .table td.mono:not(.td--primary) { font-size: var(--type-0); word-break: normal; overflow-wrap: normal; }
    .table td.td--nowrap { white-space: normal; }
    /* Why there is no amount is a sentence, and one that ran on would leave the row. */
    .table td.td--nowrap > *:not(.money--unavailable, .fig__none--why, .figures) { white-space: nowrap; }
    /* The words under a figure, such as the span it lies in, go on in a new line. */
    .table td.td--nowrap :deep(small) { white-space: normal; }
    .table tfoot td,
    .table .tr--total td { border-block-start: 0; }
    .table tfoot tr { border-block-start: 1px solid var(--edge); }
    /* A column that is not added up has no total, and its label alone would read as a missing one. */
    .table tfoot td:empty { display: none; }
    /* Folded, every cell carries its own label: one with nothing after it is a name for a fact the row has not got. */
    .table tbody td:empty { display: none; }

    /* Two lines, and the rest where somebody opens the row. */
    .table--folded thead { position: static; display: block; width: auto; height: auto; clip-path: none; padding-inline: var(--inset); }
    .table--folded thead tr { flex-direction: row; justify-content: space-between; gap: var(--space-3); padding: var(--space-1) 0; padding-inline-end: var(--space-7); background: none; }
    /* One heading by itself says nothing the row does not. */
    .table--folded thead:not(:has(.th--figure)) { position: absolute; width: 1px; height: 1px; clip-path: inset(50%); }
    .table--folded th { padding: 0; border: 0; }
    .table--folded .th__button { min-block-size: 44px; }
    .table--folded .th--name { flex: 1 1 0; min-width: 0; }
    .table--folded .th--figure { flex: 0 1 auto; width: auto; text-align: end; }
    .table--folded th:not(.th--name, .th--figure) { display: none; }
    .table--folded tbody tr { padding-inline-end: calc(var(--inset) + var(--space-6)); }
    .table--folded tbody tr:not(.tr--open) {
        display: grid;
        grid-template: 'name figure' auto 'second state' auto / minmax(40%, 1fr) fit-content(60%);
        align-items: baseline;
        gap: var(--space-1) var(--space-3);
    }
    /* Two lines keep closer together than rows of many. */
    .table--folded tbody tr:not(.tr--open) { padding-block: var(--space-3); }
    .table--short tbody tr:not(.tr--open) { padding-inline-end: var(--inset); }
    .table--short thead tr { padding-inline-end: 0; }
    /* Where nothing stands under the name the name has both lines, so that a long one opens no gap beside it. */
    .table--folded tbody tr:not(.tr--open):not(:has(> .td--second)) { grid-template: 'name figure' auto 'name state' 1fr / minmax(40%, 1fr) fit-content(60%); }
    /* Where no state stands beside it the second line has the whole row, so that a span of days is read to its end. */
    .table--folded tbody tr:not(.tr--open):has(> .td--second):not(:has(> .td--state)) { grid-template: 'name figure' auto 'second second' auto / minmax(40%, 1fr) fit-content(60%); }
    .table--folded tr:not(.tr--open) > td { display: none; }
    .table--folded tbody tr:not(.tr--open) > td.td--name,
    .table--folded tbody tr:not(.tr--open) > td.td--figure,
    .table--folded tbody tr:not(.tr--open) > td.td--second,
    .table--folded tbody tr:not(.tr--open) > td.td--state { display: block; min-width: 0; padding: 0; }
    .table--folded tbody tr:not(.tr--open) > td::before { content: none; }
    .table--folded tbody tr:not(.tr--open) > .td--name { grid-area: name; overflow: hidden; display: -webkit-box; -webkit-box-orient: vertical; -webkit-line-clamp: 2; font-size: var(--type-1); }
    .table--folded tbody tr:not(.tr--open) > .td--name > :deep(:is(a, .as-text):first-child) { overflow: hidden; display: -webkit-box; -webkit-box-orient: vertical; -webkit-line-clamp: 2; }
    /* Beside a figure and a state a name has part of the row: what is kept on one line elsewhere takes the lines it needs. */
    .table--folded tbody tr:not(.tr--open) > .td--name > :deep(*) { white-space: normal; }
    .table--folded tbody tr:not(.tr--open) > .td--figure { grid-area: figure; justify-self: end; font-weight: var(--weight-word); }
    /* A figure in words goes on in a new line; digits by themselves never break. */
    .table--folded tbody tr:not(.tr--open) > .td--figure > :deep(*) { white-space: normal; text-align: end; }
    .table--folded tbody tr:not(.tr--open) > .td--second { grid-area: second; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; font-size: var(--type-0); color: var(--text-3); }
    .table--folded tbody tr:not(.tr--open) > .td--state { grid-area: state; justify-self: end; overflow: hidden; display: -webkit-box; -webkit-box-orient: vertical; -webkit-line-clamp: 2; font-size: var(--type-0); }
    /* A figure in the place of the state is called by its heading: a bare number under an amount says nothing. */
    .table--folded tbody tr:not(.tr--open) > .td--state.num::before { content: attr(data-label); margin-inline-end: var(--space-1); }
    .table--folded tfoot td:not(.td--nothing) { display: flex; }
    .td__open {
        position: absolute;
        inset-block-start: var(--space-1);
        inset-inline-end: calc(var(--inset) - var(--space-3));
        display: grid;
        place-items: center;
        width: 44px;
        height: 44px;
        border: 0;
        border-radius: var(--corner-pill);
        background: none;
        color: var(--text-3);
        cursor: pointer;
    }
    .table--folded tbody tr:not(.tr--open) .td__open { inset-block: 0; height: auto; }
    .td__open > * { transition: transform var(--time-quick) var(--spring); }
    .td__open[aria-expanded='true'] > * { transform: rotate(180deg); }
}
</style>
