<script setup>
/* One rate on one amount, drawn as what it is: so many of every hundred, over the rate, the name and what it was charged on. */
import FigureText from '../../ui/FigureText.vue';
import Hundred from '../../marks/Hundred.vue';
import { isolateFigures } from '../../figureText.js';
import { percentText } from '../../../lib/agreements.js';

defineProps({
    rate: { type: [String, Number], required: true },
    name: { type: String, required: true },
    base: { type: Object, required: true },
});
</script>

<template>
  <div class="one">
    <Hundred :value="rate" :across="25" hue="sky" open :label="`${name} ${percentText(rate)}`" />
    <p><b class="num">{{ percentText(rate) }}</b> <span>{{ isolateFigures(name) }}</span> <FigureText :metric="base" /></p>
  </div>
</template>

<style scoped>
.one { display: grid; gap: var(--space-4); }
.one p { display: flex; flex-wrap: wrap; align-items: baseline; gap: 0 var(--space-3); margin: 0; font-size: var(--type-2); color: var(--text-2); }
.one b { font-size: var(--type-4); font-weight: var(--weight-lead); color: var(--text); }
</style>
