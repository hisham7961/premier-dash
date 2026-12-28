<script setup>
/*
 * The columns of the days — what came in and what went out on each — with the running balance stepped over them, and
 * after today what is expected of it: hatched pills from the lowest to the highest it may be. Nothing flows and no band
 * is as thick as what it carries: a day is a column and the balance is a step, because nothing was measured between two
 * days. The balance has a scale of its own and does not begin at nought; the picture says so.
 *
 *     <Balance :days="[{ key, name, short, balance, in, out, to }]" :ahead="[{ key, name, short, low, middle, high }]" currency="KWD" />
 */
import { computed, ref, watch } from 'vue';
import ChartFrame from './ChartFrame.vue';
import Plot from './Plot.vue';
import { FIELD, linePath } from './lines.js';
import { figureProps, frameOf, frameProps, useSay } from './say.js';
import { down, known, percent, reach, stretch } from './scale.js';
import { fades } from '../../lib/motion.js';

const props = defineProps({
    ...frameProps,
    ...figureProps,
    /** What went out may be sent with its sign or without it. */
    days: { type: Array, required: true },
    ahead: { type: Array, default: () => [] },
    height: { type: Number, default: 320 },
    /** How much of the height the balance takes. */
    part: { type: Number, default: 0.58 },
});
const at = defineModel('at', { type: Number, default: null });

const say = useSay(props);
const { t } = say;
const size = (value) => { const amount = known(value); return amount === null ? null : Math.abs(amount); };
const all = computed(() => [...props.days, ...props.ahead]);
const past = computed(() => props.days.length);
const hasFlows = computed(() => props.days.some((day) => size(day.in) || size(day.out)));
const share = computed(() => (hasFlows.value ? props.part : 1));
const balance = computed(() => reach([...props.days.map((day) => day.balance), ...props.ahead.flatMap((one) => [one.low, one.middle, one.high])], { zero: false, most: 3 }));
const flows = computed(() => { const most = (side) => Math.max(0, ...props.days.map((day) => size(day[side]) ?? 0)); return reach([most('in'), -most('out')], { round: false }); });
/** Both stand in one field: the balance above, the flows under it, each on its own stretch. */
const up = (y) => (y === null ? null : y * share.value);
const under = (y) => (y === null ? null : share.value + 0.06 + y * (0.94 - share.value));
const line = computed(() => linePath([...props.days.map((day) => day.balance), ...props.ahead.map(() => null)], balance.value, 'step'));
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
        { key: 'balance', name: t('chart.kit.balance'), text: say.full(one.balance), look: 'line' },
        ...(hasFlows.value ? [{ key: 'in', name: t('chart.kit.in'), text: say.full(one.in), look: 'solid', colour: 'var(--in)' }, { key: 'out', name: t('chart.kit.out'), text: say.full(size(one.out) === null ? null : `-${String(one.out).replace(/^[-−]/, '')}`.replace(/^-(0(\.0*)?)$/, '$1')), look: 'solid', colour: 'var(--out)' }] : []),
    ] };
}
const legend = computed(() => [
    { key: 'balance', name: t('chart.kit.balance'), look: 'line' },
    ...(hasFlows.value ? [{ key: 'in', name: t('chart.kit.in'), colour: 'var(--in)' }, { key: 'out', name: t('chart.kit.out'), colour: 'var(--out)' }] : []),
    ...(props.ahead.length > 0 ? [{ key: 'ahead', name: t('chart.kit.forecast'), look: 'hatched' }] : []),
]);
const said = computed(() => [...(balance.value.low > 0 || balance.value.high < 0 ? [t('chart.kit.notFromNought')] : []), ...props.notes]);
const table = computed(() => props.table ?? {
    head: [t('chart.table.period'), t('chart.kit.balance'), t('chart.kit.in'), t('chart.kit.out'), ...(props.ahead.length > 0 ? [t('chart.kit.low'), t('chart.kit.high')] : [])],
    rows: [
        ...props.days.map((day) => ({ key: day.key, cells: [day.name, say.full(day.balance), say.full(day.in), say.full(day.out), ...(props.ahead.length > 0 ? ['', ''] : [])] })),
        ...props.ahead.map((one) => ({ key: one.key, cells: [`${one.name} (${t('chart.kit.forecast')})`, say.full(one.middle), '', '', say.full(one.low), say.full(one.high)] })),
    ],
});

const picture = ref(null);
let become = null;
watch(line, () => { become = picture.value ? fades(picture.value) : null; }, { flush: 'pre' });
watch(line, () => { become?.(); become = null; }, { flush: 'post' });
</script>

<template>
  <ChartFrame v-bind="frameOf(props)" :legend="legend" :notes="said" :table="table" :height="height" :state="state === 'ready' && all.length === 0 ? 'empty' : state">
    <Plot v-model:at="at" :count="all.length" :height="height" :scale="field" :tick="say.tick" :names="all.map((one) => one.short ?? one.name)" :read="read" :to="(index) => all[index]?.to ?? null" :label="label || title || ''" band>
      <template #default="{ at: touched, width }">
        <svg ref="picture" class="bal" :style="{ blockSize: percent(share) }" :viewBox="`0 0 ${FIELD} ${FIELD}`" preserveAspectRatio="none"><path :d="line" /></svg>
        <i v-if="hasFlows" class="bal__nought" :style="{ insetBlockStart: percent(nought), inlineSize: percent(past / all.length) }" />
        <span class="bal__days" :class="{ 'is-thin': width / all.length < 9 }">
          <span v-for="(pair, index) in bars" :key="index"><i v-for="bar in pair" :key="bar.side" :class="`is-${bar.side}`" :style="{ insetBlockStart: percent(bar.at), blockSize: percent(bar.length) }" /><i v-if="hasFlows && pair.length === 0" class="is-shut" :style="{ insetBlockStart: percent(nought) }" /></span>
        </span>
        <template v-for="one in pills" :key="one.index">
          <i v-if="one.at !== null" class="bal__pill" :class="{ 'is-at': one.index === touched }" :style="{ '--x': one.index, insetBlockStart: percent(one.at), blockSize: percent(one.length) }" />
          <i v-if="one.middle !== null" class="bal__middle" :style="{ '--x': one.index, insetBlockStart: percent(one.middle) }" />
        </template>
        <i v-if="ahead.length > 0 && past > 0" class="bal__today" :style="{ insetInlineStart: percent(past / all.length) }" />
        <i v-if="last >= 0" class="bal__dot" :style="{ insetInlineStart: percent(touched !== null && touched < past && known(days[touched].balance) !== null ? place(touched) : (last + 1) / all.length), insetBlockStart: percent(up(down(days[touched !== null && touched < past && known(days[touched].balance) !== null ? touched : last].balance, balance))) }" />
      </template>
    </Plot>
  </ChartFrame>
</template>

<style scoped>
.bal { position: absolute; inset-block-start: 0; inset-inline: 0; inline-size: 100%; overflow: visible; }
.bal path { fill: none; stroke: var(--text); stroke-width: 2.25; stroke-linejoin: round; vector-effect: non-scaling-stroke; }
.bal__nought { position: absolute; inset-inline-start: 0; block-size: 1px; background: var(--line); }
.bal__days { position: absolute; inset: 0; display: grid; grid-template-columns: repeat(var(--count), minmax(0, 1fr)); pointer-events: none; }
.bal__days > span { position: relative; }
.bal__days i { position: absolute; inset-inline: max(18%, calc(50% - 9px)); border-radius: 6px; }
.bal__days.is-thin i { inset-inline: 8%; border-radius: 1px; }
.is-in { background: var(--in); margin-block-start: -1px; }
.is-out { background: var(--out); margin-block-start: 1px; }
/* A day on which nothing moved, which is not a day nobody knows. */
.bal__days i.is-shut { inset-inline: calc(50% - 2.5px); inline-size: 5px; block-size: 5px; margin-block-start: -2px; border-radius: 50%; box-shadow: inset 0 0 0 1px var(--edge); }
.bal__days.is-thin i.is-shut { display: none; }
.bal__pill, .bal__middle { position: absolute; inset-inline-start: 0; inline-size: calc(100% / var(--count)); transform: translateX(calc(var(--x) * 100%)); }
.bal__pill::before { content: ''; position: absolute; inset-block: 0; inset-inline: max(14%, calc(50% - 9px)); border-radius: 999px; background: var(--hatching); box-shadow: inset 0 0 0 1px var(--edge); }
.bal__pill.is-at::before { color: var(--text); background: var(--hatching-own); box-shadow: inset 0 0 0 1px var(--text); }
.bal__middle { block-size: 0; }
.bal__middle::before { content: ''; position: absolute; inset-inline: max(14%, calc(50% - 9px)); inset-block-start: -1px; block-size: 2px; background: var(--text); }
.bal__today { position: absolute; inset-block: -6px 0; border-inline-start: 1.5px dotted var(--edge); }
.bal__dot { position: absolute; inline-size: 10px; block-size: 10px; margin: -5px 0 0 -5px; border-radius: 50%; background: var(--text); box-shadow: 0 0 0 3px var(--behind); }
</style>
