<script setup>
/*
 * The same things asked several questions: a thing a column, a question a row, and a bead where the answer is yes. A thing can be late and
 * at risk at once, so no row is a part of another and nothing is added up; the figure at the end of a row is how many beads are on it.
 * A row whose answer nobody knows has rings and no beads. Pointing at a column lights it over all of the rows, and pressing it opens the thing where a column is as wide as a finger.
 *
 *     <Abacus :label :things="[{ key, to }]" :rows="[{ key, name, say, hue, has: [key, …], isUnsure }]" :name-of="(n) => 'Duty 7'" />
 */
import { computed, ref } from 'vue';
import { useWidth } from '../charts/width.js';
import { useOpenable } from '../../composables/useOpenable.js';
import { comma } from '../../lib/bilingual.js';
import { useI18n } from '../../i18n/index.js';

const props = defineProps({ label: { type: String, required: true }, things: { type: Array, required: true }, rows: { type: Array, required: true }, row: { type: Number, default: 34 }, nameOf: { type: Function, default: null } });
const { locale } = useI18n();
const opens = useOpenable();
const host = ref(null);
const width = useWidth(host, 900);
const near = ref(null);
const isRtl = computed(() => locale.value === 'ar');

/** In a narrow place a name stands over its row and not before it. */
const slim = computed(() => width.value < 620);
const start = computed(() => (slim.value ? 0 : Math.min(210, width.value * 0.2)));
const end = 44;
const pitch = computed(() => Math.min(46, Math.max(4, width.value - start.value - end) / Math.max(1, props.things.length)));
/** A column narrower than a finger is read and not pressed: the wrong one would open. */
const isWithinReach = computed(() => !slim.value || pitch.value >= 24);
const size = computed(() => Math.min(props.row * 0.36, pitch.value * 0.4));
const tall = computed(() => (slim.value ? props.row + 12 : props.row));
const yOf = (n) => n * tall.value + (slim.value ? tall.value - 13 : tall.value / 2);
/** The things in the order of the rows they are on, so that what is alike stands together. */
const laid = computed(() => {
    const weight = ({ key }) => props.rows.reduce((sum, one, n) => sum + (one.has.includes(key) ? 2 ** (props.rows.length - n) : 0), 0);

    return props.things.map((one) => ({ ...one, weight: weight(one) })).sort((a, b) => b.weight - a.weight).map((one, n) => ({ ...one, n, x: start.value + (n + 0.5) * pitch.value, on: new Set(props.rows.filter(({ has }) => has.includes(one.key)).map(({ key }) => key)) }));
});
const height = computed(() => props.rows.length * tall.value + 4);
/** The way from the first to the last bead of a column: where it says two things, they are one thing. */
const thread = (one) => { const at = props.rows.map(({ key }, n) => (one.on.has(key) ? yOf(n) : null)).filter((y) => y !== null); return at.length > 1 ? { y1: at[0], y2: at[at.length - 1] } : null; };
</script>

<template>
  <figure ref="host" class="abacus" :class="{ 'abacus--slim': slim }" :style="{ blockSize: `${height}px` }" :aria-label="label" @pointerleave="near = null">
    <svg class="fits" :width="width" :height="height" :viewBox="`0 0 ${width} ${height}`" aria-hidden="true">
      <g :transform="isRtl ? `translate(${width} 0) scale(-1 1)` : null">
        <line v-for="(one, n) in rows" :key="one.key" class="abacus__way" :x1="start" :x2="start + pitch * things.length" :y1="yOf(n)" :y2="yOf(n)" />
        <g v-for="thing in laid" :key="thing.key" class="abacus__thing" :class="{ 'is-quiet': near !== null && near !== thing.key }" :style="{ '--n': thing.n }" @pointerenter="near = thing.key">
          <rect :x="thing.x - pitch / 2" y="0" :width="pitch" :height="height" fill="transparent" />
          <line v-if="!slim && thread(thing)" class="abacus__thread" :x1="thing.x" :x2="thing.x" v-bind="thread(thing)" />
          <template v-for="(one, n) in rows" :key="one.key">
            <circle v-if="thing.on.has(one.key)" :cx="thing.x" :cy="yOf(n)" :r="one.isUnsure ? Math.max(0, size - 1.5) : size" class="abacus__bead" :class="[`hue-${one.hue}`, { 'is-unsure': one.isUnsure, 'is-small': size < 7 }]" />
            <circle v-else :cx="thing.x" :cy="yOf(n)" r="1.8" class="abacus__rest" />
          </template>
        </g>
      </g>
    </svg>
    <template v-for="thing in laid" :key="thing.key">
      <router-link v-if="isWithinReach && opens(thing.to)" class="abacus__opens" :to="opens(thing.to)" :aria-label="`${nameOf?.(thing) ?? thing.key}: ${rows.filter(({ key }) => thing.on.has(key)).map(({ name }) => name).join(comma(locale))}`" :style="{ insetInlineStart: `${thing.x - pitch / 2}px`, inlineSize: `${pitch}px` }" @pointerenter="near = thing.key" @focus="near = thing.key" @blur="near = null" />
    </template>
    <p v-for="(one, n) in rows" :key="one.key" class="abacus__name" :style="{ insetBlockStart: slim ? `${n * tall}px` : `${yOf(n)}px`, inlineSize: slim ? '100%' : `${start - 12}px` }"><span>{{ one.name }}</span></p>
    <b v-for="(one, n) in rows" :key="`s${one.key}`" class="abacus__say" :style="{ insetBlockStart: `${yOf(n)}px` }"><span class="num">{{ one.say }}</span></b>
  </figure>
</template>

<style scoped>
.abacus { position: relative; margin: 0; }
.abacus svg { position: absolute; inset: 0; display: block; }
.abacus__way { stroke: var(--line); stroke-width: 1; }
.abacus__thing { transition: opacity var(--time-base) var(--spring); }
.abacus__thing.is-quiet { opacity: 0.25; }
.abacus__thread { stroke: color-mix(in srgb, var(--text) 38%, transparent); stroke-width: 2.5; }
.abacus__bead { fill: var(--hue); animation: abacus-come var(--time-slow) var(--spring) backwards; animation-delay: calc(var(--n) * 18ms); }
.abacus__bead.is-unsure { fill: var(--behind, var(--tile)); stroke: var(--text-2); stroke-width: 3; stroke-dasharray: 3 3; }
.abacus__bead.is-unsure.is-small { stroke-width: 1.6; stroke-dasharray: none; }
.abacus__rest { fill: var(--ring-rest); }
.abacus__opens { position: absolute; inset-block: 0; border-radius: var(--corner-mark); }
.abacus__name { position: absolute; inset-inline-start: 0; margin: 0; translate: 0 -50%; color: var(--text-2); font-size: var(--type-1); line-height: var(--leading-head); pointer-events: none; }
.abacus--slim .abacus__name { translate: none; }
.abacus__say { position: absolute; inset-inline-end: 0; translate: 0 -50%; font-size: var(--type-4); line-height: var(--leading-tight); font-weight: var(--weight-figure); color: var(--text); }
@keyframes abacus-come { from { opacity: 0; } }
@media (prefers-reduced-motion: reduce) { .abacus__bead { animation: none; } }
</style>
