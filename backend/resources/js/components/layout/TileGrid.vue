<script setup>
/*
 * Twelve columns for tiles of different rank.
 *
 *     <TileGrid><Tile :wide="8" rank="lead" … /><Tile :wide="4" … /></TileGrid>
 *
 * A tile says how wide and how tall it is. Between the phone and the wide window eight and more take the row and the rest
 * half of it; on a phone each takes the row, in the order they are written: so the one that leads is written first.
 */
</script>

<template>
  <div class="tiles"><slot /></div>
</template>

<style scoped>
.tiles { display: grid; grid-template-columns: minmax(0, 1fr); gap: var(--space-2); }
@media (min-width: 720px) { .tiles { grid-template-columns: repeat(2, minmax(0, 1fr)); } }
/* A tile of half a row whose neighbour takes the whole of the next one is joined by the half that comes after it. */
@media (min-width: 720px) and (max-width: 1099px) {
    .tiles { grid-auto-flow: row dense; }
    /* And where only halves stand, the odd one at the end takes its row. */
    .tiles > :deep(:last-child:nth-child(odd):not(.tile--row, .tile--row ~ *)) { grid-column: 1 / -1; }
    /* So does the one that stands alone under a tile of a whole row. */
    .tiles > :deep(.tile--row:first-child + :last-child) { grid-column: 1 / -1; }
}
@media (min-width: 1100px) { .tiles { grid-template-columns: repeat(12, minmax(0, 1fr)); } }
</style>
