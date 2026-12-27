<script setup>
/* The border and the padding around records, facts or sentences. A table brings its own padding. */
</script>

<template>
  <div class="boxed"><slot /></div>
</template>

<style scoped>
.boxed {
    min-width: 0;
    padding: var(--space-2) var(--space-4);
    background: var(--surface);
    border-radius: var(--radius-lg);
}
</style>
