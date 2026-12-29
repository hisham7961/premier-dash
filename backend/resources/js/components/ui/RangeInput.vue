<script setup>
/* How much of something, by hand: its value stands over the bead, and the ends say what they are. `<RangeInput v-model="days" :min="0" :max="90" :say="(n) => …" />` */
import { computed } from 'vue';
import { useFieldLabel } from '../../composables/useFieldLabel.js';

const props = defineProps({
    id: { type: String, default: null },
    min: { type: Number, default: 0 },
    max: { type: Number, default: 100 },
    step: { type: Number, default: 1 },
    disabled: { type: Boolean, default: false },
    say: { type: Function, default: String },
});
const value = defineModel({ type: Number, required: true });
const label = useFieldLabel();
const part = computed(() => (props.max > props.min ? (value.value - props.min) / (props.max - props.min) : 0));
</script>

<template>
  <div class="range" :class="{ 'range--off': disabled }" :style="{ '--part': part }">
    <output class="range__said" aria-hidden="true">{{ say(value) }}</output>
    <input :id="id" v-model.number="value" class="range__box" type="range" :min="min" :max="max" :step="step" :disabled="disabled" :aria-labelledby="$attrs['aria-label'] ? null : label" :aria-valuetext="say(value)" />
    <span class="range__ends" aria-hidden="true"><span>{{ say(min) }}</span><span>{{ say(max) }}</span></span>
  </div>
</template>

<style scoped>
.range { --bead: 26px; position: relative; display: grid; gap: var(--space-1); padding-block-start: var(--space-6); }
.range__said { position: absolute; inset-block-start: 0; inset-inline-start: calc(var(--bead) / 2 + (100% - var(--bead)) * var(--part)); translate: -50% 0; padding: var(--space-1) var(--space-3); border-radius: var(--corner-pill); background: var(--bone); color: var(--on-bone); font-size: var(--type-1); font-weight: var(--weight-name); white-space: nowrap; }
html[dir='rtl'] .range__said { translate: 50% 0; }
.range__box { position: relative; appearance: none; inline-size: 100%; block-size: var(--bead); margin: 0; background: none; cursor: grab; }
.range__box::before { content: ''; position: absolute; z-index: -1; inset-block: 8px; inset-inline: 0; border-radius: var(--corner-pill); background: linear-gradient(to right, var(--teal-b), var(--aqua-b)) left / calc(var(--bead) + (100% - var(--bead)) * var(--part)) 100% no-repeat, var(--well-lit); }
.range { isolation: isolate; }
html[dir='rtl'] .range__box::before { background-position: right; }
.range__box:active { cursor: grabbing; }
.range__box::-webkit-slider-thumb { appearance: none; inline-size: var(--bead); block-size: var(--bead); border: 6px solid var(--bone); border-radius: var(--corner-pill); background: var(--reached); box-shadow: 0 2px 8px rgb(0 0 0 / 0.3); }
.range__box::-moz-range-thumb { box-sizing: border-box; inline-size: var(--bead); block-size: var(--bead); border: 6px solid var(--bone); border-radius: var(--corner-pill); background: var(--reached); }
.range__box:focus-visible { outline: 2px solid var(--text); outline-offset: 4px; border-radius: var(--corner-pill); }
.range__ends { display: flex; justify-content: space-between; color: var(--text-3); font-size: var(--type-0); }
.range--off { --reached: var(--text-3); color: var(--on-shut); }
.range--off .range__box { cursor: not-allowed; }
.range--off .range__box::before { background: var(--hatched), var(--shut); }
</style>
