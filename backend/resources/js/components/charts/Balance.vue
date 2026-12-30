<script setup>
/*
 * Cash as water. Above nought it is water in the hue of the money in hand; below it what is missing burns. The balance holds for its whole day,
 * so it is stepped, and nothing is drawn between two days that nobody measured. Days that have not come are hatched under a broken line,
 * with a capsule from the lowest to the highest they may be. The lowest and the last say their figures. What came in and what went out on
 * each day stands under it on a scale of its own.
 *
 *     <Balance :days="[{ key, name, short, balance, in, out, to }]" :ahead="[{ key, name, short, low, middle, high }]" currency="KWD" />
 */
import { computed, ref, useId, watch } from 'vue';
import ChartFrame from './ChartFrame.vue';
import Plot from './Plot.vue';
import { FIELD, areaPath, bandShapes, linePath } from './lines.js';
import { toneOf } from './looks.js';
import { figureProps, frameOf, frameProps, useSay } from './say.js';
import { down, known, percent, reach, stretch } from './scale.js';
import { fades } from '../../lib/motion.js';

const props = defineProps({
    ...frameProps,
    ...figureProps,
    /** What went out may be sent with its sign or without it. One without `in` and `out` is what the first day began with, and says its figure. */
    days: { type: Array, required: true },
    ahead: { type: Array, default: () => [] },
    height: { type: Number, default: 320 },
    /** How much of the height the balance takes. */
    part: { type: Number, default: 0.62 },
    /** `step`, or `soft` where the days are only looked ahead to. */
    shape: { type: String, default: 'step' },
    /** In a small tile: no axis, no frame and no columns under it. */
    quiet: { type: Boolean, default: false },
    names: { type: Boolean, default: true },
});
const at = defineModel('at', { type: Number, default: null });

const say = useSay(props);
const { t } = say;
const size = (value) => { const amount = known(value); return amount === null ? null : Math.abs(amount); };
const all = computed(() => [...props.days, ...props.ahead]);
const past = computed(() => props.days.length);
const hasFlows = computed(() => !props.quiet && props.days.some((day) => size(day.in) || size(day.out)));
const share = computed(() => (hasFlows.value ? props.part : 1));
const levels = computed(() => [...props.days.map((day) => day.balance), ...props.ahead.map((one) => one.middle)]);
/** Nought is in the picture wherever the balance comes near it, and always where it is only water in a small tile. */
const isFromNought = computed(() => { const there = [...levels.value, ...props.ahead.flatMap((one) => [one.low, one.high])].map(known).filter((value) => value !== null); return props.quiet || there.length === 0 || Math.min(...there) <= Math.max(...there) * 0.5; });
const balance = computed(() => reach([...levels.value, ...props.ahead.flatMap((one) => [one.low, one.high])], { zero: isFromNought.value, most: 3 }));
const nil = computed(() => Math.min(1, Math.max(0, down(0, balance.value))));
const flows = computed(() => { const most = (side) => Math.max(0, ...props.days.map((day) => size(day[side]) ?? 0)); return reach([most('in'), -most('out')], { round: false }); });
/** Both stand in one field: the balance above, the flows under it, each on its own stretch. */
const up = (y) => (y === null ? null : y * share.value);
const under = (y) => (y === null ? null : share.value + 0.06 + y * (0.94 - share.value));
const lastPast = computed(() => props.days.map((day) => day.balance));
const line = computed(() => linePath([...lastPast.value, ...props.ahead.map(() => null)], balance.value, props.shape));
const pool = computed(() => areaPath([...lastPast.value, ...props.ahead.map(() => null)], balance.value, props.shape));
/** The way ahead begins where the last known day ends. */
const way = computed(() => linePath(levels.value.map((value, index) => (index >= past.value - 1 ? value : null)), balance.value, props.shape));
const maybe = computed(() => bandShapes(levels.value.map((value, index) => (index >= past.value - (props.shape === 'step' ? 0 : 1) && known(value) !== null ? 0 : null)), levels.value.map((value, index) => (index >= past.value - (props.shape === 'step' ? 0 : 1) ? value : null)), { ...balance.value }, props.shape === 'soft' ? 'straight' : props.shape));
/** The lowest there is, and the last: each says its figure, unless they are one. */
const told = computed(() => {
    const there = levels.value.map((value, index) => ({ index, value: known(value) })).filter(({ value }) => value !== null);
    if (there.length < 2) return [];
    const begun = there.filter(({ index, value }) => index < past.value && props.days[index].in === undefined && value > 0).map((one) => ({ ...one, y: up(down(one.value, balance.value)) }));
    const lowest = there.reduce((one, other) => (other.value < one.value ? other : one));

    return lowest.value < 0 ? [...begun, { ...lowest, y: up(down(lowest.value, balance.value)), isLow: true }] : begun;
});
const field = computed(() => { const one = balance.value; return { low: one.high - one.span / share.value, high: one.high, span: one.span / share.value, ticks: one.ticks }; });
const bars = computed(() => props.days.map((day) => ['in', 'out'].map((side) => {
    const amount = size(day[side]);
    if (!amount) return null;
    const { at: from, length } = stretch(0, side === 'in' ? amount : -amount, flows.value);

    return { side, at: under(from), length: Math.max(length * (0.94 - share.value), 2.5 / props.height) };
}).filter(Boolean)));
const nought = computed(() => under(down(0, flows.value)));
const pills = computed(() => props.ahead.map((one, index) => {
    const pill = known(one.low) === null || known(one.high) === null ? null : stretch(one.low, one.high, balance.value, 0.02);

    return { index: past.value + index, at: pill ? up(pill.at) : null, length: pill ? up(pill.length) : null, middle: up(down(one.middle, balance.value)) };
}));
const last = computed(() => props.days.findLastIndex((day) => known(day.balance) !== null));
const place = (index) => (index + 0.5) / Math.max(1, all.value.length);

function read(index) {
    const one = all.value[index];
    if (!one) return { name: '', lines: [] };
    if (index >= past.value) return { name: one.name, note: t('chart.kit.forecast'), lines: ['high', 'middle', 'low'].map((key) => ({ key, name: t(`chart.kit.${key}`), text: say.full(one[key]) })) };

    return { name: one.name, lines: [
        { key: 'balance', name: t('chart.kit.balance'), text: say.full(one.balance), look: 'solid' },
        ...(hasFlows.value && one.in !== undefined ? [{ key: 'in', name: t('chart.kit.in'), text: say.full(one.in), look: 'solid', colour: 'var(--in)' }, { key: 'out', name: t('chart.kit.out'), text: say.full(size(one.out) === null ? null : `-${String(one.out).replace(/^[-−]/, '')}`.replace(/^-(0(\.0*)?)$/, '$1')), look: 'solid', colour: 'var(--out)' }] : []),
    ] };
}
const legend = computed(() => [
    { key: 'balance', name: t('chart.kit.balance'), look: 'line', colour: known(levels.value.find((level) => known(level) > 0) ?? null) === null ? 'var(--coral-hue)' : 'var(--azure-hue)' },
    ...(hasFlows.value ? [{ key: 'in', name: t('chart.kit.in'), colour: 'var(--in)' }, { key: 'out', name: t('chart.kit.out'), colour: 'var(--out)' }] : []),
    ...(props.ahead.length > 0 ? [{ key: 'ahead', name: t('chart.kit.forecast'), look: 'hatched' }] : []),
]);
const said = computed(() => [...(balance.value.low > 0 || balance.value.high < 0 ? [t('chart.kit.notFromNought')] : []), ...props.notes]);
const table = computed(() => props.table ?? {
    head: [t('chart.table.period'), t('chart.kit.balance'), t('chart.kit.in'), t('chart.kit.out'), ...(props.ahead.length > 0 ? [t('chart.kit.low'), t('chart.kit.high')] : [])],
    rows: [
        ...props.days.map((day) => ({ key: day.key, cells: [day.name, say.full(day.balance), ...(day.in === undefined ? ['', ''] : [say.full(day.in), say.full(day.out)]), ...(props.ahead.length > 0 ? ['', ''] : [])] })),
        ...props.ahead.map((one) => ({ key: one.key, cells: [`${one.name} (${t('chart.kit.forecast')})`, say.full(one.middle), '', '', say.full(one.low), say.full(one.high)] })),
    ],
});

const picture = ref(null);
const id = `cash-${useId()}`;
let become = null;
watch(line, () => { become = picture.value ? fades(picture.value) : null; }, { flush: 'pre' });
watch(line, () => { become?.(); become = null; }, { flush: 'post' });
</script>

<template>
  <ChartFrame v-bind="frameOf(props)" :quiet="quiet" shape="course" :legend="legend" :notes="said" :table="table" :height="height" :state="state === 'ready' && all.length === 0 ? 'empty' : state">
    <div :style="toneOf('azure')" class="bal__all">
    <Plot v-model:at="at" :count="all.length" :height="height" :scale="field" :tick="quiet ? null : say.tick" :names="all.map((one) => one.short ?? one.name)" :no-names="!names" :read="read" :to="(index) => all[index]?.to ?? null" :label="label || title || ''" band>
      <template #default="{ at: touched, width }">
        <svg ref="picture" class="bal" :style="{ blockSize: percent(share) }" :viewBox="`0 0 ${FIELD} ${FIELD}`" preserveAspectRatio="none">
          <defs>
            <linearGradient :id="`${id}-pool`" gradientUnits="userSpaceOnUse" x1="0" y1="0" x2="0" :y2="FIELD"><stop offset="0" class="bal__high" /><stop :offset="nil" class="bal__edge" /><stop :offset="nil" class="bal__warm" /><stop offset="1" class="bal__fire" /></linearGradient>
            <linearGradient :id="`${id}-line`" gradientUnits="userSpaceOnUse" x1="0" y1="0" x2="0" :y2="FIELD"><stop :offset="nil" class="bal__water" /><stop :offset="nil" class="bal__missing" /></linearGradient>
          </defs>
          <path :d="pool" class="mk--in" :fill="`url(#${id}-pool)`" />
          <path class="bal__way" :d="way" :stroke="`url(#${id}-line)`" />
          <path class="bal__line" :d="line" :stroke="`url(#${id}-line)`" />
        </svg>
        <span class="bal__field" :style="{ blockSize: percent(share) }"><i v-for="(one, index) in maybe" :key="index" class="bal__maybe" :style="{ clipPath: one, '--nil': percent(nil) }" /></span>
        <i v-if="isFromNought" class="bal__nil" :style="{ insetBlockStart: percent(up(nil)) }" />
        <span class="bal__days" :class="{ 'is-thin': width / all.length < 9 }" :style="{ '--round': width / all.length < 18 ? 'var(--corner-pill)' : 'var(--corner-mark)' }">
          <span v-for="(pair, index) in bars" :key="index" :style="{ '--n': all.length > 40 ? index / 6 : index }"><i v-for="bar in pair" :key="bar.side" class="mk" :class="bar.side === 'in' ? 'is-in mk--up' : 'is-out is-foot mk--down'" :style="{ insetBlockStart: percent(bar.at), blockSize: percent(bar.length) }" /><i v-if="hasFlows && pair.length === 0 && days[index]?.in !== undefined" class="is-shut" :style="{ insetBlockStart: percent(nought) }" /></span>
        </span>
        <i v-if="hasFlows" class="bal__nought" :style="{ insetBlockStart: percent(nought), inlineSize: percent(past / all.length) }" />
        <template v-for="one in pills" :key="one.index">
          <i v-if="one.at !== null" class="bal__pill" :class="{ 'is-at': one.index === touched }" :style="{ '--x': one.index, insetBlockStart: percent(one.at), blockSize: percent(one.length) }" />
        </template>
        <i v-if="ahead.length > 0 && past > 0" class="bal__today" :style="{ insetInlineStart: percent(past / all.length) }" />
        <b v-for="one in told" v-show="touched === null" :key="one.index" class="bal__told" :class="{ 'is-first': !one.isLow }" :style="{ '--x': place(one.index), insetBlockStart: percent(one.y) }">{{ say.short(one.value) }}</b>
        <i v-if="last >= 0 || touched !== null" class="bal__dot" :class="{ 'is-at': touched !== null }" v-show="known(levels[touched ?? last]) !== null" :style="{ insetInlineStart: percent(place(touched ?? last)), insetBlockStart: percent(up(down(levels[touched ?? last], balance))) }" />
      </template>
    </Plot>
    </div>
  </ChartFrame>
</template>

<style scoped>
.bal, .bal__field { position: absolute; inset-block-start: 0; inset-inline: 0; inline-size: 100%; overflow: visible; }
.bal__high { stop-color: var(--azure-hue); stop-opacity: 0.78; }
.bal__edge { stop-color: var(--azure-hue); stop-opacity: 0.1; }
.bal__warm { stop-color: var(--coral-hue); stop-opacity: 0.22; }
.bal__fire { stop-color: var(--coral-hue); stop-opacity: 0.85; }
.bal__water { stop-color: var(--azure-lit); }
.bal__missing { stop-color: var(--coral-hue); }
.bal__line, .bal__way { fill: none; stroke-width: 3.2; stroke-linejoin: round; stroke-linecap: round; vector-effect: non-scaling-stroke; }
.bal__way { stroke-width: 2.6; stroke-dasharray: 7 6; }
.bal__maybe { position: absolute; inset: 0; opacity: 0.55; background: repeating-linear-gradient(135deg, var(--behind) 0 5px, transparent 5px 8px), linear-gradient(180deg, var(--azure-hue) var(--nil), var(--coral-hue) var(--nil)); }
.block .bal__maybe { background: repeating-linear-gradient(135deg, transparent 0 5px, color-mix(in srgb, var(--on) 55%, transparent) 5px 8px); }
.block :is(.bal__water, .bal__missing) { stop-color: var(--on); }
.block :is(.bal__high, .bal__edge, .bal__warm, .bal__fire) { stop-color: var(--on); stop-opacity: 0.2; }
.bal__nil, .bal__nought { position: absolute; inset-inline-start: 0; block-size: 0; border-block-start: 1.5px solid var(--rest-lit); }
.bal__nil { inset-inline-end: 0; }
.bal__days { position: absolute; inset: 0; display: grid; grid-template-columns: repeat(var(--count), minmax(0, 1fr)); pointer-events: none; }
.bal__days > span { position: relative; }
.bal__days i { position: absolute; inset-inline: max(14%, calc(50% - 11px)); border-radius: var(--round) var(--round) 0 0; }
.bal__days i.is-foot { border-radius: 0 0 var(--round) var(--round); }
.bal__days.is-thin i { inset-inline: 8%; }
.bal__days .is-in { margin-block-start: -2px; }
.bal__days .is-out { --a: var(--coral-lit); --b: var(--coral-hue); --c: var(--coral-deep); margin-block-start: var(--space-1); }
/* A day on which nothing moved, which is not a day nobody knows. */
.bal__days i.is-shut { inset-inline: calc(50% - 2.5px); inline-size: 5px; block-size: 5px; margin-block-start: -2px; border-radius: 50%; background: var(--rest-lit); }
.bal__days.is-thin i.is-shut { display: none; }
.bal__pill { position: absolute; inset-inline-start: 0; inline-size: calc(100% / var(--count)); transform: translateX(calc(var(--x) * 100%)); }
.bal__pill::before { content: ''; position: absolute; inset-block: 0; inset-inline: max(16%, calc(50% - 10px)); border-radius: var(--corner-pill); background: repeating-linear-gradient(135deg, var(--a) 0 2.4px, transparent 2.4px 6px); box-shadow: 0 0 0 2px var(--behind), inset 0 0 0 1.5px var(--a); }
.bal__pill.is-at::before { background: var(--now); }
.bal__today { position: absolute; inset-block: -6px 0; border-inline-start: 1.5px dotted var(--text-3); }
.bal__told { position: absolute; z-index: 1; inset-inline-start: 0; padding: 2px var(--space-3); border-radius: var(--corner-small); background: var(--now); color: var(--on-now); font-size: var(--type-1); font-weight: var(--weight-name); line-height: var(--leading-head); white-space: nowrap; transform: translate(clamp(0px, calc(var(--x) * 100cqw - 50%), calc(100cqw - 100%)), calc(-100% - 12px)); }
/* What it began with stands beside its own column, in the hue of the money in hand. */
.bal__told.is-first { background: var(--azure-fill); color: var(--azure-on); transform: translate(calc(var(--x) * 200cqw + var(--space-2)), 0); }
.bal__dot { position: absolute; z-index: 1; inline-size: 13px; block-size: 13px; margin: -6.5px 0 0 -6.5px; border-radius: 50%; background: var(--bone); box-shadow: 0 0 0 4px var(--behind); }
.bal__dot.is-at { background: var(--now); }
</style>
