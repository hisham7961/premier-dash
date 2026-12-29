<script setup>
/* How a followed thing stands, as one shape: full where it was seen on time, a clock hand where it is late, a cross where nobody can open it, hatched where it was never seen, and a bare ring where it rests. */
import { STANDS } from '../../../lib/strategy/look.js';

defineProps({ code: { type: String, required: true }, size: { type: Number, default: 20 } });
</script>

<template>
  <svg viewBox="0 0 20 20" :width="size" :height="size" aria-hidden="true" class="mark" :class="[`hue-${STANDS[code]?.hue ?? 'graphite'}`, `is-${STANDS[code]?.mark ?? 'rests'}`]">
    <circle cx="10" cy="10" r="8.500" />
    <path v-if="STANDS[code]?.mark === 'late'" d="M10 5v5l3.500 2.500" />
    <path v-else-if="STANDS[code]?.mark === 'out'" d="M7 7l6 6M13 7l-6 6" />
    <path v-else-if="STANDS[code]?.mark === 'held'" d="M8 7v6M12 7v6" />
    <path v-else-if="STANDS[code]?.mark === 'asks'" d="M10 6.500v7M6.500 10h7" />
  </svg>
</template>

<style scoped>
.mark { flex: none; fill: none; stroke: var(--hue); stroke-width: 2.500; stroke-linecap: round; stroke-linejoin: round; }
.is-lit { fill: var(--hue); }
.is-open { stroke-dasharray: 3 3; }
.is-rests { stroke: var(--rest-lit); }
</style>
