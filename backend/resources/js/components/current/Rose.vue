<script setup>
/*
 * A score and what it is made of: every part is a petal as wide as it weighs and as long as it stands, out of a hundred. A part nothing is known
 * of is hatched to its whole length and never short.
 *
 * One stop of the tab key: the arrows go round the petals, and a finger holds one until it touches another place.
 *
 *     <Rose :label :parts="[{ key, name, weight, value }]" :size="190" />
 */
import { computed } from 'vue';
import { known } from '../charts/scale.js';
import { useParts } from './parts.js';

const props = defineProps({ label: { type: String, required: true }, parts: { type: Array, required: true }, size: { type: Number, default: 190 }, hues: { type: Array, default: () => ['teal', 'violet', 'azure', 'amber', 'orchid', 'sky', 'coral'] } });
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
        const isNought = value !== null && value <= 0;
        const p = (angle, radius) => `${(c + Math.cos(angle) * radius).toFixed(2)} ${(c + Math.sin(angle) * radius).toFixed(2)}`;
        const wedge = (radius) => { const e = Math.min(6 / radius, (b - a) / 3); const big = b - a > Math.PI ? 1 : 0; return `M${p(a, inner)}L${p(a, radius - 6)}Q${p(a, radius)} ${p(a + e, radius)}A${radius} ${radius} 0 ${big} 1 ${p(b - e, radius)}Q${p(b, radius)} ${p(b, radius - 6)}L${p(b, inner)}A${inner} ${inner} 0 ${big} 0 ${p(a, inner)}Z`; };

        return { ...part, hue: props.hues[n % props.hues.length], back: wedge(outer), isUnknown: value === null, front: value === null || isNought ? null : wedge(Math.max(inner + 8, inner + (outer - inner) * Math.min(1, value / 100))) };
    });
});
const { told, enter, on } = useParts({ near, parts: () => petals.value });
defineExpose({ petals });
</script>

<template>
  <div class="rose" :style="{ inlineSize: `${size}px`, blockSize: `${size}px` }">
    <svg :width="size" :height="size" :viewBox="`0 0 ${size} ${size}`" role="img" tabindex="0" v-on="on" :aria-label="`${label}. ${parts.map((p) => `${p.name}: ${p.value ?? '—'}`).join('. ')}`">
      <g v-for="(petal, n) in petals" :key="petal.key" :class="{ 'is-quiet': near !== null && near !== petal.key }" @pointerenter="enter(petal.key)">
        <path class="rose__back" :d="petal.back" :fill="petal.isUnknown ? 'url(#hatch-plain)' : null" :class="{ 'rose__back--none': petal.isUnknown }" />
        <path v-if="petal.front" class="rose__petal" :d="petal.front" :style="{ '--n': n, fill: `var(--${petal.hue}-hue)` }" />
      </g>
    </svg>
    <span class="sr-only" aria-live="polite">{{ told ? `${told.name}: ${told.value ?? told.why ?? '—'}` : '' }}</span>
    <div class="rose__mid"><slot /></div>
  </div>
</template>

<style scoped>
.rose { position: relative; flex: none; }
.rose svg { display: block; overflow: visible; border-radius: 50%; outline: 0; }
.rose svg:focus-visible { outline: 2px solid var(--signal-ink); outline-offset: 5px; }
.rose g { transition: opacity var(--time-base); }
.rose .is-quiet { opacity: 0.35; }
.rose__back:not(.rose__back--none) { fill: var(--rest); }
.rose__back--none { stroke: var(--hatch); stroke-opacity: 0.6; }
.rose__mid { position: absolute; inset: 0; display: grid; place-content: center; text-align: center; line-height: var(--leading-tight); pointer-events: none; }
@media (prefers-reduced-motion: no-preference) { .rose__petal { transform-origin: 50% 50%; animation: petal var(--time-slow) cubic-bezier(0.2, 0.9, 0.3, 1.1) calc(var(--n) * var(--time-quick) + var(--time-quick)) backwards; } }
@keyframes petal { from { transform: scale(0.35); opacity: 0; } }
</style>
