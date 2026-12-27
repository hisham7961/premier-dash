<script setup>
/* A responsive grid of tiles: 2 across on a phone, up to 4 on a wide screen. */
defineProps({
    columns: { type: Number, default: 4 },
});
</script>

<template>
    <div class="grid" :style="{ '--cols': columns }"><slot /></div>
</template>

<style scoped>
.grid {
    display: grid;
    gap: var(--space-3);
    grid-template-columns: repeat(2, minmax(0, 1fr));
}
@media (min-width: 720px) {
    .grid {
        grid-template-columns: repeat(min(var(--cols), 3), minmax(0, 1fr));
    }
}
@media (min-width: 1100px) {
    .grid {
        grid-template-columns: repeat(var(--cols), minmax(0, 1fr));
    }
}
</style>
