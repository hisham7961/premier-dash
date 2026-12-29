<script setup>
/*
 * One matter of a record on a piece of its own: its name and what may be done about it in the head, and what is known of it beneath.
 * The rows, tables and lists in it lie on the piece itself, with no ground of their own.
 *
 *     <Paper :title="…" :subtitle="…"> <template #actions>…</template> <OpeningRows … /> </Paper>
 *
 * It takes what `PageSection` takes. `quiet` where the page or the tab above it has the same name; `slim` where it holds one line.
 */
import { provide, useId } from 'vue';
import NoteLine from '../ui/NoteLine.vue';

defineProps({
    title: { type: String, required: true },
    subtitle: { type: String, default: null },
    quiet: { type: Boolean, default: false },
    /** Nothing is in it: the name and one line, and no more height than that. */
    slim: { type: Boolean, default: false },
    level: { type: Number, default: 2 },
    /** A table in it runs from edge to edge. */
    framed: { type: Boolean, default: false },
});

const heading = useId();
provide('table.named', { 'aria-labelledby': heading });
</script>

<template>
  <section class="paper" :class="{ 'paper--slim': slim, 'paper--framed': framed }" :aria-labelledby="heading">
    <header class="paper__head" :class="{ 'paper__head--quiet': quiet }">
      <component :is="`h${level}`" :id="heading" class="paper__title" :class="{ 'sr-only': quiet }">{{ title }}</component>
      <div class="paper__acts"><slot name="actions" /></div>
    </header>
    <NoteLine v-if="subtitle" class="paper__note" :notes="[subtitle]" />
    <div class="paper__body"><slot /></div>
  </section>
</template>

<style scoped>
.paper {
    --control-ground: var(--up); --table-inset: 0px; --table-ground: transparent; --surface: transparent;
    container-type: inline-size;
    display: flex; flex-direction: column; min-width: 0; padding: var(--space-4) var(--space-5) var(--space-5);
    background: linear-gradient(165deg, var(--fill-a), var(--fill-b)); border-radius: var(--corner-tile); box-shadow: inset 0 0 0 1px var(--lit-b), var(--sheet-shade); color: var(--text);
}
.paper__head { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: var(--space-1) var(--space-3); min-block-size: 36px; }
.paper__head--quiet:not(:has(.paper__acts > *)) { display: none; }
.paper__title { flex: 1 1 auto; min-width: 0; margin: 0; font-size: var(--type-2); font-weight: var(--weight-name); line-height: var(--leading-head); overflow-wrap: anywhere; }
.paper__acts { display: flex; flex-wrap: wrap; gap: var(--space-2); }
.paper__acts:empty { display: none; }
.paper__note { margin-block: var(--space-1) var(--space-2); }
.paper__body { flex: 1 1 auto; min-width: 0; margin-block-start: var(--space-2); }
.paper--slim { padding-block: var(--space-3); }
.paper--slim .paper__body { margin: 0; }
.paper--framed .paper__body { margin-inline: calc(-1 * var(--space-5)); --table-inset: var(--space-5); }
@media (max-width: 640px) { .paper { padding-inline: var(--space-4); } .paper--framed .paper__body { margin-inline: calc(-1 * var(--space-4)); --table-inset: var(--space-4); } }
</style>
