<script setup>
/* The records an answer was read from, each as a way to the page it stands on where the reader may open it, and as its name where not. */
defineProps({ sources: { type: Array, required: true } });
</script>

<template>
  <ul class="sources">
    <li v-for="(one, i) in sources" :key="i"><router-link v-if="one.to" :to="one.to" class="source"><bdi>{{ one.says }}</bdi></router-link><span v-else class="source"><bdi>{{ one.says }}</bdi></span></li>
  </ul>
</template>

<style scoped>
.sources { display: flex; flex-wrap: wrap; gap: var(--space-2); margin: 0; padding: 0; list-style: none; }
.source { display: inline-flex; align-items: center; min-block-size: 40px; padding: var(--space-1) var(--space-4); border-radius: var(--corner-pill); background: color-mix(in srgb, currentColor 14%, transparent); color: inherit; font-size: var(--type-1); font-weight: var(--weight-word); line-height: var(--leading-head); text-decoration: none; overflow-wrap: anywhere; }
a.source { box-shadow: inset 0 0 0 1px color-mix(in srgb, currentColor 40%, transparent); }
a.source:hover { background: color-mix(in srgb, currentColor 26%, transparent); }
</style>
