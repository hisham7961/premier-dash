<script setup>
/* The border and the padding around records, facts or sentences. A table brings its own padding. */
</script>

<template>
  <div class="boxed"><slot /></div>
</template>

<style scoped>
.boxed {
    min-width: 0;
    padding: 6px 16px;
    background: var(--surface);
    border: 1px solid var(--border);
    border-radius: var(--radius-lg);
}
</style>
