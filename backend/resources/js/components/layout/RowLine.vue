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
 * A row whose standing is the usual one says nothing there: a word repeated on every row hides the one that differs.
 *
 * The same part draws the row in a narrow window, where a table cannot stand: it is already two lines and no cell of
 * it is a column of its own.
 */
defineProps({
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
    /** What is not ordinary about it, in the server's own words. Empty on an ordinary row. */
    standing: { type: Array, default: () => [] },
    /** Said of the figure where the column needs naming, for a screen reader. */
    figureLabel: { type: String, default: null },
});
</script>

<template>
  <span class="line">
    <span class="line__name" dir="auto"><span v-if="nameLabel" class="sr-only">{{ nameLabel }}</span>{{ name }}</span>
    <span class="line__figure figure-column">
      <span v-if="figureLabel" class="sr-only">{{ figureLabel }}</span>
      <slot />
    </span>
    <span class="line__under">
      <bdi v-if="mark" class="line__mark num">{{ mark }}</bdi>
      <span v-if="when" class="line__when"><bdi>{{ when }}</bdi></span>
      <slot name="under" />
    </span>
    <span v-if="standing.filter(Boolean).length > 0" class="line__standing">
      <span v-for="word in standing.filter(Boolean)" :key="word">{{ word }}</span>
    </span>
  </span>
</template>

<style scoped>
.line {
    display: grid;
    grid-template-columns: minmax(0, 1fr) auto;
    align-items: baseline;
    gap: var(--space-1) var(--space-4);
    min-width: 0;
}
.line__name { font-size: var(--type-2); font-weight: 500; overflow-wrap: anywhere; }
.line__figure { font-size: var(--type-2); text-align: end; white-space: nowrap; }
.line__under { display: flex; flex-wrap: wrap; align-items: baseline; gap: var(--space-1) var(--space-3); min-width: 0; font-size: var(--type-1); color: var(--text-3); }
.line__mark { font-variant-numeric: tabular-nums; }
.line__when { white-space: nowrap; }
.line__standing { display: flex; flex-wrap: wrap; justify-content: flex-end; gap: var(--space-1) var(--space-3); font-size: var(--type-1); color: var(--text-2); text-align: end; }
</style>
