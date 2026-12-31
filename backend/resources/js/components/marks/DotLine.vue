<script setup>
/*
 * So many things on one line, a dot for each, in a list where every row has its own line and all are on one measure: what a row has more than the
 * one it follows is lit, at the end of the line. The figure stands beside it.
 */
defineProps({
    count: { type: Number, required: true },
    /** How many of them came with this row. */
    added: { type: Number, default: 0 },
    /** The most of any row of the list. */
    most: { type: Number, required: true },
    /** The row that holds now: all of it is lit. */
    lit: { type: Boolean, default: false },
});
const STEP = 12;
</script>

<template>
  <svg v-if="count > 0" class="dotline" :viewBox="`0 0 ${count * STEP} ${STEP}`" :style="{ '--share': count / most, '--full': `${most * STEP}px` }" aria-hidden="true">
    <line v-if="count > added" :x1="STEP / 2" :x2="(count - added) * STEP" :y1="STEP / 2" :y2="STEP / 2" :class="{ 'is-lit': lit }" />
    <line v-if="added > 0" :x1="(count - added + 0.5) * STEP" :x2="count * STEP" :y1="STEP / 2" :y2="STEP / 2" class="is-lit" />
  </svg>
</template>

<style scoped>
.dotline { display: block; inline-size: calc(min(100%, var(--full)) * var(--share)); block-size: auto; }
.dotline line { fill: none; stroke: var(--text-3); stroke-width: 7; stroke-linecap: round; stroke-dasharray: 0 12; }
.dotline .is-lit { stroke: var(--sky); }
:global([dir='rtl'] .dotline) { scale: -1 1; }
</style>
