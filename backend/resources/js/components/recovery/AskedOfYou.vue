<script setup>
/* What somebody has to do or to reckon with before a recovery goes on, because nothing here does it for them. */
import { isolateFigures } from '../figureText.js';

defineProps({
    title: { type: String, required: true },
    lines: { type: Array, required: true },
});
</script>

<template>
  <div class="asked" role="status">
    <p class="asked__title">{{ title }}</p>
    <p v-if="lines.length === 1">{{ isolateFigures(lines[0]) }}</p>
    <ul v-else><li v-for="line in lines" :key="line">{{ isolateFigures(line) }}</li></ul>
  </div>
</template>

<style scoped>
.asked {
    padding: var(--space-3) var(--space-4);
    font-size: var(--type-1);
    line-height: var(--leading-body);
    color: var(--text);
    background: var(--warning-tint);
    border: 1px solid color-mix(in srgb, var(--warning) 28%, transparent);
    border-radius: var(--radius-md);
}
.asked p, .asked ul { margin: 0; max-width: 52rem; }
.asked ul { padding-inline-start: var(--space-4); }
.asked .asked__title { font-weight: 500; }
</style>
