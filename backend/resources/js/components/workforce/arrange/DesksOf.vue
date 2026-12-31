<script setup>
/* The desks of one version of the office: a dot for each, on one measure for the whole list, and those this version added lit. */
defineProps({
    count: { type: Number, required: true },
    /** How many of them this version added. */
    added: { type: Number, default: 0 },
    /** The largest version of the list. */
    most: { type: Number, required: true },
    /** The version that is in force: all its desks are lit. */
    lit: { type: Boolean, default: false },
});
const STEP = 12;
</script>

<template>
  <svg v-if="count > 0" class="desks" :viewBox="`0 0 ${count * STEP} ${STEP}`" :style="{ '--share': count / most, '--full': `${most * STEP}px` }" aria-hidden="true">
    <line v-if="count > added" :x1="STEP / 2" :x2="(count - added) * STEP" :y1="STEP / 2" :y2="STEP / 2" :class="{ 'is-lit': lit }" />
    <line v-if="added > 0" :x1="(count - added + 0.5) * STEP" :x2="count * STEP" :y1="STEP / 2" :y2="STEP / 2" class="is-lit" />
  </svg>
</template>

<style scoped>
.desks { display: block; inline-size: calc(min(100%, var(--full)) * var(--share)); block-size: auto; }
.desks line { fill: none; stroke: var(--text-3); stroke-width: 7; stroke-linecap: round; stroke-dasharray: 0 12; }
.desks .is-lit { stroke: var(--sky); }
:global([dir='rtl'] .desks) { scale: -1 1; }
</style>
