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
const tall = computed(() => props.lit.length * HIGH + 20);
const floors = computed(() => props.lit.map((share, index) => ({ index, y: tall.value - 9 - (index + 1) * HIGH, lights: share > 0 ? Math.max(1, Math.round(share * WINDOWS)) : 0 })));
</script>

<template>
  <svg class="front" :height="height" :viewBox="`0 0 120 ${tall}`" preserveAspectRatio="xMidYMax meet" aria-hidden="true" focusable="false">
    <rect class="front__ground" x="0" :y="tall - 5" width="120" height="5" rx="2.5" />
    <path class="front__step" :d="`M12 ${tall - 9}H116L119 ${tall - 5}H8Z`" />
    <g v-for="floor in floors" :key="floor.index">
      <rect class="front__wall" x="20" :y="floor.y" width="92" :height="HIGH" />
      <rect v-for="n in WINDOWS" :key="n" class="front__window" :class="{ 'front__window--lit': n <= floor.lights }" :x="23 + (n - 1) * 17.6" :y="floor.y + 3.4" width="16.2" height="15.6" rx="1" />
      <rect class="front__edge" x="17" :y="floor.y + HIGH - 1.4" width="98" height="2.8" rx="1.4" />
    </g>
    <rect class="front__side" x="3" y="10" width="19" :height="tall - 17" rx="1.5" />
    <rect class="front__soffit" x="18" y="7" width="98" height="3" />
    <rect class="front__roof" x="14" y="4" width="106" height="4" rx="2" />
  </svg>
</template>

<style scoped>
.front { display: block; max-width: 100%; }
.front__ground { fill: var(--hq-plan-shade); }
.front__step { fill: var(--hq-plan-board); }
.front__roof, .front__edge { fill: color-mix(in srgb, var(--hq-sign-busy) 58%, var(--hq-on-day)); }
.front__soffit { fill: var(--hq-plan-wood); }
.front__side { fill: var(--hq-plan-wood-lit); }
.front__wall { fill: var(--hq-plan-room); }
.front__window { fill: var(--hq-plan-glass); }
.front__window--lit { fill: var(--hq-plan-lamp); }
</style>
