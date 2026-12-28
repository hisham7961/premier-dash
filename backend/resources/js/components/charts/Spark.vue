<script setup>
/*
 * The course of a figure in the space of a word: which way, and how steadily. It carries no numbers, so whoever uses it
 * writes one beside it. A missing figure is a gap. Its foot is the lowest of its own figures and not nought, which it may
 * be because it has no axis anybody could read a proportion from. `scale` gives it the scale of its neighbours.
 */
import { computed } from 'vue';
import { FIELD, linePath } from './lines.js';
import { down, known, percent, reach } from './scale.js';

const props = defineProps({
    values: { type: Array, default: () => [] },
    width: { type: [Number, String], default: 104 },
    height: { type: Number, default: 26 },
    colour: { type: String, default: 'var(--text)' },
    label: { type: String, default: '' },
    scale: { type: Object, default: null },
    shape: { type: String, default: 'step' },
    /** The place somebody points to in the drawing around it. */
    at: { type: Number, default: null },
});

const own = computed(() => props.scale ?? reach(props.values, { zero: false }));
const path = computed(() => linePath(props.values, own.value, props.shape));
const last = computed(() => props.values.findLastIndex((value) => known(value) !== null));
const dot = computed(() => {
    const index = props.at !== null && known(props.values[props.at]) !== null ? props.at : last.value;

    return index < 0 ? null : { x: props.at === index || props.shape !== 'step' ? (index + 0.5) / props.values.length : (index + 1) / props.values.length, y: down(props.values[index], own.value) };
});
</script>

<template>
  <span v-if="path" class="spark" dir="ltr" role="img" :aria-label="label" :style="{ inlineSize: typeof width === 'number' ? `${width}px` : width, blockSize: `${height}px` }">
    <svg :viewBox="`0 0 ${FIELD} ${FIELD}`" preserveAspectRatio="none" aria-hidden="true" focusable="false"><path :d="path" :stroke="colour" /></svg>
    <i v-if="dot" :style="{ insetInlineStart: percent(dot.x), insetBlockStart: percent(dot.y), background: colour }" />
  </span>
  <span v-else class="spark spark--none" :aria-label="label">—</span>
</template>

<style scoped>
.spark { position: relative; display: inline-block; vertical-align: middle; max-inline-size: 100%; }
.spark svg { position: absolute; inset: 0; inline-size: 100%; block-size: 100%; overflow: visible; }
.spark path { fill: none; stroke-width: 1.75; stroke-linejoin: round; vector-effect: non-scaling-stroke; }
.spark i { position: absolute; inline-size: 6px; block-size: 6px; margin: -3px 0 0 -3px; border-radius: 50%; }
.spark--none { color: var(--text-3); }
</style>
