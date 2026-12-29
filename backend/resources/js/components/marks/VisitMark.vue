<script setup>
/* What the last visit to a place found, as one shape: full where it was read, a cross where it is gone, half where something was held back, dashed where nobody was there, and a bare ring for a name, which is no place. */
defineProps({ look: { type: String, required: true } });
</script>

<template>
  <svg viewBox="0 0 22 22" width="22" height="22" aria-hidden="true" class="visit" :class="`is-${look}`"><circle cx="11" cy="11" :r="look === 'read' ? 11 : 9.5" /><path v-if="look === 'gone'" d="M7.500 7.500l7 7M14.500 7.500l-7 7" /><path v-else-if="look === 'held'" d="M11 1.500a9.500 9.500 0 0 1 0 19z" class="half" /></svg>
</template>

<style scoped>
.visit { stroke-width: 3; fill: none; stroke: var(--rest-lit); }
.is-read { stroke: none; fill: var(--teal-hue); }
.is-gone { stroke: var(--coral-hue); stroke-linecap: round; }
.is-held { stroke: var(--amber-hue); }
.half { fill: var(--amber-hue); stroke: none; }
.is-never { stroke-dasharray: 3 4; }
</style>
