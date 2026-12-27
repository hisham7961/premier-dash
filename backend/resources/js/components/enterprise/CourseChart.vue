<script setup>
/*
 * Up to three lines of one unit over days, weeks or months, with a band for what was expected and a mark on each step
 * something happened in.
 *
 * Straight from point to point, and broken where a value is not known: a line drawn across a gap says that somebody
 * measured it. Lines differ by dash and marker besides their colour. An estimated point is hollow.
 */
import { computed, onBeforeUnmount, onMounted, ref, shallowRef, watch } from 'vue';
import * as echarts from 'echarts/core';
import { LineChart } from 'echarts/charts';
import { GridComponent, MarkLineComponent, TooltipComponent } from 'echarts/components';
import { CanvasRenderer } from 'echarts/renderers';
import { isolate } from '../figureText.js';
import { formatBucket } from '../../lib/format.js';
import { isEstimate } from '../../lib/metric.js';
import { decimalsOfTick, formatDecimal } from '../../lib/money.js';
import { chartMotion } from '../../lib/motion.js';
import { chrome, LETTERS, seriesColour, seriesDash, seriesMarker, seriesWash } from '../../lib/chartPalette.js';
import { placeOf, valueIn, written } from '../../lib/enterprise/figures.js';
import { useI18n } from '../../i18n/index.js';
import { useUiStore } from '../../stores/ui.js';

echarts.use([LineChart, GridComponent, MarkLineComponent, TooltipComponent, CanvasRenderer]);

const props = defineProps({
    /** The first day of each step, and what a step is: `day`, `week`, `month`, `quarter`, `year`. */
    steps: { type: Array, required: true },
    every: { type: String, required: true },
    /** `[{ key, name, values: [metric] }]` */
    lines: { type: Array, required: true },
    /** `[{ at, number }]`: the place of its step, and the number it has in the list beneath. */
    marks: { type: Array, default: () => [] },
    /** `[{ low, high }]` for every step, either of them null where nothing was expected. */
    band: { type: Array, default: null },
    label: { type: String, required: true },
    height: { type: Number, default: 260 },
});
const { t, tn, locale } = useI18n();
const ui = useUiStore();

let painted = false;
let watcher = null;
const host = ref(null);
const chart = shallowRef(null);
/** Any figure of them says the unit of the axis. */
const unit = computed(() => props.lines.flatMap(({ values }) => values).find((value) => placeOf(value) !== null) ?? null);

function bandOf(dark) {
    if (!props.band) return [];
    const isKnown = ({ low, high }) => low !== null && high !== null;
    const edge = { type: 'line', stack: 'expected', stackStrategy: 'all', symbol: 'none', silent: true, lineStyle: { opacity: 0 }, tooltip: { show: false }, z: 1 };

    return [
        { ...edge, data: props.band.map((one) => (isKnown(one) ? Number(one.low) : null)) },
        { ...edge, areaStyle: { color: seriesWash(0, dark, dark ? 0.24 : 0.14) }, data: props.band.map((one) => (isKnown(one) ? Number(one.high) - Number(one.low) : null)) },
    ];
}

function tooltipOf(at) {
    const { t: say } = { t };
    const encode = echarts.format.encodeHTML;
    const reader = { t, tn, locale: locale.value };
    const lines = props.lines.map(({ name, values }) => {
        const estimate = isEstimate(values[at]) ? ` (${encode(say('metric.estimate'))})` : '';

        return `${encode(name)}: <strong>${encode(written(values[at], reader))}</strong>${estimate}`;
    });
    const expected = props.band?.[at];
    if (expected && expected.low !== null && expected.high !== null && unit.value) {
        lines.push(`${encode(say('enterprise.ground.expected'))}: ${encode(say('metric.rangeSpan', { low: valueIn(expected.low, unit.value, reader), high: valueIn(expected.high, unit.value, reader) }))}`);
    }

    return [encode(formatBucket(props.steps[at], props.every, locale.value, { long: true })), ...lines].join('<br>');
}

function buildOption() {
    const dark = ui.resolvedTheme === 'dark';
    const { axis, label, tooltipBg, tooltipText, marker, markerText } = chrome(dark);

    return {
        ...chartMotion(!painted),
        grid: { top: props.marks.length > 0 ? 28 : 12, right: 14, bottom: 4, left: 4, containLabel: true },
        tooltip: {
            trigger: 'axis', confine: true, backgroundColor: tooltipBg, borderColor: axis, borderWidth: 1, padding: [8, 12],
            textStyle: { color: tooltipText, fontSize: 13 },
            axisPointer: { type: 'line', lineStyle: { type: 'dashed', color: label } },
            extraCssText: `direction:${locale.value === 'ar' ? 'rtl' : 'ltr'};text-align:start`,
            formatter: (params) => tooltipOf([params].flat()[0]?.dataIndex ?? 0),
        },
        xAxis: {
            type: 'category', boundaryGap: props.steps.length === 1, data: props.steps.map((step) => formatBucket(step, props.every, locale.value)),
            axisLine: { lineStyle: { color: axis } }, axisTick: { show: false }, axisLabel: { color: label, fontSize: 11, hideOverlap: true },
        },
        yAxis: {
            type: 'value', splitNumber: 4, splitLine: { lineStyle: { color: axis, type: 'dashed' } },
            axisLabel: { color: label, fontSize: 11, formatter: (value) => isolate(formatDecimal(String(value), { decimals: decimalsOfTick(value), locale: locale.value, compact: true })) },
        },
        series: [
            ...bandOf(dark),
            ...props.lines.map(({ name, values }, at) => ({
                name, type: 'line', smooth: false, connectNulls: false, z: 3, symbol: seriesMarker(at), symbolSize: 7,
                // A lone point between two gaps has no line and would not be seen at all.
                showAllSymbol: true, showSymbol: values.length <= 31,
                lineStyle: { width: 2, color: seriesColour(at, dark), type: seriesDash(at) },
                itemStyle: { color: seriesColour(at, dark) },
                data: values.map((value) => ({
                    value: placeOf(value), ...(isEstimate(value) ? { itemStyle: { color: tooltipBg, borderColor: seriesColour(at, dark), borderWidth: 2 } } : {}),
                })),
                ...(at === 0 && props.marks.length > 0 ? { markLine: {
                    silent: true, symbol: 'none', lineStyle: { color: marker, type: 'dotted', width: 1.5 },
                    data: props.marks.map(({ at: step, number }) => ({ xAxis: step, label: { formatter: String(number), color: markerText, fontSize: 11, fontWeight: 700 } })),
                } } : {}),
            })),
        ],
    };
}

function render() {
    if (!host.value) return;
    if (!chart.value) chart.value = echarts.init(host.value, LETTERS, { renderer: 'canvas' });
    chart.value.setOption(buildOption(), true);
    painted = true;
}

onMounted(() => {
    render();
    watcher = new ResizeObserver(() => chart.value?.resize());
    watcher.observe(host.value);
});
onBeforeUnmount(() => {
    watcher?.disconnect();
    chart.value?.dispose();
    chart.value = null;
});
watch(() => [props.steps, props.lines, props.marks, props.band, locale.value, ui.resolvedTheme], render, { deep: true });
</script>

<template>
  <!-- Time runs the same way in a picture in either language. -->
  <div ref="host" class="course" dir="ltr" :style="{ height: `${height}px` }" role="img" :aria-label="label" />
</template>

<style scoped>
.course { width: 100%; }
</style>
