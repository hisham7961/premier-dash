<script setup>
/*
 * Things on two axes: how one measure stands against another, for each of them.
 *
 * Every point carries a number, and the list under the picture says whose it is with both of its values.
 * The list is there for everybody and is what a screen reader reads. Something with only one of its two
 * values is in the list and not in the picture: a nought would put it in a corner nobody measured.
 *
 * Groups differ by shape as well as by colour. More than three cannot be told apart in one picture.
 */
import { computed, onBeforeUnmount, onMounted, ref, shallowRef, watch } from 'vue';
import * as echarts from 'echarts/core';
import { ScatterChart } from 'echarts/charts';
import { GridComponent, MarkLineComponent, TooltipComponent } from 'echarts/components';
import { CanvasRenderer } from 'echarts/renderers';
import { useRouter } from 'vue-router';
import DataTable from '../DataTable.vue';
import { chartMotion } from '../../lib/motion.js';
import { chrome, LETTERS, seriesColour, seriesMarker } from '../../lib/chartPalette.js';
import { isolate, isolateFigures } from '../figureText.js';
import { useI18n } from '../../i18n/index.js';
import { useOpenable } from '../../composables/useOpenable.js';
import { useUiStore } from '../../stores/ui.js';
import { valueOf } from '../../lib/strategy/words.js';

echarts.use([ScatterChart, GridComponent, MarkLineComponent, TooltipComponent, CanvasRenderer]);

/** The most a reader can tell apart in one picture, on the phone as well. The list has all of them. */
const MOST = 24;
/** Circle, square and diamond: the three of `MARKERS` that hold a number. */
const SHAPES = [0, 1, 3];

const props = defineProps({
    /** `[{ key, name, across, up, group?, to? }]`. A value is a decimal, or null where it is not known. */
    points: { type: Array, required: true },
    /** `{ label, kind?: 'percent'|'number', min?, max?, line? }`. `line` is drawn across the picture and named by `lineLabel`.
     *  `write` puts a value into the words of its own unit, where a plain number would not say it. */
    across: { type: Object, required: true },
    up: { type: Object, required: true },
    /** `[{ key, label }]`, three at the most, in a lasting order: a filter that leaves one out changes no colour. */
    groups: { type: Array, default: () => [] },
    /** What a third figure of each is called, `extra` in a point and written already. It stands in the list and not in the picture. */
    extra: { type: String, default: null },
    /** What the picture shows, for whoever cannot see it. */
    label: { type: String, default: null },
    height: { type: Number, default: 340 },
});

const { t, tn, locale } = useI18n();
const ui = useUiStore();
const router = useRouter();
const opens = useOpenable();

const word = (key, values) => t(`strategy.parts.chart.${key}`, values);
const isKnown = (value) => value !== null && value !== undefined && value !== '' && Number.isFinite(Number(value));
const rows = computed(() => {
    const placed = props.points.filter((one) => isKnown(one.across) && isKnown(one.up));
    const without = props.points.filter((one) => !placed.includes(one));

    return [...placed, ...without].map((one, index) => ({
        ...one,
        id: one.key,
        isPlaced: index < placed.length,
        // One that is only in the list has no number, because nothing in the picture carries it.
        number: index < Math.min(placed.length, MOST) ? index + 1 : null,
        groupName: props.groups.find(({ key }) => key === one.group)?.label ?? null,
    }));
});
const drawn = computed(() => rows.value.filter(({ number }) => number !== null));
const counts = computed(() => ({ placed: rows.value.filter(({ isPlaced }) => isPlaced).length, without: rows.value.filter(({ isPlaced }) => !isPlaced).length }));
const says = computed(() => props.label ?? word('scatterSays', { count: props.points.length, across: props.across.label, up: props.up.label }));
const written = (value, axis) => (axis.write && isKnown(value) ? axis.write(value) : valueOf(value, axis.kind ?? 'number', locale.value));
/** On an axis there is no room for the unit, which its name says. */
const ticked = (value, axis) => valueOf(value, axis.kind ?? 'number', locale.value);

const columns = computed(() => [
    { key: 'name', label: word('name'), primary: true },
    ...(props.groups.length > 1 ? [{ key: 'groupName', label: word('group') }] : []),
    { key: 'across', label: props.across.label, numeric: true },
    { key: 'up', label: props.up.label, numeric: true },
    ...(props.extra ? [{ key: 'extra', label: props.extra, numeric: true, sentence: true }] : []),
]);

let painted = false;
let watcher = null;
const host = ref(null);
const chart = shallowRef(null);

function axisOf(axis, dark, { isUp }) {
    const { axis: line, label } = chrome(dark);

    return {
        type: 'value',
        name: axis.label,
        nameLocation: isUp ? 'end' : 'middle',
        // Across the top of the picture, so that a long name is not turned on its side.
        nameGap: isUp ? 20 : 42,
        nameTextStyle: { color: label, fontSize: 12, align: isUp ? 'left' : 'center' },
        min: axis.min ?? (axis.kind === 'percent' ? 0 : undefined),
        max: axis.max,
        scale: axis.kind !== 'percent',
        axisLine: { show: !isUp, lineStyle: { color: line } },
        axisTick: { show: false },
        splitLine: { lineStyle: { color: line, type: 'dashed' } },
        axisLabel: { color: label, fontSize: 11, hideOverlap: true,
            // Clear of a point that stands on the axis itself.
            margin: isUp ? 18 : 20, formatter: (value) => isolate(ticked(String(value), axis)) },
    };
}

/** A line to read the points against, named at its end. */
function linesOf(dark) {
    const { marker, markerText } = chrome(dark);
    const data = [['xAxis', props.across], ['yAxis', props.up]].filter(([, axis]) => isKnown(axis.line)).map(([at, axis]) => ({
        [at]: Number(axis.line), label: { formatter: axis.lineLabel ?? '', color: markerText, fontSize: 11, position: at === 'xAxis' ? 'end' : 'insideEndTop' },
    }));

    return { silent: true, symbol: 'none', lineStyle: { color: marker, type: 'dashed', width: 1.5 }, data };
}

function buildOption() {
    const dark = ui.resolvedTheme === 'dark';
    const { axis, tooltipBg, tooltipText } = chrome(dark);
    const groups = props.groups.length > 0 ? props.groups.slice(0, SHAPES.length) : [{ key: null }];

    return {
        ...chartMotion(!painted),
        grid: { top: 46, right: 20, bottom: 26, left: 8, containLabel: true },
        tooltip: {
            trigger: 'item',
            backgroundColor: tooltipBg,
            borderColor: axis,
            borderWidth: 1,
            padding: [8, 12],
            textStyle: { color: tooltipText, fontSize: 13 },
            formatter: ({ data }) => {
                const one = drawn.value[data.at];
                const line = (measure, value) => `${echarts.format.encodeHTML(measure.label)}: ${isolate(written(value, measure))}`;

                return `<strong>${echarts.format.encodeHTML(one.name)}</strong><br>${line(props.across, one.across)}<br>${line(props.up, one.up)}`;
            },
        },
        xAxis: axisOf(props.across, dark, { isUp: false }),
        yAxis: axisOf(props.up, dark, { isUp: true }),
        series: groups.map((group, position) => ({
            type: 'scatter',
            name: group.label ?? '',
            symbol: seriesMarker(SHAPES[position]),
            symbolSize: position === 2 ? 30 : 24,
            // A point on the edge of the picture is drawn whole.
            clip: false,
            itemStyle: { color: tooltipBg, borderColor: seriesColour(position, dark), borderWidth: 2 },
            label: { show: true, color: tooltipText, fontSize: 11, fontWeight: 600, formatter: ({ data }) => String(data.at + 1) },
            data: drawn.value.map((one, at) => ({ at, one })).filter(({ one }) => group.key === null || one.group === group.key)
                .map(({ one, at }) => ({ at, value: [Number(one.across), Number(one.up)] })),
            ...(position === 0 ? { markLine: linesOf(dark) } : {}),
        })),
    };
}

function render() {
    if (!host.value) return;
    if (!chart.value) {
        chart.value = echarts.init(host.value, LETTERS, { renderer: 'canvas' });
        chart.value.on('click', ({ data }) => {
            const to = opens(drawn.value[data?.at]?.to ?? null);
            if (to) router.push(to);
        });
    }
    chart.value.setOption(buildOption(), true);
    painted = true;
}

function letGo() {
    watcher?.disconnect();
    chart.value?.dispose();
    [watcher, chart.value] = [null, null];
}

// The place of the picture comes and goes with the first point that has both values.
watch(host, (place) => {
    letGo();
    if (!place) return;
    render();
    watcher = new ResizeObserver(() => chart.value?.resize());
    watcher.observe(place);
});
onMounted(render);
onBeforeUnmount(letGo);
watch(() => [rows.value, props.across, props.up, props.groups, locale.value, ui.resolvedTheme], render, { deep: true });
</script>

<template>
  <div class="scatter">
    <ul v-if="groups.length > 1 && drawn.length > 0" class="scatter__groups">
      <li v-for="(group, position) in groups" :key="group.key"><span class="scatter__shape" :class="`scatter__shape--${position}`" :style="{ borderColor: seriesColour(position, ui.resolvedTheme === 'dark') }" aria-hidden="true" />{{ group.label }}</li>
    </ul>
    <!-- The axes of a picture run the same way in every language, and so does it. -->
    <div v-if="drawn.length > 0" ref="host" class="scatter__canvas" dir="ltr" :style="{ height: `${height}px` }" role="img" :aria-label="says" />
    <p v-else class="scatter__note">{{ word('nothing') }}</p>
    <p v-if="counts.placed > drawn.length" class="scatter__note">{{ isolateFigures(word('drawn', { n: drawn.length })) }}</p>
    <p v-if="counts.without > 0 && drawn.length > 0" class="scatter__note">{{ isolateFigures(tn('strategy.parts.chart.unplaced', counts.without)) }}</p>
    <DataTable :columns="columns" :rows="rows" :most="6" :row-to="(row) => row.to ?? null">
      <template #cell-name="{ row }"><span v-if="row.number" class="scatter__number num">{{ row.number }}</span>{{ ' ' }}<bdi>{{ row.name }}</bdi></template>
      <template #cell-across="{ row }">{{ written(row.across, across) ?? word('notKnown') }}</template>
      <template #cell-up="{ row }">{{ written(row.up, up) ?? word('notKnown') }}</template>
    </DataTable>
  </div>
</template>

<style scoped>
.scatter { display: grid; grid-template-columns: minmax(0, 1fr); gap: var(--space-2); }
.scatter__canvas { width: 100%; }
.scatter__note { margin: 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-muted); }
.scatter__number { display: inline-block; min-width: 1.5em; margin-inline-end: var(--space-2); font-weight: 500; color: var(--text-muted); }
.scatter__groups { display: flex; flex-wrap: wrap; gap: var(--space-1) var(--space-4); margin: 0; padding: 0; list-style: none; font-size: var(--type-1); color: var(--text); }
.scatter__groups li { display: inline-flex; align-items: center; gap: var(--space-2); }
.scatter__shape { width: 11px; height: 11px; border: 2px solid; }
.scatter__shape--0 { border-radius: var(--corner-pill); }
.scatter__shape--2 { transform: rotate(45deg); }
</style>
