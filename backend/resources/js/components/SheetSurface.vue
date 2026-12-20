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
    margin-block-start: -24px;
    position: relative;
    z-index: 1;
    padding: 20px 16px 48px;
    min-height: 40vh;
}
.sheet__inner {
    max-width: 1320px;
    margin: 0 auto;
    display: flex;
    flex-direction: column;
    gap: 16px;
}
@media (min-width: 900px) {
    .sheet {
        padding: 24px 32px 64px;
    }
}
</style>
