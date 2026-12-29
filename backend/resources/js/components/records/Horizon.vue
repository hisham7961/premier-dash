<script setup>
/*
 * The list's own figures standing in its head: a row of thick columns, one a month, an age or a name, that are pressed to turn the
 * register into theirs.
 *
 *     <Horizon v-model="month" :label="…" :items="[{ key, name, short, value, hue, isNow }]" :say="(value) => '1.2M'" hue="violet" picks />
 *
 * `value` is what a column is as tall as and `say` writes it over the column. What stands now carries the wave, and a column whose figure
 * nobody knows is hatched to the top. With `picks` a column is a button and the chosen one is lit; one with `to` leads there; else the
 * drawing is only read. Every column has its name and its figure, so nothing has to be pointed at to be known.
 */
import { computed, ref } from 'vue';
import { RouterLink } from 'vue-router';
import { known } from '../charts/scale.js';
import { useOpenable } from '../../composables/useOpenable.js';

const props = defineProps({
    label: { type: String, required: true },
    items: { type: Array, required: true },
    say: { type: Function, required: true },
    hue: { type: String, default: 'violet' },
    picks: { type: Boolean, default: false },
});
const chosen = defineModel({ type: String, default: null });
const openable = useOpenable();
const near = ref(null);
const top = computed(() => Math.max(1e-9, ...props.items.map((one) => known(one.value) ?? 0)));
const drawn = computed(() => props.items.map((one) => ({ ...one, way: one.to ? openable(one.to) : null, tall: known(one.value) === null ? 1 : Math.max(0, known(one.value)) / top.value, isNot: known(one.value) === null })));
const kind = (one) => (one.way ? RouterLink : props.picks ? 'button' : 'div');
const more = (one) => (one.way ? { to: one.way } : props.picks ? { type: 'button', 'aria-pressed': chosen.value === one.key, onClick: () => { chosen.value = chosen.value === one.key ? null : one.key; } } : {});
</script>

<template>
  <ul class="hor" :aria-label="label" :class="{ 'hor--chosen': chosen !== null, 'hor--many': items.length > 7 }">
    <li v-for="(one, n) in drawn" :key="one.key" class="hor__one" :class="[`hue-${one.hue ?? hue}`, { 'is-quiet': near !== null && near !== one.key }]" :style="{ '--tall': one.tall, '--n': n }" @pointerenter="near = one.key" @pointerleave="near = null">
      <component :is="kind(one)" class="hor__way" :class="{ 'is-lit': chosen === one.key, 'is-now': one.isNow, 'is-not': one.isNot, 'is-low': one.tall < 0.3 }" v-bind="more(one)" :title="one.name">
        <span class="hor__say"><strong class="num">{{ say(one.value) }}</strong></span>
        <i class="hor__mark" aria-hidden="true"><svg v-if="one.isNow && !one.isNot" width="100%" height="100%"><rect width="100%" height="100%" class="hor__wave" /></svg></i>
        <span class="hor__name"><span class="sr-only">{{ one.name }}</span><span aria-hidden="true">{{ one.short ?? one.name }}</span></span>
      </component>
    </li>
  </ul>
</template>

<style scoped>
.hor { container-type: inline-size; display: flex; align-items: stretch; gap: var(--space-2); block-size: 100%; min-block-size: 150px; min-inline-size: 0; margin: 0; padding: 0; list-style: none; }
.hor__one { flex: 1 1 0; min-inline-size: 0; max-inline-size: 84px; transition: opacity var(--time-quick) var(--spring); }
.hor__one.is-quiet { opacity: 0.55; }
.hor__way { position: relative; display: flex; flex-direction: column; justify-content: flex-end; inline-size: 100%; block-size: 100%; padding: 0; border: 0; background: none; color: inherit; font: inherit; text-align: center; text-decoration: none; }
button.hor__way, a.hor__way { cursor: pointer; }
.hor__way:focus-visible { outline-offset: 3px; border-radius: var(--corner-small); }
.hor__say { padding-block-end: var(--space-2); font-size: var(--type-0); line-height: var(--leading-head); white-space: nowrap; color: var(--text-2); }
.hor__say strong { font-weight: var(--weight-name); }
/* As thick as a finger, with a bead in the cap, and the light falling from above. */
.hor__mark { position: relative; display: block; flex: none; overflow: hidden; block-size: calc((100% - 50px) * var(--tall)); min-block-size: 6px; border-radius: var(--corner-inner) var(--corner-inner) var(--corner-inner) var(--corner-inner); background: linear-gradient(180deg, var(--hue-lit), var(--hue) 42%, var(--hue-deep)); transform-origin: bottom; }
.hor__mark::after { content: ''; position: absolute; inset-block-start: 7px; inset-inline-start: calc(50% - 8px); inline-size: 16px; block-size: 16px; border: 4px solid var(--tile); border-radius: var(--corner-pill); background: var(--hue-lit); }
.is-low .hor__mark::after, .hor--many .is-low .hor__mark::after { content: none; }
.is-low .hor__mark { border-radius: var(--corner-inner) var(--corner-inner) var(--corner-mark) var(--corner-mark); }
.hor__name { flex: none; block-size: 26px; padding-block-start: var(--space-2); font-size: var(--type-0); line-height: var(--leading-body); color: var(--text-3); white-space: nowrap; }
.is-now .hor__mark { background: var(--now); }
.hor__mark svg { position: absolute; inset: 0; }
.hor__wave { fill: var(--now-fill); }
.is-now .hor__mark::after { background: var(--now); }
.is-now :is(.hor__name, .hor__say) { color: var(--text); font-weight: var(--weight-name); }
.is-not .hor__mark { background: repeating-linear-gradient(135deg, var(--hatch) 0 1.5px, transparent 1.5px 7px); opacity: 0.5; }
.is-not .hor__mark::after { content: none; }
.is-lit .hor__mark { background: var(--now); }
.is-lit .hor__mark::after { background: var(--now); }
.is-lit :is(.hor__name, .hor__say) { color: var(--text); font-weight: var(--weight-lead); }
.hor--chosen .hor__way:not(.is-lit, :hover) .hor__mark { opacity: 0.5; }
@media (hover: hover) { button.hor__way:hover .hor__mark, a.hor__way:hover .hor__mark { box-shadow: 0 0 0 2px var(--text); } }
/* Where twelve names do not fit beside each other every second one is said, and the others as they are pointed at. */
@container (max-width: 640px) { .hor--many .hor__one:nth-last-child(even):not(:hover, :focus-within) .hor__name { visibility: hidden; } .hor--many .hor__one:hover + .hor__one .hor__name { visibility: hidden; } }
/* In a small window every second column says its figure and its name. */
@media (max-width: 640px) {
    .hor { gap: var(--space-1); }
    .hor__mark { border-radius: var(--corner-inner) var(--corner-inner) var(--corner-mark) var(--corner-mark); }
    .hor__name { display: flex; justify-content: center; }
    .hor__one:last-child .hor__name { justify-content: flex-end; }
    .hor--many .hor__mark::after { content: none; }
    .hor--many .hor__one:nth-last-child(even) :is(.hor__say, .hor__name) { visibility: hidden; }
    .hor--many .hor__say { font-size: var(--type-0); }
}
@media (prefers-reduced-motion: no-preference) { .hor__mark { animation: mark-rise var(--time-slow) var(--spring) calc(var(--n) * var(--time-quick)) both; } }
</style>
