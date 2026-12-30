<script setup>
/*
 * A hundred dots. One share of a hundred: those it reaches are full, or rings where the share is an estimate, and the rest are faint.
 * Or a whole and its parts (`parts`: { key, name, value, hue, open }): each part has as many of the hundred as its share comes to, the
 * largest rest gets the dot that is over, and a part that is too small for a dot is still named by the key beside it.
 */
import { computed } from 'vue';
import { hueAt, nameOf } from '../charts/looks.js';
import { known } from '../charts/scale.js';

const props = defineProps({ value: { type: [String, Number], default: null }, parts: { type: Array, default: null }, label: { type: String, required: true }, hue: { type: String, default: 'chalk' }, open: { type: Boolean, default: false }, across: { type: Number, default: 20 } });
const near = defineModel('near', { type: String, default: null });
const rows = computed(() => 100 / props.across);
/** Whose each of the hundred is. */
const owners = computed(() => {
    if (!props.parts) return [];
    const amounts = props.parts.map(({ value }) => Math.max(0, known(value) ?? 0));
    const sum = amounts.reduce((all, one) => all + one, 0);
    if (sum === 0) return [];
    const exact = amounts.map((one) => (one / sum) * 100);
    const whole = exact.map(Math.floor);
    exact.map((one, n) => [one - whole[n], n]).sort((a, b) => b[0] - a[0]).slice(0, 100 - whole.reduce((all, one) => all + one, 0)).forEach(([, n]) => { whole[n] += 1; });

    return whole.flatMap((count, n) => Array.from({ length: count }, () => ({ key: props.parts[n].key, open: props.parts[n].open, hue: nameOf(props.parts[n].hue) ?? hueAt(n) })));
});
const dots = computed(() => Array.from({ length: 100 }, (_, i) => ({ i, x: Math.floor(i / rows.value) + 0.5, y: rows.value - (i % rows.value) - 0.5, part: owners.value[i] ?? null, on: props.parts ? Boolean(owners.value[i]) : props.value !== null && i < Math.round(Number(props.value)) })));
/** The dots stand in rows, one column after another. A column comes as one: a hundred movements of their own would be a hundred things to be worked out again with every change of the page. */
const columns = computed(() => Array.from({ length: Math.ceil(100 / rows.value) }, (_, n) => dots.value.slice(n * rows.value, (n + 1) * rows.value)));
const looks = (dot) => (!dot.on ? 'off' : (dot.part ? dot.part.open : props.open) ? 'ringed' : 'on');
/** The ink of the part it belongs to. A dot of a share has that of the whole drawing. */
const inkOf = ({ part }) => (part ? { [part.open ? 'stroke' : 'fill']: `var(--${part.hue}-hue)` } : null);
</script>

<template>
  <svg class="hundred" :class="`hue-${hue}`" :viewBox="`0 0 ${across} ${rows}`" role="img" :aria-label="label" @pointerleave="near = null">
    <g v-for="(column, n) in columns" :key="n" :style="{ '--i': n }">
      <circle v-for="dot in column" :key="dot.i" :cx="dot.x" :cy="dot.y" :r="looks(dot) === 'ringed' ? 0.31 : 0.38" :class="[looks(dot), { quiet: near !== null && dot.part && dot.part.key !== near }]" :style="inkOf(dot)" @pointerenter="near = dot.part?.key ?? null" />
    </g>
  </svg>
</template>

<style scoped>
.hundred { display: block; inline-size: 100%; }
[dir='rtl'] .hundred { transform: scaleX(-1); }
g { animation: come var(--time-slow) var(--spring) backwards; animation-delay: calc(var(--i) * 20ms); }
circle { transition: opacity var(--time-quick); }
@keyframes come { from { opacity: 0; } }
.quiet { opacity: 0.3; }
.on { fill: var(--hue); }
.ringed { fill: none; stroke: var(--hue); stroke-width: 0.17; }
.off { fill: var(--ring-rest); }
</style>
