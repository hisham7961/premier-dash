<script setup>
/*
 * A way with its stations: what is behind is solid, where it stands now carries the wave, what is ahead is hatched because it did
 * not happen. In a narrow place the way runs down the page. Each station says its state in words as well as in its shape:
 * `stateName` where it is written, `spoken` where the shape is enough for the eye and only the ear needs the word. Where a page gives neither,
 * the word of the shape itself is said.
 *
 *     <Stations :items="[{ key, name, when, state: 'done'|'now'|'late'|'ahead'|'unknown', stateName, spoken, note, to }]" hue="teal" :label="…" />
 */
import { computed, ref } from 'vue';
import { useOpening } from '../charts/pointer.js';
import { useWidth } from '../charts/width.js';
import { useI18n } from '../../i18n/index.js';

const props = defineProps({ items: { type: Array, required: true }, label: { type: String, required: true }, hue: { type: String, default: 'teal' } });
const { t } = useI18n();
const { opens } = useOpening();
const host = ref(null);
const width = useWidth(host, 760);
const runsDown = computed(() => width.value / Math.max(1, props.items.length) < 128);
/** The stretch before a station happened where the station was reached, and one that is still ahead was not, whatever was done after it. */
const isBehind = (n) => ['done', 'now'].includes(props.items[n].state) || props.items[n].state !== 'ahead' && props.items.slice(n + 1).some(({ state }) => ['done', 'now'].includes(state));
</script>

<template>
  <ol ref="host" class="way" :class="[`hue-${hue}`, { 'way--down': runsDown }]" :aria-label="label" :style="{ '--count': items.length }">
    <li v-for="(one, n) in items" :key="one.key" :class="[`is-${one.state}`, { 'is-behind': isBehind(n) }]" :style="{ '--n': n }" :aria-current="one.state === 'now' ? 'step' : undefined">
      <i v-if="n > 0" class="way__line" aria-hidden="true" />
      <svg class="way__mark" viewBox="0 0 34 34" aria-hidden="true">
        <circle v-if="one.state !== 'late'" cx="17" cy="17" :r="one.state === 'now' ? 16 : 12.5" class="way__ground" />
        <rect v-else x="5.5" y="5.5" width="23" height="23" rx="7" transform="rotate(45 17 17)" class="way__ground" />
        <path v-if="one.state === 'done'" d="M11.5 17.3l3.800 3.800l7.400 -8" class="way__tick" /><circle v-else-if="one.state === 'now'" cx="17" cy="17" r="5" class="way__bead" /><path v-else-if="one.state === 'late'" d="M17 11.5v6.5M17 22v0.1" class="way__tick" />
      </svg>
      <i v-if="n < items.length - 1" class="way__under" :class="{ 'is-solid': isBehind(n + 1) }" aria-hidden="true" />
      <span class="way__words">
        <component :is="opens(one.to) ? 'router-link' : 'b'" :to="opens(one.to) ?? undefined" dir="auto">{{ one.name }}</component>
        <span v-if="one.when">{{ one.when }}</span><em v-if="one.stateName">{{ one.stateName }}</em><span v-else class="sr-only">{{ ' ' }}{{ one.spoken ?? t(`look.station.${one.state}`) }}</span><small v-if="one.note" dir="auto">{{ one.note }}</small>
      </span>
    </li>
  </ol>
</template>

<style scoped>
.way { --thick: 12px; --mark: 34px; display: grid; grid-template-columns: repeat(var(--count), minmax(0, 1fr)); margin: 0; padding: 0; list-style: none; }
.way li { position: relative; display: grid; align-content: start; justify-items: center; gap: var(--space-3); min-width: 0; text-align: center; }
.way__line { position: absolute; inset-block-start: calc((var(--mark) - var(--thick)) / 2); inset-inline-end: calc(50% + 12px); inline-size: calc(100% - 24px); block-size: var(--thick); border-radius: 0; background: repeating-linear-gradient(135deg, var(--rest-lit) 0 2px, transparent 2px 7px); box-shadow: inset 0 0 0 1.5px var(--rest-lit); }
.is-behind > .way__line { background: var(--hue); box-shadow: none; }
.way__under { display: none; }
.way__mark { position: relative; inline-size: var(--mark); block-size: var(--mark); overflow: visible; }
.way__ground { fill: var(--fill-b); stroke: var(--rest-lit); stroke-width: 3; }
.is-done .way__ground { fill: var(--hue); stroke: var(--fill-b); }
.is-now .way__ground { fill: var(--now-fill); stroke: var(--fill-b); }
.is-late .way__ground { fill: var(--coral-hue); stroke: var(--fill-b); }
.is-unknown .way__ground { stroke-dasharray: 4 4; }
.way__tick { fill: none; stroke: var(--teal-on); stroke-width: 3; stroke-linecap: round; stroke-linejoin: round; }
.is-late .way__tick { stroke: var(--coral-on); }
.way__bead { fill: var(--on-now); }
.way__words { display: grid; gap: 0; max-inline-size: 100%; padding-inline: var(--space-2); font-size: var(--type-0); line-height: var(--leading-head); color: var(--text-2); }
/* A name in the other language stands under its station like the rest. */
.way__words :is(a, b) { text-align: inherit; color: var(--text); font-size: var(--type-1); font-weight: var(--weight-name); text-underline-offset: 3px; }
.way__words small { font-size: inherit; }
.way__words em { font-style: normal; font-weight: var(--weight-name); color: var(--text); }
.is-late .way__words em { color: var(--coral-ink); }
.is-done .way__words em { color: var(--text-2); font-weight: var(--weight-text); }
.way--down { grid-template-columns: 1fr; }
.way--down li { grid-template-columns: var(--mark) minmax(0, 1fr); justify-items: start; gap: var(--space-3); padding-block-end: 22px; text-align: start; }
.way--down li:last-child { padding-block-end: 0; }
.way--down .way__words { padding: var(--space-1) 0 0; }
.way--down .way__line { display: none; }
.way--down .way__under { display: block; position: absolute; inset-block: 28px -6px; inset-inline-start: calc((var(--mark) - var(--thick)) / 2); inline-size: var(--thick); background: repeating-linear-gradient(135deg, var(--rest-lit) 0 2px, transparent 2px 7px); box-shadow: inset 0 0 0 1.5px var(--rest-lit); }
.way--down .way__under.is-solid { background: var(--hue); box-shadow: none; }
@media (prefers-reduced-motion: no-preference) { .way__mark { animation: way-in var(--time-slow) var(--spring) calc(var(--n) * var(--time-quick)) backwards; } }
@keyframes way-in { from { opacity: 0; transform: scale(0.6); } }
</style>
