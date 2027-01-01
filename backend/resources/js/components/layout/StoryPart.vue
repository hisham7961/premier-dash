<script setup>
/* One part of a `Story`: its name, note and count on the thread, and what it tells beside them. */
import { useId } from 'vue';
import FigureText from '../ui/FigureText.vue';

defineProps({
    title: { type: String, required: true },
    note: { type: String, default: null },
    /** How many it holds, where the server counted them. */
    count: { type: Number, default: null },
    hue: { type: String, default: 'graphite' },
    /** Nobody can answer it yet: its bead is a ring and its thread is broken. */
    open: Boolean,
});
const heading = useId();
</script>

<template>
  <section class="part" :class="[`hue-${hue}`, { 'part--open': open }]" :aria-labelledby="heading">
    <header class="part__head">
      <h2 :id="heading" class="part__name">{{ title }}</h2>
      <p v-if="count !== null" class="part__count big"><FigureText :value="count" kind="count" /></p>
      <p v-if="note" class="part__note">{{ note }}</p>
    </header>
    <div class="part__tells"><slot /></div>
  </section>
</template>

<style scoped>
.part { --table-inset: 0px; position: relative; display: grid; gap: var(--space-3) var(--space-7); min-width: 0; padding-inline-start: var(--space-6); padding-block-end: var(--space-7); scroll-margin-block-start: var(--frame-bar); }
.part:last-child { padding-block-end: 0; }
/* The thread, from the bead of this part to the bead of the next. */
.part::before { content: ''; position: absolute; inset-block: 8px -8px; inset-inline-start: 5px; inline-size: 4px; border-radius: var(--corner-mark); background: color-mix(in srgb, var(--hue) 34%, transparent); }
.part:last-child::before { inset-block-end: 0; }
.part--open::before { background: repeating-linear-gradient(var(--hatch) 0 6px, transparent 6px 12px); }
.part::after { content: ''; position: absolute; inset-block-start: 5px; inset-inline-start: -1px; inline-size: 16px; block-size: 16px; border-radius: var(--corner-pill); background: var(--hue); box-shadow: 0 0 0 4px var(--tile); }
.part--open::after { background: var(--tile); border: 4px solid var(--hue); box-sizing: border-box; }
.part__name { margin: 0; font-size: var(--type-3); font-weight: var(--weight-name); line-height: var(--leading-head); }
.part__count { margin: var(--space-1) 0 0; font-size: var(--type-6); }
.part__note { max-inline-size: 44ch; margin: var(--space-2) 0 0; color: var(--text-2); font-size: var(--type-1); line-height: var(--leading-body); }
.part__tells { min-width: 0; }
@container story (min-width: 900px) {
    .part { grid-template-columns: 220px minmax(0, 1fr); }
    .part__head { position: sticky; inset-block-start: var(--frame-bar); align-self: start; }
}
@container story (min-width: 640px) {
    .story--across .part { grid-template-columns: minmax(0, 1fr); align-content: start; gap: var(--space-2); padding: var(--space-6) 0 0; padding-inline-end: var(--space-5); }
    .story--across .part:last-child { padding-inline-end: 0; }
    .story--across .part::before { inset-block: 6px auto; inset-inline: 5px -5px; inline-size: auto; block-size: 4px; }
    .story--across .part:last-child::before { inset-inline-end: 0; }
    .story--across .part--open::before { background: repeating-linear-gradient(90deg, var(--hatch) 0 6px, transparent 6px 12px); }
    .story--across .part::after { inset-block-start: 0; }
    .story--across .part__head { position: static; }
}
</style>
