<script setup>
/*
 * One metric as a figure: `FigureText`, with two words where there is nothing. Why there is nothing is for the region around it
 * to say (`FigureStrip`, `LeadFigure`).
 */
import FigureText from './ui/FigureText.vue';

defineProps({
    metric: { type: Object, default: null },
    /** money | count | percent | quantity | decimal */
    kind: { type: String, default: 'money' },
    signed: { type: Boolean, default: false },
});
</script>

<template>
  <FigureText :metric="metric ?? {}" :kind="kind" :signed="signed" />
</template>
