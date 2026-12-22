<script setup>
/*
 * A financial statement, or a tax worked out line by line, drawn as one is read: the lines in their
 * order under their headings, a total under what it adds up, the figures in columns beside them.
 *
 * Whose it is and the money it is in stand once, over the figures. A heading has no figure, so it
 * shows none, and a line that should have one and does not says why beneath its name.
 */
import { computed } from 'vue';
import MoneyText from './MoneyText.vue';
import { isolateFigures } from './figureText.js';
import { asWritten, inLocale } from '../lib/bilingual.js';
import { decimalsOf } from '../lib/money.js';
import { booksOf } from '../lib/reportShape.js';
import { useI18n } from '../i18n/index.js';

const props = defineProps({
    /** As the report declares them: `{ id, type, label, label_ar }`. */
    columns: { type: Array, required: true },
    rows: { type: Array, required: true },
    /** What the table is: read out, and not drawn. */
    caption: { type: String, required: true },
});

const { t, locale } = useI18n();

/** What says something about a line. Every other column is a figure of it. */
const ABOUT = ['company', 'account', 'line', 'place', 'currency', 'rule', 'rule_version', 'note'];
/** What an amount was worked out from. A line that was not worked out that way has none. */
const WORKED_FROM = ['base', 'rate'];

const figures = computed(() => props.columns.filter(({ id }) => !ABOUT.includes(id)));
/** The one that stands beside the name on a phone. The others go under it, each with its name. */
const leading = computed(() => (figures.value.find(({ id }) => id === 'amount') ?? figures.value.at(-1))?.id);
const name = computed(() => props.columns.find(({ id }) => id === 'line'));
const books = computed(() => booksOf(props.rows));

/** A heading, or a remark about the whole: it runs the width of the table. */
const alone = (line) => line.level !== 'total' && figures.value.every(({ id }) => line[id] == null);
const applies = (line, { id }) => line[id] != null || !WORKED_FROM.includes(id);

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
                    <span class="owner"><bdi>{{ book.company }}</bdi><bdi v-if="book.currency" class="owner__currency">{{ book.currency }}</bdi></span>
                </th>
            </tr>
            <tr v-for="line in book.rows" :key="line.key" :class="`is-${line.level}`">
                <th :scope="alone(line) ? 'rowgroup' : 'row'" :colspan="alone(line) ? figures.length + 1 : null" class="name">
                    <span class="said" :class="{ 'said--coded': line.account }">
                        <span v-if="line.account" class="said__code"><bdi>{{ line.account }}</bdi></span>
                        <span class="said__name">{{ isolateFigures(inLocale(line, 'line', locale)) }}</span>
                        <span v-for="(words, at) in beneath(line)" :key="at" class="said__under">{{ words }}</span>
                    </span>
                </th>
                <template v-if="!alone(line)">
                    <td
                        v-for="column in figures"
                        :key="column.id"
                        class="figure"
                        :class="{ 'figure--leading': column.id === leading, 'figure--none': !applies(line, column) }"
                        :data-label="inLocale(column, 'label', locale)"
                    >
                        <template v-if="applies(line, column)">
                            <MoneyText
                                v-if="column.type === 'money'"
                                :value="line[column.id]"
                                :currency="line.currency"
                                :decimals="decimalsOf(line[column.id], 0)"
                                :show-currency="!book.currency"
                            />
                            <bdi v-else class="num">{{ line[column.id] }}</bdi>
                        </template>
                    </td>
                </template>
            </tr>
        </tbody>
    </table>
</template>

<style scoped>
.statement { width: 100%; border-collapse: collapse; font-size: 14px; line-height: 1.6; }
.statement th { font-weight: 400; text-align: start; }
.statement th, .statement td { padding: 8px 16px; vertical-align: baseline; color: var(--text); }
.statement thead th { font-size: 12.5px; font-weight: 600; color: var(--text-muted); background: var(--surface-sunken); border-block-end: 1px solid var(--border); }
.statement .figure { text-align: end; white-space: nowrap; font-variant-numeric: tabular-nums; }
.statement thead .figure { white-space: normal; }

.owner { display: flex; justify-content: space-between; align-items: baseline; gap: 16px; font-size: 15px; font-weight: 600; }
.owner__currency { font-size: 13px; color: var(--text-muted); }
.statement .is-owner th { padding-block: 14px 10px; }
.statement tbody + tbody .is-owner th { border-block-start: 1px solid var(--border-strong); }

/* The account's code keeps a column of its own, so that the names under one another line up. */
.said { display: grid; }
.said--coded { grid-template-columns: 4rem minmax(0, 1fr); }
.said--coded .said__under { grid-column: 2; }
.said__code { font-size: 13px; color: var(--text-muted); font-variant-numeric: tabular-nums; }
.said__name, .said__under { min-width: 0; overflow-wrap: anywhere; }
.said__under { max-width: 62ch; font-size: 12.5px; font-weight: 400; line-height: 1.65; color: var(--text-muted); }

.statement .is-heading th { padding-block: 16px 6px; }
.is-heading .said__name { font-size: 13px; font-weight: 600; color: var(--text-muted); }
.statement .is-total > * { font-weight: 600; border-block-start: 1px solid var(--border); }
.statement .is-memo > * { color: var(--text-muted); }
.statement tbody:last-child tr:last-child > * { padding-block-end: 16px; }

/* On a phone the name and one figure share a line, and each other figure has a line of its own. */
@media (max-width: 640px) {
    .statement, .statement tbody { display: block; }
    .statement tr { display: flex; flex-wrap: wrap; justify-content: space-between; gap: 2px 14px; padding: 8px 14px; }
    .statement thead { display: block; background: var(--surface-sunken); border-block-end: 1px solid var(--border); }
    .statement th, .statement td, .statement .is-owner th, .statement .is-heading th { padding: 0; }
    .statement thead th { border: 0; }
    .statement thead .figure:not(.figure--leading) { display: none; }
    .statement .name { flex: 1 1 0; min-width: 0; }
    .statement [colspan] { flex: 1 1 100%; }
    .statement td.figure { order: 2; flex: 1 1 100%; display: flex; justify-content: space-between; gap: 14px; font-size: 13px; font-weight: 400; color: var(--text-muted); }
    .statement td.figure::before { content: attr(data-label); }
    .statement td.figure--leading { order: 1; flex: 0 0 auto; font-size: inherit; font-weight: inherit; color: inherit; }
    .statement td.figure--leading::before, .statement td.figure--none { display: none; }
    .said--coded { display: block; }
    .said__code { margin-inline-end: 8px; }
    .said__under { display: block; }
    .statement .is-owner { padding-block: 14px 8px; }
    .statement .is-heading { padding-block: 16px 4px; }
    .statement .is-total { border-block-start: 1px solid var(--border); font-weight: 600; }
    .statement .is-total > * { border: 0; }
}
</style>
