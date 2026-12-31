<script setup>
/*
 * How something went: one line or a few over time, stepped, straight, or soft through beads that are its figures. One line may have
 * its ground filled, and says its last figure where it ends. The period before is dashed. What is forecast is a hatched pill from the lowest to the highest it may be,
 * with its middle marked, behind a line that says where today is. Where a figure is missing the line has a gap.
 *
 *     <Course :steps="[{ key: '2026-11', name: 'November 2026', short: 'Nov' }]" :lines="[{ key: 'net', name: 'Net', values: ['12.000'] }]" currency="KWD" />
 */
import { computed, ref, useId, watch } from 'vue';
import ChartFrame from './ChartFrame.vue';
import Plot from './Plot.vue';
import RangeStrip from './RangeStrip.vue';
import { FIELD, areaPath, bandShapes, linePath } from './lines.js';
import { dashOf, hueOf, markOf, toneOf } from './looks.js';
import { figureProps, frameOf, frameProps, useSay } from './say.js';
import { down, known, percent, reach, stretch, wideAs } from './scale.js';
import { useSpan, within } from './span.js';
import { fades } from '../../lib/motion.js';

const props = defineProps({
    ...frameProps,
    ...figureProps,
    /** `[{ key, name, short?, to? }]`: the periods, oldest first. */
    steps: { type: Array, required: true },
    /** `[{ key, name, values, before?, colour?, look?, unsure? }]`. `look`: `dashed`. `unsure`: the places that are estimates. */
    lines: { type: Array, required: true },
    /** `[{ key, name, short?, low, middle, high, to? }]`: what is expected after the last step. */
    ahead: { type: Array, default: () => [] },
    /** `[{ low, high }]` for each step, what was expected of it, with the word for it. */
    band: { type: Array, default: null },
    bandName: { type: String, default: null },
    /** `[{ at, name }]`: something happened in that step. */
    marks: { type: Array, default: () => [] },
    /** Places on the first line that somebody should look at, and what is said about them. */
    flags: { type: Array, default: () => [] },
    flagName: { type: String, default: null },
    /** From this step on the period is not over. */
    partFrom: { type: Number, default: null },
    /** `[{ value, name }]`: a line across, a limit or a goal. */
    goals: { type: Array, default: () => [] },
    /** `step`, `straight` or `soft`. Without a word: soft as long as every figure can be a bead on it, stepped where there are more. */
    shape: { type: String, default: null },
    /** The hue of the matter, where there is one line. */
    hue: { type: String, default: null },
    /** In a small tile: no axis, no frame. */
    quiet: { type: Boolean, default: false },
    area: { type: Boolean, default: false },
    /** Nought is in the picture. Where it is not, the drawing says so. */
    fromNought: { type: Boolean, default: true },
    /** Its last figure, or the last one that is expected, is written where it ends. */
    saysEnd: { type: Boolean, default: true },
    height: { type: Number, default: 240 },
    axis: { type: Boolean, default: true },
    zoom: { type: Boolean, default: true },
    /** Said beside a figure of the past, where the drawing shows a forecast: it is a measurement. */
    pastName: { type: String, default: null },
    aheadName: { type: String, default: null },
    rangeName: { type: String, default: null },
    /** Instead of the name of a line, for a place that is an estimate. */
    unsureName: { type: String, default: null },
    /** `(line, index) => string` and `(index) => string`: a figure of a line and one of the band, where a page writes them its own way. */
    tell: { type: Function, default: null },
    tellBand: { type: Function, default: null },
    /** The page around it has the names of the lines and a table of its own. */
    bare: { type: Boolean, default: false },
});
const at = defineModel('at', { type: Number, default: null });
const compare = defineModel('compare', { type: Boolean, default: false });

const say = useSay(props);
const { t } = say;
const all = computed(() => [...props.steps, ...props.ahead]);
const { span, isLong, cut, from } = useSpan(() => all.value.length, { canZoom: () => props.zoom });
const drawn = computed(() => cut(all.value));
const here = within(at, from, () => drawn.value.length);
const told = (line, index) => props.tell?.(line, index) ?? say.full(line.values[index]);
const shaped = computed(() => props.shape ?? (all.value.length <= 31 ? 'soft' : 'step'));
const isAlone = computed(() => props.lines.length === 1);
const past = computed(() => props.steps.length);
const aheadBlank = computed(() => props.ahead.map(() => null));
/** A row of the past in the length of the whole picture, and of it what is drawn. */
const whole = (values) => cut([...props.steps.map((_, index) => values?.[index] ?? null), ...aheadBlank.value]);
const pills = computed(() => cut([...props.steps.map(() => null), ...props.ahead]));

const scale = computed(() => reach([
    ...props.lines.flatMap((line) => [...whole(line.values), ...(compare.value ? whole(line.before) : [])]),
    ...pills.value.flatMap((one) => (one ? [one.low, one.middle, one.high] : [])),
    ...(props.band ? cut(props.band).flatMap((one) => [one?.low, one?.high]) : []),
    ...props.goals.map(({ value }) => value),
], { zero: props.fromNought }));

const colourOf = (line, index) => line.colour ?? (isAlone.value ? 'var(--b)' : hueOf(index));
/** A row as what is over and, where its last period still runs, the rest, which begins where the last whole one ends. */
function parted(values) {
    const cutAt = props.partFrom !== null && props.partFrom > 0 && props.partFrom < past.value ? props.partFrom - from.value : null;
    if (cutAt === null) return [values, null];

    return [values.map((value, place) => (place < cutAt ? value : null)), values.map((value, place) => (place >= cutAt - (shaped.value === 'step' ? 0 : 1) ? value : null))];
}
const paths = computed(() => props.lines.flatMap((line, index) => {
    // A period that is not over is dashed, so that half a month is not read as a fall.
    const [sure, rest] = parted(whole(line.values));
    const own = { key: line.key, colour: colourOf(line, index), dash: line.look === 'dashed' ? '7 5' : isAlone.value ? 'none' : dashOf(index) };

    return [
        ...(compare.value && line.before ? [{ ...own, key: `${line.key}-before`, d: linePath(whole(line.before), scale.value, shaped.value), dash: '4 5', isBefore: true }] : []),
        { ...own, d: linePath(sure, scale.value, shaped.value) },
        ...(rest ? [{ ...own, key: `${line.key}-rest`, d: linePath(rest, scale.value, shaped.value), dash: '3 4' }] : []),
    ];
}));
/** The ground ends where the line over it runs: it is parted at the same place. */
const ground = computed(() => (props.area && isAlone.value ? parted(whole(props.lines[0]?.values)).filter(Boolean).map((values) => areaPath(values, scale.value, shaped.value)).join('') : null));
const expected = computed(() => (props.band ? bandShapes(cut(props.band).map((one) => one?.low), cut(props.band).map((one) => one?.high), scale.value, shaped.value) : []));

const middleOf = (index) => (index + 0.5) / Math.max(1, drawn.value.length);
/** Where the marks of the lines stand: every figure where there are few, an estimate or a lone figure in any case, and the last one. */
const dots = computed(() => props.lines.flatMap((line, order) => {
    const values = whole(line.values).map(known);
    const unsure = new Set(line.unsure ?? []);
    const last = values.findLastIndex((value) => value !== null);

    return values.map((value, index) => ({ value, index })).filter(({ value, index }) => value !== null && (
        unsure.has(index + from.value) || (shaped.value !== 'step' && values.length <= 31)
        || (values[index - 1] ?? null) === null && (values[index + 1] ?? null) === null || (isAlone.value && index === last && props.ahead.length === 0)
    )).map(({ value, index }) => ({ isLast: isAlone.value && index === last && props.ahead.length === 0 && props.partFrom === null, key: `${line.key}-${index}`, x: middleOf(index), y: down(value, scale.value), colour: colourOf(line, order), look: unsure.has(index + from.value) ? 'ring' : isAlone.value ? 'bead' : markOf(order), order }));
}));
const flagged = computed(() => props.flags.map((place) => ({ place, index: place - from.value, y: down(props.lines[0]?.values[place], scale.value) })).filter(({ index, y }) => index >= 0 && index < drawn.value.length && y !== null));
const touched = (index) => props.lines.map((line, order) => ({ key: line.key, y: down(whole(line.values)[index], scale.value), colour: colourOf(line, order) })).filter(({ y }) => y !== null);
const plot = ref(null);
/** One line says its last figure where it ends, over everything the words stand on or under it, whichever has the room. */
const ends = computed(() => {
    if (!isAlone.value || !props.saysEnd) return null;
    if (props.ahead.length > 0) {
        // Where it may come to is what a forecast is asked for: the middle of its last period is said at its end, in outline.
        const one = pills.value.at(-1);
        if (!one || known(one.middle) === null) return null;
        const [head, end] = [down(one.high ?? one.middle, scale.value), down(one.low ?? one.middle, scale.value)];

        // A span from the head to the foot of the drawing leaves room neither over nor under it, and the words stand over its middle.
        const middle = down(one.middle, scale.value), isWhole = head < 0.14 && end > 0.84;
        const isUnder = isWhole ? middle < 0.14 : head < 0.14;

        return { x: 1, y: isWhole ? middle : isUnder ? end : head, isUnder, isAhead: true, text: say.short(one.middle) };
    }
    const values = whole(props.lines[0].values);
    const index = values.findLastIndex((value) => known(value) !== null);
    if (index < 0) return null;
    const text = say.short(values[index]);
    if (drawn.value.length === 1) { const y = down(values[0], scale.value); return { x: 0.5, y, isUnder: y < 0.14, isOnly: true, text }; }
    const covers = values.length * Math.min(0.5, (wideAs(text) + 6) / Math.max(1, plot.value?.width ?? 640));
    const near = values.slice(Math.max(0, Math.floor(index + 1 - covers + 0.1)), index + 1).map((value) => down(value, scale.value)).filter((y) => y !== null);
    // Where the words begin between two figures the line runs under them on its way from the one before.
    const first = index + 1 - covers - 0.5, before = Math.floor(first);
    const [one, other] = [down(values[before], scale.value), down(values[before + 1], scale.value)];
    if (before >= 0 && one !== null && other !== null) near.push(one + (other - one) * (first - before));
    const [top, foot] = [Math.min(...near), Math.max(...near)];
    const isUnder = top < 0.14 && foot < 0.84;

    const y = isUnder ? foot : Math.max(top, 0.1), own = down(values[index], scale.value);

    return { x: (index + 1) / values.length, y, isUnder, text, stem: Math.abs(own - y) * props.height > 24 ? { x: (index + 0.5) / values.length, at: Math.min(own, y), length: Math.abs(own - y) } : null };
});
const today = computed(() => { const place = past.value - from.value; return props.ahead.length > 0 && place > 0 && place < drawn.value.length ? place / drawn.value.length : null; });

function read(index) {
    const step = drawn.value[index];
    if (!step) return { name: '', lines: [] };
    const place = index + from.value;
    if (place >= past.value) {
        const one = props.ahead[place - past.value];

        return { name: one.name, lines: [
            { key: 'middle', name: props.aheadName ?? t('chart.kit.forecast'), text: say.full(one.middle), look: 'hatched' },
            ...(known(one.low) === null ? [] : props.rangeName ? [{ key: 'range', name: props.rangeName, text: `${say.full(one.low)} – ${say.full(one.high)}` }] : [{ key: 'high', name: t('chart.kit.high'), text: say.full(one.high) }, { key: 'low', name: t('chart.kit.low'), text: say.full(one.low) }]),
        ] };
    }
    const expects = props.band?.[place];
    const happened = props.marks.filter((mark) => mark.at === place).map(({ name }) => name);
    const notes = [props.partFrom !== null && place >= props.partFrom ? t('chart.kit.running') : null, props.flagName && props.flags.includes(place) ? props.flagName : null, ...happened];

    return { name: step.name, note: notes.filter(Boolean).join(' '), lines: [
        ...props.lines.flatMap((line, order) => [
            { key: line.key, name: line.unsure?.includes(place) ? props.unsureName ?? `${line.name} (${t('metric.estimate')})` : isAlone.value && props.pastName ? props.pastName : line.name, text: told(line, place), look: isAlone.value ? null : line.look === 'dashed' ? 'dashed' : 'line', colour: colourOf(line, order) },
            ...(compare.value && line.before ? [{ key: `${line.key}-before`, name: t('chart.kit.before'), text: say.full(line.before[place]), look: 'dashed', colour: colourOf(line, order) }] : []),
        ]),
        ...(expects && known(expects.low) !== null && known(expects.high) !== null ? [{ key: 'band', name: props.bandName ?? t('chart.kit.plan'), text: props.tellBand?.(place) ?? `${say.short(expects.low)} – ${say.short(expects.high)}`, look: 'hatched' }] : []),
    ] };
}

const hasBefore = computed(() => props.lines.some((line) => line.before?.some((value) => known(value) !== null)));
const legend = computed(() => [
    ...(isAlone.value ? [] : props.lines.map((line, index) => ({ key: line.key, name: line.name, look: line.look === 'dashed' ? 'dashed' : 'line', colour: colourOf(line, index) }))),
    ...(props.ahead.length > 0 ? [{ key: 'ahead', name: props.aheadName ?? t('chart.kit.forecast'), look: 'hatched' }] : []),
    ...(props.band && props.bandName ? [{ key: 'band', name: props.bandName, look: 'hatched' }] : []),
    ...(props.lines.some((line) => line.unsure?.length > 0) ? [{ key: 'unsure', name: t('metric.estimate'), look: 'ring' }] : []),
    ...(compare.value && hasBefore.value ? [{ key: 'before', name: t('chart.kit.before'), look: 'dashed', colour: 'var(--text-3)' }] : []),
]);
const said = computed(() => [...(scale.value.low > 0 || scale.value.high < 0 ? [t('chart.kit.notFromNought')] : []), ...props.notes]);
const table = computed(() => props.table ?? {
    head: [t('chart.table.period'), ...props.lines.flatMap((line) => [line.name || t('chart.table.value'), ...(line.before ? [t('chart.kit.before')] : [])]), ...(props.ahead.length > 0 ? [t('chart.kit.low'), t('chart.kit.high')] : [])],
    rows: [
        ...props.steps.map((step, index) => ({ key: step.key, cells: [step.name, ...props.lines.flatMap((line) => [told(line, index), ...(line.before ? [say.full(line.before[index])] : [])]), ...(props.ahead.length > 0 ? ['', ''] : [])] })),
        ...props.ahead.map((one) => ({ key: one.key, cells: [`${one.name} (${props.aheadName ?? t('chart.kit.forecast')})`, ...props.lines.flatMap((line, index) => [index === 0 ? say.full(one.middle) : '', ...(line.before ? [''] : [])]), say.full(one.low), say.full(one.high)] })),
    ],
});

/* No point of one line is a point of the next: the old picture fades into the new one. */
const picture = ref(null);
const id = `course-${useId()}`;
let become = null;
const shape = computed(() => paths.value.map(({ d }) => d).join('|'));
watch(shape, () => { become = picture.value ? fades(picture.value) : null; }, { flush: 'pre' });
watch(shape, () => { become?.(); become = null; }, { flush: 'post' });
</script>

<template>
  <ChartFrame v-bind="frameOf(props)" v-model:compare="compare" :bare="bare" :quiet="quiet" shape="course" :legend="bare ? [] : legend" :notes="said" :table="table" :can-compare="hasBefore" :height="height" :state="state === 'ready' && all.length === 0 ? 'empty' : state">
    <div :style="toneOf(hue ?? (isAlone ? lines[0]?.colour : null))">
    <Plot ref="plot" v-model:at="here" :count="drawn.length" :height="height" :scale="scale" :tick="axis && !quiet ? say.tick : null" :names="drawn.map((one) => one.short ?? one.name)" :read="read" :to="(index) => drawn[index]?.to ?? null" :label="label || title || ''" band>
      <template #default="{ at: under }">
        <svg ref="picture" class="course" :class="{ 'is-alone': isAlone }" :viewBox="`0 0 ${FIELD} ${FIELD}`" preserveAspectRatio="none">
          <defs><linearGradient :id="id" :y1="scale.high <= 0 ? 1 : 0" x1="0" x2="0" :y2="scale.high <= 0 ? 0 : 1"><stop offset="0" class="course__top" /><stop offset="1" class="course__foot" /></linearGradient></defs>
          <path v-if="ground" class="course__ground" :d="ground" :fill="`url(#${id})`" />
          <path v-for="one in paths" :key="one.key" class="course__line" :class="{ 'is-before': one.isBefore }" :d="one.d" :stroke="one.colour" :stroke-dasharray="one.dash" />
        </svg>
        <i v-for="(one, index) in expected" :key="`b${index}`" class="course__band" :style="{ clipPath: one }" />
        <template v-for="(one, index) in pills" :key="`p${index}`">
          <i v-if="one && known(one.low) !== null && known(one.high) !== null" class="course__pill" :class="{ 'is-at': index === under }" :style="{ '--x': index, insetBlockStart: percent(stretch(one.low, one.high, scale, 0.02).at), blockSize: percent(stretch(one.low, one.high, scale, 0.02).length) }" />
          <i v-if="one && known(one.middle) !== null" class="course__middle" :class="{ 'is-alone': known(one.low) === null }" :style="{ '--x': index, insetBlockStart: percent(down(one.middle, scale)) }" />
        </template>
        <i v-if="today !== null" class="course__today" :style="{ insetInlineStart: percent(today) }" />
        <i v-for="goal in goals" :key="goal.name" class="course__goal" :style="{ insetBlockStart: percent(down(goal.value, scale)) }"><b>{{ goal.name }}</b></i>
        <i v-for="mark in marks" :key="mark.at" class="course__mark" :style="{ insetInlineStart: percent(middleOf(mark.at - from)) }"><b>{{ mark.number ?? '' }}</b></i>
        <i v-if="ends?.isOnly" class="course__stem" :style="{ insetBlockStart: percent(Math.min(down(lines[0].values[0], scale), down(0, scale) ?? 1)), blockSize: percent(Math.abs(down(lines[0].values[0], scale) - Math.min(1, Math.max(0, down(0, scale))))) }" />
        <i v-if="ends?.stem && under === null" class="course__tie" :class="{ 'is-under': ends.isUnder }" :style="{ insetInlineStart: percent(ends.stem.x), insetBlockStart: percent(ends.stem.at), blockSize: percent(ends.stem.length) }" />
        <i v-for="dot in dots" :key="dot.key" class="course__dot" :class="[`is-${dot.look}`, { 'is-last': dot.isLast }]" :style="{ insetInlineStart: percent(dot.x), insetBlockStart: percent(dot.y), '--of': dot.colour }" />
        <i v-for="one in flagged" :key="`f${one.place}`" class="course__flag" :style="{ insetInlineStart: percent(middleOf(one.index)), insetBlockStart: percent(one.y) }" />
        <b v-if="ends && under === null" class="course__end" :class="{ 'is-under': ends.isUnder, 'is-only': ends.isOnly, 'is-ahead': ends.isAhead }" :style="{ insetInlineEnd: percent(1 - ends.x), insetBlockStart: percent(ends.y) }">{{ ends.text }}</b>
        <template v-if="under !== null"><i v-for="one in touched(under)" :key="`t${one.key}`" class="course__dot course__dot--at" :style="{ insetInlineStart: percent(middleOf(under)), insetBlockStart: percent(one.y), '--of': one.colour }" /></template>
      </template>
    </Plot>
    </div>
    <RangeStrip v-if="isLong" v-model="span" :values="[...(lines[0]?.values ?? []), ...ahead.map((one) => one.middle)]" :names="all.map((one) => one.name)" />
  </ChartFrame>
</template>

<style scoped>
.course, .course__band { position: absolute; inset: 0; inline-size: 100%; block-size: 100%; }
.course { overflow: visible; }
.course__line { fill: none; stroke-width: 2.8; stroke-linejoin: round; stroke-linecap: round; vector-effect: non-scaling-stroke; }
.is-alone .course__line:not(.is-before) { stroke-width: 3.4; }
.course__line.is-before { stroke: var(--text-3); stroke-width: 2; }
.course__top { stop-color: var(--b); stop-opacity: 0.62; }
.course__foot { stop-color: var(--b); stop-opacity: 0.05; }
.course__band { background: var(--hatching); opacity: 0.8; }
.course__pill { position: absolute; inset-inline-start: 0; inline-size: calc(100% / var(--count)); transform: translateX(calc(var(--x) * 100%)); }
.course__pill::before { content: ''; position: absolute; inset-block: 0; inset-inline: max(14%, calc(50% - 16px)); border-radius: var(--corner-pill); background: repeating-linear-gradient(135deg, var(--b) 0 2.6px, transparent 2.6px 7px); box-shadow: inset 0 0 0 1.5px color-mix(in srgb, var(--b) 60%, transparent); }
.course__pill.is-at::before { background: repeating-linear-gradient(135deg, var(--now) 0 2.6px, transparent 2.6px 7px); box-shadow: inset 0 0 0 1.5px var(--now); }
.course__middle { position: absolute; inset-inline-start: 0; inline-size: calc(100% / var(--count)); block-size: 0; transform: translateX(calc(var(--x) * 100%)); }
.course__middle::before { content: ''; position: absolute; inset-inline: max(14%, calc(50% - 16px)); inset-block-start: -2px; block-size: 4px; border-radius: 2px; background: var(--text); box-shadow: 0 0 0 2px var(--behind); }
.course__middle.is-alone::before { inset-inline: 0; background: repeating-linear-gradient(90deg, var(--text) 0 4px, transparent 4px 8px); }
.course__today { position: absolute; inset-block: -4px 0; border-inline-start: 1.5px dotted var(--edge); }
.course__goal { position: absolute; inset-inline: 0; border-block-start: 1.5px dashed var(--text-2); font-style: normal; }
.course__goal b, .course__mark b { position: absolute; font-weight: var(--weight-word); color: var(--text-2); white-space: nowrap; }
.course__goal b { inset-block-end: 3px; inset-inline-start: 0; padding: 0 6px 0 2px; border-radius: var(--corner-mark); background: var(--behind); }
.course__mark { position: absolute; inset-block: -6px 0; border-inline-start: 1.5px dotted var(--signal-ink); font-style: normal; }
.course__mark b { inset-block-start: -10px; inset-inline-start: 5px; color: var(--signal-ink); }
.course__dot { position: absolute; inline-size: 9px; block-size: 9px; margin: -4.5px 0 0 -4.5px; border-radius: 50%; background: var(--of); box-shadow: 0 0 0 2.5px var(--behind); }
.course__dot.is-bead { background: var(--behind); box-shadow: inset 0 0 0 2.6px var(--a); }
.course__dot.is-bead.is-last { inline-size: 13px; block-size: 13px; margin: -6.5px 0 0 -6.5px; background: var(--now); box-shadow: 0 0 0 4px var(--behind); }
.course__dot.is-square, .course__dot.is-corner { border-radius: 0; }
.course__dot.is-corner, .course__dot.is-diamond { rotate: 45deg; }
.course__dot.is-ring, .course__dot.is-frame, .course__dot.is-diamond { background: var(--behind); box-shadow: inset 0 0 0 2px var(--of); }
.course__dot.is-frame, .course__dot.is-diamond { border-radius: 0; }
.course__dot--at { inline-size: 13px; block-size: 13px; margin: -6.5px 0 0 -6.5px; background: var(--of); box-shadow: 0 0 0 4px var(--behind); }
.course__end { position: absolute; padding: 2px var(--space-3); border-radius: var(--corner-small); background: var(--now); color: var(--on-now); font-size: var(--type-1); font-weight: var(--weight-name); line-height: var(--leading-head); transform: translateY(calc(-100% - 12px)); }
/* What is expected is no figure that stands now: its tag is an outline in the ground of the piece. */
.course__end.is-ahead { background: var(--behind); color: var(--text); box-shadow: inset 0 0 0 1.5px color-mix(in srgb, var(--b) 70%, transparent); }
/* One figure is no course: it stands on nought, and says itself over its head. */
.course__end.is-only { translate: 50% 0; }
.course__end.is-only:dir(rtl) { translate: -50% 0; }
.course__stem { position: absolute; inset-inline-start: calc(50% - 22px); inline-size: 44px; border-radius: var(--corner-inner) var(--corner-inner) var(--corner-mark) var(--corner-mark); background: linear-gradient(180deg, color-mix(in srgb, var(--b) 46%, transparent), color-mix(in srgb, var(--b) 8%, transparent)); }
/* Where the words had to give way to the line, a stem ties them to the figure they speak of. */
.course__tie { position: absolute; inline-size: 2px; margin-inline-start: -1px; margin-block-start: -13px; border-radius: var(--corner-pill); background: var(--now); }
.course__tie.is-under { margin-block-start: 15px; }
.course__end.is-under { transform: translateY(14px); }
.course__flag { position: absolute; inline-size: 16px; block-size: 16px; margin: -8px 0 0 -8px; border-radius: 50%; box-shadow: inset 0 0 0 2px var(--watch); }
</style>
