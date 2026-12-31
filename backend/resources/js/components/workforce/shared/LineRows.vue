<script setup>
/*
 * Rows of one kind in a panel: people, work, results, requests, times. The room round a row holds it apart from the
 * next, and nothing is ruled between two of them. `two` stands them in two columns where there is room.
 *
 *     <LineRows :label="…"><OrderRow v-for="…" /></LineRows>
 */
defineProps({
    label: { type: String, default: null },
    two: { type: Boolean, default: false },
});
</script>

<template>
  <div class="rows"><ul class="rows__list" :class="{ 'rows__list--two': two }" :aria-label="label"><slot /></ul></div>
</template>

<style scoped>
/* A row answers to the width of its list and not to the window: the same row stands on a page and in a column beside one. */
.rows { container: rows / inline-size; min-width: 0; padding-inline: var(--table-inset, 0); }
.rows__list { display: grid; grid-template-columns: minmax(0, 1fr); margin: 0; padding: 0; list-style: none; }
@container rows (min-width: 56rem) { .rows__list--two { grid-template-columns: repeat(2, minmax(0, 1fr)); column-gap: var(--space-7); }
    /* Two beside each other begin on one line, whichever says more. */
    .rows__list--two > :slotted(*) { align-content: start; }
}
</style>
