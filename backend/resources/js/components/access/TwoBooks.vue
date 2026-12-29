<script setup>
/*
 * The same figure asked of two sides: what Odoo says and what stands here, each a stream into one ring. Until somebody has asked, the
 * streams are dots and the ring is hatched, for nobody can say whether they agree; afterwards they run whole, and the ring says it.
 *
 *     <TwoBooks state="never | agrees | differs" one="Odoo" other="Premier" />
 */
import { useId } from 'vue';

defineProps({ state: { type: String, required: true }, one: { type: String, required: true }, other: { type: String, required: true } });
const id = useId();
const LINES = [-3, -2, -1, 0, 1, 2, 3];
const side = (up, k) => `M0 ${(up ? 58 : 202) + k * 7}C190 ${(up ? 58 : 202) + k * 7} 250 ${130 + (up ? -22 : 22) + k * 5} 400 ${130 + (up ? -22 : 22) + k * 5}`;
</script>

<template>
  <div class="books" :class="`books--${state}`">
    <div class="books__sides"><b><bdi>{{ one }}</bdi></b><b><bdi>{{ other }}</bdi></b></div>
    <svg viewBox="0 0 520 260" aria-hidden="true">
      <defs><pattern :id="id" width="10" height="10" patternUnits="userSpaceOnUse" patternTransform="rotate(45)"><rect width="3" height="10" class="books__line" /></pattern></defs>
      <path v-for="k in LINES" :key="`a${k}`" :d="side(true, k)" class="books__one" />
      <path v-for="k in LINES" :key="`b${k}`" :d="side(false, k)" class="books__other" />
      <circle cx="450" cy="130" r="62" class="books__ring" :fill="state === 'never' ? `url(#${id})` : 'none'" />
      <path v-if="state === 'agrees'" d="M424 130l18 18 36-38" class="books__sign" />
      <path v-else-if="state === 'differs'" d="M426 116h48M426 144h48M470 98l-40 64" class="books__sign" />
      <path v-else d="M434 116a17 17 0 1 1 24 16c-6 3-8 6-8 12m0 12v1" class="books__sign books__sign--asks" />
    </svg>
  </div>
</template>

<style scoped>
.books { display: grid; grid-template-columns: auto minmax(0, 1fr); align-items: stretch; gap: var(--space-3); max-inline-size: 640px; }
.books__sides { display: grid; grid-template-rows: 1fr 1fr; align-items: center; font-size: var(--type-4); font-weight: var(--weight-name); }
.books svg { display: block; inline-size: 100%; block-size: auto; }
html[dir='rtl'] .books svg { transform: scaleX(-1); }
html[dir='rtl'] .books__sign { transform: scaleX(-1); transform-origin: 450px 130px; }
.books path { fill: none; stroke-width: 3; stroke-linecap: round; stroke-linejoin: round; }
.books__one { stroke: var(--sky-hue); }
.books__other { stroke: var(--teal-hue); }
.books__ring { stroke: var(--teal-hue); stroke-width: 10; }
.books__line { fill: var(--control-lit); }
.books .books__sign { stroke: var(--text); stroke-width: 9; }
.books--never :is(.books__one, .books__other) { stroke-dasharray: 0.1 9; }
.books--never .books__ring { stroke: var(--text-3); stroke-width: 3; stroke-dasharray: 8 8; }
.books--differs .books__ring { stroke: var(--coral-hue); }
</style>
