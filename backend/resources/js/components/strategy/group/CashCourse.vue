<script setup>
/*
 * Money month after month, summed from the first of them: under the line it is still out, over it it came back. A picture only: the months stand in
 * figures beside it.
 */
import { computed } from 'vue';

const props = defineProps({
    /** Sums so far, in order; null where one is not known. */
    values: { type: Array, required: true },
});
const top = computed(() => Math.max(0, ...props.values.map((one) => Number(one ?? 0))));
const whole = computed(() => top.value - Math.min(0, ...props.values.map((one) => Number(one ?? 0))));
const bars = computed(() => props.values.map((one) => {
    const value = Number(one ?? 0);

    return whole.value > 0 ? { isOut: value < 0, from: ((top.value - Math.max(0, value)) / whole.value) * 100, tall: (Math.abs(value) / whole.value) * 100 } : null;
}));
</script>

<template>
  <span class="course" aria-hidden="true"><i class="course__line" :style="{ insetBlockStart: `${whole > 0 ? (top / whole) * 100 : 50}%` }" /><span v-for="(bar, index) in bars" :key="index"><i v-if="bar" :class="{ 'is-out': bar.isOut }" :style="{ insetBlockStart: `${bar.from}%`, blockSize: `${bar.tall}%` }" /></span></span>
</template>

<style scoped>
.course { position: relative; display: flex; gap: var(--space-1); block-size: 120px; }
.course > span { position: relative; flex: 1 1 0; }
.course > span i { position: absolute; inset-inline: 0; min-block-size: 2px; border-radius: var(--corner-mark); background: repeating-linear-gradient(135deg, var(--teal-hue) 0 3px, transparent 3px 6px); }
.course > span i.is-out { background: repeating-linear-gradient(135deg, var(--coral-hue) 0 3px, transparent 3px 6px); }
.course__line { position: absolute; inset-inline: 0; block-size: 1px; background: var(--text-3); }
</style>
