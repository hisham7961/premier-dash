<script setup>
/* The tile that leads a page: graphite in both themes, with the figure of the page on it. */
</script>

<template>
    <div class="hero ink"><slot /></div>
</template>

<style scoped>
.hero {
    padding: var(--space-5);
    border-radius: var(--corner-tile);
}
</style>
