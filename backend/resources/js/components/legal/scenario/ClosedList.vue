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
.more { margin-block-start: var(--space-2); font-size: var(--type-1); line-height: var(--leading-read); }
.more summary { width: fit-content; min-height: 44px; padding-block: var(--space-2); font-weight: var(--weight-word); color: var(--text-2); cursor: pointer; }
.more ul { margin: 0; padding-inline-start: var(--space-5); color: var(--text); overflow-wrap: anywhere; }
</style>
