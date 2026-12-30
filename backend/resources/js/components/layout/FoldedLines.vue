<script setup>
/*
 * What is looked up and not watched, a line to each: its name, what it stands at, and it opens in its place. One heading over them, no box
 * round each. The parts are `legal/FoldedPart` with `says`; where the lines are narrow the value stands under its name.
 *
 *     <FoldedLines :title="t('admin.odoo.wayIn')" icon="recover">
 *         <FoldedPart :label="…" :says="…"> … </FoldedPart>
 *     </FoldedLines>
 */
import UiIcon from '../UiIcon.vue';

defineProps({
    title: { type: String, default: null },
    icon: { type: String, default: null },
    level: { type: Number, default: 3 },
});
</script>

<template>
  <section class="lines">
    <component :is="`h${level}`" v-if="title" class="lines__name"><UiIcon v-if="icon" :name="icon" :size="18" />{{ title }}</component>
    <div class="lines__each"><slot /></div>
  </section>
</template>

<style scoped>
.lines { display: grid; gap: var(--space-2); min-width: 0; }
.lines__name { display: flex; align-items: center; gap: var(--space-2); margin: 0; font-size: var(--type-2); font-weight: var(--weight-name); line-height: var(--leading-head); }
.lines__each { container-type: inline-size; --table-ground: transparent; --table-inset: 0px; }
.lines__each :deep(.fold--part) { border-radius: 0; border-block-start: 1px solid var(--line); }
.lines__each :deep(.fold--part > summary) { min-height: 52px; padding-block: var(--space-2); }
.lines__each :deep(.fold--part[open] > .fold__within) { padding-inline-start: var(--space-5); }
@container (min-width: 480px) {
  .lines__each :deep(.fold--part > summary) { grid-template-columns: auto minmax(0, 5fr) minmax(0, 6fr); gap: 0 var(--space-3); }
  .lines__each :deep(.fold--part > summary::before) { grid-row: 1; }
  .lines__each :deep(.fold--part > summary > .fold__says) { grid-column: 3; color: var(--text-2); }
}
</style>
