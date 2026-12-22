<script setup>
/* The way back to the list a record was opened from, and whose record it is. */
defineProps({
    to: { type: [Object, String], required: true },
    label: { type: String, required: true },
    whose: { type: String, default: null },
});
</script>

<template>
  <nav class="back" :aria-label="label">
    <router-link :to="to" class="back__link">{{ label }}</router-link>
    <p v-if="whose" class="back__whose"><bdi>{{ whose }}</bdi></p>
  </nav>
</template>

<style scoped>
.back { display: flex; flex-wrap: wrap; align-items: baseline; gap: 4px 16px; font-size: 13.5px; line-height: 1.7; }
.back__link { font-weight: 600; color: var(--brand-ink); }
.back__whose { margin: 0; color: var(--text-muted); }
</style>
