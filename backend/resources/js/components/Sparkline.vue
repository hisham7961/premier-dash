<script setup>
/*
 * The course of a figure in the space of a word, drawn by `charts/Spark.vue`. It carries no numbers, so whoever uses it
 * prints one beside it, and its foot is the lowest of its own figures: nothing in it can be read as a proportion.
 */
import Spark from './charts/Spark.vue';

defineProps({
    /** Decimal strings or numbers, oldest first; null or undefined where nothing was measured. */
    values: { type: Array, default: () => [] },
    width: { type: Number, default: 104 },
    height: { type: Number, default: 26 },
    colour: { type: String, default: 'var(--text)' },
    /** An accessible description; the shape alone says nothing to a screen reader. */
    label: { type: String, default: '' },
});
</script>

<template>
  <Spark :values="values" :width="width" :height="height" :colour="colour" :label="label" />
</template>
