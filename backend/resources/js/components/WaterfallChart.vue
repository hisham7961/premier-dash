<script setup>
/*
 * The bridge chart: how one total became another, in named steps.
 *
 * A recurring-revenue bridge is six amounts that must add up — what was billing at the
 * start, what new contracts added, what existing ones added, what shrank, what ended, and
 * what was billing at the end — and the arithmetic is the point. A table states it; this
 * states the *shape* of it, which is the part a reader takes in at a glance: whether the
 * month was carried by new business or lost to churn.
 *
 * Two things this chart deliberately does not do.
 *
 * It does not animate. ECharts grows a bar from nothing by default, and a floating bar
 * growing from nothing paints a running total that was never true — V3 §45 forbids
 * animating misleading intermediate financial values in as many words. The whole canvas
 * fades in once instead, in CSS, and not at all under `prefers-reduced-motion`.
 *
 * It does not carry the figures alone. Colour says the direction and so does the sign in
 * every label, because a reader who cannot tell the two greens apart, or who printed the
 * page, still needs to know which way the step went. The table of exact figures sits
 * beside it on the page, and a copy of it is in the markup for a screen reader.
 */
import { ref, onMounted, onBeforeUnmount, watch, computed, shallowRef } from 'vue';
import * as echarts from 'echarts/core';
import { BarChart } from 'echarts/charts';
import { GridComponent, MarkLineComponent, TooltipComponent } from 'echarts/components';
import { CanvasRenderer } from 'echarts/renderers';
import { formatDecimal } from '../lib/money.js';
import { reconciles, walk } from '../lib/waterfall.js';
import { figure, isolate } from './figureText.js';
import { useI18n } from '../i18n/index.js';
import { useUiStore } from '../stores/ui.js';
import { chrome, LETTERS, seriesColour } from '../lib/chartPalette.js';

echarts.use([BarChart, GridComponent, MarkLineComponent, TooltipComponent, CanvasRenderer]);

const props = defineProps({
    /*
     * [{ id, label, value, sign }] in the order they are read.
     *
     * `sign` is 0 for a total measured from nothing — the opening and closing balances —
     * and +1 or -1 for a step that moves the running figure. `value` is the API's decimal
     * string, unsigned: the direction is the sign, not the number.
     */
    steps: { type: Array, default: () => [] },
    currency: { type: String, default: null },
    decimals: { type: Number, default: 2 },
    height: { type: Number, default: 260 },
    label: { type: String, default: '' },
});

const { locale } = useI18n();
const ui = useUiStore();

const host = ref(null);
const chart = shallowRef(null);
let resizeObserver = null;

const reducedMotion = () => window.matchMedia('(prefers-reduced-motion: reduce)').matches;

/*
 * Each step's base and height, walked in order. The arithmetic itself is in
 * `lib/waterfall.js`, where `waterfall.test.mjs` holds it: a total stands on nothing, a
 * rise stands on the figure before it, a fall on the figure after it, and a step with no
 * value draws no bar at all rather than a bar of nought.
 */
const walked = computed(() => walk(props.steps));

/*
 * Whether the closing total the server stated agrees with the opening plus the movements.
 *
 * It normally does — the same query produced both. When it does not, the chart says so
 * instead of quietly redrawing one of the two figures: a bridge that does not add up is a
 * fact about the data, and hiding it would be the one thing §58 forbids outright.
 */
const drift = computed(() => reconciles(walked.value));

/*
 * A step's fill. The subtotal takes the product's first series colour; a rise and a fall take
 * `--chart-gain` and `--chart-loss`, which are the same green and red every tile and badge in
 * the product uses. They were a brighter pair chosen for this chart alone, which read as a
 * different green from the one two inches above it on the same screen.
 */
const toneColour = (tone, dark) => {
    const { gain, loss } = chrome(dark);

    return tone === 'total' ? seriesColour(0, dark) : tone === 'up' ? gain : loss;
};

const toneOf = (step) => (!step.sign ? 'total' : step.sign > 0 ? 'up' : 'down');

/** The step's name with the direction written into it, so colour is never the only signal. */
const signedLabel = (step) => (!step.sign ? step.label : `${step.sign > 0 ? '+' : '−'} ${step.label}`);

const amountOf = (step) =>
    formatDecimal(step.value, { decimals: props.decimals, locale: locale.value });

function buildOption() {
    const dark = ui.resolvedTheme === 'dark';
    const { axis, label: text, tooltipBg, tooltipText, marker, markerText } = chrome(dark);
    const rows = walked.value;

    return {
        // Never on the bars: see the note at the top of this file.
        animation: false,
        grid: { top: 16, right: 12, bottom: 24, left: 8, containLabel: true },
        tooltip: {
            trigger: 'axis',
            backgroundColor: tooltipBg,
            borderColor: axis,
            borderWidth: 1,
            padding: [8, 12],
            textStyle: { color: tooltipText, fontSize: 13 },
            axisPointer: { type: 'shadow' },
            formatter: (params) => {
                const step = rows[params[0]?.dataIndex ?? 0];
                if (!step || step.span === null) return '';

                const moved = figure(amountOf(step), props.currency);
                const running = figure(
                    formatDecimal(String(step.to), { decimals: props.decimals, locale: locale.value }),
                    props.currency,
                );

                // A step says what it moved, and under it where that left the running figure; a total
                // is the running figure, so saying it twice would read as two numbers.
                return step.sign
                    ? `<strong>${signedLabel(step)}</strong><br>${moved}<br>= ${running}`
                    : `<strong>${step.label}</strong><br>${moved}`;
            },
        },
        xAxis: {
            type: 'category',
            data: rows.map((step) => signedLabel(step)),
            axisLine: { lineStyle: { color: axis } },
            axisTick: { show: false },
            axisLabel: { color: text, fontSize: 11, hideOverlap: true, interval: 0 },
        },
        yAxis: {
            type: 'value',
            splitLine: { lineStyle: { color: axis, type: 'dashed' } },
            axisLabel: {
                color: text,
                fontSize: 11,
                formatter: (value) =>
                    isolate(formatDecimal(String(value), { decimals: 0, locale: locale.value, compact: true })),
            },
        },
        series: [
            {
                // The invisible pedestal each floating bar stands on.
                name: 'base',
                type: 'bar',
                stack: 'bridge',
                silent: true,
                itemStyle: { color: 'transparent' },
                emphasis: { disabled: true },
                data: rows.map((step) => step.base),
            },
            {
                name: props.label,
                type: 'bar',
                stack: 'bridge',
                barMaxWidth: 48,
                itemStyle: {
                    borderRadius: [3, 3, 0, 0],
                    color: (params) => toneColour(toneOf(rows[params.dataIndex]), dark),
                },
                data: rows.map((step) => step.span),
                /*
                 * Where the steps do not arrive at the closing figure the server stated, the
                 * chart draws the figure the steps DO arrive at, as a dashed line, and leaves
                 * both on screen. Redrawing either one to make the picture tidy would be
                 * inventing a financial result.
                 */
                markLine: drift.value.agrees
                    ? undefined
                    : {
                          silent: true,
                          symbol: 'none',
                          lineStyle: { color: marker, type: 'dashed', width: 1 },
                          label: {
                              color: markerText,
                              fontSize: 11,
                              position: 'insideEndTop',
                              formatter: () =>
                                  isolate(
                                      formatDecimal(String(drift.value.walked), {
                                          decimals: props.decimals,
                                          locale: locale.value,
                                      }),
                                  ),
                          },
                          data: [{ yAxis: drift.value.walked }],
                      },
            },
        ],
    };
}

function render() {
    if (!host.value) return;
    if (!chart.value) chart.value = echarts.init(host.value, LETTERS, { renderer: 'canvas' });
    chart.value.setOption(buildOption(), true);
}

onMounted(() => {
    render();
    resizeObserver = new ResizeObserver(() => chart.value?.resize());
    resizeObserver.observe(host.value);
});

onBeforeUnmount(() => {
    resizeObserver?.disconnect();
    chart.value?.dispose();
    chart.value = null;
});

watch(() => [props.steps, locale.value, ui.resolvedTheme], render, { deep: true });
</script>

<template>
    <div class="waterfall" :class="{ 'waterfall--still': reducedMotion() }">
        <div ref="host" class="waterfall__canvas" :style="{ height: `${height}px` }" role="img" :aria-label="label" />

        <div class="sr-only">
            <table>
                <caption>{{ label }}</caption>
                <tbody>
                    <tr v-for="step in walked" :key="step.id">
                        <th scope="row">{{ signedLabel(step) }}</th>
                        <td>{{ step.span === null ? '—' : figure(amountOf(step), currency) }}</td>
                    </tr>
                </tbody>
            </table>
        </div>
    </div>
</template>

<style scoped>
.waterfall {
    width: 100%;
    animation: waterfall-in var(--motion-reveal) ease-out both;
}
/* The canvas appears; the figures in it never move. */
@keyframes waterfall-in {
    from {
        opacity: 0;
    }
    to {
        opacity: 1;
    }
}
.waterfall--still {
    animation: none;
}
@media (prefers-reduced-motion: reduce) {
    .waterfall {
        animation: none;
    }
}
.waterfall__canvas {
    width: 100%;
}
</style>
