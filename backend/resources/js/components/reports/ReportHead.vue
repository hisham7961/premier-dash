<script setup>
/*
 * The head of a report: what it is and how it is to be read, with its answer drawn beside it and what may be done with it at its foot.
 *
 *     <ReportHead :name="label(report)" :says="…" :drawn="t('records.answers')">
 *         <template #drawing><Against … /></template>
 *         <template #acts>…</template>
 *         what stands under it: the notes, the choices
 *     </ReportHead>
 *
 * It is the leading piece of the window: black in the light theme too. Without a drawing it is as low as its words.
 */
import Piece from '../layout/Piece.vue';

defineProps({
    name: { type: String, required: true },
    says: { type: String, default: null },
    /** One line over the drawing: what it is of. */
    drawn: { type: String, default: null },
});
</script>

<template>
  <Piece as="header" hue="ink" class="rh" :class="{ 'rh--drawn': $slots.drawing }">
    <div class="rh__is">
      <h2 class="rh__name">{{ name }}</h2>
      <p v-if="says" class="rh__says">{{ says }}</p>
      <div class="rh__more"><slot /></div>
    </div>
    <div v-if="$slots.drawing" class="rh__drawing"><p v-if="drawn" class="rh__drawn">{{ drawn }}</p><slot name="drawing" /></div>
    <div v-if="$slots.acts" class="rh__acts"><slot name="acts" /></div>
  </Piece>
</template>

<style scoped>
.rh { --control-ground: var(--up); display: grid; gap: var(--space-4) var(--space-6); padding: var(--space-5); }
.rh__is { display: flex; flex-direction: column; min-inline-size: 0; }
.rh__name { margin: 0; font-size: var(--figure-large); font-weight: var(--weight-lead); line-height: var(--leading-head); text-wrap: balance; }
.rh__says { margin: var(--space-2) 0 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-2); }
.rh__more :deep(.note__lines) { white-space: normal; text-wrap: pretty; }
.rh__more { margin-block-start: auto; padding-block-start: var(--space-3); }
.rh__drawing { min-inline-size: 0; }
.rh__drawn { margin: 0 0 var(--space-3); font-size: var(--type-2); font-weight: var(--weight-word); color: var(--text-2); }
.rh__acts { display: flex; flex-wrap: wrap; align-items: center; gap: var(--space-2); padding-block-start: var(--space-4); border-block-start: 1px solid var(--line); }
@media (min-width: 1100px) { .rh--drawn { grid-template-columns: minmax(0, 5fr) minmax(0, 8fr); } .rh--drawn .rh__acts { grid-column: 1 / -1; } }
/* On a phone the drawing comes before how it was counted. */
@media (max-width: 640px) {
    .rh { padding: var(--space-4); gap: var(--space-4); }
    .rh__name { font-size: var(--figure-middle); }
    .rh--drawn .rh__is { display: contents; }
    .rh--drawn .rh__says { margin-block-start: calc(-1 * var(--space-3)); }
    .rh--drawn .rh__more { order: 1; padding-block: 0; }
    .rh--drawn .rh__acts { order: 2; }
}
</style>
