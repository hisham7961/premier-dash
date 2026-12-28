<script setup>
/*
 * The shape of three to six measures that share one scale, for one thing or for two that are compared. Fewer or more are
 * bars, because no shape tells them. A measure nobody has a figure for leaves the line open.
 *
 *     <Radar :measures="[{ key: 'speed', name: 'Speed' }, …]" :lines="[{ key: 'a', name: 'Sidra', values: [80, 62, …] }]" :high="100" kind="percent" />
 */
import { computed, ref } from 'vue';
import Bars from './Bars.vue';
import ChartFrame from './ChartFrame.vue';
import { hueOf } from './looks.js';
import { isolateFigures } from '../figureText.js';
import { figureProps, frameOf, frameProps, useSay } from './say.js';
import { known, percent } from './scale.js';

const props = defineProps({
    ...frameProps,
    ...figureProps,
    /** `[{ key, name }]` */
    measures: { type: Array, required: true },
    /** `[{ key, name, values, look? }]`, two at the most. */
    lines: { type: Array, required: true },
    low: { type: Number, default: 0 },
    high: { type: Number, default: 100 },
    size: { type: Number, default: 420 },
});
const say = useSay(props);
const { t } = say;
const near = ref(null);
const isShape = computed(() => props.measures.length >= 3 && props.measures.length <= 6);
const RINGS = [0.25, 0.5, 0.75, 1];
const R = 100;
/** From the top, the way the page is read: the stylesheet turns the picture over for Arabic. */
const place = (index, share) => { const turn = (index / props.measures.length) * 2 * Math.PI; return [Math.sin(turn) * R * share, -Math.cos(turn) * R * share]; };
const shareOf = (value) => { const amount = known(value); return amount === null ? null : Math.min(1, Math.max(0, (amount - props.low) / (props.high - props.low))); };
const ring = (share) => `${props.measures.map((_, index) => `${index === 0 ? 'M' : 'L'}${place(index, share).map((one) => one.toFixed(2)).join(' ')}`).join('')}Z`;
const drawn = computed(() => props.lines.slice(0, 2).map((line, order) => {
    const at = props.measures.map((_, index) => { const share = shareOf(line.values[index]); return share === null ? null : place(index, share); });
    const isWhole = at.every(Boolean);
    const sides = at.map((one, index) => [one, at[(index + 1) % at.length]]).filter(([one, next]) => one && next).map(([one, next]) => `M${one.map((n) => n.toFixed(2)).join(' ')}L${next.map((n) => n.toFixed(2)).join(' ')}`).join('');

    return { ...line, at, colour: props.lines.length === 1 ? 'var(--text)' : hueOf(order), d: isWhole ? `${at.map((one, index) => `${index === 0 ? 'M' : 'L'}${one.map((n) => n.toFixed(2)).join(' ')}`).join('')}Z` : sides, isWhole, isDashed: order > 0 };
}));
const names = computed(() => props.measures.map((measure, index) => { const [x, y] = place(index, 1); return { ...measure, index, x: x / R, y: y / R, figures: props.lines.slice(0, 2).map((line) => say.short(line.values[index])) }; }));
const legend = computed(() => (props.lines.length > 1 ? drawn.value.map((line) => ({ key: line.key, name: line.name, look: line.isDashed ? 'dashed' : 'line', colour: line.colour })) : []));
const table = computed(() => props.table ?? { head: [t('chart.kit.name'), ...props.lines.map(({ name }) => name)], rows: props.measures.map((measure, index) => ({ key: measure.key, cells: [measure.name, ...props.lines.map((line) => say.full(line.values[index]))] })) });
</script>

<template>
  <Bars v-if="!isShape" v-bind="frameOf(props)" :kind="kind" :decimals="decimals" :write="write" :most="high" :notes="notes" :table="table" :items="measures.map((measure, index) => ({ ...measure, value: lines[0]?.values[index] ?? null }))" />
  <ChartFrame v-else v-bind="frameOf(props)" :legend="legend" :notes="notes" :table="table" :height="size * 0.8" :state="state === 'ready' && lines.length === 0 ? 'empty' : state">
    <div class="shape" :style="{ maxInlineSize: `${size}px` }" aria-hidden="true"><div class="shape__in">
      <div class="shape__field">
        <svg viewBox="-104 -104 208 208">
          <path v-for="share in RINGS" :key="share" class="shape__ring" :d="ring(share)" />
          <path v-for="one in names" :key="one.key" class="shape__ring" :d="`M0 0L${place(one.index, 1).join(' ')}`" />
          <g v-for="line in drawn" :key="line.key" :style="{ '--of': line.colour }">
            <path class="shape__line" :class="{ 'is-whole': line.isWhole, 'is-dashed': line.isDashed }" :d="line.d" />
            <template v-for="(one, index) in line.at" :key="index"><circle v-if="one" :cx="one[0]" :cy="one[1]" :r="near === index ? 5 : 3.2" /></template>
          </g>
        </svg>
        <!-- The scale goes up the first of them, and every ring is written once. -->
        <b v-for="share in [0.5, 1]" :key="share" class="shape__tick" :style="{ insetBlockStart: percent(0.5 - share * 0.48) }">{{ say.tick(low + (high - low) * share) }}</b>
      </div>
      <p v-for="one in names" :key="one.key" class="shape__name" :class="{ 'is-at': near === one.index }" :style="{ '--x': one.x.toFixed(4), '--y': one.y.toFixed(4) }" @pointerenter="near = one.index" @pointerleave="near = null"><span>{{ isolateFigures(one.name) }}</span><strong><i v-for="(figure, order) in one.figures" :key="order" :style="{ color: lines.length > 1 ? drawn[order].colour : null }">{{ figure }}</i></strong></p>
    </div></div>
  </ChartFrame>
</template>

<style scoped>
.shape { margin-inline: auto; container-type: inline-size; }
.shape__in { position: relative; block-size: calc(56cqw + 96px); }
.shape__field { position: absolute; inset-block-start: calc(50% - 28cqw); inset-inline-start: 22cqw; inline-size: 56cqw; }
.shape svg { display: block; inline-size: 100%; overflow: visible; }
.shape svg:dir(rtl) { transform: scaleX(-1); }
.shape__ring { fill: none; stroke: var(--line); stroke-width: 1; vector-effect: non-scaling-stroke; }
.shape__line { fill: none; stroke: var(--of); stroke-width: 2.25; stroke-linejoin: round; vector-effect: non-scaling-stroke; }
.shape__line.is-whole { fill: color-mix(in srgb, var(--of) 14%, transparent); }
.shape__line.is-dashed { stroke-dasharray: 6 4; }
.shape circle { fill: var(--of); }
.shape__tick { position: absolute; inset-inline-start: calc(50% + 5px); font-size: var(--type-0); font-weight: 400; line-height: var(--leading-tight); color: var(--text-3); transform: translateY(-2px); }
.shape__name {
    --way: 1;
    position: absolute; inset-block-start: 50%; inset-inline-start: 50%; inline-size: 28cqw; margin: 0; text-align: center; font-size: var(--type-0); line-height: var(--leading-head); color: var(--text-2); transform: translate(calc(var(--way) * (var(--x) * 38cqw - 50%)), calc(var(--y) * (27cqw + 26px) - 50%));
}
.shape__name:dir(rtl) {
    --way: -1;
}
.shape__name strong { display: flex; justify-content: center; gap: 8px; font-size: var(--type-1); font-weight: 500; color: var(--text); }
.shape__name strong i { font-style: normal; }
.shape__name.is-at { color: var(--text); }
</style>
