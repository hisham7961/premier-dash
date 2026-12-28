<script setup>
/*
 * Permissions as they can be counted: one bead each, in the order of the catalogue. Filled is held, a ring is not; half is held for
 * some of the companies, hatched is held and opens nothing. What is sensitive is coral, and what somebody has just changed here
 * wears a ring. The figure and the words beside it say the same.
 */
defineProps({
    /** `{ key, stands: 'open' | 'some' | 'vain' | 'closed', sensitive, changed }` */
    items: { type: Array, required: true },
    size: { type: Number, default: 14 },
});
</script>

<template>
  <span class="dots" :style="{ '--bead': `${size}px` }" aria-hidden="true"><i v-for="one in items" :key="one.key" class="dot" :class="[`dot--${one.stands}`, { 'dot--grave': one.sensitive, 'dot--changed': one.changed }]" /></span>
</template>

<style scoped>
.dots { display: flex; flex-wrap: wrap; gap: calc(var(--bead) * 0.36); }
.dot { --hue-of: var(--teal-hue); flex: none; box-sizing: border-box; inline-size: var(--bead); block-size: var(--bead); border-radius: var(--corner-pill); }
.dot--grave { --hue-of: var(--coral-hue); }
.dot--open { background: var(--hue-of); }
.dot--closed { border: 1.6px solid color-mix(in srgb, var(--edge) 70%, transparent); }
.dot--closed.dot--grave { border-color: color-mix(in srgb, var(--coral-hue) 60%, transparent); }
.dot--some { background: linear-gradient(to top, var(--hue-of) 50%, transparent 50%); border: 1.6px solid var(--hue-of); }
.dot--vain { background: repeating-linear-gradient(45deg, var(--hue-of) 0 2px, transparent 2px 4px); }
.dot--changed { outline: 2px solid var(--now); outline-offset: 2px; }
</style>
