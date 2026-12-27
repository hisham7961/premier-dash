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
    gap: var(--space-2) var(--space-4);
    padding: var(--space-4) var(--space-4);
    border: 1px dashed var(--border-strong);
    border-radius: var(--radius-lg);
}
.nothing__text {
    margin: 0;
    max-width: 46rem;
    font-size: var(--type-1);
    line-height: var(--leading-body);
    color: var(--text-muted);
}
</style>
