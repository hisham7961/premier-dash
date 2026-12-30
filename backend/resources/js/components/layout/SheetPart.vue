<script setup>
/*
 * A part of a sheet: its name and a word about it, and what it holds. Space and the name tell one part from the next, and no line is ruled between them.
 *
 * `beside` puts the name into a column of its own, for a form or a record whose parts are few lines each. `flush` lets a
 * table or a list run to the edges; its text keeps the line of the heading by itself.
 */
import { computed, inject, useId } from 'vue';
import NoteLine from '../ui/NoteLine.vue';

const props = defineProps({
    title: { type: String, default: null },
    note: { type: String, default: null },
    flush: { type: Boolean, default: false },
    beside: { type: Boolean, default: false },
    level: { type: Number, default: 3 },
});

const heading = useId();
const step = inject('sheet.step', null);
const stands = computed(() => (step?.value ? Math.min(props.level, step.value) : props.level));
</script>

<template>
  <section class="part" role="group" :class="{ 'part--flush': flush, 'part--beside': beside }" :aria-labelledby="title ? heading : null">
    <header v-if="title || $slots.acts" class="part__head">
      <div class="part__names">
        <component :is="`h${stands}`" v-if="title" :id="heading" class="part__title">{{ title }}</component>
        <NoteLine v-if="note" :notes="[note]" />
      </div>
      <slot name="acts" />
    </header>
    <div class="part__body"><slot /></div>
  </section>
</template>

<style scoped>
.part { min-width: 0; padding: var(--space-4) var(--table-inset) var(--space-5); }
.part + .part { padding-block-start: var(--space-6); }
.part__head { display: flex; flex-wrap: wrap; align-items: flex-start; justify-content: space-between; gap: var(--space-2) var(--space-4); margin-block-end: var(--space-3); }
.part__names { flex: 1 1 12rem; min-width: 0; }
.part__title { margin: 0; font-size: var(--type-2); line-height: var(--leading-head); font-weight: var(--weight-name); }
.part__body { min-width: 0; }
.part:not(.part--flush) .part__body { --table-inset: 0px; }
.part--beside .part__body { display: grid; align-content: start; gap: var(--space-4); }
/* What says that nothing is there yet is a line of the part and not a box in it. */
.part:not(.part--flush) .part__body :deep(.state--line) { padding: 0; background: none; box-shadow: none; }
/* A button is as wide as its words, wherever it stands. */
.part--beside .part__body > :deep(:is(button, a)) { justify-self: start; }
/* A table of a part is short: its head goes with it and has the ground of the part. */
.part--flush .part__body :deep(.table thead th) { position: static; background: none; }
.part--flush .part__body :deep(.table-wrap:not(.table-wrap--runs)) { background: none; }
@media (max-width: 640px) { .part--flush .part__body { --table-ground: transparent; } }
.part--flush { padding-inline: 0; padding-block-end: var(--space-3); }
.part--flush .part__head { padding-inline: var(--table-inset); }
/* The sheet's own width, not the window's: the same part stands on a page and beside a register. */
@container (min-width: 44rem) {
    .part--beside { display: grid; grid-template-columns: minmax(10rem, 1fr) minmax(0, 2.4fr); gap: var(--space-6); }
    .part--beside .part__head { display: grid; align-content: start; justify-items: start; margin: 0; }
    .part--beside .part__body:only-child { grid-column: 1 / -1; }
}
</style>
