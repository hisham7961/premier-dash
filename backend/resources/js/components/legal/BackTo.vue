<script setup>
/* The way back from a record that belongs to no legal entity. `WhoseRecord` is for one that does. */
defineProps({
    to: { type: [String, Object], required: true },
    label: { type: String, required: true },
});
</script>

<template>
  <nav :aria-label="label"><router-link :to="to" class="back">{{ label }}</router-link></nav>
</template>

<style scoped>
.back { font-size: 13.5px; font-weight: 600; line-height: 1.7; color: var(--brand-ink); }
</style>
