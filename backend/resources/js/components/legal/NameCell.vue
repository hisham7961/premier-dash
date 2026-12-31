<script setup>
/*
 * The naming cell of a register: what the row is, which opens it, and in one quiet line under it what tells it apart from
 * another of the same name. What a column would repeat on every row stands here instead of in a column.
 */
import OpenableName from '../OpenableName.vue';
import { isolateFigures } from '../figureText.js';

defineProps({
    name: { type: String, required: true },
    to: { type: [String, Object], default: null },
    /** Short words, in the order they are read. What is not known is left out. */
    under: { type: Array, default: () => [] },
});
</script>

<template>
  <OpenableName :to="to" class="name" :title="name" @click.stop>{{ name }}</OpenableName>
  <span v-if="under.filter(Boolean).length > 0" class="under"><span v-for="word in under.filter(Boolean)" :key="word"><bdi>{{ isolateFigures(word) }}</bdi></span></span>
</template>

<style scoped>
.name { font-size: var(--type-2); font-weight: 500; color: var(--text); text-decoration: none; overflow-wrap: anywhere; }
.name:hover { text-decoration: underline; }
.under { font-weight: var(--weight-text); display: flex; flex-wrap: wrap; gap: 0 var(--space-3); margin-block-start: var(--space-1); font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-3); }
</style>
