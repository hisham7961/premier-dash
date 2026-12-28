<script setup>
/*
 * The parts of an amount lying beside each other as one thick band, and under it their names. What runs the other way has no room in the band:
 * it is hatched and stands with its sign.
 *
 *     <Strata :parts="[{ key, name, value, hue, isUnsure }]" :say="…" :label="…" />
 */
import { computed } from 'vue';
import { known } from '../charts/scale.js';

const props = defineProps({ label: { type: String, required: true }, parts: { type: Array, required: true }, say: { type: Function, required: true }, height: { type: Number, default: 38 }, columns: { type: Number, default: 0 }, names: { type: Boolean, default: true }, stacked: { type: Boolean, default: false } });
const near = defineModel('near', { type: String, default: null });
const drawn = computed(() => props.parts.filter(({ value }) => (known(value) ?? 0) > 0));
</script>

<template>
  <div class="strata" role="group" :aria-label="label">
    <div class="strata__band" :style="{ blockSize: `${height}px` }" aria-hidden="true">
      <i v-for="(part, n) in drawn" :key="part.key" :class="{ 'is-unsure': part.isUnsure, 'is-quiet': near !== null && near !== part.key }" :style="{ flexGrow: known(part.value), '--a': `var(--${part.hue}-a)`, '--b': `var(--${part.hue}-b)`, '--n': n }" @pointerenter="near = part.key" @pointerleave="near = null" />
    </div>
    <ul v-if="names" class="strata__names" :class="{ 'strata__names--stacked': stacked }" :style="columns ? { gridTemplateColumns: `repeat(${columns}, minmax(0, 1fr))` } : null">
      <li v-for="part in parts" :key="part.key" :class="{ 'is-quiet': near !== null && near !== part.key, 'is-other': (known(part.value) ?? 0) <= 0 }" :style="{ '--a': `var(--${part.hue}-a)`, '--b': `var(--${part.hue}-b)` }" @pointerenter="near = part.key" @pointerleave="near = null"><i aria-hidden="true" /><span>{{ part.name }}</span><strong class="num">{{ say(part.value) }}</strong></li>
    </ul>
  </div>
</template>

<style scoped>
.strata { min-width: 0; }
.strata__band { display: flex; gap: 3px; }
.strata__band i { flex: 1 1 0; min-inline-size: 5px; border-radius: 7px; background: linear-gradient(180deg, var(--a), var(--b)); box-shadow: inset 0 2px 0 -0.5px var(--shine); transition: opacity var(--time-base); }
.strata__band i:first-child { border-start-start-radius: 14px; border-end-start-radius: 14px; }
.strata__band i:last-child { border-start-end-radius: 14px; border-end-end-radius: 14px; }
.strata__band .is-unsure { background: repeating-linear-gradient(135deg, var(--b) 0 2px, color-mix(in srgb, var(--b) 14%, transparent) 2px 7px); box-shadow: inset 0 0 0 1.5px var(--b); }
.is-quiet { opacity: 0.3; }
.strata__names { display: grid; grid-template-columns: repeat(auto-fit, minmax(118px, 1fr)); gap: 5px 14px; margin: 10px 0 0; padding: 0; list-style: none; font-size: var(--type-0); color: var(--text-2); }
.strata__names li { display: flex; align-items: center; gap: 6px; min-width: 0; white-space: nowrap; transition: opacity var(--time-base); }
.strata__names i { flex: none; inline-size: 9px; block-size: 9px; border-radius: 3px; background: linear-gradient(180deg, var(--a), var(--b)); }
.strata__names .is-other i { background: repeating-linear-gradient(135deg, var(--b) 0 1.5px, transparent 1.5px 4px); box-shadow: inset 0 0 0 1px var(--b); }
.strata__names span { overflow: hidden; text-overflow: ellipsis; }
.strata__names strong { margin-inline-start: auto; color: var(--text); }
/* Each name over its figure, where there is no room for both on one line. */
.strata__names--stacked { gap: 7px 10px; }
.strata__names--stacked li { display: grid; grid-template-columns: auto minmax(0, 1fr); gap: 0 5px; line-height: 1.35; font-size: 11.5px; }
.strata__names--stacked li > span { grid-column: 1 / -1; grid-row: 1; letter-spacing: -0.01em; }
.strata__names--stacked li > i { align-self: center; }
.strata__names--stacked strong { grid-column: 2; justify-self: start; margin: 0; font-size: 13.5px; }
@media (prefers-reduced-motion: no-preference) { .strata__band i { animation: mark-appear 0.5s calc(var(--n) * 90ms + 150ms) both; } }
</style>
