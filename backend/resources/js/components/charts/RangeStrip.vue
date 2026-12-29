<script setup>
/*
 * The whole of a long row under a stretch of it: which stretch the drawing above shows, and the way to another.
 * Two handles set its ends and the middle carries it along, by mouse, finger or arrow keys.
 */
import { computed, ref } from 'vue';
import { isolateFigures } from '../figureText.js';
import { linePath, FIELD } from './lines.js';
import { percent, reach } from './scale.js';
import { useI18n } from '../../i18n/index.js';

const props = defineProps({
    values: { type: Array, required: true },
    names: { type: Array, default: () => [] },
    /** A stretch is never shorter. */
    least: { type: Number, default: 5 },
});
/** `[first, last]`, both within it. */
const span = defineModel({ type: Array, required: true });

const { t } = useI18n();
const host = ref(null);
const count = computed(() => props.values.length);
const path = computed(() => linePath(props.values, reach(props.values), 'step'));
const from = computed(() => span.value[0] / count.value);
const to = computed(() => (span.value[1] + 1) / count.value);
let held = null;

const clamp = (value, low, high) => Math.min(high, Math.max(low, value));
function set(part, by, [first, last] = span.value) {
    const most = count.value - 1;
    if (part === 'from') span.value = [clamp(first + by, 0, last - props.least + 1), last];
    else if (part === 'to') span.value = [first, clamp(last + by, first + props.least - 1, most)];
    else { const shift = clamp(by, -first, most - last); span.value = [first + shift, last + shift]; }
}
function hold(part, event) {
    held = { part, x: event.clientX, span: [...span.value], wide: host.value.getBoundingClientRect().width };
    event.currentTarget.setPointerCapture?.(event.pointerId);
}
function drag(event) { if (held) set(held.part, Math.round(((event.clientX - held.x) / held.wide) * count.value), held.span); }
function key(part, event) {
    const by = { ArrowRight: 1, ArrowUp: 1, ArrowLeft: -1, ArrowDown: -1, PageUp: 10, PageDown: -10 }[event.key];
    if (!by) return;
    event.preventDefault();
    set(part, by);
}
const parts = computed(() => [
    { part: 'from', label: t('chart.kit.from'), now: span.value[0] },
    { part: 'to', label: t('chart.kit.to'), now: span.value[1] },
]);
</script>

<template>
  <div ref="host" class="strip" dir="ltr" role="group" :aria-label="t('chart.kit.stretch')">
    <svg :viewBox="`0 0 ${FIELD} ${FIELD}`" preserveAspectRatio="none" aria-hidden="true"><path :d="path" /></svg>
    <div class="strip__held" :style="{ insetInlineStart: percent(from), inlineSize: percent(to - from) }" @pointerdown="hold('both', $event)" @pointermove="drag" @pointerup="held = null" @pointercancel="held = null" />
    <button
      v-for="one in parts" :key="one.part" type="button" class="strip__end" :style="{ insetInlineStart: percent(one.part === 'from' ? from : to) }" role="slider"
      :aria-label="one.label" aria-valuemin="1" :aria-valuemax="count" :aria-valuenow="one.now + 1" :aria-valuetext="isolateFigures(names[one.now] ?? String(one.now + 1))"
      @pointerdown="hold(one.part, $event)" @pointermove="drag" @pointerup="held = null" @pointercancel="held = null" @keydown="key(one.part, $event)"
    />
  </div>
</template>

<style scoped>
.strip { position: relative; block-size: 36px; margin-block-start: var(--space-2); border-radius: var(--corner-small); background: color-mix(in srgb, var(--ring-rest) 45%, transparent); touch-action: pan-y; }
.strip svg { position: absolute; inset: 4px 0; inline-size: 100%; block-size: calc(100% - 8px); overflow: visible; }
.strip path { fill: none; stroke: var(--b, var(--edge)); stroke-width: 1.8; vector-effect: non-scaling-stroke; }
.strip__held { position: absolute; inset-block: 0; border-radius: var(--corner-small); background: color-mix(in srgb, var(--text) 9%, transparent); cursor: grab; }
.strip__held:active { cursor: grabbing; }
.strip__end { position: absolute; inset-block: 0; inline-size: 24px; margin-inline-start: -12px; padding: 0; border: 0; background: none; cursor: ew-resize; touch-action: none; }
.strip__end::before { content: ''; position: absolute; inset-block: 6px; inset-inline: 9px; border-radius: 3px; background: var(--bone); }
.strip__end:focus-visible { outline: 0; }
.strip__end:focus-visible::before { outline: 2px solid var(--signal-ink); outline-offset: 2px; }
@media (pointer: coarse) { .strip { block-size: 44px; } .strip__end { inline-size: 44px; margin-inline-start: -22px; } .strip__end::before { inset-inline: 19px; } }
</style>
