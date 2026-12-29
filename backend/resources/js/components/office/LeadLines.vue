<script setup>
/* The thin lines from the floors of the building, or from somebody's sign, to the plates with their names. The first point of a floor is marked. */
defineProps({
    /** `[{ id, points: [[x, y], …], chosen, short }]`, in pixels of the picture they are laid over (`lib/workforce/plates.js`). */
    lines: { type: Array, required: true },
});
</script>

<template>
  <svg class="leads" aria-hidden="true" focusable="false">
    <g v-for="line in lines" :key="line.id" class="leads__one" :class="{ 'leads__one--chosen': line.chosen, 'leads__one--short': line.short }">
      <polyline :points="line.points.join(' ')" /><circle v-if="!line.short" :cx="line.points[0][0]" :cy="line.points[0][1]" r="3.6" />
    </g>
  </svg>
</template>

<style scoped>
.leads { position: absolute; inset: 0; width: 100%; height: 100%; pointer-events: none; }
.leads__one polyline { fill: none; stroke: var(--hq-brass); stroke-width: 1.5; stroke-linejoin: round; }
.leads__one circle { fill: var(--hq-brass); stroke: var(--hq-sign-paper); stroke-width: 1.4; }
.leads__one--short polyline { stroke: var(--hq-sign-paper); filter: drop-shadow(0 0 1.5px rgb(6 30 40 / 0.9)); }
.leads__one--chosen polyline { stroke-width: 2.4; }
</style>
