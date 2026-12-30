<script setup>
/*
 * How often a goal was reached: each capsule is the goal once. The first is the goal, with its edge drawn; what is over it
 * fills more of them. Under the goal, what is missing is hatched.
 */
import { computed } from 'vue';
const props = defineProps({ percent: { type: [String, Number], required: true }, hue: { type: String, default: 'lime' }, label: { type: String, required: true }, most: { type: Number, default: 6 } });
const times = computed(() => Math.max(0, Number(props.percent) / 100));
const count = computed(() => Math.min(props.most, Math.max(1, Math.ceil(times.value - 0.005))));
const all = computed(() => Array.from({ length: count.value }, (_, i) => Math.min(1, Math.max(0, times.value - i))));
</script>

<template>
  <div class="units" role="img" :aria-label="label" :class="`hue-${hue}`">
    <svg v-for="(full, i) in all" :key="i" aria-hidden="true" class="unit" :class="{ 'unit--goal': i === 0 }" :style="{ '--i': i }" width="100%" height="100%">
      <rect x="1" y="1" width="calc(100% - 2px)" height="calc(100% - 2px)" rx="14" :fill="'url(#hatch-plain)'" class="unit__rest" />
      <svg width="100%" height="100%" :y="`${(1 - full) * 100}%`"><rect width="100%" :height="`${full * 100}%`" rx="14" class="unit__full" /></svg>
    </svg>
  </div>
</template>

<style scoped>
.units { display: flex; gap: var(--space-2); block-size: var(--units, 72px); }
.unit { flex: 1; min-width: 0; border-radius: var(--corner-small); overflow: hidden; animation: up var(--time-slow) var(--spring) backwards; animation-delay: calc(var(--i) * 70ms); }
@keyframes up { from { opacity: 0; transform: translateY(12px); } }
.unit__rest { opacity: 0.5; }
.unit__full { fill: var(--hue); }
/* In a block of the colour itself the capsules are its ink. */
:is(.block, .on-signal) .unit__full { fill: var(--on); }
.unit--goal { outline: 2px solid var(--text); outline-offset: 2px; }
</style>
