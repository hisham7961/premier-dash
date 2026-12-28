<script setup>
/* What a list leaves out or cannot vouch for, under the rows it is about: the first in sight, the others one touch away. */
import NoteLine from '../ui/NoteLine.vue';

defineProps({ notes: { type: Array, default: () => [] } });
</script>

<template>
  <NoteLine class="notes" marked :notes="notes" />
</template>

<style scoped>
.notes { margin-block-start: var(--space-2); }
</style>
