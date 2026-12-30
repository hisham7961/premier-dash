<script setup>
/*
 * The products of one brand on their shelf: a point for each, full and in the colour of the brand, and open for those that belong to
 * none. All shelves of a page take the same measure, so that they are read against each other. Where there are more than can be told
 * apart one point stands for several, and the page says for how many.
 *
 *     <WhatBelongs :held="12" :each="1" colour="#8b5cf6" />     <WhatBelongs :held="91" :each="1" open />
 */
defineProps({
    held: { type: Number, required: true },
    /** For how many products one point stands. */
    each: { type: Number, default: 1 },
    colour: { type: String, default: null },
    /** They belong to no brand. */
    open: { type: Boolean, default: false },
});
</script>

<template>
  <span class="points" :class="{ 'points--open': open }" :style="{ '--own': colour }" aria-hidden="true"><i v-for="n in Math.ceil(held / each)" :key="n" /></span>
</template>

<style scoped>
.points { display: flex; flex-wrap: wrap; gap: var(--space-1); }
.points i { box-sizing: border-box; inline-size: var(--bead, 20px); block-size: var(--bead, 20px); border-radius: var(--corner-pill); background: var(--own, var(--amber-hue)); }
.points--open i { border: 2px solid var(--amber-hue); background: none; }
@media (max-width: 640px) { .points i { inline-size: var(--bead, 14px); block-size: var(--bead, 14px); } }
</style>
