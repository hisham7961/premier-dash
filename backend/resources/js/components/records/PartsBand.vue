<script setup>
/*
 * One whole in its parts, as one band over the whole width: each part is as wide as what it holds, and under the band stand its name and its
 * figure. What is owed by its age stands from what is not due yet to what is oldest.
 *
 *     <PartsBand :label="…" :items="[{ key, name, value, hue }]" :say="(value) => '4.8M'" />
 *
 * The widths are the figures the server sent and nothing else: a part that holds little is thin, and its name has the room of the others
 * under it. `of` is how much of the width the whole takes, where two wholes stand under each other on one scale. A part under nought, or one nobody knows, has no place in the band and keeps its figure.
 */
import { computed, ref } from 'vue';
import { known } from '../charts/scale.js';

const props = defineProps({
    label: { type: String, required: true },
    items: { type: Array, required: true },
    say: { type: Function, required: true },
    of: { type: Number, default: 1 },
});
const near = ref(null);
const parts = computed(() => props.items.filter((one) => (known(one.value) ?? 0) > 0));
</script>

<template>
  <div class="band">
    <div class="band__all" aria-hidden="true" :style="{ inlineSize: `${Math.max(0, Math.min(1, of)) * 100}%` }">
      <i v-for="(one, n) in parts" :key="one.key" :class="[`hue-${one.hue}`, { 'is-quiet': near !== null && near !== one.key }]" :style="{ flexGrow: known(one.value), '--n': n }" @pointerenter="near = one.key" @pointerleave="near = null" />
    </div>
    <ul class="band__key" :aria-label="label">
      <li v-for="one in items" :key="one.key" :class="[`hue-${one.hue}`, { 'is-quiet': near !== null && near !== one.key }]" @pointerenter="near = one.key" @pointerleave="near = null">
        <span class="band__name">{{ one.name }}</span>
        <strong class="num">{{ say(one.value) }}</strong>
      </li>
    </ul>
  </div>
</template>

<style scoped>
.band { display: grid; align-content: end; gap: var(--space-3); min-inline-size: 0; }
.band__all { display: flex; gap: var(--space-1); block-size: 64px; }
.band__all i { flex: 1 1 0; min-inline-size: 4px; border-radius: var(--corner-small); background: linear-gradient(180deg, var(--hue-lit), var(--hue) 42%, var(--hue-deep)); transition: opacity var(--time-quick) var(--spring); }
.band__all i:first-child { border-start-start-radius: var(--corner-inner); border-end-start-radius: var(--corner-inner); }
.band__all i:last-child { border-start-end-radius: var(--corner-inner); border-end-end-radius: var(--corner-inner); }
.band__key { display: grid; grid-template-columns: repeat(auto-fit, minmax(0, 1fr)); grid-auto-flow: column; grid-auto-columns: minmax(0, 1fr); gap: var(--space-2) var(--space-4); margin: 0; padding: 0; list-style: none; }
.band__key li { display: grid; padding-inline-start: var(--space-4); border-inline-start: 4px solid var(--hue); line-height: var(--leading-head); transition: opacity var(--time-quick) var(--spring); }
.band__name { font-size: var(--type-1); color: var(--text-2); }
.band__key strong { font-size: var(--type-4); font-weight: var(--weight-lead); }
i.is-quiet { opacity: 0.45; }
@media (max-width: 640px) {
    .band__all { block-size: 28px; }
    .band__key { grid-template-columns: minmax(0, 1fr); grid-auto-flow: row; }
    .band__key li { display: flex; justify-content: space-between; align-items: baseline; }
    .band__key strong { font-size: var(--type-2); }
}
@media (prefers-reduced-motion: no-preference) { .band__all i { animation: mark-appear var(--time-slow) var(--spring) calc(var(--n) * 40ms) backwards; } }
</style>
