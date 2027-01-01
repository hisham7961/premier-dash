<script setup>
/* The matters of the tower nothing is known of: each by its name, which opens it, and the reason under it. They stand in as many columns as there is room for. */
import OpenableName from '../../OpenableName.vue';
import { isolateFigures } from '../../figureText.js';

defineProps({
    /** `[{ key, name, to, says }]` */
    rows: { type: Array, required: true },
});
</script>

<template>
  <ul class="unknown-matters">
    <li v-for="card in rows" :key="card.key"><OpenableName :to="card.to">{{ card.name }}</OpenableName><span v-if="card.says">{{ isolateFigures(card.says) }}</span></li>
  </ul>
</template>

<style scoped>
.unknown-matters { display: grid; grid-template-columns: repeat(auto-fill, minmax(min(100%, 17rem), 1fr)); gap: var(--space-4) var(--space-6); margin: 0; padding: 0; list-style: none; }
.unknown-matters li { display: grid; align-content: start; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-3); }
.unknown-matters li > :first-child { justify-self: start; font-size: var(--type-2); color: var(--text-2); }
</style>
