<script setup>
/*
 * Several courses over the same days, one before the other like hills: the largest behind. A light stands on the day that is pointed at, with
 * the figure of each. The line keeps to its points and never leaves the span between two of them; the points themselves are drawn.
 *
 *     <Landscape :label :points="[{ key, name, short }]" :rows="[{ key, name, hue, values }]" :say :height="180" />
 */
import { computed, ref, useId } from 'vue';
import { known, ticksOf } from '../charts/scale.js';
import { softLine } from './river.js';
import { usePointer } from '../charts/pointer.js';
import { useWidth } from '../charts/width.js';
import { useI18n } from '../../i18n/index.js';

const props = defineProps({ label: { type: String, required: true }, points: { type: Array, required: true }, rows: { type: Array, required: true }, say: { type: Function, required: true }, height: { type: Number, default: 180 }, dots: { type: Boolean, default: true }, legend: { type: Boolean, default: true }, lit: { type: Number, default: null } });
const { locale } = useI18n();
const id = useId();
const host = ref(null);
const width = useWidth(host, 480);
const chosen = ref(null);
const isRtl = computed(() => locale.value === 'ar');
const SIDE = 34;
const span = computed(() => width.value - SIDE - 10);
const count = computed(() => props.points.length);
const x = (n) => { const s = SIDE + (count.value < 2 ? span.value / 2 : (n / (count.value - 1)) * span.value); return isRtl.value ? width.value - s : s; };
const { at, on } = usePointer({ count: () => count.value, chosen, mirrored: () => isRtl.value, find: (event, box) => { const s = isRtl.value ? box.right - event.clientX : event.clientX - box.left; return Math.min(count.value - 1, Math.max(0, Math.round(((s - SIDE) / span.value) * (count.value - 1)))); } });
const shown = computed(() => at.value ?? props.lit ?? count.value - 1);
const field = computed(() => {
    const all = props.rows.flatMap(({ values }) => values.map(known)).filter((v) => v !== null);
    const [low, high] = [Math.min(0, ...all), Math.max(1e-9, ...all)];
    const y = (v) => 8 + ((high - v) / (high - low)) * (props.height - 14);

    return {
        zero: y(0), ticks: ticksOf(low, high, 3).map((v) => ({ v, y: y(v) })),
        hills: props.rows.map((row) => {
            const spots = row.values.map((v, n) => (known(v) === null ? null : [x(n), y(known(v))]));
            // A day that is not known breaks the line; nothing is drawn across it.
            const runs = spots.reduce((out, spot) => { if (spot === null) out.push([]); else out[out.length - 1].push(spot); return out; }, [[]]).filter((run) => run.length > 0);
            const lines = runs.map((run) => softLine(isRtl.value ? [...run].reverse() : run));

            return { ...row, spots, lines, areas: lines.map((line, n) => { const xs = runs[n].map(([a]) => a); return `${line}V${y(0).toFixed(1)}H${Math.min(...xs).toFixed(1)}Z`; }) };
        }),
    };
});
</script>

<template>
  <div class="land">
    <p v-if="legend" class="land__say"><b>{{ points[shown]?.name }}</b><span v-for="row in rows" :key="row.key"><i :style="{ background: `var(--${row.hue}-b)` }" />{{ row.name }} <strong class="num">{{ say(row.values[shown]) }}</strong></span></p>
    <div ref="host" class="land__field" :style="{ blockSize: `${height}px` }" tabindex="0" role="img" :aria-label="`${label}. ${points.map((p, n) => `${p.name}: ${rows.map((row) => `${row.name} ${say(row.values[n])}`).join(', ')}`).join('. ')}`" v-on="on">
      <svg :width="width" :height="height" :viewBox="`0 0 ${width} ${height}`" aria-hidden="true">
        <line v-for="tick in field.ticks" :key="tick.v" class="land__tick" x1="0" :x2="width" :y1="tick.y" :y2="tick.y" />
        <g class="land__hills">
          <g v-for="(hill, h) in field.hills" :key="hill.key" :style="{ '--n': h }">
            <path v-for="(area, n) in hill.areas" :key="`a${n}`" :d="area" :fill="`url(#fade-${hill.hue})`" :style="{ opacity: hill.solid ? 1.6 : 1 }" /><path v-if="hill.solid" :d="hill.areas[0]" :fill="`url(#hue-${hill.hue})`" opacity="0.8" />
            <path v-for="(line, n) in hill.lines" :key="`l${n}`" class="land__line" :d="line" :style="{ stroke: `var(--${hill.hue}-b)` }" />
            <template v-if="dots"><circle v-for="(spot, n) in hill.spots" v-show="spot" :key="`d${n}`" class="land__dot" :cx="spot?.[0]" :cy="spot?.[1]" r="2.6" :style="{ fill: `var(--${hill.hue}-b)` }" /></template>
          </g>
        </g>
        <line class="land__cross" :x1="x(shown)" :x2="x(shown)" y1="0" :y2="height" />
        <circle v-for="hill in field.hills" v-show="hill.spots[shown]" :key="`s${hill.key}`" class="land__spot" :cx="hill.spots[shown]?.[0]" :cy="hill.spots[shown]?.[1]" r="5" :style="{ fill: `var(--${hill.hue}-a)` }" />
      </svg>
      <span v-for="tick in field.ticks" :key="`t${tick.v}`" class="land__at num" :style="{ insetBlockStart: `${tick.y}px`, [isRtl ? 'right' : 'left']: 0 }">{{ say(String(tick.v)) }}</span>
    </div>
    <div class="land__names" aria-hidden="true"><span v-for="(point, n) in points" v-show="point.short" :key="point.key" :class="{ 'is-lit': n === shown }" :style="{ left: `${x(n)}px` }">{{ point.short }}</span></div>
  </div>
</template>

<style scoped>
.land { min-width: 0; }
.land__say { display: flex; flex-wrap: wrap; align-items: baseline; gap: 2px 14px; margin: 0 0 6px; font-size: var(--type-0); color: var(--text-2); }
.land__say b { color: var(--text-3); font-weight: 400; }
.land__say i { display: inline-block; inline-size: 9px; block-size: 9px; margin-inline-end: 5px; border-radius: 3px; }
.land__say strong { color: var(--text); font-size: var(--type-1); }
.land__field { position: relative; cursor: crosshair; border-radius: 10px; }
.land__field svg { position: absolute; inset: 0; display: block; overflow: visible; }
.land__tick { stroke: var(--line); stroke-dasharray: 2 5; }
.land__line { fill: none; stroke-width: 2.6; stroke-linejoin: round; stroke-linecap: round; }
.land__cross { stroke: var(--accent-ink); stroke-width: 1.5; }
.land__spot { stroke: var(--tile-b); stroke-width: 2.5; }
.land__at { position: absolute; translate: 0 -120%; font-size: 10.5px; color: var(--text-3); }
.land__names { position: relative; block-size: 16px; margin-block-start: 4px; font-size: 11px; color: var(--text-3); }
.land__names span { position: absolute; translate: -50% 0; white-space: nowrap; }
.land__names .is-lit { color: var(--text); font-weight: 600; }
@media (prefers-reduced-motion: no-preference) { .land__hills g { animation: land-up 0.8s cubic-bezier(0.2, 0.9, 0.3, 1) calc(var(--n) * 120ms + 100ms) both; transform-origin: 50% 100%; } }
@keyframes land-up { from { opacity: 0; transform: translateY(24px) scaleY(0.6); } }
</style>
