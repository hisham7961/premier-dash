<script setup>
/* What follows the tile that leads a page. */
</script>

<template>
    <div class="sheet"><slot /></div>
</template>

<style scoped>
.sheet {
    display: flex;
    flex-direction: column;
    gap: var(--space-4);
    padding: var(--space-4) var(--space-4) var(--space-7);
}
@media (min-width: 900px) {
    .sheet { padding: var(--space-2) 0 var(--space-7); }
}
</style>
