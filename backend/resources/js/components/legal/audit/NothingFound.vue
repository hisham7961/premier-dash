<script setup>
/* A list that came back empty, in the words of what was asked. Nothing is missing here, so it is one line. */
defineProps({ text: { type: String, required: true } });
</script>

<template>
  <p class="nothing">{{ text }}</p>
</template>

<style scoped>
.nothing { margin: 0; padding: 14px 16px; font-size: 14px; line-height: 1.7; color: var(--text-muted); }
</style>
