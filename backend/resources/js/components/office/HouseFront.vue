<script setup>
/* The front of a house, floor over floor, with as many windows lit as people work behind them. No model is needed for it. */
import { computed } from 'vue';

const props = defineProps({
    /** Its floors from the ground up, each with the share of its people who work now, 0 to 1. */
    lit: { type: Array, required: true },
    height: { type: Number, default: 120 },
});
const WINDOWS = 5;
const HIGH = 22;
const tall = computed(() => props.lit.length * HIGH + 16);
const floors = computed(() => props.lit.map((share, index) => ({ index, y: tall.value - 8 - (index + 1) * HIGH, lights: share > 0 ? Math.max(1, Math.round(share * WINDOWS)) : 0 })));
</script>

<template>
  <svg class="front" :height="height" :viewBox="`0 0 96 ${tall}`" preserveAspectRatio="xMidYMax meet" aria-hidden="true" focusable="false">
    <rect class="front__ground" x="0" :y="tall - 6" width="96" height="3" rx="1.5" />
    <rect class="front__roof" x="6" y="2" width="84" height="5" rx="1.5" />
    <g v-for="floor in floors" :key="floor.index">
      <rect class="front__wall" x="10" :y="floor.y" width="76" :height="HIGH" />
      <rect v-for="n in WINDOWS" :key="n" class="front__window" :class="{ 'front__window--lit': n <= floor.lights }" :x="14 + (n - 1) * 14" :y="floor.y + 5" width="11" height="12" rx="1.5" />
      <line class="front__edge" x1="8" x2="88" :y1="floor.y + HIGH" :y2="floor.y + HIGH" />
    </g>
  </svg>
</template>

<style scoped>
.front { display: block; max-width: 100%; }
.front__ground { fill: var(--hq-plan-shade); }
.front__roof { fill: var(--hq-plan-wood); }
.front__wall { fill: var(--hq-plan-room); }
.front__edge { stroke: var(--hq-plan-wood); stroke-width: 1.4; }
.front__window { fill: var(--hq-plan-glass); }
.front__window--lit { fill: var(--hq-plan-lamp); }
</style>
