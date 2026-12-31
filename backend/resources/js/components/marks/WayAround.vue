<script setup>
/*
 * A way that leaves a road at the top of its box, runs beside it and comes back at the foot, as broad as what went along it. The box is 96 wide
 * and 100 high whatever its size, and turns with the reading. It is a picture only: the words stand beside it.
 *
 *     <WayAround class="hue-coral" :from="48" :broad="11" />
 */
import { computed } from 'vue';

const props = defineProps({ /** Where the road begins, of 96. */ from: { type: Number, required: true }, broad: { type: Number, required: true } });
const OUT = 6;
const path = computed(() => {
    const [a, b, c, d] = [props.from, props.from + props.broad, OUT, OUT + props.broad];

    return `M${a},0C${a},30 ${c},12 ${c},42L${c},58C${c},88 ${a},70 ${a},100L${b},100C${b},70 ${d},88 ${d},58L${d},42C${d},12 ${b},30 ${b},0Z`;
});
</script>

<template>
  <svg class="around" viewBox="0 0 96 100" preserveAspectRatio="none" aria-hidden="true"><path :d="path" /></svg>
</template>

<style scoped>
.around path { fill: var(--hue); }
[dir='rtl'] .around { transform: scaleX(-1); }
</style>
