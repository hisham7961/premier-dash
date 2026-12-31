<script setup>
/*
 * The papers of one record laid out: the long ones in the wide column, the short ones beside them. Each column keeps its own
 * heights, so a paper that opens pushes only what lies under it. On a phone the short ones follow the long.
 *
 *     <Desk> <Paper … /> <Paper … /> <template #side> <Paper … /> </template> </Desk>
 */
defineProps({
    /** Two columns of the same width, for papers of the same weight. */
    even: { type: Boolean, default: false },
});
</script>

<template>
  <div class="desk" :class="{ 'desk--even': even, 'desk--one': !$slots.side }">
    <div class="desk__main"><slot /></div>
    <div v-if="$slots.side" class="desk__side"><slot name="side" /></div>
  </div>
</template>

<style scoped>
.desk, .desk__main, .desk__side { display: grid; gap: var(--frame-gap); align-content: start; min-width: 0; }
.desk__main, .desk__side { grid-template-columns: minmax(0, 1fr); }
/* How wide a tile asks to be is for a grid of twelve: in a column of the desk it takes the column. */
.desk > div:not(:empty + .desk__side) > :deep(*) { grid-column: 1 / -1 !important; }
/* Where there are no long papers the short ones lie beside each other. */
.desk__main:empty { display: none; }
@media (min-width: 1000px) {
    .desk:not(.desk--one) { grid-template-columns: minmax(0, 7fr) minmax(0, 5fr); align-items: start; }
    .desk:has(> .desk__main:empty) { grid-template-columns: minmax(0, 1fr) !important; }
    .desk__main:empty + .desk__side { grid-template-columns: repeat(2, minmax(0, 1fr)); }
    .desk__main:empty + .desk__side > :deep(*) { grid-column: span 1 !important; }
    .desk--even:not(.desk--one) { grid-template-columns: repeat(2, minmax(0, 1fr)); }
}
</style>
