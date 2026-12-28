<script setup>
/*
 * One figure on a scale that has an end and a goal: half a circle of strokes, filled as far as the figure goes, the goal
 * marked and written, the ends of the scale written as well. Under the goal it is clay and says so in words.
 *
 *     <Gauge name="Quality" value="91.4" goal="95" :low="80" kind="percent" />
 */
import { computed } from 'vue';
import ChartFrame from './ChartFrame.vue';
import { figureProps, frameOf, frameProps, useSay } from './say.js';
import { known } from './scale.js';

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
    bare: { type: Boolean, default: false },
});
const say = useSay(props);
const { t } = say;
const COUNT = 41;
const [CX, CY, OUT] = [120, 112, 98];
const place = (share, radius) => { const turn = Math.PI * (1 - share); return [CX + radius * Math.cos(turn), CY - radius * Math.sin(turn)].map((one) => one.toFixed(2)); };
const shareOf = (value) => { const [amount, low, high] = [value, props.low, props.high].map(known); return amount === null || !(high > low) ? null : Math.min(1, Math.max(0, (amount - low) / (high - low))); };
const share = computed(() => shareOf(props.value));
const goalAt = computed(() => shareOf(props.goal));
const isUnder = computed(() => share.value !== null && goalAt.value !== null && (props.isLimit ? known(props.value) > known(props.goal) : known(props.value) < known(props.goal)));
const strokes = computed(() => Array.from({ length: COUNT }, (_, index) => { const at = index / (COUNT - 1); return { index, d: `M${place(at, OUT - 20).join(' ')}L${place(at, OUT).join(' ')}`, isIn: share.value !== null && share.value > 0 && at <= share.value + 1e-9 }; }));
const goalMark = computed(() => (goalAt.value === null ? null : { d: `M${place(goalAt.value, OUT - 28).join(' ')}L${place(goalAt.value, OUT + 8).join(' ')}`, at: goalAt.value }));
const verdict = computed(() => (goalAt.value === null || share.value === null ? null : props.isLimit ? null : t(isUnder.value ? 'chart.kit.underGoal' : 'chart.kit.onGoal')));
const table = computed(() => props.table ?? { head: [t('chart.kit.name'), t('chart.kit.amount'), t('chart.kit.goal')], rows: [{ key: 'one', cells: [props.name ?? props.title ?? props.label, say.full(props.value), known(props.goal) === null ? '' : say.full(props.goal)] }] });
</script>

<template>
  <ChartFrame v-bind="frameOf(props)" :bare="bare" :notes="notes" :table="table">
    <div class="gauge" :class="{ 'is-under': isUnder, 'is-unknown': share === null }" :style="{ maxInlineSize: `${size}px` }" aria-hidden="true">
      <!-- The scale runs from left to right in both languages, like every scale. -->
      <svg viewBox="0 0 240 118" dir="ltr">
        <path v-for="one in strokes" :key="one.index" :class="{ 'is-in': one.isIn }" :d="one.d" />
        <path v-if="goalMark" class="gauge__goal" :d="goalMark.d" />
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
.gauge path { fill: none; stroke: var(--body); stroke-width: 4; stroke-linecap: round; transition: stroke var(--time-quick); }
.gauge path.is-in { stroke: var(--text); }
.is-under path.is-in { stroke: var(--out); }
.is-unknown path:not(.gauge__goal) { stroke-dasharray: 2 5; }
.gauge path.gauge__goal { stroke: var(--signal-ink); stroke-width: 3; }
.gauge p { margin: 0; }
.gauge__figure { position: absolute; inset-inline: 22%; inset-block-end: calc(100% - 100cqw * 0.4917); }
.gauge__figure strong { font-size: clamp(var(--type-2), min(15cqw, 78cqw / var(--long)), var(--type-6)); font-weight: 300; line-height: var(--leading-tight); white-space: nowrap; }
.is-unknown .gauge__figure strong { font-size: var(--type-2); color: var(--text-2); }
.gauge__ends { display: flex; justify-content: space-between; padding: 4px 4cqw 0; color: var(--text-3); font-size: var(--type-0); }
.gauge__say { display: flex; flex-wrap: wrap; justify-content: center; gap: 0 var(--space-2); color: var(--text-2); font-size: var(--type-1); }
.gauge__say b { font-weight: 500; color: var(--text); }
.is-under .gauge__say b { color: var(--out); }
</style>
