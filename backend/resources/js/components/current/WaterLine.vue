<script setup>
/*
 * The level of the cash as water: over nought it is water, under it what is missing burns. Days that have not come are hatched and their line broken.
 *
 *     <WaterLine :points="[{ key, name, value, isAhead, note }]" :say="…" :label="…" :height="120" />
 */
import { computed, ref, useId } from 'vue';
import { known } from '../charts/scale.js';
import { softLine } from './river.js';
import { usePointer } from '../charts/pointer.js';
import { useWidth } from '../charts/width.js';
import { useI18n } from '../../i18n/index.js';

const props = defineProps({ label: { type: String, required: true }, points: { type: Array, required: true }, say: { type: Function, required: true }, height: { type: Number, default: 120 }, hue: { type: String, default: 'aqua' }, axis: { type: Boolean, default: false }, step: { type: Boolean, default: false } });
const { locale } = useI18n();
const id = useId();
const host = ref(null);
const width = useWidth(host, 360);
const chosen = ref(null);
const isRtl = computed(() => locale.value === 'ar');
const { at, on } = usePointer({ count: () => props.points.length, chosen, mirrored: () => isRtl.value, find: (event, box) => { const share = (event.clientX - box.left) / box.width; return Math.min(props.points.length - 1, Math.max(0, Math.round((isRtl.value ? 1 - share : share) * (props.points.length - 1)))); } });
const field = computed(() => {
    const values = props.points.map(({ value }) => known(value));
    const [low, high] = [Math.min(0, ...values.filter((v) => v !== null)), Math.max(0, ...values.filter((v) => v !== null))];
    const pad = 10;
    const y = (v) => pad + ((high - v) / Math.max(1e-9, high - low)) * (props.height - pad * 2);
    const x = (n) => { const s = 5 + (n / Math.max(1, props.points.length - 1)) * (width.value - 10); return isRtl.value ? width.value - s : s; };
    const spots = values.map((v, n) => (v === null ? null : [x(n), y(v)]));
    const real = spots.filter(Boolean);
    const line = real.length > 1 ? softLine(isRtl.value ? [...real].reverse() : real) : '';
    const xs = real.map(([a]) => a);

    return { zero: y(0), spots, line, area: line ? `${line}V${y(0)}H${Math.min(...xs)}Z` : '', first: props.points.findIndex(({ isAhead }) => isAhead), x, y };
});
const isAhead = computed(() => field.value.first >= 0);
const seam = computed(() => (field.value.first > 0 ? field.value.x(field.value.first - 1) : null));
/** What has been stands to the start of the seam, what has not to its end. */
const past = computed(() => (seam.value === null ? (isAhead.value ? { x: 0, w: 0 } : { x: 0, w: width.value }) : isRtl.value ? { x: seam.value, w: width.value - seam.value } : { x: 0, w: seam.value }));
const ahead = computed(() => (seam.value === null ? (isAhead.value ? { x: 0, w: width.value } : { x: 0, w: 0 }) : isRtl.value ? { x: 0, w: seam.value } : { x: seam.value, w: width.value - seam.value }));
const reading = computed(() => (at.value === null ? null : props.points[at.value]));
</script>

<template>
  <div ref="host" class="water" :style="{ blockSize: `${height}px` }" tabindex="0" role="img" :aria-label="`${label}. ${points.map((p) => `${p.name}: ${say(p.value)}`).join('. ')}`" v-on="on">
    <svg :width="width" :height="height" :viewBox="`0 0 ${width} ${height}`" aria-hidden="true">
      <defs>
        <clipPath :id="`${id}o`"><rect x="0" y="-10" :width="width" :height="field.zero + 10" /></clipPath>
        <clipPath :id="`${id}u`"><rect x="0" :y="field.zero" :width="width" :height="height" /></clipPath>
        <clipPath :id="`${id}p`"><rect :x="past.x" y="-10" :width="past.w" :height="height + 20" /></clipPath>
        <clipPath :id="`${id}f`"><rect :x="ahead.x" y="-10" :width="ahead.w" :height="height + 20" /></clipPath>
      </defs>
      <g :clip-path="`url(#${id}o)`">
        <path :d="field.area" :fill="`url(#fade-${hue})`" /><path :d="field.area" :fill="`url(#hatch-${hue})`" :clip-path="`url(#${id}f)`" opacity="0.7" />
        <path class="water__line" :d="field.line" :stroke="`var(--${hue}-b)`" :clip-path="`url(#${id}p)`" pathLength="1" /><path class="water__line water__line--ahead" :d="field.line" :stroke="`var(--${hue}-b)`" :clip-path="`url(#${id}f)`" />
      </g>
      <g :clip-path="`url(#${id}u)`">
        <path :d="field.area" fill="url(#fade-coral)" /><path :d="field.area" fill="url(#hatch-coral)" :clip-path="`url(#${id}f)`" />
        <path class="water__line" :d="field.line" stroke="var(--coral-b)" :clip-path="`url(#${id}p)`" /><path class="water__line water__line--ahead" :d="field.line" stroke="var(--coral-b)" :clip-path="`url(#${id}f)`" />
      </g>
      <line class="water__zero" x1="0" :x2="width" :y1="field.zero" :y2="field.zero" />
      <line v-if="at !== null && field.spots[at]" class="water__cross" :x1="field.spots[at][0]" :x2="field.spots[at][0]" y1="0" :y2="height" />
      <circle v-for="n in [at ?? 0]" v-show="field.spots[n]" :key="n" class="water__spot" :cx="field.spots[n]?.[0]" :cy="field.spots[n]?.[1]" r="5" />
    </svg>
    <span v-if="reading && field.spots[at]" class="water__say" :style="{ left: `${Math.min(width - 78, Math.max(78, field.spots[at][0]))}px`, top: `${field.spots[at][1] > height / 2 ? field.spots[at][1] - 44 : field.spots[at][1] + 12}px` }"><span>{{ reading.name }}</span><strong class="num">{{ say(reading.value) }}</strong></span>
    <slot />
  </div>
</template>

<style scoped>
.water { position: relative; cursor: crosshair; border-radius: 10px; }
.water svg { position: absolute; inset: 0; display: block; overflow: visible; }
.water__line { fill: none; stroke-width: 2.6; stroke-linecap: round; stroke-linejoin: round; }
.water__line--ahead { stroke-dasharray: 5 5; stroke-width: 2.2; }
.water__zero { stroke: var(--text-2); stroke-opacity: 0.6; stroke-width: 1; }
.water__cross { stroke: var(--accent-ink); stroke-width: 1.5; }
.water__spot { fill: var(--lime-a); stroke: #06212a; stroke-width: 2; }
.water__say { position: absolute; z-index: 3; display: flex; gap: 8px; translate: -50% 0; padding: 5px 12px; border-radius: 99px; background: var(--bone); color: var(--on-bone); font-size: 12px; white-space: nowrap; pointer-events: none; }
</style>
