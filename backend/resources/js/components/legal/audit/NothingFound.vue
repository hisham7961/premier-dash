<script setup>
/* A list that came back empty, in the words of what was asked. Nothing is missing here, so it is one line. */
defineProps({ text: { type: String, required: true } });
</script>

<template>
  <p class="nothing">{{ text }}</p>
</template>

<style scoped>
.nothing { margin: 0; padding: var(--space-4) var(--space-4); font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-muted); }
</style>
