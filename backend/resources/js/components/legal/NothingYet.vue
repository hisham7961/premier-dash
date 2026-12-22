<script setup>
/* A region with nothing in it: what would fill it, in a line, and the button that does. */
defineProps({ text: { type: String, required: true } });
</script>

<template>
  <div class="nothing">
    <p class="nothing__text">{{ text }}</p>
    <slot />
  </div>
</template>

<style scoped>
.nothing {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    justify-content: space-between;
    gap: 10px 16px;
    padding: 14px 16px;
    border: 1px dashed var(--border-strong);
    border-radius: var(--radius-lg);
}
.nothing__text {
    margin: 0;
    max-width: 46rem;
    font-size: 13.5px;
    line-height: 1.7;
    color: var(--text-muted);
}
</style>
