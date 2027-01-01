<script setup>
/*
 * So many threads out of one point at the start of the piece that end open at its other edge: what somebody could still say, beside the place it is said in.
 *
 *     <OpenThreads :n="6" hue="orchid" />
 *
 * It fills the place it is given and says nothing to whoever hears the page: what is open is named beside it.
 */
defineProps({ n: { type: Number, required: true }, hue: { type: String, default: 'chalk' } });
/** Down from the point and out to the edge, the lowest at the foot. */
const threadTo = (y) => `M 0 0 C 0 ${y}, ${6 + y / 8} ${y}, 100 ${y}`;
</script>

<template>
  <svg class="threads mirror" :class="`hue-${hue}`" viewBox="0 0 100 100" preserveAspectRatio="none" aria-hidden="true"><path v-for="nth in n" :key="nth" vector-effect="non-scaling-stroke" :d="threadTo(100 - (n - nth) * (56 / n))" /></svg>
</template>

<style scoped>
.threads { display: block; overflow: visible; }
.threads path { fill: none; stroke: var(--hue); stroke-width: 2; stroke-dasharray: 2 8; stroke-linecap: round; }
</style>
