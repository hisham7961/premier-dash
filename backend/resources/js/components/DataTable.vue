<script setup>
/*
 * The one table in the app.
 *
 * Sorting is server-side by design: the browser holds one page, so sorting what it holds
 * would reorder 25 rows out of 1,179 and look like a bug. A click on a sortable header
 * emits the field and lets the page re-query.
 *
 * Columns are declared by the page as
 *   { key, label, sortable, align, width, mono, numeric, sentence, prose, pick, nothing }
 *
 * `numeric` says a column holds figures: it right-aligns, stops the cell wrapping, and
 * gives it lining digits through `.num`. `.num` also forces the run left to right, which is
 * right for a bare figure and wrong for a sentence with one in it — /finance's "average days
 * late" column renders "3 days late" through `delayText()`, and under `.num` an Arabic
 * reader got the words in the wrong order with the figure at the wrong end. A numeric column
 * whose cells are sentences declares `sentence: true` and takes the digits without the
 * direction.
 *
 * `pick` is the column of boxes that choose rows: on a phone the box stands in the corner of the card.
 * `nothing` says of a row that the column does not apply to it or was left empty, `(row) => boolean`:
 * its card on a phone leaves the line out. What is not known is not nothing, and stays.
 *
 * and the row cell is rendered by a named slot `cell-<key>` when the page needs more than
 * plain text.
 */
import { computed, inject, unref } from 'vue';
import { useOpenable } from '../composables/useOpenable.js';
import { useI18n } from '../i18n/index.js';
import MoreRows from './MoreRows.vue';
import StateBlock from './StateBlock.vue';
import { useFirstFew } from '../composables/useFirstFew.js';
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
});
const emit = defineEmits(['sort', 'retry']);

const { t } = useI18n();
/** What a screen reader calls the table by: the heading of its section, or else the page. */
const named = inject('table.named', null);
const opens = useOpenable();
/** Where a row leads its reader, or null: a record whose page is not theirs is a line of text. */
const leads = (row) => (props.rowTo ? opens(props.rowTo(row)) : null);
const { shown, isLong, all, toggle } = useFirstFew(() => props.rows, () => props.most);

/** A row that opens at a press opens by a key as well. Where a cell holds a link of its own, that link is the way in. */
function withinReach(row) {
    if (row?.dataset?.leads && !row.querySelector('a, button, input')) row.setAttribute('tabindex', '0');
}

/*
 * On a phone this table is not a table: each row is a card, and one column is the card's
 * heading rather than another label-and-value line. The page may say which with
 * `primary: true`; otherwise it is the first column that holds a name rather than a
 * reference or a figure, which is the column a reader scans for.
 */
const primaryKey = computed(() => {
    const declared = props.columns.find((column) => column.primary);
    const named = props.columns.find((column) => !column.mono && !column.numeric);
    return (declared ?? named ?? props.columns[0])?.key ?? null;
});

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
    <div class="table-wrap" :class="{ 'table-wrap--framed': framed }">
        <StateBlock v-if="loading" state="loading" :rows="6" />
        <!-- `:retryable` follows the state: there is nothing to try again for a permission
             the reader has not been granted, and offering it is how a refusal reads as a
             fault. `StateBlock` already withholds the button for `forbidden`; this says so. -->
        <StateBlock v-else-if="refusal" :state="refusal" @retry="$emit('retry')" />
        <StateBlock v-else-if="!rows.length" state="empty" :body="emptyText ?? t('table.noResults')" :retryable="false" />

        <table v-else class="table" v-bind="unref(named)">
            <thead>
                <tr>
                    <th
                        v-for="column in columns"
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
                        ]"
                        :aria-sort="ariaSort(column)"
                    >
                        <button v-if="column.sortable" type="button" class="th__button" @click="onSort(column)">
                            {{ column.label }}
                            <span v-if="sort === column.key" aria-hidden="true" class="th__arrow">
                                <UiIcon :name="direction === 'asc' ? 'sortUp' : 'sortDown'" :size="14" />
                            </span>
                        </button>
                        <template v-else>{{ column.label }}</template>
                    </th>
                </tr>
            </thead>
            <tbody>
                <tr
                    v-for="row in shown"
                    :key="row[rowKey]"
                    :ref="withinReach"
                    :data-leads="leads(row) ? 'yes' : null"
                    :class="{ 'tr--link': leads(row), 'tr--total': addsUp?.(row) }"
                    @click="leads(row) ? $router.push(leads(row)) : null"
                    @keydown.enter.self="leads(row) ? $router.push(leads(row)) : null"
                >
                    <td
                        v-for="column in columns"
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
                                'td--primary': column.key === primaryKey,
                                'td--pick': column.pick,
                                'td--nothing': (addsUp?.(row) && row[column.key] == null) || column.nothing?.(row),
                            },
                        ]"
                    >
                        <slot :name="`cell-${column.key}`" :row="row" :value="row[column.key]">
                            <!-- bdi, because a cell often holds a name in the other script. -->
                            <bdi>{{ row[column.key] ?? '—' }}</bdi>
                        </slot>
                    </td>
                </tr>
            </tbody>
            <tfoot v-if="totals">
                <tr>
                    <td
                        v-for="(column, index) in columns"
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
 * On a narrow screen a seven-column table is wider than the card, and a clipped column
 * with no sign that it is clipped reads as a missing column. These two gradients are
 * painted on the scroll container and pinned to the viewport, so a shadow appears at
 * whichever edge still has content behind it and disappears when you reach the end.
 */
.table-wrap {
    width: 100%;
    overflow-x: auto;
    background:
        linear-gradient(to right, var(--surface) 30%, transparent) left / 32px 100% no-repeat local,
        linear-gradient(to left, var(--surface) 30%, transparent) right / 32px 100% no-repeat local,
        radial-gradient(farthest-side at 0 50%, var(--edge-shade), transparent) left / 14px 100% no-repeat scroll,
        radial-gradient(farthest-side at 100% 50%, var(--edge-shade), transparent) right / 14px 100% no-repeat scroll;
}
@media (min-width: 641px) {
    .table-wrap--framed {
        background-color: var(--surface);
        border-radius: var(--radius-lg);
    }
}
/* A date is a unit; breaking "Dec 13, 2026" over three lines doubles the row height. */
.table td.td--nowrap {
    white-space: nowrap;
}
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
.table {
    width: 100%;
    border-collapse: collapse;
    font-size: var(--type-1);
}
.table th {
    text-align: start;
    font-size: var(--type-0);
    font-weight: 500;
    color: var(--text-muted);
    padding: var(--space-3) var(--space-3);
    border-bottom: 1px solid var(--border);
    background: var(--surface-sunken);
    /*
     * Headings wrap; figures do not. A heading held on one line is what pushes the last
     * column of a wide report off the card — "Average selling price (KWD)" alone demands
     * about 190px — and a column a reader cannot see reads as a column that is missing.
     * Two lines of heading cost one row of height once; a clipped column costs every row.
     */
    white-space: normal;
    text-wrap: balance;
}
.table td {
    padding: var(--space-3) var(--space-3);
    border-bottom: 1px solid var(--border);
    color: var(--text);
    vertical-align: middle;
}
.table tbody tr:last-child td {
    border-bottom: 0;
}
.table tfoot td {
    border-top: 2px solid var(--border);
    border-bottom: 0;
    background: var(--surface-sunken);
    font-weight: 500;
    color: var(--text);
}
.table .tr--total td {
    background: var(--surface-sunken);
    font-weight: 500;
}
.tr--link {
    cursor: pointer;
}
.tr--link:hover td {
    background: var(--surface-sunken);
}
/* Drawn inside the row: the frame round the table cuts off what stands out of it. */
.tr--link:focus-visible {
    outline-offset: -2px;
}
.align-start { text-align: start; }
.align-end { text-align: end; }
.align-center { text-align: center; }

/*
 * A figure column, and its heading, align to the same edge of the column.
 *
 * `.num` forces the cell left-to-right, which a figure needs — without it "−4.55%" reads as a
 * positive number followed by a dash. The cost is that `start` and `end` inside that cell answer
 * to the figure's direction and not the table's, so an Arabic table put every heading against
 * the right edge of its column and every figure against the left: a reader had to look at a
 * different edge to find the name of the column they were reading.
 *
 * So figures are aligned physically, by the direction of the page, and the heading is given the
 * same rule. Right in English, left in Arabic — which is to say, the end of the row in both, the
 * edge a decimal point sits nearest.
 */
.table th.th--num,
.table td.num { text-align: right; }

html[dir='rtl'] .table th.th--num,
html[dir='rtl'] .table td.num { text-align: left; }

/* A sentence with a figure in it runs the way the page does, so its end is that same edge. */
.table td.figures { text-align: end; }

/* What drops beneath a figure for want of room keeps to that edge. In Arabic it already does: the
   cell runs left to right, and its start is the end of the row. */
html:not([dir='rtl']) .table td.num :deep(.money),
html:not([dir='rtl']) .table td.num :deep(.money__figure) { justify-content: flex-end; }
.th__button {
    border: 0;
    background: transparent;
    font: inherit;
    font-weight: 500;
    color: inherit;
    cursor: pointer;
    padding: 0;
    display: inline-flex;
    align-items: center;
    gap: var(--space-1);
}
.th__arrow {
    font-size: var(--type-0);
    color: var(--brand-ink);
}

/*
 * A phone is not a narrow desktop.
 *
 * A seven-column table on a 390-pixel screen gives a product name about 170 pixels, so one
 * name becomes nine lines, a reference breaks mid-token as "CRS-" and "0131", and the figure
 * the reader came for sits past the right edge behind a horizontal scroll. Every value is
 * technically present and none of it is readable.
 *
 * So below 640 the same markup is read as a list of cards: one row per record, its name as
 * the heading, and every other column as a labelled line. The labels come from `data-label`,
 * which is the column heading the table would have shown — the header row is hidden rather
 * than dropped, so sorting is still reachable above it and nothing leaves the document.
 *
 * Figures keep their tabular digits and sit at the end of their line, where they can still be
 * compared down the card stack.
 */
@media (max-width: 640px) {
    .table-wrap {
        overflow-x: visible;
        background: none;
    }
    .table,
    .table tbody,
    .table tfoot,
    .table tr,
    .table td {
        display: block;
    }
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
        /* A column, so the record's name can be lifted to the top of its own card whatever
           position its column holds in the table. A reference printed above the thing it
           refers to is a card read backwards. */
        display: flex;
        flex-direction: column;
        border-radius: var(--corner-inner);
        padding: var(--space-3) var(--space-4);
        margin-block-end: var(--space-2);
        background: var(--surface);
    }
    .table tbody tr:last-child {
        margin-block-end: 0;
    }
    .table td {
        padding: var(--space-1) 0;
        border-bottom: 0;
        display: flex;
        align-items: baseline;
        justify-content: space-between;
        gap: var(--space-3);
        text-align: start;
        min-width: 0;
    }
    /* A figure's cell is left to right in both languages, so in Arabic its label would lead from
       the wrong edge of the card and read as the value of the row above. */
    html[dir='rtl'] .table td.num {
        flex-direction: row-reverse;
    }
    html[dir='rtl'] .table td.num::before {
        direction: rtl;
    }
    .table td::before {
        content: attr(data-label);
        text-align: start;
        /*
         * The page's own text face, not the cell's. A reference column is monospace because
         * an identifier should be read a character at a time — but a monospace face has no
         * Arabic cursive, so the label naming that cell came out as "ا لـفا تورة": the joins
         * broken and the letters pushed apart. The value keeps its monospace; the word for it
         * does not.
         */
        font-family: var(--font-sans);
        flex: 0 0 auto;
        max-width: 45%;
        font-size: var(--type-0);
        font-weight: 500;
        /* A long label wraps from its own edge of the card, not from the figure's. */
        text-align: start;
        color: var(--text-muted);
    }
    html[dir='rtl'] .table td.num::before {
        direction: rtl;
    }
    /* A cell of several parts, such as a state and what is missing: one that has no room beside the
       others takes a line of its own, and a state longer than the card goes on in a second line. */
    .table td:has(> * + *) {
        flex-wrap: wrap;
        row-gap: var(--space-1);
    }
    .table td:not(.td--primary):has(> * + *) > :deep(*) {
        margin-inline-start: auto;
    }
    /* A value and the words under it stand at the same edge as the values above and below them. */
    .table td:not(.td--primary, .num) > :deep(div:has(> *)),
    html:not([dir='rtl']) .table td.num:not(.td--primary) > :deep(div:has(> *)) {
        text-align: end;
    }
    .table td :deep(.chip) {
        white-space: normal;
    }
    /* The record's name is the card's heading: no label, full width, a little larger. */
    .table td.td--primary {
        order: -1;
        display: block;
        font-size: var(--type-2);
        font-weight: 500;
        padding-block-end: var(--space-2);
        margin-block-end: var(--space-2);
        border-bottom: 1px solid var(--border);
    }
    .table td.td--primary::before {
        content: none;
    }
    .table tr:has(> .td--pick) { position: relative; }
    .table td.td--pick { position: absolute; inset-block-start: 8px; inset-inline-end: 12px; }
    .table td.td--pick::before { content: none; }
    .table td.td--pick > :deep(input) { width: 24px; height: 24px; }
    .table tr:has(> .td--pick) > .td--primary { padding-inline-end: var(--space-7); }
    /* A total under some of the columns: on its card, a heading of one of the others names nothing. */
    .table td.td--nothing:not(.td--primary) {
        display: none;
    }
    /*
     * A reference is one token. Shrink it before breaking it — unless it is the card's
     * heading, which on a customer's own page it is: every row there belongs to that
     * customer, so the order number is what tells the rows apart.
     */
    .table td.mono:not(.td--primary) {
        font-size: var(--type-0);
        word-break: normal;
        overflow-wrap: normal;
    }
    .table td.td--nowrap {
        white-space: normal;
    }
    /* Why there is no amount is a sentence, and one that ran on would leave the card. */
    .table td.td--nowrap > *:not(.money--unavailable) {
        white-space: nowrap;
    }
    /* The words under a figure, such as the span it lies in, go on in a new line. */
    .table td.td--nowrap :deep(small) {
        white-space: normal;
    }
    /* The rule that parts a total from its column. A card has an edge of its own. */
    .table tfoot td {
        border-top: 0;
    }
    .table tfoot tr {
        margin-block: var(--space-2) 0;
        border-color: var(--text-muted);
        background: var(--surface-sunken);
    }
    /* A column that is not added up has no total, and its label alone would read as a missing one. */
    .table tfoot td:empty {
        display: none;
    }
}
</style>
