<script setup>
/* The light sheet that overlaps the hero. Radius 28 on its top corners, −24px pull-up. */
</script>

<template>
    <div class="sheet">
        <div class="sheet__inner"><slot /></div>
    </div>
</template>

<style scoped>
.sheet {
    background: var(--bg);
    border-radius: var(--radius-2xl) var(--radius-2xl) 0 0;
    margin-block-start: calc(-1 * var(--space-5));
    position: relative;
    z-index: 1;
    padding: var(--space-5) var(--space-4) var(--space-7);
    min-height: 40vh;
}
.sheet__inner {
    max-width: 1320px;
    margin: 0 auto;
    display: flex;
    flex-direction: column;
    gap: var(--space-4);
}
@media (min-width: 900px) {
    .sheet {
        padding: var(--space-5) var(--space-6) var(--space-8);
    }
}
</style>
