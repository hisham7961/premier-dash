<script setup>
/* A result as its own page tells it, where somebody has to judge it: what it says, its figures and what it rests on. */
import ResultAnswer from '../work/ResultAnswer.vue';
import ResultBasis from '../work/ResultBasis.vue';
import ResultFigures from '../work/ResultFigures.vue';

defineProps({
    /** The `content` of a result in a review, which has the shape of `GET results/{id}`. */
    result: { type: Object, required: true },
});
</script>

<template>
  <div class="whole">
    <ResultAnswer :result="result" />
    <ResultFigures v-if="result.figures.length > 0 || result.tables.length > 0" :result="result" />
    <ResultBasis :result="result" />
  </div>
</template>

<style scoped>
.whole { display: grid; grid-template-columns: minmax(0, 1fr); gap: var(--space-4); }
</style>
