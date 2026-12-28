<script setup>
/*
 * What comes into the house: a thread for every data set, wide apart where they begin and close where they come in. It runs through
 * where it came on time, stands dashed where it is late, is torn where it fails, and is a hollow bead where it never came.
 *
 *     <DataLoom :sets="[{ key, state: 'on' | 'late' | 'wrong' | 'never' }]" :words="{ late, wrong, never, on }" />
 */
import { computed, useId } from 'vue';

const props = defineProps({ sets: { type: Array, required: true }, words: { type: Object, required: true } });
const id = useId();
const [WIDE, HIGH, DOOR] = [900, 230, 74];
const threads = computed(() => props.sets.map(({ key, state }, i) => {
    const part = props.sets.length < 2 ? 0.5 : i / (props.sets.length - 1);
    const [from, to] = [10 + part * (HIGH - 20), HIGH / 2 + (part - 0.5) * DOOR];
    const middle = 470 + Math.abs(part - 0.5) * 150;

    return { key, state, from, d: `M16 ${from.toFixed(1)}C${middle * 0.55} ${from.toFixed(1)} ${middle} ${to.toFixed(1)} ${WIDE} ${to.toFixed(1)}` };
}));
const shown = computed(() => ['on', 'late', 'wrong', 'never'].filter((state) => props.sets.some((one) => one.state === state)));
</script>

<template>
  <div class="loom">
    <div class="loom__in" aria-hidden="true">
      <svg :viewBox="`0 0 ${WIDE} ${HIGH}`" preserveAspectRatio="none">
        <defs><linearGradient :id="id" gradientUnits="userSpaceOnUse" x1="0" :x2="WIDE" y1="0" y2="0"><stop offset="0" class="loom__a" /><stop offset="0.75" class="loom__b" /><stop offset="1" class="loom__c" /></linearGradient></defs>
        <path v-for="one in threads" :key="one.key" :d="one.d" pathLength="100" class="loom__way" :class="`loom__way--${one.state}`" :stroke="one.state === 'on' ? `url(#${id})` : null" :stroke-dashoffset="one.state === 'late' ? one.key.length * 0.7 + one.from : null" />
      </svg>
      <i v-for="one in threads" :key="one.key" class="loom__bead" :class="`loom__bead--${one.state}`" :style="{ insetBlockStart: `${(one.from / HIGH) * 100}%` }" />
      <span class="loom__house"><svg viewBox="0 0 40 40"><path d="M14 33V8h8.5a8 8 0 0 1 0 16H14" /></svg></span>
    </div>
    <ul class="loom__key"><li v-for="state in shown" :key="state"><i class="loom__bead" :class="`loom__bead--${state}`" aria-hidden="true" />{{ words[state] }}</li></ul>
  </div>
</template>

<style scoped>
.loom { display: grid; gap: var(--space-4); }
.loom__in { position: relative; block-size: 230px; margin-inline-end: 84px; }
.loom__in > svg { position: absolute; inset: 0; inline-size: 100%; block-size: 100%; }
html[dir='rtl'] .loom__in > svg { transform: scaleX(-1); }
.loom__way { fill: none; stroke-width: 2.5; vector-effect: non-scaling-stroke; }
.loom__way--late { stroke: var(--amber-hue); stroke-dasharray: 1.6 1; }
.loom__way--wrong { stroke: var(--coral-hue); stroke-dasharray: 34 100; }
.loom__way--never { stroke: var(--text-3); stroke-dasharray: 9 100; opacity: 0.8; }
.loom__a { stop-color: var(--teal-hue); }
.loom__b { stop-color: var(--aqua-hue); }
.loom__c { stop-color: var(--now); }
.loom__bead { flex: none; inline-size: 10px; block-size: 10px; border-radius: var(--corner-pill); background: var(--teal-hue); }
.loom__in .loom__bead { position: absolute; inset-inline-start: 0; inline-size: 8px; block-size: 8px; margin-block-start: -4px; }
.loom__bead--late { background: var(--amber-hue); }
.loom__bead--wrong { background: var(--coral-hue); }
.loom__bead--never { background: transparent; box-shadow: inset 0 0 0 1.5px var(--text-3); }
.loom__house { position: absolute; inset-block-start: 50%; inset-inline-end: -84px; display: grid; place-items: center; inline-size: 92px; block-size: 92px; margin-block-start: -46px; border-radius: var(--corner-tile); background: var(--teal-fill); color: var(--teal-on); }
.loom__house svg { inline-size: 52px; }
.loom__house path { fill: none; stroke: currentColor; stroke-width: 6; stroke-linecap: round; stroke-linejoin: round; }
.loom__key { display: flex; flex-wrap: wrap; gap: var(--space-1) var(--space-5); margin: 0; padding: 0; color: var(--text-2); font-size: var(--type-1); list-style: none; }
.loom__key li { display: flex; align-items: center; gap: var(--space-2); }
@media (max-width: 640px) { .loom__in { block-size: 170px; margin-inline-end: 60px; } .loom__house { inset-inline-end: -60px; inline-size: 66px; block-size: 66px; margin-block-start: -33px; } .loom__house svg { inline-size: 38px; } }
</style>
