<script setup>
/* While an answer is being made: threads that run together, for as long as it takes and no longer. It claims no share of what is done. */
defineProps({ label: { type: String, required: true } });
const MATTERS = ['violet', 'azure', 'teal', 'orchid', 'amber'];
const way = (i) => `M0 ${10 + i * 11}C60 ${4 + i * 14} 90 ${32 + (i - 2) * 5} 150 ${32 + (i - 2) * 4}S260 ${32 + (i - 2) * 3} 300 32`;
</script>

<template>
  <div class="thinks">
    <svg class="thinks__water" viewBox="0 0 312 64" role="progressbar" :aria-label="label">
      <g v-for="(hue, i) in MATTERS" :key="hue"><path :d="way(i)" class="thinks__bed" /><path :d="way(i)" pathLength="100" class="thinks__run" :style="{ stroke: `var(--${hue}-hue)`, animationDelay: `${i * -260}ms` }" /></g>
      <circle cx="303" cy="32" r="8" class="thinks__end" />
    </svg>
    <p aria-hidden="true">{{ label }}</p>
  </div>
</template>

<style scoped>
.thinks { display: grid; gap: var(--space-2); max-inline-size: 312px; color: var(--text-2); font-size: var(--type-1); }
.thinks p { margin: 0; }
.thinks__water { display: block; inline-size: 100%; overflow: visible; }
html[dir='rtl'] .thinks__water { transform: scaleX(-1); }
.thinks path { fill: none; stroke-width: 3; stroke-linecap: round; }
.thinks__bed { stroke: var(--ring-rest); }
.thinks__run { stroke-dasharray: 34 66; animation: thinks 1.6s linear infinite; }
.thinks__end { fill: var(--now); }
@keyframes thinks { from { stroke-dashoffset: 100; } to { stroke-dashoffset: 0; } }
@media (prefers-reduced-motion: reduce) { .thinks__run { animation: none; stroke-dasharray: none; } }
</style>
