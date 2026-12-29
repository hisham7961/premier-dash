<script setup>
/*
 * A list with the record beside it, where both stand in a sheet that has a heading of its own: the record keeps the sheet's margin at
 * its end, and the list lies as near to the edge as its own ground asks for.
 *
 *     <InSheet><ListAndReading ... /></InSheet>
 */
</script>

<template><div class="within"><slot /></div></template>

<style scoped>
.within { padding: 0 var(--space-2) var(--space-5); }
.within :deep(.both__reading) { padding-inline: var(--space-3); }
@media (max-width: 899px) { .within :deep(.both__reading) { padding-inline: var(--space-2); } }
</style>
