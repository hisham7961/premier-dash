<script setup>
/*
 * What passes through one gate: a thread for each thing, from where it comes to where it goes. How it fares is its `look`.
 *
 *     <Passing :kinds="[{ key, hue, count, look }]" />
 *
 * `whole` runs through, `late` runs on in dots behind the gate, `gaps` in pieces, `cut` ends before it and `never` is an outline. With
 * nothing at all one outline leads to a gate that is shut. Its words stand beside it on the page.
 */
import { computed, ref } from 'vue';
import { useWidth } from '../charts/width.js';

const props = defineProps({ kinds: { type: Array, required: true } });
/** One thread stands for one thing; where there are more than fit, for as many as make them fit, in the order of the key. */
const MOST = 30;
const each = computed(() => Math.max(1, Math.ceil(props.kinds.reduce((sum, { count: some }) => sum + some, 0) / MOST)));

const host = ref(null);
const wide = useWidth(host, 760);
const RING = 21;
const count = computed(() => props.kinds.reduce((sum, { count: some }) => sum + Math.ceil(some / each.value), 0));
/** A few threads are cords, many are fine and take more room. */
const HIGH = computed(() => (count.value > 6 ? 132 : 92));
const thick = computed(() => (count.value > 12 ? 3 : count.value > 5 ? 4 : 7));
const threads = computed(() => {
    const all = props.kinds.flatMap(({ hue, count, look }) => Array.from({ length: Math.ceil(count / each.value) }, () => ({ hue, look })));
    const middle = wide.value / 2;
    const reach = Math.min(20, (HIGH.value - 24) / Math.max(1, all.length - 1));
    const close = Math.min(6, (2 * RING - 12) / Math.max(1, all.length - 1));

    return all.map((one, nth) => {
        const off = nth - (all.length - 1) / 2;
        const [far, near] = [HIGH.value / 2 + off * reach, HIGH.value / 2 + off * close];
        const before = `M0 ${far}C${middle * 0.5} ${far} ${middle * 0.55} ${near} ${middle - RING - 10} ${near}`;
        const after = `M${middle + RING + 10} ${near}C${middle * 1.45} ${near} ${middle * 1.5} ${far} ${wide.value} ${far}`;

        return { ...one, nth, before, after, isCut: one.look === 'cut' };
    });
});
const isCut = computed(() => threads.value.length > 0 && threads.value.every((one) => one.isCut));
</script>

<template>
  <div ref="host" class="field">
    <svg :viewBox="`0 0 ${wide} ${HIGH}`" :width="wide" :height="HIGH" :style="{ '--thick': thick }" aria-hidden="true">
      <path v-if="threads.length === 0" class="none" :d="`M0 ${HIGH / 2}H${wide / 2 - RING - 10}M${wide / 2 + RING + 10} ${HIGH / 2}H${wide}`" />
      <g v-for="one in threads" :key="one.nth" :class="[`hue-${one.hue}`, `is-${one.look}`]"><path :d="one.before" /><path :d="one.after" class="after" /></g>
      <circle :cx="wide / 2" :cy="HIGH / 2" :r="RING" class="gate" :class="{ 'gate--shut': isCut || threads.length === 0 }" />
      <path v-if="isCut" class="bar" :d="`M${wide / 2 - 8} ${HIGH / 2}h16`" />
      <circle v-else-if="threads.length > 0" :cx="wide / 2" :cy="HIGH / 2" r="6" class="bead" />
    </svg>
  </div>
</template>

<style scoped>
.field { min-inline-size: 0; overflow: hidden; }
.field svg { display: block; }
/* It passes with the reading: from the provider, where a line begins. */
[dir='rtl'] .field svg { transform: scaleX(-1); }
.field path { fill: none; stroke: var(--hue); stroke-width: var(--thick); stroke-linecap: round; }
.field .is-late .after { stroke-dasharray: 1 14; }
.field .is-gaps .after { stroke-dasharray: 26 14; }
.field .is-cut .after, .field .is-never path, .field .none { stroke: color-mix(in srgb, var(--text) 26%, transparent); stroke-width: 2; stroke-dasharray: 5 7; }
.gate { fill: none; stroke: var(--text); stroke-width: 3; }
.gate--shut { stroke-dasharray: 5 6; }
.bead { fill: var(--text); }
.field .bar { stroke: var(--text); }
</style>
