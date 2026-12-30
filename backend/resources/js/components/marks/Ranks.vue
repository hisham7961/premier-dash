<script setup>
/*
 * Who went up and who fell: places through the periods, the first at the top. Every one keeps its hue from the first period to the
 * last, a place it did not have breaks its way, and the name stands at the end with the figure of now. Up to eight.
 *
 *     <Ranks :items="[{ key, name, places: [2, 1, null, 3], say, to }]" :periods="[{ key, name, short }]" :label="…" />
 */
import { computed, ref } from 'vue';
import { groundOf, hueAt } from '../charts/looks.js';
import { useOpening } from '../charts/pointer.js';
import { known, thinned } from '../charts/scale.js';
import { useWidth } from '../charts/width.js';
import { useSays } from './says.js';
import { turned } from './words.js';

const props = defineProps({ items: { type: Array, required: true }, periods: { type: Array, required: true }, label: { type: String, required: true }, row: { type: Number, default: 40 }, end: { type: Number, default: 170 } });
const near = defineModel('near', { type: String, default: null });
const { missing } = useSays({});
const { opens } = useOpening();
const host = ref(null);
const width = useWidth(host, 620);
const end = computed(() => Math.min(props.end, width.value * 0.42));
const most = computed(() => Math.max(1, ...props.items.flatMap(({ places }) => places.map(known).filter((v) => v !== null)), props.items.length));
/** A row is never lower than its longest name turned over the lines it needs. */
const step = computed(() => Math.max(props.row, ...props.items.map(({ name }) => (turned(name, end.value - 16, { each: 7.4, most: 4 }) ?? ['', '', '', '']).length * 15.5 + 24)));
const height = computed(() => most.value * step.value);
const x = (n) => 30 + (props.periods.length < 2 ? 0 : (n / (props.periods.length - 1)) * (width.value - end.value - 56));
const y = (place) => (place - 0.5) * step.value;
const ways = computed(() => props.items.map((one, n) => {
    const spots = one.places.map((place, i) => (known(place) === null ? null : [x(i), y(known(place)), known(place)]));
    const d = spots.map((spot, i) => { if (!spot) return ''; const was = spots[i - 1]; const m = was ? (spot[0] - was[0]) * 0.5 : 0; return was ? `C${was[0] + m} ${was[1]} ${spot[0] - m} ${spot[1]} ${spot[0]} ${spot[1]}` : `M${spot[0]} ${spot[1]}`; }).join('');
    const last = spots[spots.length - 1];
    const first = spots.find(Boolean);

    return { ...one, n, hue: one.hue ?? hueAt(n), spots, d, last, moved: last && first ? first[2] - last[2] : null };
}));
/** Those without a place in the last period stand under the others and say it. */
const outside = computed(() => ways.value.filter(({ last }) => !last));
const written = computed(() => thinned(props.periods.map((one) => one.short ?? one.name), width.value - end.value));
</script>

<template>
  <figure ref="host" class="ranks" :aria-label="label" @pointerleave="near = null">
    <div class="ranks__field" :style="{ blockSize: `${height}px` }">
      <svg class="fits" :width="width" :height="height" aria-hidden="true">
        <line v-for="(period, n) in periods" :key="period.key" class="ranks__line" :x1="x(n)" :x2="x(n)" y1="6" :y2="height - 6" />
        <g v-for="way in ways" :key="way.key" class="ranks__way" :class="{ 'is-quiet': near !== null && near !== way.key }" :style="{ '--of': groundOf(way.hue), '--ink': `var(--${way.hue}-on)` }" @pointerenter="near = way.key">
          <path :d="way.d" />
          <template v-for="(spot, i) in way.spots" :key="i"><circle v-if="spot" :cx="spot[0]" :cy="spot[1]" :r="i === way.spots.length - 1 ? 13 : 6.5" :class="{ 'is-last': i === way.spots.length - 1 }" /><text v-if="spot && i === way.spots.length - 1" :x="spot[0]" :y="spot[1] + 4.5">{{ spot[2] }}</text></template>
        </g>
      </svg>
      <component
        :is="opens(way.to) ? 'router-link' : 'span'" v-for="way in ways.filter(({ last }) => last)" :key="way.key" :to="opens(way.to) ?? undefined" class="ranks__name" :class="{ 'is-quiet': near !== null && near !== way.key }"
        :style="{ inlineSize: `${end - 8}px`, insetBlockStart: `${way.last[1]}px` }" @pointerenter="near = way.key" @focus="near = way.key" @blur="near = null"
      ><b dir="auto">{{ way.name }}</b><small class="num"><span v-if="way.moved" :class="way.moved > 0 ? 'is-up' : 'is-down'"><svg class="way__sign" viewBox="0 0 8 7" width="8" height="7" aria-hidden="true"><path :d="way.moved > 0 ? 'M4 0L8 7H0z' : 'M4 7L0 0H8z'" /></svg>{{ way.moved > 0 ? '+' : '−' }}{{ Math.abs(way.moved) }}</span><span>{{ way.say }}</span></small></component>
    </div>
    <div class="ranks__periods" aria-hidden="true"><span v-for="(period, n) in periods" v-show="written.has(n)" :key="period.key" :style="{ left: `${x(n)}px` }">{{ period.short ?? period.name }}</span></div>
    <p v-for="way in outside" :key="`o${way.key}`" class="ranks__out"><i :style="{ background: `var(--${way.hue}-hue)` }" /><span dir="auto">{{ way.name }}</span> {{ missing() }}</p>
    <figcaption class="sr-only"><ul><li v-for="way in ways" :key="way.key">{{ way.name }}: {{ periods.map((period, i) => `${period.name} ${way.places[i] ?? missing()}`).join(', ') }}. {{ way.say }}</li></ul></figcaption>
  </figure>
</template>

<style scoped>
.ranks { min-width: 0; margin: 0; direction: ltr; }
.ranks__field { position: relative; }
.ranks svg { position: absolute; inset: 0; display: block; overflow: visible; font-family: var(--face); }
.ranks__line { stroke: var(--rest-lit); stroke-width: 1.5; stroke-dasharray: 0.1 6; stroke-linecap: round; }
.ranks__way { transition: opacity var(--time-base) var(--spring); }
.ranks__way path { fill: none; stroke: var(--of); stroke-width: 7; stroke-linecap: round; }
.ranks__way circle { fill: var(--of); stroke: var(--fill-b); stroke-width: 3; }
.ranks__way text { font-size: var(--type-1); font-weight: var(--weight-name); text-anchor: middle; fill: var(--ink); }
.ranks__way.is-quiet { opacity: 0.2; }
.ranks__name { position: absolute; right: 0; display: grid; translate: 0 -50%; color: var(--text); font-size: var(--type-0); line-height: var(--leading-head); text-decoration: none; }
.ranks__name b { font-weight: var(--weight-name); }
.ranks__name :is(b, small) { text-align: -webkit-match-parent; text-align: match-parent; }
.ranks__name small { display: flex; gap: var(--space-2); font-size: var(--type-0); color: var(--text-2); }
/* The way steps back, its name stays to be read. */
.ranks__name.is-quiet, .ranks__name.is-quiet :is(small, small *) { color: var(--text-3); }
.ranks__name:is(a):hover b { text-decoration: underline; text-underline-offset: 3px; }
.is-up { color: var(--good); }
.is-down { color: var(--out); }
.ranks .way__sign { position: static; display: inline-block; overflow: visible; margin-inline-end: var(--space-1); fill: currentColor; vertical-align: 0; }
.ranks__periods { position: relative; block-size: 18px; margin-block-start: var(--space-2); font-size: var(--type-0); color: var(--text-3); }
.ranks__periods span { position: absolute; translate: -50% 0; white-space: nowrap; }
.ranks__out { display: flex; align-items: center; gap: var(--space-2); margin: var(--space-2) 0 0; font-size: var(--type-0); color: var(--text-2); }
.ranks__out i { inline-size: 12px; block-size: 12px; border-radius: 4.5px; }
@media (prefers-reduced-motion: no-preference) { .ranks__way { animation: ranks-in var(--time-slow) var(--spring) backwards; } }
@keyframes ranks-in { from { clip-path: inset(-20px 100% -20px -20px); } to { clip-path: inset(-20px); } }
</style>
