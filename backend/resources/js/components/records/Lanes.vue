<script setup>
/*
 * The list's own figures lying in its head: one thick lane for each name, with the name before it and the figure at its end. For what has
 * long names and few of them: ages of a debt, the suppliers most is ordered from, the products that sell most.
 *
 *     <Lanes v-model="age" :label="…" :items="[{ key, name, value, held, hue, to }]" :say="(value) => '4.9M'" hue="coral" picks />
 *
 * The contract is that of `Horizon`: `picks` makes a lane a button that narrows the register, `to` a way to the thing itself. `second` is
 * drawn inside the lane as its hatched end: what of it is not whole, not yet come or not known. A figure nobody knows has no lane.
 */
import { computed } from 'vue';
import { RouterLink } from 'vue-router';
import { known } from '../charts/scale.js';
import { useOpenable } from '../../composables/useOpenable.js';

const props = defineProps({
    label: { type: String, required: true },
    items: { type: Array, required: true },
    say: { type: Function, required: true },
    hue: { type: String, default: 'violet' },
    picks: { type: Boolean, default: false },
    /** Lower lanes, for a corner of a head. */
    thin: { type: Boolean, default: false },
});
const chosen = defineModel({ type: String, default: null });
const openable = useOpenable();
const top = computed(() => Math.max(1e-9, ...props.items.map((one) => known(one.value) ?? 0)));
const drawn = computed(() => props.items.map((one) => ({ ...one, way: one.to ? openable(one.to) : null, long: known(one.value) === null ? null : Math.max(0, known(one.value)) / top.value, part: known(one.second) === null || !known(one.value) ? 0 : Math.min(1, known(one.second) / known(one.value)) })));
const kind = (one) => (one.way ? RouterLink : props.picks ? 'button' : 'div');
const more = (one) => (one.way ? { to: one.way } : props.picks ? { type: 'button', 'aria-pressed': chosen.value === one.key, onClick: () => { chosen.value = chosen.value === one.key ? null : one.key; } } : {});
</script>

<template>
  <ul class="lanes" :aria-label="label" :class="{ 'lanes--thin': thin, 'lanes--chosen': chosen !== null }">
    <li v-for="(one, n) in drawn" :key="one.key" :class="`hue-${one.hue ?? hue}`" :style="{ '--n': n }">
      <component :is="kind(one)" class="lanes__way" :class="{ 'is-lit': chosen === one.key }" v-bind="more(one)">
        <span class="lanes__name"><bdi>{{ one.name }}</bdi></span>
        <span class="lanes__bed" aria-hidden="true"><i v-if="one.long !== null" class="lanes__mark" :class="{ 'is-short': one.long < 0.1 }" :style="{ inlineSize: one.long > 0 ? `${Math.max(1.5, one.long * 100)}%` : 0 }"><i v-if="one.part" class="lanes__part" :style="{ inlineSize: `${one.part * 100}%` }" /></i></span>
        <strong class="lanes__say num"><slot name="say" :item="one">{{ say(one.value) }}</slot></strong>
      </component>
    </li>
  </ul>
</template>

<style scoped>
.lanes { display: grid; grid-template-columns: minmax(84px, 24%) minmax(0, 1fr) auto; align-content: space-between; gap: var(--space-2) var(--space-3); min-inline-size: 0; margin: 0; padding: 0 0 var(--space-2); list-style: none; }
/* The figures end under each other, and so do the lanes. */
.lanes li, .lanes__way { display: grid; grid-column: 1 / -1; grid-template-columns: subgrid; }
.lanes__way { align-items: center; min-inline-size: 0; min-block-size: 32px; padding: 0; border: 0; background: none; color: inherit; font: inherit; text-align: start; text-decoration: none; }
button.lanes__way, a.lanes__way { cursor: pointer; }
.lanes__way:focus-visible { outline-offset: 3px; border-radius: var(--corner-small); }
.lanes__name { font-size: var(--type-1); font-weight: var(--weight-word); line-height: var(--leading-head); color: var(--text-2); overflow-wrap: anywhere; }
.lanes__bed { display: flex; block-size: 28px; border-radius: var(--corner-inner); background: color-mix(in srgb, var(--text) 6%, transparent); }
.lanes__mark { position: relative; display: flex; justify-content: flex-end; overflow: hidden; border-radius: var(--corner-inner); background: linear-gradient(270deg, var(--hue-lit), var(--hue) 46%, var(--hue-deep)); transition: inline-size var(--time-slow) var(--spring); }
html:not([dir='rtl']) .lanes__mark { background: linear-gradient(90deg, var(--hue-lit), var(--hue) 46%, var(--hue-deep)); }
html[dir='rtl'] .lanes__mark { background: linear-gradient(270deg, var(--hue-lit), var(--hue) 46%, var(--hue-deep)); }
/* The bead stands in the end of the lane, as it stands in the cap of a column. */
.lanes__mark:not(.is-short)::after { content: ''; position: absolute; inset-block-start: 6px; inset-inline-end: 6px; inline-size: 16px; block-size: 16px; border: 4px solid var(--tile); border-radius: var(--corner-pill); background: var(--hue-lit); }
.lanes__part { block-size: 100%; background: repeating-linear-gradient(135deg, var(--tile) 0 3px, transparent 3px 7px); opacity: 0.7; }
.is-lit .lanes__mark { background: var(--now); }
.is-lit .lanes__mark::after { background: var(--now); }
.is-lit .lanes__name { color: var(--text); font-weight: var(--weight-name); }
.lanes__say { min-inline-size: 5.4ch; font-size: var(--type-2); font-weight: var(--weight-figure); text-align: end; }
.lanes--chosen .lanes__way:not(.is-lit, :hover) .lanes__bed { opacity: 0.5; }
.lanes--thin { grid-template-columns: auto minmax(0, 1fr) auto; padding: 0; }
.lanes--thin .lanes__way { min-block-size: 28px; }
.lanes--thin .lanes__name { color: var(--text); }
.lanes--thin .lanes__bed { block-size: 18px; border-radius: var(--corner-pill); }
.lanes--thin .lanes__mark { border-radius: var(--corner-pill); }
.lanes--thin .lanes__mark::after { display: none; }
@media (hover: hover) { :is(a, button).lanes__way:hover .lanes__name { color: var(--text); text-decoration: underline; text-underline-offset: 4px; } }
@media (max-width: 640px) { .lanes, .lanes--thin { grid-template-columns: minmax(0, 1fr) auto; } .lanes__way { gap: var(--space-1) var(--space-3); min-block-size: 0; } .lanes__bed { grid-column: 1 / -1; grid-row: 2; block-size: 18px; } .lanes__mark::after { display: none; } }
@media (prefers-reduced-motion: no-preference) { .lanes li { animation: mark-appear var(--time-slow) var(--spring) calc(var(--n) * var(--time-quick)) backwards; } }
</style>
