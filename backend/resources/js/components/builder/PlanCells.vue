<script setup>
/** How many parts a template brings, as so many cells. Which part stands where is seen when it is made. */
defineProps({ count: { type: Number, required: true }, hue: { type: String, default: 'violet' } });
</script>

<template>
  <span class="plan" :class="`hue-${hue}`" aria-hidden="true"><i v-for="n in Math.max(4, Math.ceil(count / 4) * 4)" :key="n" :class="{ 'is-on': n <= count }" /></span>
</template>

<style scoped>
.plan { display: grid; grid-template-columns: repeat(4, minmax(0, 1fr)); grid-auto-rows: minmax(26px, 1fr); gap: var(--space-1); min-block-size: 58px; }
.plan i { border-radius: var(--corner-mark); background: repeating-linear-gradient(115deg, var(--rest-lit) 0 2px, transparent 2px 8px); }
.plan .is-on { background: var(--hue); }
</style>
