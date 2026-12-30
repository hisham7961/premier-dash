<script setup>
/* Several questions about one thing, one bordered region, each answer in its own row. */
import AnswerBlock from './AnswerBlock.vue';

defineProps({
    /** The questions that can be asked of it, in order. */
    questions: { type: Array, required: true },
    answers: { type: Array, required: true },
});
</script>

<template>
  <div class="answers">
    <AnswerBlock v-for="question in questions" :key="question" :question="question" :answer="answers.find((one) => one.question === question) ?? null" />
  </div>
</template>

<style scoped>
.answers { overflow: hidden; border: 1px solid var(--border); border-radius: var(--radius-lg); }
.answers > :deep(:not(:first-child)) { border-block-start: 1px solid var(--border); }
</style>
