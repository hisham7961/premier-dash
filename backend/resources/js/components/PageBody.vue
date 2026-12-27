<script setup>
/* The standard inner page container: max width, column, consistent gaps. */
</script>

<template>
    <div class="body"><slot /></div>
</template>

<style scoped>
.body {
    max-width: 1320px;
    margin: 0 auto;
    padding: var(--space-5) var(--space-4) var(--space-7);
    display: flex;
    flex-direction: column;
    gap: var(--space-4);
}
@media (min-width: 900px) {
    .body { padding: var(--space-5) var(--space-6) var(--space-8); }
}
</style>
