<script setup>
/*
 * The course of a figure in the space of a word: which way, and how steadily. It carries no numbers, so whoever uses it
 * writes one beside it. A missing figure is a gap. Its foot is the lowest of its own figures and not nought, which it may
 * be because it has no axis anybody could read a proportion from. `scale` gives it the scale of its neighbours.
 */
import { computed, useId } from 'vue';
import { FIELD, areaPath, linePath } from './lines.js';
import { down, known, percent, reach } from './scale.js';

const props = defineProps({
    values: { type: Array, default: () => [] },
    width: { type: [Number, String], default: 104 },
    height: { type: Number, default: 26 },
    colour: { type: String, default: 'var(--text)' },
    /** The ground under it filled. */
    area: { type: Boolean, default: false },
    label: { type: String, default: '' },
    scale: { type: Object, default: null },
    shape: { type: String, default: 'step' },
    /** The place somebody points to in the drawing around it. */
    at: { type: Number, default: null },
});

const own = computed(() => props.scale ?? reach(props.values, { zero: false }));
const path = computed(() => linePath(props.values, own.value, props.shape));
const ground = computed(() => (props.area ? areaPath(props.values, own.value, props.shape) : null));
const id = `spark-${useId()}`;
const last = computed(() => props.values.findLastIndex((value) => known(value) !== null));
const dot = computed(() => {
    const index = props.at !== null && known(props.values[props.at]) !== null ? props.at : last.value;

    return index < 0 ? null : { x: props.at === index || props.shape !== 'step' ? (index + 0.5) / props.values.length : (index + 1) / props.values.length, y: down(props.values[index], own.value) };
});
</script>

<template>
  <span v-if="path" class="spark" dir="ltr" role="img" :aria-label="label" :style="{ inlineSize: typeof width === 'number' ? `${width}px` : width, blockSize: `${height}px` }">
    <svg :viewBox="`0 0 ${FIELD} ${FIELD}`" preserveAspectRatio="none" aria-hidden="true" focusable="false"><template v-if="ground"><defs><linearGradient :id="id" x1="0" y1="0" x2="0" y2="1"><stop offset="0" :style="{ stopColor: colour, stopOpacity: 0.6 }" /><stop offset="1" :style="{ stopColor: colour, stopOpacity: 0.06 }" /></linearGradient></defs><path class="spark__ground" :d="ground" :fill="`url(#${id})`" /></template><path class="spark__line" :d="path" :stroke="colour" /></svg>
    <i v-if="dot" :style="{ insetInlineStart: percent(dot.x), insetBlockStart: percent(dot.y), background: colour }" />
  </span>
  <span v-else class="spark spark--none" :aria-label="label">—</span>
</template>

<style scoped>
.spark { position: relative; display: inline-block; vertical-align: middle; max-inline-size: 100%; }
.spark svg { position: absolute; inset: 0; inline-size: 100%; block-size: 100%; overflow: visible; }
.spark__line { fill: none; stroke-width: 2.4; stroke-linejoin: round; stroke-linecap: round; vector-effect: non-scaling-stroke; }
.spark i { position: absolute; inline-size: 8px; block-size: 8px; margin: -4px 0 0 -4px; border-radius: 50%; box-shadow: 0 0 0 2.5px var(--behind, var(--tile)); }
.spark--none { color: var(--text-3); }
</style>
