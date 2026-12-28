<script setup>
/*
 * The parts of a whole as a ring: thick, with room between them, what is not known hatched. The middle is the page's.
 *
 *     <Ring :parts="[{ key, name, value, hue, isUnsure }]" :size="128" :label="…">…</Ring>
 */
import { computed, ref } from 'vue';
import { known } from '../charts/scale.js';

const props = defineProps({ label: { type: String, required: true }, parts: { type: Array, required: true }, size: { type: Number, default: 128 }, thick: { type: Number, default: 22 }, half: { type: Boolean, default: false } });
const near = defineModel('near', { type: String, default: null });
const own = ref(null);
const sum = computed(() => props.parts.reduce((all, { value }) => all + Math.max(0, known(value) ?? 0), 0));
const arcs = computed(() => {
    const span = props.half ? Math.PI : Math.PI * 2;
    const from = props.half ? Math.PI : -Math.PI / 2;
    const [c, R, r] = [props.size / 2, props.size / 2 - 1, props.size / 2 - props.thick];
    const gap = 2.4 / R;
    let at = 0;

    return props.parts.filter(({ value }) => (known(value) ?? 0) > 0).map((part) => {
        const share = known(part.value) / sum.value;
        const [a, b] = [from + at * span + gap / 2, from + (at + share) * span - gap / 2];
        at += share;
        const wide = Math.max(b - a, 0.012);
        const big = wide > Math.PI ? 1 : 0;
        const q = Math.min(5, ((wide * r) / 2) * 0.9, props.thick / 2.4);
        const p = (angle, radius) => `${(c + Math.cos(angle) * radius).toFixed(2)} ${(c + Math.sin(angle) * radius).toFixed(2)}`;
        const [e, f] = [q / R, q / r];

        return { ...part, share, d: `M${p(a, R - q)}Q${p(a, R)} ${p(a + e, R)}A${R} ${R} 0 ${big} 1 ${p(a + wide - e, R)}Q${p(a + wide, R)} ${p(a + wide, R - q)}L${p(a + wide, r + q)}Q${p(a + wide, r)} ${p(a + wide - f, r)}A${r} ${r} 0 ${big} 0 ${p(a + f, r)}Q${p(a, r)} ${p(a, r + q)}Z` };
    });
});
const lit = computed(() => near.value ?? own.value);
</script>

<template>
  <div class="hoop" :style="{ inlineSize: `${size}px`, blockSize: `${half ? size / 2 : size}px` }">
    <svg :width="size" :height="half ? size / 2 : size" :viewBox="`0 0 ${size} ${half ? size / 2 : size}`" role="img" :aria-label="`${label}. ${arcs.map((a) => `${a.name}: ${(a.share * 100).toFixed(1)}%`).join('. ')}`">
      <path v-for="(arc, n) in arcs" :key="arc.key" :d="arc.d" :fill="arc.isUnsure ? 'url(#hatch-plain)' : `url(#hue-${arc.hue})`" :class="{ 'is-quiet': lit !== null && lit !== arc.key }" :style="{ '--n': n }" @pointerenter="near = arc.key" @pointerleave="near = null" />
    </svg>
    <div class="hoop__mid"><slot /></div>
  </div>
</template>

<style scoped>
.hoop { position: relative; flex: none; }
.hoop svg { display: block; overflow: visible; }
.hoop path { transition: opacity var(--time-base) var(--spring); }
.hoop path.is-quiet { opacity: 0.22; }
.hoop__mid { position: absolute; inset: 0; display: grid; place-content: center; justify-items: center; text-align: center; line-height: 1.2; pointer-events: none; }
@media (prefers-reduced-motion: no-preference) { .hoop path { animation: ring-in 0.5s var(--spring) calc(var(--n) * 60ms + 160ms) both; transform-origin: 50% 50%; } }
@keyframes ring-in { from { opacity: 0; transform: rotate(-24deg) scale(0.92); } }
</style>
