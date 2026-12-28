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
@media (min-width: 1100px) { .tiles { grid-template-columns: repeat(12, minmax(0, 1fr)); } }
</style>
