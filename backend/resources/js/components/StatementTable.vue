<script setup>
/*
 * A financial statement, a tax worked out line by line, or what was done with one party after
 * another, drawn as one is read: the lines in their order under their headings, a total under what it
 * adds up, the figures in columns beside them.
 *
 * Whose it is and the money it is in stand once, over the figures. A heading has no figure, so it
 * shows none, and a line that should have one and does not says why beneath its name. What somebody
 * argued about the lines under a heading stands once, between the two.
 *
 * Each line has its size as a bar beside its name, against the largest line under the same heading, so that every bar under one heading is on
 * one scale; a stroke stands where it was in the period before, where the server states one. A line alone under its heading is compared with
 * nothing and has none. A heading with a total at its end folds: its lines go and its total stays, and it is found so at the next visit.
 *
 * The totals weigh what they are: one that closes a few lines is said in the line's own size, the whole of a heading stands on a band, and
 * what the statement comes to is the lightest thing in it. What the books lack is no answer: it is a warning and says so.
 */
import { computed, reactive, ref, useId } from 'vue';
import UiIcon from './UiIcon.vue';
import MoneyText from './MoneyText.vue';
import { isolateFigures } from './figureText.js';
import { asWritten, inLocale } from '../lib/bilingual.js';
import { formatDate } from '../lib/format.js';
import { decimalSign, decimalsOf } from '../lib/money.js';
import { booksOf, isLack, isWhole, linesOf } from '../lib/reportShape.js';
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
const id = useId();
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

/** The columns of the whole table, with the bars where there are any. */
const across = computed(() => figures.value.length + (hasBars.value ? 2 : 1));

/** A heading, or a remark about the whole: it runs the width of the table. */
const alone = (line) => line.level !== 'total' && figures.value.every(({ id }) => line[id] == null);
const applies = (line, { id, quiet }) => line[id] != null || !(NOT_ALWAYS.includes(id) || (quiet && line[id] === undefined));
const isNought = (line, { id, quiet }) => Boolean(quiet) && line[id] != null && decimalSign(line[id]) === 0;
const argued = (line) => points.value
    .map((column) => ({ id: column.id, label: inLocale(column, 'label', locale.value), words: inLocale(line, column.id, locale.value) }))
    .filter(({ words }) => words);

/*
 * The bars: every line that is neither a heading nor a total, against the largest under the same heading, whatever totals stand between them.
 * Only in one currency, and only where a heading has two lines and more to compare.
 */
const isMoney = computed(() => figures.value.find(({ id }) => id === leading.value)?.type === 'money');
const size = (value) => Math.abs(Number(value)) || 0;
const scales = computed(() => {
    const whole = new Map();
    for (const book of isMoney.value ? books.value.filter(({ currency }) => currency !== null) : []) {
        let lines = [];
        const close = () => {
            const top = Math.max(0, ...lines.flatMap((line) => [size(line[leading.value]), size(line.prior)]));
            if (lines.length > 1 && top > 0) lines.forEach((line) => whole.set(line.key, top));
            lines = [];
        };
        for (const line of book.rows) {
            if (line.level === 'heading') close();
            else if (line.level !== 'total' && line[leading.value] != null) lines.push(line);
        }
        close();
    }

    return whole;
});
const hasBefore = computed(() => props.rows.some((line) => size(line.prior) > 0));
const hasBars = computed(() => scales.value.size > 0);
const wide = (line, value) => (value == null || !scales.value.has(line.key) ? null : Math.min(100, (size(value) / scales.value.get(line.key)) * 100));

/** Which headings are folded, by the row they are; and which lines lie under a folded one. */
const KEY = 'premier.folded';
const read = () => { try { const kept = JSON.parse(globalThis.localStorage?.getItem(KEY) ?? '[]'); return Array.isArray(kept) ? kept : []; } catch { return []; } };
/** What a heading is known by from one visit to the next: the statement, whose it is and its own words. */
const known = (line) => [props.caption, line.company ?? '', line.line ?? ''].join('|');
const kept = reactive(new Set(read()));
/** A line is known in its book by the place it has among the rows. */
const folded = { has: (key) => key !== undefined && kept.has(known(statement.value.rows[key])) };
function turn(line) {
    const name = known(line);
    if (kept.has(name)) kept.delete(name); else kept.add(name);
    try { globalThis.localStorage?.setItem(KEY, JSON.stringify([...kept])); } catch { /* A browser that keeps nothing keeps it for this page. */ }
}
const sections = computed(() => {
    const under = new Map(), folds = new Set(), answers = new Set(), parts = new Set();
    for (const book of books.value) {
        // The two sides of a balance sheet are one answer said twice; any other statement ends in its answer.
        const sides = book.rows.filter(({ level, line }) => level === 'total' && ['Total assets', 'Total liabilities and equity'].includes(line));
        for (const one of sides.length === 2 ? sides : [book.rows.findLast((line) => line.level === 'total' && !isLack(line))]) answers.add(one?.key);
        // A total with the whole of its heading still to come after it is one of its parts, and is said more quietly.
        let whole = false;
        for (const line of [...book.rows].reverse()) {
            if (line.level === 'heading') whole = false;
            else if (isWhole(line)) whole = true;
            else if (line.level === 'total' && whole) parts.add(line.key);
        }
        let over = null, lines = [];
        for (const line of book.rows) {
            if (line.level === 'heading') { over = line; lines = []; continue; }
            // A total that closes one line says that line again.
            if (line.level === 'total' && over && lines.length === 1 && !answers.has(line.key)) parts.add(line.key);
            if (line.level === 'total') { if (over && lines.length > 1) { folds.add(over.key); lines.forEach((one) => under.set(one.key, over.key)); } over = null; continue; }
            if (over) lines.push(line);
        }
    }
    return { under, folds, answers, parts };
});
const notes = ref([]);
const isGone = (line) => folded.has(sections.value.under.get(line.key));

/** A sentence that is noted at several lines is said once under the statement, and each of those lines wears its number. A few words stay where they are. */
const SENTENCE = 60;
const noted = computed(() => {
    const times = new Map();
    statement.value.rows.forEach((line) => { const words = inLocale(line, 'note', locale.value); if (words?.length > SENTENCE) times.set(words, (times.get(words) ?? 0) + 1); });

    return [...times].filter(([, many]) => many > 1).map(([words]) => words);
});
const markOf = (line) => noted.value.indexOf(inLocale(line, 'note', locale.value)) + 1;

/** Under the line's name: whose charge it is, which rule made it, and how or why not. */
const beneath = (line) => [
    asWritten(inLocale(line, 'place', locale.value)),
    line.rule ? t('reports.byRule', { rule: asWritten(inLocale(line, 'rule', locale.value)), version: line.rule_version }) : null,
    markOf(line) ? null : isolateFigures(inLocale(line, 'note', locale.value) ?? ''),
].filter(Boolean);
</script>

<template>
    <table class="statement">
        <caption class="sr-only">{{ caption }}</caption>
        <thead>
            <tr>
                <th scope="col" class="name">{{ inLocale(name, 'label', locale) }}</th>
                <td v-if="hasBars" class="bar" aria-hidden="true">{{ t(hasBefore ? 'records.ofItsPartBefore' : 'records.ofItsPart') }}</td>
                <th v-for="column in figures" :key="column.id" scope="col" class="figure" :class="{ 'figure--leading': column.id === leading }">
                    {{ inLocale(column, 'label', locale) }}
                </th>
            </tr>
        </thead>
        <tbody v-for="book in books" :key="book.key">
            <tr class="is-owner">
                <th :colspan="across" scope="rowgroup">
                    <span class="owner"><bdi>{{ inLocale(book.rows[0], 'company', locale) }}</bdi><bdi v-if="book.currency" class="owner__currency">{{ book.currency }}</bdi></span>
                </th>
            </tr>
            <template v-for="line in book.rows" :key="line.key">
                <tr v-if="!isGone(line)" :class="[`is-${line.level}`, { 'is-answer': sections.answers.has(line.key), 'is-part': sections.parts.has(line.key), 'is-lack': isLack(line) }]">
                    <th :scope="alone(line) ? 'rowgroup' : 'row'" :colspan="alone(line) ? across : null" class="name">
                        <span class="said" :class="{ 'said--coded': line.account }">
                            <span v-if="line.account" class="said__code"><bdi>{{ line.account }}</bdi></span>
                            <span class="said__name">
                                <router-link v-if="opens(documentOf(line))" :to="documentOf(line)">{{ isolateFigures(inLocale(line, 'line', locale)) }}</router-link>
                                <button v-else-if="sections.folds.has(line.key)" type="button" class="fold" :aria-expanded="!folded.has(line.key)" @click="turn(line)"><UiIcon name="down" :size="16" />{{ isolateFigures(inLocale(line, 'line', locale)) }}</button>
                                <span v-else-if="isLack(line)" class="lack"><UiIcon name="alert" :size="18" />{{ isolateFigures(inLocale(line, 'line', locale)) }}</span>
                                <template v-else>{{ isolateFigures(inLocale(line, 'line', locale)) }}</template>
                                <a v-if="markOf(line)" class="said__mark num" :href="`#${id}-${markOf(line)}`" :aria-label="t('reports.noteUnder', { n: markOf(line) })" @click.prevent="notes.at(markOf(line) - 1)?.focus()">{{ markOf(line) }}</a>
                            </span>
                            <span v-for="(words, at) in beneath(line)" :key="at" class="said__under">{{ words }}</span>
                        </span>
                    </th>
                    <template v-if="!alone(line)">
                        <td v-if="hasBars" class="bar" aria-hidden="true">
                            <span v-if="line.level !== 'total' && wide(line, line[leading]) !== null" class="bar__bed" :class="{ 'hue-coral': decimalSign(line[leading]) < 0 }"><i class="bar__now" :style="{ inlineSize: `${wide(line, line[leading])}%` }" /><i v-if="wide(line, line.prior)" class="bar__before" :style="{ insetInlineStart: `${wide(line, line.prior)}%` }" /></span>
                        </td>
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
                <tr v-if="argued(line).length && !isGone(line)" class="is-argued">
                    <td :colspan="across">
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
        <tfoot v-if="noted.length > 0">
            <tr><td :colspan="across"><ol class="noted"><li v-for="(words, at) in noted" :id="`${id}-${at + 1}`" :key="words" ref="notes" tabindex="-1"><span class="said__mark num" aria-hidden="true">{{ at + 1 }}</span><span>{{ isolateFigures(words) }}</span></li></ol></td></tr>
        </tfoot>
    </table>
</template>

<style scoped>
/* A paper: the lines close under each other, a heading large over them, and a total on a band of its own. The last total is the answer. */
.statement { width: 100%; border-collapse: separate; border-spacing: 0; padding: 0 var(--space-3) var(--space-3); font-size: var(--type-1); line-height: var(--leading-body); }
.statement th { font-weight: var(--weight-text); text-align: start; }
.statement th, .statement td { padding: var(--space-2) var(--space-3); vertical-align: middle; color: var(--text); }
.statement thead :is(th, td) { padding-block: var(--space-4) var(--space-3); font-size: var(--type-1); color: var(--text-3); border-block-end: 1px solid var(--line); }
.statement .figure { text-align: var(--side-of-figures); white-space: nowrap; font-size: var(--type-2); font-variant-numeric: tabular-nums; }
.statement thead .figure { white-space: normal; font-size: var(--type-1); }
.statement td.figure--leading { font-weight: var(--weight-name); }
.statement td.figure:not(.figure--leading) { color: var(--text-2); }
.figure__nought { color: var(--text-subtle); }

.owner { display: flex; justify-content: space-between; align-items: baseline; gap: var(--space-4); font-size: var(--type-3); font-weight: var(--weight-lead); }
.owner__currency { font-size: var(--type-1); font-weight: var(--weight-text); color: var(--text-3); }
.statement .is-owner th { padding-block: var(--space-4) var(--space-2); }
.statement tbody + tbody .is-owner th { padding-block-start: var(--space-7); }

/* The account's code keeps a column of its own, so that the names under one another line up. */
.said { display: grid; }
.said--coded { grid-template-columns: 4rem minmax(0, 1fr); }
.said--coded .said__under { grid-column: 2; }
.said__code { font-size: var(--type-1); color: var(--text-3); font-variant-numeric: tabular-nums; }
.said__name, .said__under { min-width: 0; overflow-wrap: anywhere; }
.said__name a { color: inherit; text-decoration-line: underline; text-underline-offset: 3px; }
.said__under { max-width: 62ch; font-size: var(--type-0); font-weight: var(--weight-text); line-height: var(--leading-body); color: var(--text-3); }

/* The number of a note that stands under the statement: at the lines it is true of, and before its words. */
.said__mark { display: inline-grid; place-items: center; flex: none; inline-size: var(--space-5); block-size: var(--space-5); margin-inline-start: var(--space-2); border-radius: var(--corner-pill); background: var(--ring-rest); color: var(--text-2); font-size: var(--type-0); font-weight: var(--weight-word); text-decoration: none; vertical-align: middle; }
.said__name .said__mark { text-decoration: none; }
.noted { display: grid; gap: var(--space-2); margin: 0; padding: var(--space-3) 0; list-style: none; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-2); }
.noted li { display: flex; gap: var(--space-3); max-inline-size: 92ch; }
.noted .said__mark { margin: 0; }

/* How much of the largest line: its bar, and a stroke where it stood before. */
.statement .bar { inline-size: 26%; }
.bar__bed { position: relative; display: block; block-size: 12px; border-radius: var(--corner-pill); background: var(--ring-rest); }
.bar__now { display: block; min-inline-size: 3px; block-size: 100%; border-radius: var(--corner-pill); background: linear-gradient(90deg, var(--hue-lit, var(--violet-lit)), var(--hue, var(--violet-hue))); }
.bar__before { position: absolute; inset-block: -3px; inline-size: 3px; margin-inline-start: -1px; border-radius: var(--corner-pill); background: var(--text); box-shadow: 0 0 0 2px var(--tile); }

.fold { display: inline-flex; align-items: center; gap: var(--space-2); min-block-size: 32px; padding: 0; border: 0; background: none; color: inherit; font: inherit; text-align: start; cursor: pointer; }
.fold > :first-child { transition: rotate var(--time-quick) var(--spring); }
.fold[aria-expanded='false'] > :first-child { rotate: 90deg; }
html:not([dir='rtl']) .fold[aria-expanded='false'] > :first-child { rotate: -90deg; }
.fold:hover { text-decoration: underline; text-underline-offset: 4px; }
.statement .is-heading th { padding-block: var(--space-4) var(--space-1); }
.is-heading .said__name { font-size: var(--type-2); font-weight: var(--weight-name); }
.statement .is-total > * { padding-block: var(--space-3); font-weight: var(--weight-name); background: var(--up); }
.statement .is-part > :is(*, :first-child, :last-child) { padding: var(--space-2) var(--space-3) var(--space-3); border-radius: 0; background: none; border-block-end: 1px solid var(--line); }
.statement .is-total > :first-child { border-start-start-radius: var(--corner-inner); border-end-start-radius: var(--corner-inner); padding-inline-start: var(--space-4); }
.statement .is-total > :last-child { border-start-end-radius: var(--corner-inner); border-end-end-radius: var(--corner-inner); padding-inline-end: var(--space-4); }
.statement .is-total:not(.is-part) .said__name { font-size: var(--type-2); }
.statement .is-total:not(.is-part) td.figure--leading { font-size: var(--type-3); font-weight: var(--weight-lead); }
.statement .is-answer .said__name { font-size: var(--type-3); font-weight: var(--weight-lead); }
.statement .is-answer td.figure--leading { font-size: var(--type-4); }
.statement .is-total + .is-total:not(.is-part) > * { border-block-start: 6px solid var(--tile); background-clip: padding-box; }
/* What the books lack: coral at its edge and in its mark, and its words in ink. */
.statement .is-lack > * { background: color-mix(in srgb, var(--coral-hue) 16%, var(--tile)); }
.statement .is-lack > :first-child { box-shadow: inset var(--lack, 5px) 0 0 var(--coral-hue); }
html[dir='rtl'] .statement .is-lack > :first-child { --lack: -5px; }
.lack { display: inline-flex; align-items: center; gap: var(--space-2); }
.lack > :first-child { flex: none; color: var(--coral-ink); }
.statement tbody .is-answer > :is(th.name, td.bar, td.figure) { background: var(--bone); color: var(--on-bone); }
.statement .is-answer .said__under, .statement .is-answer :deep(:is(.num, .num *)) { color: inherit; }
.statement .is-memo > * { color: var(--text-3); }

/* In words somebody wrote, so at the size and the width words are read at. */
.statement .is-argued td { padding-block: 0 var(--space-3); }
.argued { display: grid; gap: var(--space-2); margin: 0; }
.argued__point { display: grid; grid-template-columns: 9rem minmax(0, 68ch); gap: 0 var(--space-4); }
.argued dt { font-size: var(--type-1); color: var(--text-3); }
.argued dd { margin: 0; font-size: var(--type-1); text-align: start; overflow-wrap: anywhere; }

/* On a phone the name and one figure share a line, and each other figure has a line of its own. */
@media (max-width: 640px) {
    .statement, .statement tbody { display: block; }
    .statement tr { display: flex; flex-wrap: wrap; justify-content: space-between; gap: var(--space-1) var(--space-3); padding: var(--space-2) var(--space-4); }
    .statement { padding-inline: 0; }
    .statement thead { display: block; border-block-end: 1px solid var(--line); }
    .statement .bar { order: 3; flex: 1 1 100%; inline-size: auto; }
    .statement thead .bar, .statement .bar:empty, .statement .is-total .bar { display: none; }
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
    .statement tfoot { display: block; }
    .statement .is-owner { padding-block: var(--space-4) var(--space-2); }
    .statement .is-heading { padding-block: var(--space-4) var(--space-1); }
    .statement .is-argued { padding-block: var(--space-1) var(--space-3); }
    .statement .is-argued td { padding: 0; }
    .argued { gap: var(--space-2); }
    .argued__point { grid-template-columns: minmax(0, 1fr); }
    .statement .is-total { font-weight: var(--weight-name); }
    .statement .is-total:not(.is-part) { margin-inline: var(--space-2); padding: var(--space-3); border-radius: var(--corner-inner); background: var(--up); }
    /* The row is the band here, so its cells have none of their own. */
    .statement tbody tr.is-total.is-total > :is(*, :first-child, :last-child) { padding: 0; border: 0; background: none; box-shadow: none; }
    .statement .is-total + .is-total { margin-block-start: var(--space-2); }
    .statement .is-total.is-answer:not(.is-part) { background: var(--bone); }
    .statement .is-total.is-lack:not(.is-part) { background: color-mix(in srgb, var(--coral-hue) 16%, var(--tile)); }
}
</style>
