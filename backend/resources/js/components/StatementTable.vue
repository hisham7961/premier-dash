<script setup>
/*
 * A financial statement, a tax worked out line by line, or what was done with one party after
 * another, drawn as one is read: the lines in their order under their headings, a total under what it
 * adds up, the figures in columns beside them.
 *
 * Whose it is and the money it is in stand once, over the figures. A heading has no figure, so it
 * shows none, and a line that should have one and does not says why beneath its name. What somebody
 * argued about the lines under a heading stands once, between the two.
 */
import { computed } from 'vue';
import MoneyText from './MoneyText.vue';
import { isolateFigures } from './figureText.js';
import { asWritten, inLocale } from '../lib/bilingual.js';
import { formatDate } from '../lib/format.js';
import { decimalSign, decimalsOf } from '../lib/money.js';
import { booksOf, linesOf } from '../lib/reportShape.js';
import { useOpenable } from '../composables/useOpenable.js';
import { useI18n } from '../i18n/index.js';

const props = defineProps({
    /**
     * As the report declares them: `{ id, type, label, label_ar, quiet? }`. A `quiet` one has little to
     * say on most lines: its noughts are set back, and a line that has no figure there leaves it out.
     */
    columns: { type: Array, required: true },
    rows: { type: Array, required: true },
    /** What the table is: read out, and not drawn. */
    caption: { type: String, required: true },
    /** `(line) => location`, or null where there is nothing this reader can open. */
    documentOf: { type: Function, default: () => null },
});

const { t, locale } = useI18n();
const opens = useOpenable();

/** What a line is and whose. Any other column of words is something somebody said about it. */
const NAMED = ['company', 'account', 'line', 'place', 'kind', 'currency', 'rule', 'rule_version', 'note'];
/** What not every line has: the day it was dated, and what its amount was worked out from. */
const NOT_ALWAYS = ['date', 'base', 'rate'];

const statement = computed(() => linesOf(props.columns, props.rows));
const figures = computed(() => statement.value.columns.filter(({ type }) => type !== 'text'));
const points = computed(() => statement.value.columns.filter(({ id, type }) => type === 'text' && !NAMED.includes(id)));
/** The one that stands beside the name on a phone. The others go under it, each with its name. */
const leading = computed(() => (figures.value.find(({ id }) => id === 'amount') ?? figures.value.at(-1))?.id);
const name = computed(() => statement.value.columns.find(({ id }) => id === 'line'));
const books = computed(() => booksOf(statement.value.rows));

/** A heading, or a remark about the whole: it runs the width of the table. */
const alone = (line) => line.level !== 'total' && figures.value.every(({ id }) => line[id] == null);
const applies = (line, { id, quiet }) => line[id] != null || !(NOT_ALWAYS.includes(id) || (quiet && line[id] === undefined));
const isNought = (line, { id, quiet }) => Boolean(quiet) && line[id] != null && decimalSign(line[id]) === 0;
const argued = (line) => points.value
    .map((column) => ({ id: column.id, label: inLocale(column, 'label', locale.value), words: inLocale(line, column.id, locale.value) }))
    .filter(({ words }) => words);

/** Under the line's name: whose charge it is, which rule made it, and how or why not. */
const beneath = (line) => [
    asWritten(inLocale(line, 'place', locale.value)),
    line.rule ? t('reports.byRule', { rule: asWritten(inLocale(line, 'rule', locale.value)), version: line.rule_version }) : null,
    isolateFigures(inLocale(line, 'note', locale.value) ?? ''),
].filter(Boolean);
</script>

<template>
    <table class="statement">
        <caption class="sr-only">{{ caption }}</caption>
        <thead>
            <tr>
                <th scope="col" class="name">{{ inLocale(name, 'label', locale) }}</th>
                <th v-for="column in figures" :key="column.id" scope="col" class="figure" :class="{ 'figure--leading': column.id === leading }">
                    {{ inLocale(column, 'label', locale) }}
                </th>
            </tr>
        </thead>
        <tbody v-for="book in books" :key="book.key">
            <tr class="is-owner">
                <th :colspan="figures.length + 1" scope="rowgroup">
                    <span class="owner"><bdi>{{ inLocale(book.rows[0], 'company', locale) }}</bdi><bdi v-if="book.currency" class="owner__currency">{{ book.currency }}</bdi></span>
                </th>
            </tr>
            <template v-for="line in book.rows" :key="line.key">
                <tr :class="`is-${line.level}`">
                    <th :scope="alone(line) ? 'rowgroup' : 'row'" :colspan="alone(line) ? figures.length + 1 : null" class="name">
                        <span class="said" :class="{ 'said--coded': line.account }">
                            <span v-if="line.account" class="said__code"><bdi>{{ line.account }}</bdi></span>
                            <span class="said__name">
                                <router-link v-if="opens(documentOf(line))" :to="documentOf(line)">{{ isolateFigures(inLocale(line, 'line', locale)) }}</router-link>
                                <template v-else>{{ isolateFigures(inLocale(line, 'line', locale)) }}</template>
                            </span>
                            <span v-for="(words, at) in beneath(line)" :key="at" class="said__under">{{ words }}</span>
                        </span>
                    </th>
                    <template v-if="!alone(line)">
                        <td
                            v-for="column in figures"
                            :key="column.id"
                            class="figure"
                            :class="{ 'figure--leading': column.id === leading, 'figure--none': !applies(line, column) || isNought(line, column) }"
                            :data-label="inLocale(column, 'label', locale)"
                        >
                            <template v-if="applies(line, column)">
                                <span v-if="isNought(line, column)" class="figure__nought num">0</span>
                                <MoneyText
                                    v-else-if="column.type === 'money'"
                                    :value="line[column.id]"
                                    :currency="line.currency"
                                    :decimals="decimalsOf(line[column.id], 0)"
                                    :show-currency="!book.currency"
                                />
                                <template v-else-if="column.type === 'date'">{{ formatDate(line[column.id], locale) }}</template>
                                <bdi v-else class="num">{{ line[column.id] }}</bdi>
                            </template>
                        </td>
                    </template>
                </tr>
                <tr v-if="argued(line).length" class="is-argued">
                    <td :colspan="figures.length + 1">
                        <dl class="argued">
                            <div v-for="point in argued(line)" :key="point.id" class="argued__point">
                                <dt>{{ point.label }}</dt>
                                <dd>{{ isolateFigures(point.words) }}</dd>
                            </div>
                        </dl>
                    </td>
                </tr>
            </template>
        </tbody>
    </table>
</template>

<style scoped>
.statement { width: 100%; border-collapse: collapse; font-size: var(--type-1); line-height: var(--leading-body); }
.statement th { font-weight: 400; text-align: start; }
.statement th, .statement td { padding: var(--space-2) var(--space-4); vertical-align: baseline; color: var(--text); }
.statement thead th { font-size: var(--type-0); font-weight: 500; color: var(--text-muted); background: var(--surface-sunken); border-block-end: 1px solid var(--border); }
.statement .figure { text-align: var(--side-of-figures); white-space: nowrap; font-variant-numeric: tabular-nums; }
.statement thead .figure { white-space: normal; }
.figure__nought { color: var(--text-subtle); }

.owner { display: flex; justify-content: space-between; align-items: baseline; gap: var(--space-4); font-size: var(--type-2); font-weight: 500; }
.owner__currency { font-size: var(--type-1); color: var(--text-muted); }
.statement .is-owner th { padding-block: var(--space-4) var(--space-3); }
.statement tbody + tbody .is-owner th { border-block-start: 1px solid var(--border-strong); }

/* The account's code keeps a column of its own, so that the names under one another line up. */
.said { display: grid; }
.said--coded { grid-template-columns: 4rem minmax(0, 1fr); }
.said--coded .said__under { grid-column: 2; }
.said__code { font-size: var(--type-1); color: var(--text-muted); font-variant-numeric: tabular-nums; }
.said__name, .said__under { min-width: 0; overflow-wrap: anywhere; }
.said__name a { color: var(--brand-ink); text-decoration-line: underline; }
.said__name a:hover { text-decoration: underline; }
.said__under { max-width: 62ch; font-size: var(--type-0); font-weight: 400; line-height: var(--leading-body); color: var(--text-muted); }

.statement .is-heading th { padding-block: var(--space-4) var(--space-2); }
.is-heading .said__name { font-size: var(--type-1); font-weight: 500; color: var(--text-muted); }
.statement .is-total > * { font-weight: 500; border-block-start: 1px solid var(--border); }
.statement .is-memo > * { color: var(--text-muted); }

/* In words somebody wrote, so at the size and the width words are read at. */
.statement .is-argued td { padding-block: 0 var(--space-3); }
.argued { display: grid; gap: var(--space-2); margin: 0; }
.argued__point { display: grid; grid-template-columns: 9rem minmax(0, 68ch); gap: 0 var(--space-4); }
.argued dt { font-size: var(--type-1); color: var(--text-muted); }
.argued dd { margin: 0; font-size: var(--type-1); text-align: start; overflow-wrap: anywhere; }
.statement tbody:last-child tr:last-child > * { padding-block-end: var(--space-4); }

/* On a phone the name and one figure share a line, and each other figure has a line of its own. */
@media (max-width: 640px) {
    .statement, .statement tbody { display: block; }
    .statement tr { display: flex; flex-wrap: wrap; justify-content: space-between; gap: var(--space-1) var(--space-3); padding: var(--space-2) var(--space-4); }
    .statement thead { display: block; background: var(--surface-sunken); border-block-end: 1px solid var(--border); }
    .statement th, .statement td, .statement .is-owner th, .statement .is-heading th { padding: 0; }
    .statement thead th { border: 0; }
    .statement thead .figure:not(.figure--leading) { display: none; }
    .statement .name { flex: 1 1 0; min-width: 0; }
    .statement [colspan] { flex: 1 1 100%; }
    .statement td.figure { order: 2; flex: 1 1 100%; display: flex; justify-content: space-between; gap: var(--space-3); font-size: var(--type-1); font-weight: 400; color: var(--text-muted); }
    .statement td.figure::before { content: attr(data-label); }
    .statement td.figure--leading { order: 1; flex: 0 0 auto; font-size: inherit; font-weight: inherit; color: inherit; }
    .statement td.figure--leading::before, .statement td.figure--none { display: none; }
    .said--coded { display: block; }
    .said__code { margin-inline-end: var(--space-2); }
    .said__under { display: block; }
    .statement .is-owner { padding-block: var(--space-4) var(--space-2); }
    .statement .is-heading { padding-block: var(--space-4) var(--space-1); }
    .statement .is-argued { padding-block: var(--space-1) var(--space-3); }
    .statement .is-argued td { padding: 0; }
    .argued { gap: var(--space-2); }
    .argued__point { grid-template-columns: minmax(0, 1fr); }
    .statement .is-total { border-block-start: 1px solid var(--border); font-weight: 500; }
    .statement .is-total > * { border: 0; }
}
</style>
