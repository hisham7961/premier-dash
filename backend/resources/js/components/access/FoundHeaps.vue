<script setup>
/*
 * What the checks found, a point for each, heaped by what it came to, and the heap that is pressed is the one read under it. What is
 * confirmed is coral, a warning amber, what is in order teal, and what could not be checked is hatched, for nobody knows it.
 *
 *     <FoundHeaps v-model="group" :heaps="[{ key: 'confirmed', label, held }]" />
 */
import { formatNumber } from '../../lib/format.js';
import { useI18n } from '../../i18n/index.js';

defineProps({ heaps: { type: Array, required: true }, label: { type: String, required: true } });
const chosen = defineModel({ type: String, required: true });
const { locale } = useI18n();
const MOST = 80;
</script>

<template>
  <div class="found" role="group" :aria-label="label">
    <button v-for="heap in heaps" :key="heap.key" type="button" class="found__heap" :class="`found__heap--${heap.key}`" :aria-pressed="chosen === heap.key ? 'true' : 'false'" @click="chosen = heap.key">
      <span class="found__points" aria-hidden="true"><i v-for="n in Math.min(MOST, heap.held)" :key="n" /></span>
      <span class="found__says">{{ heap.label }} <b><bdi>{{ formatNumber(heap.held, { locale }) }}</bdi></b></span>
    </button>
  </div>
</template>

<style scoped>
.found { display: grid; grid-template-columns: repeat(4, minmax(0, 1fr)); gap: var(--space-2); flex: 1; }
.found__heap { display: flex; flex-direction: column; justify-content: flex-end; gap: var(--space-3); min-block-size: 44px; padding: var(--space-4); border: 0; border-radius: var(--corner-inner); background: color-mix(in srgb, var(--text) 5%, transparent); color: var(--text-2); font: inherit; text-align: start; cursor: pointer; transition: background-color var(--time-quick) var(--spring); }
.found__heap:hover { background: color-mix(in srgb, var(--text) 11%, transparent); }
.found__heap[aria-pressed='true'] { background: color-mix(in srgb, var(--text) 13%, transparent); box-shadow: inset 0 0 0 2px var(--text); color: var(--text); }
.found__points { display: flex; flex-wrap: wrap-reverse; gap: var(--space-1); }
.found__points i { box-sizing: border-box; inline-size: 18px; block-size: 18px; border-radius: var(--corner-pill); background: var(--teal-hue); }
.found__heap--confirmed i { background: var(--coral-hue); }
.found__heap--warnings i { background: var(--amber-hue); }
.found__heap--unknowns i { border: 1.5px dashed var(--text-2); background: var(--hatched); }
.found__says { display: flex; flex-wrap: wrap; align-items: baseline; justify-content: space-between; gap: 0 var(--space-2); font-size: var(--type-1); font-weight: var(--weight-word); }
.found__says b { color: var(--text); font-size: var(--type-5); font-weight: var(--weight-lead); line-height: var(--leading-tight); }
@media (max-width: 720px) { .found { grid-template-columns: repeat(2, minmax(0, 1fr)); } .found__points i { inline-size: 14px; block-size: 14px; } }
</style>
