<script setup>
/* A list for whoever asks: closed, with a title that says how many it holds. */
import { isolateFigures } from '../../figureText.js';

defineProps({
    title: { type: String, required: true },
    items: { type: Array, required: true },
});
</script>

<template>
  <details v-if="items.length > 0" class="more">
    <summary>{{ title }}</summary>
    <ul>
      <li v-for="item in items" :key="item">{{ isolateFigures(item) }}</li>
    </ul>
  </details>
</template>

<style scoped>
.more { margin-block-start: 8px; font-size: 13.5px; line-height: 1.8; }
.more summary { min-height: 36px; padding: 6px 4px; font-weight: 600; color: var(--brand-ink); cursor: pointer; }
.more ul { margin: 0; padding-inline-start: 24px; color: var(--text); overflow-wrap: anywhere; }
</style>
