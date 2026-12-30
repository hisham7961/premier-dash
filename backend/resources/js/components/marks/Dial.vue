<script setup>
/*
 * Half a ring for a share of a hundred: what is reached is full, the way that is left is ticks. An estimate is hatched, what is
 * not known has no reach at all. `goal` is a mark on the way.
 */
import { computed } from 'vue';
import { ringPart } from '../../lib/pieces.js';
import { fillOf } from '../charts/looks.js';

const props = defineProps({
    value: { type: [Number, String], default: null },
    goal: { type: Number, default: null },
    label: { type: String, required: true },
    hue: { type: String, default: 'violet' },
    size: { type: Number, default: 180 },
    thick: { type: Number, default: 24 },
    open: { type: Boolean, default: false },
});
const r = computed(() => props.size / 2 - 2);
const share = computed(() => (props.value === null ? null : Math.min(1, Math.max(0, Number(props.value) / 100))));
const at = (radius, part) => { const a = Math.PI * (1 + part); return [props.size / 2 + radius * Math.cos(a), props.size / 2 + radius * Math.sin(a)]; };
const reach = computed(() => (share.value === null || share.value < 0.004 ? null : ringPart(props.size / 2, props.size / 2, r.value, r.value - props.thick, 0.75, 0.75 + share.value / 2, 8, 0)));
const ticks = computed(() => Array.from({ length: 41 }, (_, i) => i / 40).map((part) => ({ part, from: at(r.value - 2, part), to: at(r.value - props.thick + 2, part), done: share.value !== null && part <= share.value + 0.012 })));
const tip = computed(() => (share.value === null ? null : at(r.value - props.thick / 2, Math.max(0.03, share.value - 0.03))));
const mark = computed(() => (props.goal === null ? null : [at(r.value + 2, props.goal / 100), at(r.value - props.thick - 4, props.goal / 100)]));
</script>

<template>
  <div class="dial" :class="`hue-${hue}`" :style="{ inlineSize: `${size}px`, '--rim': `${thick + size * 0.06}px` }">
    <svg :width="size" :height="size / 2 + 4" role="img" :aria-label="label">
      <line v-for="one in ticks" v-show="!one.done" :key="one.part" :x1="one.from[0]" :y1="one.from[1]" :x2="one.to[0]" :y2="one.to[1]" class="dial__tick" />
      <path v-if="reach" :d="reach" class="dial__reach" :style="{ fill: open ? fillOf('hatch', hue) : 'var(--hue)' }" />
      <template v-if="reach && !open"><circle :cx="tip[0]" :cy="tip[1]" :r="thick * 0.2" class="dial__tip" /></template>
      <line v-if="mark" :x1="mark[0][0]" :y1="mark[0][1]" :x2="mark[1][0]" :y2="mark[1][1]" class="dial__goal" />
    </svg>
    <div class="dial__says"><slot /></div>
  </div>
</template>

<style scoped>
.dial { position: relative; flex: none; }
svg { display: block; direction: ltr; overflow: visible; }
.dial__tick { stroke: var(--rest-lit); stroke-width: 2; stroke-linecap: round; }
.dial__reach { animation: sweep var(--time-slow) var(--spring) backwards; transform-origin: 50% 100%; }
@keyframes sweep { from { opacity: 0; transform: rotate(-60deg); } }
.dial__tip { fill: var(--fill-b); }
.dial__goal { stroke: var(--text); stroke-width: 3; stroke-linecap: round; }
/* Inside the arc and never on it: a word that has no room beside the figure stands under it. */
.dial__says { position: absolute; inset-inline: var(--rim); inset-block-end: 0; display: grid; justify-items: center; text-align: center; line-height: var(--leading-tight); }
.dial__says :deep(.fig) { justify-content: center; }
</style>
