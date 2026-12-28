<script setup>
/* Figures of one question beside each other: 2 across on a phone, up to 4 on a wide screen. */
defineProps({
    columns: { type: Number, default: 4 },
});
</script>

<template>
    <div class="grid" :style="{ '--cols': columns }"><slot /></div>
</template>

<style scoped>
/* One sheet, ruled by hairlines, and not a box for each figure. */
.grid {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    overflow: hidden;
    background: var(--tile);
    border-radius: var(--corner-tile);
    --corner-of-one: 0;
}
/* Each cell draws the line before it and the line above it; the outer pair falls under the edge. */
.grid > :slotted(*) {
    margin-block-start: -1px;
    margin-inline-start: -1px;
    border-block-start: 1px solid var(--line);
    border-inline-start: 1px solid var(--line);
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
