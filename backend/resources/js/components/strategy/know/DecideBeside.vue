<script setup>
/*
 * A long list and the word that is said about what is ticked in it. At a desk the word stands beside the list and stays in sight while the
 * list runs on, so that nobody ticks at the foot and goes back to the head to say it; in less room it stands over the list, and on a phone it comes along once
 * something is ticked.
 *
 *     <DecideBeside><template #word v-if="mayDecide"><DecideChosen … /></template> … the list … </DecideBeside>
 */
</script>

<template>
  <div class="beside" :class="{ 'beside--word': $slots.word }">
    <div v-if="$slots.word" class="beside__word"><slot name="word" /></div>
    <div class="beside__list"><slot /></div>
  </div>
</template>

<style scoped>
.beside, .beside__list { display: grid; align-content: start; gap: var(--space-3); min-width: 0; }
@media (max-width: 640px) {
  .beside__word:has(.chosen__acts) { position: sticky; inset-block-start: calc(var(--frame-bar) + var(--space-2)); z-index: 1; }
}
@media (min-width: 1100px) {
  .beside--word { grid-template-columns: minmax(0, 1fr) minmax(0, 19rem); align-items: start; }
  .beside__word { grid-column: 2; grid-row: 1; position: sticky; inset-block-start: calc(var(--frame-bar) + var(--space-3)); }
  .beside__list { grid-column: 1; grid-row: 1; }
}
</style>
