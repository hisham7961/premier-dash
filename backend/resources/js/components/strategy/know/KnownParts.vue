<script setup>
/*
 * What is known of the company, part by part: a block for every statement, in the hue of who says so, and a hatched place where nothing is
 * written. A part is pressed and is read under the drawing, or gets its first statement there.
 *
 *     <KnownParts v-model="part" :parts="[{ key, name, held, blocks: ['proven' | 'said' | 'found' | 'guess' | 'open'], says }]" :label :legend="[{ key, name }]" />
 */
const chosen = defineModel({ type: String, default: null });
defineProps({ parts: { type: Array, required: true }, legend: { type: Array, required: true }, label: { type: String, required: true } });
const MOST = 14;
</script>

<template>
  <div class="known">
    <ul :aria-label="label">
      <li v-for="part in parts" :key="part.key" :class="{ 'is-bare': part.blocks.length === 0 }">
        <button type="button" class="known__part" :aria-pressed="chosen === part.key" @click="chosen = part.key">
          <span class="known__name">{{ part.name }}</span>
          <b class="num">{{ part.held }}</b>
          <span class="known__run" aria-hidden="true"><i v-for="(one, at) in part.blocks.slice(0, MOST)" :key="at" :class="`is-${one}`" /></span>
          <span class="sr-only">{{ part.says }}</span>
        </button>
      </li>
    </ul>
    <p class="known__legend"><span v-for="one in legend" :key="one.key"><i :class="`is-${one.key}`" aria-hidden="true" />{{ one.name }}</span></p>
  </div>
</template>

<style scoped>
.known { display: grid; gap: var(--space-4); margin-block: auto; }
.known ul { display: grid; grid-template-columns: repeat(auto-fit, minmax(min(100%, 17rem), 1fr)); gap: var(--space-1) var(--space-5); margin: 0; padding: 0; list-style: none; }
.known__part { inline-size: calc(100% + 2 * var(--space-3)); margin-inline: calc(-1 * var(--space-3)); border: 0; border-radius: var(--corner-inner); background: none; font: inherit; text-align: start; cursor: pointer; display: grid; grid-template-columns: minmax(0, 1fr) auto; align-items: baseline; gap: var(--space-1) var(--space-2); padding: var(--space-2) var(--space-3); color: var(--text); text-decoration: none; font-size: var(--type-1); line-height: var(--leading-head); }
.known__part:hover .known__name { text-decoration: underline; }
.known__part[aria-pressed='true'] { background: var(--up); }
.known__part b { font-size: var(--type-2); font-weight: var(--weight-figure); }
.known__run { grid-column: 1 / -1; display: grid; grid-template-columns: repeat(14, minmax(0, 1fr)); gap: var(--space-1); min-block-size: 18px; }
.known i { block-size: 18px; border-radius: var(--corner-mark); }
.known .is-proven { background: linear-gradient(var(--teal-lit), var(--teal-deep)); }
.known .is-said { background: linear-gradient(var(--violet-lit), var(--violet-deep)); }
.known .is-found { background: linear-gradient(var(--sky-lit), var(--sky-deep)); }
.known .is-guess { background: repeating-linear-gradient(135deg, var(--text-3) 0 2px, transparent 2px 6px); }
.known .is-open { background: repeating-linear-gradient(135deg, var(--amber-hue) 0 2px, transparent 2px 6px); box-shadow: inset 0 0 0 1.5px var(--amber-hue); }
.known .is-bare { color: var(--text-3); }
.is-bare .known__run { border-radius: var(--corner-mark); background: repeating-linear-gradient(135deg, var(--rest-lit) 0 1.5px, transparent 1.5px 7px); }
.known__legend { display: flex; flex-wrap: wrap; gap: var(--space-1) var(--space-4); margin: 0; font-size: var(--type-1); color: var(--text-2); }
.known__legend span { display: inline-flex; align-items: center; gap: var(--space-2); }
.known__legend i { inline-size: 14px; block-size: 14px; }
@media (max-width: 640px) {
    .known ul { gap: 0; }
    .known__part { grid-template-columns: minmax(0, 1fr) minmax(0, 9rem) 2ch; align-items: center; min-block-size: 44px; }
    .known__part b { order: 1; text-align: end; }
    .known__run { grid-column: auto; grid-template-columns: repeat(7, minmax(0, 1fr)); }
}
</style>
