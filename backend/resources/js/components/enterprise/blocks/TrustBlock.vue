<script setup>
/* The sources of this view as a part of the page, where they are what the page is about. */
import SourcesCovered from '../SourcesCovered.vue';

defineProps({ block: { type: Object, required: true }, companies: { type: Array, default: () => [] } });
</script>

<template>
  <div class="trust"><SourcesCovered :sources="block.sources" :companies="companies" /></div>
</template>

<style scoped>
.trust { padding: var(--space-1) var(--space-4); background: var(--surface); border-radius: var(--radius-lg); }
</style>
