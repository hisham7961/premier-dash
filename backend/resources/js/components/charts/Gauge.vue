<script setup>
/*
 * One figure on a scale that has an end and a goal: half a ring, one full band as far as the figure goes and strokes for the way
 * that is left, the goal cut across it and written, the ends of the scale written as well. Under the goal it is coral and says so in words.
 *
 *     <Gauge name="Quality" value="91.4" goal="95" :low="80" kind="percent" />
 */
import { computed } from 'vue';
import ChartFrame from './ChartFrame.vue';
import { figureProps, frameOf, frameProps, useSay } from './say.js';
import { known } from './scale.js';
import { toneOf } from './looks.js';
import { ringPart } from '../../lib/pieces.js';

const props = defineProps({
    ...frameProps,
    ...figureProps,
    name: { type: String, default: null },
    value: { type: [String, Number], default: null },
    goal: { type: [String, Number], default: null },
    low: { type: [String, Number], default: 0 },
    high: { type: [String, Number], default: 100 },
    /** The goal is a limit: more than it is worse. */
    isLimit: { type: Boolean, default: false },
    /** How wide it may become. */
    size: { type: Number, default: 260 },
    hue: { type: String, default: null },
    /** An estimate: the band is hatched. */
    open: { type: Boolean, default: false },
    bare: { type: Boolean, default: false },
});
const say = useSay(props);
const { t } = say;
const COUNT = 45;
const [CX, CY, OUT, THICK] = [120, 116, 104, 34];
const place = (share, radius) => { const turn = Math.PI * (1 - share); return [CX + radius * Math.cos(turn), CY - radius * Math.sin(turn)].map((one) => one.toFixed(2)); };
const shareOf = (value) => { const [amount, low, high] = [value, props.low, props.high].map(known); return amount === null || !(high > low) ? null : Math.min(1, Math.max(0, (amount - low) / (high - low))); };
const share = computed(() => shareOf(props.value));
const goalAt = computed(() => shareOf(props.goal));
const isUnder = computed(() => share.value !== null && goalAt.value !== null && (props.isLimit ? known(props.value) > known(props.goal) : known(props.value) < known(props.goal)));
/** What is reached is one full band; the way that is left is strokes. */
const strokes = computed(() => Array.from({ length: COUNT }, (_, index) => index / (COUNT - 1)).filter((at) => share.value === null || at > share.value + 0.022).map((at) => `M${place(at, OUT - THICK + 3).join(' ')}L${place(at, OUT - 3).join(' ')}`).join(''));
const reach = computed(() => (share.value === null || share.value <= 0 ? null : ringPart(CX, CY, OUT, OUT - THICK, 0.75, 0.75 + Math.max(0.012, share.value / 2), 11, 0)));
const tip = computed(() => (share.value === null || share.value < 0.06 ? null : place(share.value - 0.045, OUT - THICK / 2)));
const goalMark = computed(() => (goalAt.value === null ? null : { d: `M${place(goalAt.value, OUT - THICK - 5).join(' ')}L${place(goalAt.value, OUT + 5).join(' ')}`, at: goalAt.value }));
const verdict = computed(() => (goalAt.value === null || share.value === null ? null : props.isLimit ? null : t(isUnder.value ? 'chart.kit.underGoal' : 'chart.kit.onGoal')));
const table = computed(() => props.table ?? { head: [t('chart.kit.name'), t('chart.kit.amount'), t('chart.kit.goal')], rows: [{ key: 'one', cells: [props.name ?? props.title ?? props.label, say.full(props.value), known(props.goal) === null ? '' : say.full(props.goal)] }] });
</script>

<template>
  <ChartFrame v-bind="frameOf(props)" :bare="bare" :notes="notes" :table="table">
    <div class="gauge" :class="{ 'is-under': isUnder, 'is-unknown': share === null }" :style="{ maxInlineSize: `${size}px`, ...toneOf(isUnder ? 'coral' : hue) }" aria-hidden="true">
      <!-- The scale runs from left to right in both languages, like every scale. -->
      <svg viewBox="0 0 240 122" dir="ltr">
        <path class="gauge__way" :d="strokes" />
        <path v-if="reach" class="gauge__reach" :class="{ 'is-open': open }" :d="reach" />
        <circle v-if="tip && !open" class="gauge__tip" :cx="tip[0]" :cy="tip[1]" r="5.5" />
        <template v-if="goalMark"><path class="gauge__bite" :d="goalMark.d" /><path class="gauge__goal" :d="goalMark.d" /></template>
      </svg>
      <p class="gauge__figure" :style="{ '--long': Math.max(5, say.full(value).length) }"><strong><slot>{{ say.full(value) }}</slot></strong></p>
      <p class="gauge__ends" dir="ltr"><span>{{ say.short(low) }}</span><span>{{ say.short(high) }}</span></p>
      <p v-if="goalAt !== null" class="gauge__say"><span>{{ t('chart.kit.goal') }} {{ say.short(goal) }}</span><b v-if="verdict">{{ verdict }}</b></p>
    </div>
  </ChartFrame>
</template>

<style scoped>
.gauge { position: relative; margin-inline: auto; text-align: center; container-type: inline-size; }
.gauge svg { display: block; inline-size: 100%; overflow: visible; }
.gauge path { fill: none; stroke-linecap: round; }
.gauge__way { stroke: var(--rest-lit); stroke-width: 2.6; }
.gauge .gauge__reach { fill: var(--b); }
.gauge .gauge__reach.is-open { fill: color-mix(in srgb, var(--b) 45%, transparent); stroke: var(--b); stroke-width: 2; stroke-dasharray: 5 6; }
.gauge__tip { fill: var(--behind); }
.gauge__goal { stroke: var(--text); stroke-width: 4; }
.gauge__bite { stroke: var(--behind); stroke-width: 10; }
.is-unknown .gauge__way { stroke-dasharray: 2 6; }
@media (prefers-reduced-motion: no-preference) { .gauge__reach { transform-origin: 120px 116px; animation: gauge-run 0.75s var(--spring) backwards; } }
@keyframes gauge-run { from { opacity: 0; transform: rotate(-50deg); } }
.gauge p { margin: 0; }
.gauge__figure { position: absolute; inset-inline: 24%; inset-block-end: calc(100% - 100cqw * 0.503); }
.gauge__figure strong { font-size: clamp(var(--type-2), min(15cqw, 74cqw / var(--long)), var(--type-6)); font-weight: var(--weight-figure); letter-spacing: -0.02em; line-height: var(--leading-tight); white-space: nowrap; }
.is-unknown .gauge__figure strong { font-size: var(--type-2); color: var(--text-2); }
.gauge__ends { display: flex; justify-content: space-between; padding: 6px 7cqw 0; color: var(--text-3); font-size: var(--type-0); }
.gauge__say { display: flex; flex-wrap: wrap; justify-content: center; gap: 0 var(--space-2); color: var(--text-2); font-size: var(--type-1); }
.gauge__say b { font-weight: var(--weight-name); color: var(--text); }
.is-under .gauge__say b { color: var(--out); }
</style>
