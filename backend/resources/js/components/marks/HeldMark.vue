<script setup>
/* Whether something is open to somebody: `open` whole, `ahead` hatched because it did not happen yet, `closed` a small ring. */
import { fillOf } from '../charts/looks.js';

defineProps({
    look: { type: String, required: true }, // open | ahead | closed
    hue: { type: String, default: 'orchid' },
});
</script>

<template>
  <svg viewBox="0 0 20 20" class="held" aria-hidden="true">
    <circle v-if="look === 'closed'" cx="10" cy="10" r="4" class="held__ring" />
    <circle v-else cx="10" cy="10" r="8" :fill="look === 'ahead' ? fillOf('hatch', hue) : `var(--${hue}-hue)`" />
  </svg>
</template>

<style scoped>
.held { display: inline-block; inline-size: var(--space-5); block-size: var(--space-5); vertical-align: middle; }
.held__ring { fill: none; stroke: var(--text-3); stroke-width: 1.5; }
</style>
