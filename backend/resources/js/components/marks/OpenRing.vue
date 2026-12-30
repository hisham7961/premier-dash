<script setup>
/*
 * A thin ring that opens at its top for as long as a name takes there, so that the name stands in it and no line runs through. Its box
 * is its parent's. It is a picture only: the name is the parent's to write.
 */
defineProps({
    /** Half of the opening, in degrees. */
    open: { type: Number, default: 0 },
});
</script>

<template>
  <svg class="open-ring" aria-hidden="true"><circle cx="50%" cy="50%" r="50%" pathLength="360" :stroke-dasharray="`0 ${open} ${360 - 2 * open} ${open}`" /></svg>
</template>

<style scoped>
.open-ring { display: block; overflow: visible; fill: none; stroke: color-mix(in srgb, currentColor 32%, transparent); stroke-width: 1; transform: rotate(-90deg); }
</style>
