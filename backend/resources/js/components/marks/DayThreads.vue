<script setup>
/*
 * Days of one matter as beads at their places on a line, each with a thread to the middle of the column that tells it. The columns stand under it on
 * the page, equally wide; here are the places alone. Time runs from left to right in both languages.
 */
defineProps({
    /** `[{ day, at, middle, isSeen? }]`: the place on the line and that of its column, in percent. `isSeen` is an open bead: it stands, and nothing was done. */
    days: { type: Array, required: true },
});
</script>

<template>
  <div class="threads" aria-hidden="true">
    <svg viewBox="0 0 100 40" preserveAspectRatio="none">
      <line x1="0" y1="6" x2="100" y2="6" />
      <path v-for="one in days" :key="one.day" :d="`M${one.at} 6 C${one.at} 26 ${one.middle} 18 ${one.middle} 40`" />
    </svg>
    <i v-for="one in days" :key="one.day" :class="{ 'is-open': one.isSeen }" :style="{ '--at': one.at }" />
  </div>
</template>

<style scoped>
.threads { position: relative; direction: ltr; }
.threads svg { display: block; width: 100%; height: 40px; overflow: visible; }
.threads line, .threads path { fill: none; stroke: var(--teal); stroke-width: 1.5; vector-effect: non-scaling-stroke; }
.threads path { stroke: var(--text-3); }
.threads i { position: absolute; top: 6px; left: clamp(6px, calc(var(--at) * 1%), calc(100% - 6px)); width: 12px; height: 12px; translate: -50% -50%; border-radius: var(--corner-pill); background: var(--teal); }
.threads i.is-open { background: var(--tile); box-shadow: inset 0 0 0 3px var(--teal); }
</style>
