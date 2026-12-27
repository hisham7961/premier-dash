<script setup>
/*
 * A figure's shape, in the space of a word — V3 §45.
 *
 * Hand-drawn SVG rather than a chart library: a sparkline has no axes, no tooltip, no legend
 * and no interaction, so a canvas renderer and its resize observer would be several kilobytes
 * and a layout pass to draw six line segments. Twenty of these appear at once; ECharts cannot
 * be asked to do that cheaply, and §45 forbids a large dependency for a decorative effect.
 *
 * What it is for, and what it is not: a sparkline answers "which way, and how steadily" and
 * nothing else. It carries no numbers because at this size no number is legible, so one is
 * always printed beside it by whoever uses it. A reader who needs the figures reads the table.
 *
 * Two rules it keeps that a decorative sparkline does not:
 *
 *   - A missing value is a BREAK in the line, never a point at nought. The path is cut at a
 *     gap and resumes after it, which is the only honest way to draw a figure nobody measured.
 *   - The baseline is the series' own minimum, not zero, and the component says so by never
 *     claiming otherwise: it draws no axis and no zero line, so nothing in it can be read as a
 *     proportion. A proportion needs a full chart with a labelled axis starting at zero.
 */
import { computed } from 'vue';
import { endPoint, paths, readings } from '../lib/sparkline.js';

const props = defineProps({
    /** Decimal strings or numbers, oldest first; null or undefined where nothing was measured. */
    values: { type: Array, default: () => [] },
    width: { type: Number, default: 104 },
    height: { type: Number, default: 26 },
    /** A CSS colour. Defaults to the brand ink so it inherits the theme. */
    colour: { type: String, default: 'var(--brand-600)' },
    /** An accessible description; the shape alone says nothing to a screen reader. */
    label: { type: String, default: '' },
});

const box = computed(() => ({ width: props.width, height: props.height }));
const points = computed(() => readings(props.values));
const segments = computed(() => paths(points.value, box.value));
const lastPoint = computed(() => endPoint(points.value, box.value));
</script>

<template>
    <svg
        v-if="segments.length"
        class="spark"
        :width="width"
        :height="height"
        :viewBox="`0 0 ${width} ${height}`"
        role="img"
        :aria-label="label"
        focusable="false"
    >
        <path
            v-for="(segment, index) in segments"
            :key="index"
            :d="segment"
            fill="none"
            :stroke="colour"
            stroke-width="1.5"
            stroke-linecap="round"
            stroke-linejoin="round"
        />
        <!-- The latest reading, marked: a sparkline is read from its end. -->
        <circle v-if="lastPoint" :cx="lastPoint.x" :cy="lastPoint.y" r="2" :fill="colour" />
    </svg>
    <span v-else class="spark spark--none" :aria-label="label">—</span>
</template>

<style scoped>
.spark {
    display: block;
    overflow: visible;
}
.spark--none {
    color: var(--text-muted);
    font-size: var(--type-0);
    line-height: var(--leading-tight);
}
</style>
