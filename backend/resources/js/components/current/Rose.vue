<script setup>
/*
 * A score and what it is made of: every part is a petal as wide as it weighs and as long as it stands, out of a hundred. A part nothing is known
 * of is hatched to its whole length and never short.
 *
 *     <Rose :label :parts="[{ key, name, weight, value }]" :size="190" />
 */
import { computed } from 'vue';
import { known } from '../charts/scale.js';

const props = defineProps({ label: { type: String, required: true }, parts: { type: Array, required: true }, size: { type: Number, default: 190 }, hues: { type: Array, default: () => ['teal', 'lime', 'sky', 'gold', 'aqua', 'petrol', 'coral'] } });
const near = defineModel('near', { type: String, default: null });
const petals = computed(() => {
    const whole = props.parts.reduce((sum, { weight }) => sum + (known(weight) ?? 0), 0) || 1;
    const [c, inner, outer] = [props.size / 2, props.size * 0.17, props.size / 2 - 2];
    let at = -Math.PI / 2;

    return props.parts.map((part, n) => {
        const span = ((known(part.weight) ?? 0) / whole) * Math.PI * 2;
        const [a, b] = [at + 0.035, at + span - 0.035];
        at += span;
        const value = known(part.value);
        const p = (angle, radius) => `${(c + Math.cos(angle) * radius).toFixed(2)} ${(c + Math.sin(angle) * radius).toFixed(2)}`;
        const wedge = (radius) => { const e = Math.min(6 / radius, (b - a) / 3); const big = b - a > Math.PI ? 1 : 0; return `M${p(a, inner)}L${p(a, radius - 6)}Q${p(a, radius)} ${p(a + e, radius)}A${radius} ${radius} 0 ${big} 1 ${p(b - e, radius)}Q${p(b, radius)} ${p(b, radius - 6)}L${p(b, inner)}A${inner} ${inner} 0 ${big} 0 ${p(a, inner)}Z`; };

        return { ...part, hue: props.hues[n % props.hues.length], back: wedge(outer), front: value === null ? null : wedge(Math.max(inner + 8, inner + (outer - inner) * Math.min(1, value / 100))) };
    });
});
defineExpose({ petals });
</script>

<template>
  <div class="rose" :style="{ inlineSize: `${size}px`, blockSize: `${size}px` }">
    <svg :width="size" :height="size" :viewBox="`0 0 ${size} ${size}`" role="img" :aria-label="`${label}. ${parts.map((p) => `${p.name}: ${p.value ?? '—'}`).join('. ')}`">
      <g v-for="(petal, n) in petals" :key="petal.key" :class="{ 'is-quiet': near !== null && near !== petal.key }" @pointerenter="near = petal.key" @pointerleave="near = null">
        <path class="rose__back" :d="petal.back" :fill="petal.front ? null : 'url(#hatch-plain)'" :class="{ 'rose__back--none': !petal.front }" />
        <path v-if="petal.front" class="rose__petal" :d="petal.front" :fill="`url(#hue-${petal.hue})`" :style="{ '--n': n }" />
      </g>
    </svg>
    <div class="rose__mid"><slot /></div>
  </div>
</template>

<style scoped>
.rose { position: relative; flex: none; }
.rose svg { display: block; overflow: visible; }
.rose g { transition: opacity var(--time-base); }
.rose .is-quiet { opacity: 0.3; }
.rose__back:not(.rose__back--none) { fill: color-mix(in srgb, var(--text) 6%, transparent); }
.rose__back--none { stroke: var(--hatch); stroke-opacity: 0.6; }
.rose__mid { position: absolute; inset: 0; display: grid; place-content: center; text-align: center; line-height: 1.1; pointer-events: none; }
@media (prefers-reduced-motion: no-preference) { .rose__petal { transform-origin: 50% 50%; animation: petal 0.6s cubic-bezier(0.2, 0.9, 0.3, 1.1) calc(var(--n) * 60ms + 150ms) both; } }
@keyframes petal { from { transform: scale(0.35); opacity: 0; } }
</style>
