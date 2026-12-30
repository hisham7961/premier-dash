<script setup>
/*
 * One search from its words to what it found: a bead for each search that was sent and for each page that was read, in the order they went, and
 * at the end the finds. A step that was done is full, one that did not come to anything is hatched, and one that waits is a ring.
 *
 *     <RunFlow :parts="[{ key, name, count, of, beads: ['done' | 'not_done' | 'waiting'] }]" :label />   The last part is what was found.
 */
defineProps({ parts: { type: Array, required: true }, label: { type: String, required: true } });
</script>

<template>
  <ol class="flow" :aria-label="label">
    <li v-for="one in parts" :key="one.key" :class="`is-${one.key}`">
      <span class="flow__beads" aria-hidden="true"><i v-for="(bead, n) in one.beads" :key="n" :class="`is-${bead}`" /></span>
      <b class="num">{{ one.count }}</b><span>{{ one.name }}</span><small v-if="one.of">{{ one.of }}</small>
    </li>
  </ol>
</template>

<style scoped>
.flow { display: grid; grid-template-columns: repeat(auto-fit, minmax(7rem, 1fr)); column-gap: var(--space-4); row-gap: 2px; margin: auto 0; padding: 0; list-style: none; }
/* The beads of every part stand on one line, and so do the figures under them. */
.flow li { position: relative; display: grid; grid-row: span 4; grid-template-rows: subgrid; align-content: start; font-size: var(--type-1); line-height: var(--leading-head); }
.flow__beads { display: flex; flex-wrap: wrap; align-content: flex-end; align-items: flex-end; gap: var(--space-2); min-block-size: 64px; padding-block-end: var(--space-3); }
.flow i { inline-size: 32px; block-size: 32px; border-radius: var(--corner-pill); background: radial-gradient(circle at 35% 30%, var(--sky-lit), var(--sky-deep)); }
.flow .is-pages i { border-radius: var(--corner-mark); }
.flow .is-found i { inline-size: 44px; block-size: 44px; background: radial-gradient(circle at 35% 30%, var(--teal-lit), var(--teal-deep)); }
.flow i.is-weak { background: none; box-shadow: inset 0 0 0 3px var(--teal-hue); }
.flow i.is-set_aside { background: none; box-shadow: inset 0 0 0 3px var(--rest-lit); }
.flow i.is-not_done { background: repeating-linear-gradient(135deg, var(--amber-hue) 0 3px, transparent 3px 6px); box-shadow: inset 0 0 0 2px var(--amber-hue); }
.flow i:is(.is-waiting, .is-running) { background: none; box-shadow: inset 0 0 0 2.5px var(--rest-lit); }
.flow li > :not(.flow__beads) { align-self: start; }
.flow b { font-size: var(--type-6); font-weight: var(--weight-lead); line-height: var(--leading-tight); }
.flow small { color: var(--text-3); font-size: var(--type-1); }
</style>
