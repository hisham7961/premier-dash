<script setup>
/*
 * One bar, as long and as tall as its box: `full` is what holds, `open` is an estimate, a plan or what waits, `unknown` is what nobody
 * knows, `empty` is what is not there, `inked` is an open one in the ink of its parent, for a bar that stands on a block of colour, and `rest` is what a full one is measured against. The box and its place are its parent's:
 * give it a class or a style. It is a picture only, so the words stand beside it.
 *
 *     <Stretch look="open" :style="{ inlineSize: `${share}%` }" class="bar" />
 */
import { useId } from 'vue';
import { fillOf } from '../charts/looks.js';

const own = useId();

defineProps({
    look: { type: String, default: 'full' }, // full | open | inked | unknown | empty | rest
    hue: { type: String, default: 'sky' },
    round: { type: Number, default: 12 },
});
</script>

<template>
  <svg class="stretch" :class="[`stretch--${look}`, `hue-${hue}`]" aria-hidden="true">
    <pattern v-if="look === 'inked'" :id="own" width="6" height="6" patternUnits="userSpaceOnUse" patternTransform="rotate(45)"><rect width="2" height="6" /></pattern>
    <rect v-if="look === 'empty'" x="1" y="1" width="calc(100% - 2px)" height="calc(100% - 2px)" :rx="round" />
    <rect v-else width="100%" height="100%" :rx="round" :fill="look === 'open' ? fillOf('hatch', hue) : look === 'inked' ? `url(#${own})` : look === 'unknown' ? 'url(#hatch-plain)' : null" />
  </svg>
</template>

<style scoped>
/* As wide as its box, until its parent says how wide. */
:where(.stretch) { display: block; inline-size: 100%; min-inline-size: 0; }
.stretch--full rect { fill: var(--hue); }
.stretch--inked pattern rect { fill: currentColor; }
.stretch--rest rect { fill: var(--up); }
.stretch--empty rect { fill: none; stroke: var(--hatch); stroke-width: 1.5; stroke-dasharray: 5 5; }
</style>
