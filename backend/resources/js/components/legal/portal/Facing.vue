<script setup>
/*
 * Things of two sides, a pair each: what was asked at the start, and facing it what came back, on the hue of what it says. Where nothing came
 * the place of the answer is there and in outline: broken while it is waited for, a line once it is over. In a room under 720 the answer
 * stands under its question. With `leads` they are what the page is about: each question is read first, and its answer is a whole block. `rows`: `{ key, anchor, look, hue }`, `look` one of `answered`, `open`, `over`.
 */
defineProps({ rows: { type: Array, required: true }, leads: Boolean });
</script>

<template>
  <ol class="pairs" :class="{ 'pairs--lead': leads }">
    <li v-for="row in rows" :id="row.anchor" :key="row.key" class="pair" :class="`pair--${row.look}`">
      <div class="pair__ask"><slot name="ask" :row="row" /></div>
      <div class="pair__reply" :class="row.look !== 'answered' ? null : leads ? `block block--${row.hue ?? 'teal'}` : `hue-${row.hue ?? 'teal'}`"><slot name="reply" :row="row" /></div>
    </li>
  </ol>
</template>

<style scoped>
.pairs { display: grid; gap: var(--space-5); margin: 0; padding: 0; list-style: none; container-type: inline-size; }
.pair { display: grid; gap: var(--space-3); min-width: 0; scroll-margin-block-start: var(--space-7); }
:where(.pair) :deep(p), :where(.pair) :deep(h3) { margin: 0; overflow-wrap: anywhere; }
:where(.pair) :deep(p) { font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-2); }
:where(.pair) :deep(h3) { font-size: var(--type-3); font-weight: var(--weight-name); line-height: var(--leading-head); color: var(--text); }
:where(.pair) :deep(a) { color: inherit; font-weight: var(--weight-name); text-underline-offset: 3px; }
.pair__ask { display: grid; gap: var(--space-1); align-content: start; }
.pair__reply { display: grid; gap: var(--space-2); align-content: start; padding: var(--space-4); border: 1.5px dashed var(--hatch); border-radius: var(--corner-inner); }
.pair--answered .pair__reply { background: color-mix(in srgb, var(--hue) 16%, transparent); border-color: transparent; }
.pairs--lead :deep(h3) { font-size: var(--type-5); }
.pairs--lead .pair__reply { padding: var(--space-5); }
.pairs--lead .pair--answered .pair__reply { background: linear-gradient(165deg, var(--fill-a), var(--fill-b)); }
.pairs--lead .block :deep(:is(p, a, button)) { color: var(--on); }
.pair--over .pair__reply { border-style: solid; border-color: var(--edge); }
@container (min-width: 720px) { .pair { grid-template-columns: minmax(0, 1fr) minmax(0, 1fr); gap: var(--space-5); } }
</style>
