<script setup>
/* What a list leaves out or cannot vouch for, in a line each, under the rows it is about. */
import { isolateFigures } from '../figureText.js';

defineProps({ notes: { type: Array, default: () => [] } });
</script>

<template>
  <ul v-if="notes.length > 0" class="notes">
    <li v-for="note in notes" :key="note">{{ isolateFigures(note) }}</li>
  </ul>
</template>

<style scoped>
.notes {
    display: grid;
    gap: var(--space-1);
    margin: var(--space-2) var(--space-1) 0;
    padding: 0;
    list-style: none;
    font-size: var(--type-1);
    line-height: var(--leading-body);
    color: var(--text-muted);
}
</style>
