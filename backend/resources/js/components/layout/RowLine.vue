<script setup>
/*
 * One row of a register, read as a line rather than as seven columns: what it is, and the two figures that decide
 * whether it is the row somebody wants.
 *
 *     <RowLine :name="row.customer.name" :mark="row.number" :when="date" :standing="['Not delivered']">
 *         <FigureText :value="row.amount_total" :currency="row.currency" />
 *     </RowLine>
 *
 * The name and the figure share the first line, so the eye runs down one edge for the names and the other for the
 * amounts. Under them stand the mark the document is filed by, the day it bears, and what is not ordinary about it.
 * A row whose standing is the usual one says nothing there: a word repeated on every row hides the one that differs. How far a document has
 * gone (`gone`) is a short bar with its word beside it: the bar is seen from afar, and the word is what says it.
 *
 * What stands under its figure and is read with it goes into the slot `beside`: what is still open of what it comes to.
 *
 * The same part draws the row in a narrow window, where a table cannot stand: it is already two lines and no cell of
 * it is a column of its own.
 */
import { computed } from 'vue';
import { formatDate, formatNumber } from '../../lib/format.js';
import { useI18n } from '../../i18n/index.js';

const props = defineProps({
    name: { type: String, required: true },
    /**
     * What the name is, for a screen reader: the customer, the supplier, the party. A register read as lines has no
     * column heading over the name, so the word that heading carried — and that the business profile renames — is said
     * here instead of being lost with the column.
     */
    nameLabel: { type: String, default: null },
    /** What it is filed by: an order number, a reference. Set in digits that do not shift.  */
    mark: { type: String, default: null },
    /** The day it bears. */
    when: { type: String, default: null },
    /** What is not ordinary about it, in the server's own words; empty on an ordinary row. Words, or `{ word, hue, rests }`: amber where somebody should look, coral what is late, and `rests` for one that only says what the row is. */
    standing: { type: Array, default: () => [] },
    /** The day it bears as the server sent it: it then stands before the row as a leaf of the calendar, and `when` is only read aloud. */
    day: { type: String, default: null },
    /** One more thing of the row that is read with it, in words: the day it is due. */
    also: { type: String, default: null },
    /** How far it has gone, `{ word, at, hue, waits }` for each step it has: `done`, `part`, `none`, `off`. One that `waits` is read first. */
    gone: { type: Array, default: () => [] },
    hue: { type: String, default: 'teal' },
    /** Said of the figure where the column needs naming, for a screen reader. */
    figureLabel: { type: String, default: null },
    /** What stands at its end is words and no figure: they may break, and in a narrow window they have a line of their own under the name. */
    words: { type: Boolean, default: false },
});

const { locale } = useI18n();
/** The day and the month of the leaf, taken out of the date as it is written everywhere else, so that the zone is the same. */
const leaf = computed(() => {
    if (!props.day) return null;
    const words = formatDate(props.day, locale.value).replace(/[\u200e\u200f\u2066-\u2069]/g, '');
    const [year, number] = [words.match(/\d{4}/)?.[0] ?? '', words.match(/(?<!\d)\d{1,2}(?!\d)/)?.[0]];
    if (!number) return null;

    return { number: formatNumber(Number(number), { locale: locale.value }), month: words.replace(year, '').replace(/(?<!\d)\d{1,2}(?!\d)/, '').replace(/[,،\s]+/g, ' ').trim(), year: year === String(new Date().getFullYear()) ? null : year };
});
</script>

<template>
  <span class="line" :class="[`hue-${hue}`, { 'line--day': leaf, 'line--words': words, 'line--long': standing.filter(Boolean).length === 0 && !$slots.beside, 'line--beside': $slots.beside }]">
    <span v-if="leaf" class="line__leaf" aria-hidden="true"><b class="num">{{ leaf.number }}</b><span>{{ leaf.month }}</span></span>
    <span class="line__name" dir="auto"><span v-if="nameLabel" class="sr-only">{{ nameLabel }}</span><bdi>{{ name }}</bdi></span>
    <span class="line__figure figure-column">
      <span v-if="figureLabel" class="sr-only">{{ figureLabel }}</span>
      <slot />
    </span>
    <span class="line__under">
      <bdi v-if="mark" class="line__mark num">{{ mark }}</bdi>
      <span v-if="when" class="line__when" :class="{ 'sr-only': leaf && !leaf.year }"><bdi>{{ when }}</bdi></span>
      <span v-if="also" class="line__when"><bdi>{{ also }}</bdi></span>
      <span v-for="one in gone" :key="one.word" class="line__gone" :class="[one.hue ? `hue-${one.hue}` : null, { 'line__gone--waits': one.waits }]"><i :class="`is-${one.at}`" aria-hidden="true" />{{ one.word }}</span>
      <slot name="under" />
    </span>
    <span v-if="standing.filter(Boolean).length > 0 || $slots.beside" class="line__standing">
      <strong v-if="$slots.beside" class="line__beside"><slot name="beside" /></strong>
      <span v-for="one in standing.filter(Boolean)" :key="one.word ?? one" :class="[`hue-${one.hue ?? 'amber'}`, { 'is-resting': one.rests }]">{{ one.word ?? one }}</span>
    </span>
  </span>
</template>

<style scoped>
.line { display: grid; grid-template-columns: minmax(0, 1fr) auto; align-items: baseline; gap: var(--space-1) var(--space-4); min-width: 0; }
.line--day { grid-template-columns: 52px minmax(0, 1fr) auto; column-gap: var(--space-3); }
/* A leaf of the calendar. On the row that is read it is the lightest thing of the black row, and of the lit one. */
.line__leaf { grid-row: 1 / span 2; align-self: center; display: grid; align-content: center; justify-items: center; block-size: 48px; padding-block-end: var(--space-1); border-radius: var(--corner-small); background: var(--up); font-size: var(--type-0); line-height: var(--leading-tight); color: var(--text-2); white-space: nowrap; }
.line__leaf b { font-size: var(--type-3); font-weight: var(--weight-lead); line-height: var(--leading-tight); color: var(--text); }
[aria-current='true'] .line__leaf, [aria-current='true'] .line__leaf b { background-color: var(--bone); color: var(--on-bone); }
.line__name { font-size: var(--type-2); font-weight: var(--weight-name); line-height: var(--leading-head); overflow-wrap: anywhere; }
/* As wide in every row, and kept to the side of the figures, so that the points stand under each other in both languages. */
.line__figure { min-inline-size: 142px; font-size: var(--type-2); font-weight: var(--weight-figure); text-align: var(--side-of-figures); white-space: nowrap; }
.line__figure :deep(.fig__after) { font-weight: var(--weight-text); }
.line__under { display: flex; flex-wrap: wrap; align-items: center; gap: var(--space-1) var(--space-3); min-width: 0; font-size: var(--type-0); color: var(--text-3); }
.line__mark { font-variant-numeric: tabular-nums; }
.line__when { white-space: nowrap; }
/* The way of the document in short: one bar for each of its stations. */
.line__gone { display: inline-flex; align-items: center; gap: var(--space-1); white-space: nowrap; }
.line__gone--waits { color: var(--text); font-weight: var(--weight-word); }
/* Where nothing stands at its end the line has the whole row, and asks for no more room than the row has. */
.line--long .line__under { grid-column: 1 / -1; inline-size: 0; min-inline-size: 100%; }
.line--long.line--day .line__under { grid-column-start: 2; }
.line__gone i { inline-size: 14px; block-size: 7px; border-radius: var(--corner-pill); background: var(--ring-rest); }
.line__gone .is-done { background: linear-gradient(180deg, var(--hue-lit), var(--hue)); }
.line__gone .is-part { background: repeating-linear-gradient(135deg, var(--hue) 0 2px, transparent 2px 4px); box-shadow: inset 0 0 0 1px var(--hue); }
.line__gone .is-off { opacity: 0.4; }
.line__standing { display: flex; flex-wrap: wrap; justify-content: flex-end; align-items: center; gap: var(--space-1) var(--space-2); font-size: var(--type-0); font-weight: var(--weight-word); color: var(--text-2); text-align: end; }
.line__standing > span { display: inline-flex; align-items: center; gap: var(--space-2); }
.line__standing > span::before { content: ''; flex: none; inline-size: 8px; block-size: 8px; border-radius: var(--corner-pill); background: var(--hue); }
.line__beside { font-weight: var(--weight-word); color: var(--text); white-space: nowrap; }
.line__standing > .is-resting::before { background: none; box-shadow: inset 0 0 0 1.5px var(--text-3); }
/* A card stands by itself: its name has the room, and its amount is as wide as it is. */
.line--words .line__figure { min-inline-size: 0; max-inline-size: 16rem; font-size: var(--type-1); font-weight: var(--weight-word); text-align: end; white-space: normal; }
@media (max-width: 640px) {
    .line__figure { min-inline-size: 0; }
    .line--words { grid-template-columns: minmax(0, 1fr); }
    .line--words.line--day { grid-template-columns: 52px minmax(0, 1fr); }
    .line--words :is(.line__figure, .line__standing) { grid-column: -2 / -1; justify-content: flex-start; max-inline-size: none; text-align: start; }
    /* What is read with the figure has a line of its own there, and never lies over the mark. */
    .line--beside :is(.line__under, .line__standing) { grid-column: 1 / -1; }
    .line--beside.line--day :is(.line__under, .line__standing) { grid-column-start: 2; }
    .line--beside .line__standing { justify-content: space-between; flex-direction: row-reverse; }
}
</style>
