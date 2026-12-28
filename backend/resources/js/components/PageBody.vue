<script setup>
/* What a page stands in: one column with even gaps, as wide as the frame leaves it. */
</script>

<template>
    <div class="body"><slot /></div>
</template>

<style scoped>
.body {
    display: flex;
    flex-direction: column;
    gap: var(--space-4);
    padding: var(--space-2) var(--space-4) var(--space-7);
}
@media (min-width: 900px) {
    .body { padding: var(--space-2) 0 var(--space-7); }
}
</style>
