<script setup>
/*
 * What each kind of analysis looks like, as a mark: the shape its own page draws. Points on a stem, forces pressing on a middle, a field in four, two
 * axes, one way that parts in three, sums over each other. `isOpen` leaves its marks hollow: nothing was written into it yet.
 */
defineProps({
    kind: { type: String, required: true },
    isOpen: { type: Boolean, default: false },
});
/** The threads of a shape as paths and its marks as `[x, y, r]`, on a field of 64. */
const SHAPES = {
    swot: { lines: ['M32 6V58', 'M32 16H14', 'M32 26H52', 'M32 38H16', 'M32 48H46'], dots: [[12, 16, 5], [54, 26, 7], [13, 38, 7], [49, 48, 4]] },
    pestle: { lines: ['M32 6V58', 'M32 12H12', 'M32 20H52', 'M32 29H12', 'M32 37H52', 'M32 46H12', 'M32 54H52'], dots: [[10, 12, 4], [54, 20, 4], [10, 29, 4], [54, 37, 4], [10, 46, 4], [54, 54, 4]] },
    forces: { lines: ['M32 6V20', 'M7 26L20 29', 'M57 26L44 29', 'M15 56L24 43', 'M49 56L40 43'], dots: [[32, 33, 9], [32, 6, 3.5], [7, 26, 3.5], [57, 26, 3.5], [15, 56, 3.5], [49, 56, 3.5]] },
    bcg: { lines: ['M6 6H58V58H6Z', 'M32 6V58', 'M6 32H58'], dots: [[20, 19, 8], [45, 22, 4], [18, 46, 5], [46, 46, 3]] },
    positioning: { lines: ['M32 4V60', 'M4 32H60'], dots: [[46, 16, 6], [18, 24, 4], [22, 48, 4], [50, 44, 4]] },
    scenarios: { lines: ['M6 32H22', 'M22 32C36 32 36 12 52 12', 'M22 32H52', 'M22 32C36 32 36 52 52 52'], dots: [[6, 32, 4], [55, 12, 5], [55, 32, 5], [55, 52, 5]] },
    capital: { lines: ['M6 8V58', 'M6 16H54', 'M6 32H36', 'M6 48H22'], dots: [[56, 16, 5], [40, 32, 5], [26, 48, 5]] },
};
</script>

<template>
  <svg class="shape" :class="{ 'is-open': isOpen }" viewBox="0 0 64 64" aria-hidden="true">
    <path v-for="line in SHAPES[kind]?.lines ?? []" :key="line" :d="line" />
    <circle v-for="([x, y, r], at) in SHAPES[kind]?.dots ?? []" :key="at" :cx="x" :cy="y" :r="r" />
  </svg>
</template>

<style scoped>
.shape { display: block; flex: none; inline-size: var(--shape, 48px); block-size: var(--shape, 48px); overflow: visible; }
.shape path { fill: none; stroke: currentColor; stroke-width: 1.5; stroke-linecap: round; opacity: 0.55; }
.shape circle { fill: var(--mark, currentColor); stroke: var(--mark, currentColor); stroke-width: 1.5; }
.is-open circle { fill: var(--piece-ground, transparent); }
.is-open path { stroke-dasharray: 2 4; }
</style>
