<script setup>
/*
 * How a record of this center opens: the face or the sign of whatever it is, where it stands in one large word with its
 * shape, what there is to know of it now, and what its reader can do. The name of the record stands in the bar already.
 *
 *     <LeadTile :who="one.who" :over="…" asks>
 *         <template #state><StateMark … /></template>
 *         <template #figure><Gauge … /></template>
 *         <template #acts><UiButton … /></template>
 *         what is said of it
 *     </LeadTile>
 *
 * `asks` puts it on the signal: it waits for the word of whoever reads it. Then nothing else of the page is on it.
 */
import OpenableName from '../../OpenableName.vue';
import WhoFace from './WhoFace.vue';

defineProps({
    who: { type: Object, default: null },
    size: { type: Number, default: 72 },
    /** What kind of thing it is, quiet over the state. */
    over: { type: String, default: null },
    /** Where that leads, as to the page of the employee it speaks of. */
    to: { type: [String, Object], default: null },
    /** It waits for the reader. */
    asks: { type: Boolean, default: false },
    label: { type: String, default: null },
});
</script>

<template>
  <section class="lead" :class="{ 'on-signal': asks }" :aria-label="label">
    <div class="lead__in">
      <WhoFace v-if="who" class="lead__face" :who="who" :size="size" />
      <div class="lead__words">
        <p v-if="over" class="lead__over"><OpenableName :to="to"><bdi>{{ over }}</bdi></OpenableName></p>
        <div v-if="$slots.state" class="lead__state"><slot name="state" /></div>
        <div class="lead__says"><slot /></div>
        <div v-if="$slots.acts" class="lead__acts"><slot name="acts" /></div>
      </div>
      <div v-if="$slots.figure" class="lead__figure"><slot name="figure" /></div>
    </div>
  </section>
</template>

<style scoped>
.lead { container: lead / inline-size; min-width: 0; padding: var(--space-5); border-radius: var(--corner-tile); }
.lead:not(.on-signal) { --control-ground: var(--up); background: var(--tile); color: var(--text); }
.lead__in { display: grid; grid-template-columns: minmax(0, 1fr); gap: var(--space-4) var(--space-5); align-items: start; }
.on-signal .lead__face { --surface-sunken: transparent; --brand-50: transparent; }
.lead__words { display: grid; gap: var(--space-2); min-width: 0; align-content: start; justify-items: start; }
.lead__over { margin: 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-3); overflow-wrap: anywhere; }
.lead__state { font-size: var(--type-4); line-height: var(--leading-head); }
.lead__state :deep(.chip) { padding: 0; min-height: 0; border: 0; background: none; font-size: inherit; line-height: inherit; font-weight: 400; }
.lead__state :deep(.chip--positive) { color: inherit; }
.lead__says { display: grid; gap: var(--space-2); justify-items: start; min-width: 0; max-width: 68ch; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-2); overflow-wrap: anywhere; }
.lead__says :deep(p), .lead__says :deep(ul) { margin: 0; padding: 0; list-style: none; }
.lead__says:empty { display: none; }
.lead__acts { display: flex; flex-wrap: wrap; gap: var(--space-2); margin-block-start: var(--space-3); }
.lead__figure { min-width: 0; }
@container lead (min-width: 34rem) {
    .lead__in:has(> .lead__face) { grid-template-columns: auto minmax(0, 1fr); }
    .lead__figure { grid-column: -2; }
}
@container lead (min-width: 52rem) {
    .lead__in:has(> .lead__figure) { grid-template-columns: minmax(0, 1fr) minmax(16rem, 24rem); }
    .lead__in:has(> .lead__face):has(> .lead__figure) { grid-template-columns: auto minmax(0, 1fr) minmax(16rem, 24rem); }
}
@media (max-width: 640px) { .lead { padding: var(--space-4); } }
</style>
