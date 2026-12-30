<script setup>
/*
 * One whole in a few large parts beside each other, each as wide as its count, with the count standing in it: how far the orders have
 * arrived, how the contracts stand.
 *
 *     <Slabs v-model="receipt" :label="…" :parts="[{ key, name, held, hue, at: 'done' }]" picks />
 *
 * `at` is the texture: `done` is solid, `part` is hatched over its hue, `none` is an outline, because it has not happened. A part that holds
 * nothing keeps its name and its nought and takes no width. `part: { held, name, hue }` is how many of them have something else in common,
 * as a line under the slab: of those that arrived, the ones without a bill. The contract is that of `Horizon`.
 */
import { computed } from 'vue';
import FigureText from '../ui/FigureText.vue';

const props = defineProps({
    label: { type: String, required: true },
    parts: { type: Array, required: true },
    picks: { type: Boolean, default: false },
});
const chosen = defineModel({ type: String, default: null });
const drawn = computed(() => props.parts.filter((one) => one.held !== null && one.held !== undefined));
const pick = (one) => { chosen.value = chosen.value === one.key ? null : one.key; };
</script>

<template>
  <ul class="slabs" :aria-label="label" :class="{ 'slabs--chosen': chosen !== null }">
    <li v-for="(one, n) in drawn" :key="one.key" :class="`hue-${one.hue}`" :style="{ '--n': n, flexGrow: one.held }">
      <component :is="picks ? 'button' : 'div'" :type="picks ? 'button' : null" class="slabs__way" :class="[`is-${one.at}`, { 'is-lit': chosen === one.key }]" :aria-pressed="picks ? chosen === one.key : null" @click="picks ? pick(one) : null">
        <span class="slabs__block"><strong><FigureText :value="one.held" kind="count" /></strong></span>
        <span class="slabs__name">{{ one.name }}</span>
        <span v-if="one.part?.held > 0" class="slabs__part" :class="`hue-${one.part.hue}`"><i aria-hidden="true"><b :style="{ inlineSize: `${Math.min(100, (one.part.held / one.held) * 100)}%` }" /></i><span>{{ one.part.name }} <strong><FigureText :value="one.part.held" kind="count" /></strong></span></span>
        <span v-else-if="drawn.some(({ part }) => part?.held > 0)" class="slabs__part slabs__part--none" aria-hidden="true"><i /><span>&nbsp;</span></span>
      </component>
    </li>
  </ul>
</template>

<style scoped>
.slabs { display: flex; gap: var(--space-2); min-block-size: 150px; min-inline-size: 0; margin: 0; padding: 0; list-style: none; }
.slabs li { flex: 1 1 104px; min-inline-size: 0; }
.slabs__way { display: flex; flex-direction: column; inline-size: 100%; block-size: 100%; padding: 0; border: 0; background: none; color: inherit; font: inherit; text-align: start; }
button.slabs__way { cursor: pointer; }
.slabs__way:focus-visible { outline-offset: 4px; border-radius: var(--corner-inner); }
.slabs__block { display: flex; flex: 1 1 auto; align-items: flex-end; min-block-size: 96px; padding: var(--space-3) var(--space-4); border-radius: var(--corner-inner); background: linear-gradient(165deg, var(--hue-lit), var(--hue) 55%); }
.slabs__block strong { font-size: var(--type-6); font-weight: var(--weight-lead); line-height: var(--leading-tight); }
.slabs__block strong { color: var(--on-signal); }
.is-none .slabs__block strong { color: var(--text); }
.is-part .slabs__block { background: repeating-linear-gradient(135deg, var(--hue) 0 3px, color-mix(in srgb, var(--hue) 22%, var(--tile)) 3px 10px); }
.is-part .slabs__block strong, .is-lit.is-part .slabs__block strong { padding: var(--space-2) var(--space-3); margin: 0 calc(var(--space-1) * -1); border-radius: var(--corner-inner); background: var(--tile); color: var(--text); }
.is-none .slabs__block { background: none; box-shadow: inset 0 0 0 2.5px var(--hue); }
.is-lit .slabs__block { background: var(--now); }
.is-lit .slabs__block strong { color: var(--on-now); }
.slabs__name { flex: none; padding: var(--space-2) var(--space-1) var(--space-1); font-size: var(--type-1); font-weight: var(--weight-word); line-height: var(--leading-head); color: var(--text-2); }
.slabs__part { display: grid; flex: none; gap: var(--space-1); padding: 0 var(--space-1); font-size: var(--type-1); line-height: var(--leading-head); color: var(--text-2); }
.slabs__part i { display: block; block-size: 6px; border-radius: var(--corner-pill); background: var(--line); }
.slabs__part b { display: block; block-size: 100%; border-radius: inherit; background: var(--hue); }
.slabs__part--none { visibility: hidden; }
.slabs__part strong { color: var(--text); font-weight: var(--weight-name); }
.is-lit .slabs__name { color: var(--text); font-weight: var(--weight-name); }
.slabs--chosen .slabs__way:not(.is-lit, :hover) .slabs__block { opacity: 0.5; }
@media (hover: hover) { button.slabs__way:hover .slabs__name { color: var(--text); text-decoration: underline; text-underline-offset: 4px; } }
@media (max-width: 640px) { .slabs li { flex-basis: 78px; } .slabs__block { padding: var(--space-3); } .slabs__block strong { font-size: var(--figure-middle); } }
@media (prefers-reduced-motion: no-preference) { .slabs li { animation: mark-appear var(--time-slow) var(--spring) calc(var(--n) * var(--time-quick)) backwards; } }
</style>
