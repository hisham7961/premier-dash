<script setup>
/* What a list leaves out or cannot vouch for, under the rows it is about: the first in sight, the others one touch away. */
import NoteLine from '../ui/NoteLine.vue';

defineProps({ notes: { type: Array, default: () => [] } });
</script>

<template>
  <NoteLine class="notes" marked :notes="notes" />
</template>

<style scoped>
/* On a sheet it keeps to the line of the text above it, and on the page it stands where the page does. */
.notes { margin-block-start: var(--space-2); padding-inline: var(--table-inset, 0); }
</style>
