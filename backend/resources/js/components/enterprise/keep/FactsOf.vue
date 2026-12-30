<script setup>
/* What is known of a plan or a procedure, each beside its name. A line without a value is left out. */
defineProps({ /** `[key, name, value]` */ facts: { type: Array, required: true } });
</script>

<template>
  <dl class="facts">
    <div v-for="[key, name, value] in facts.filter(([, , said]) => said)" :key="key"><dt>{{ name }}</dt><dd><bdi>{{ value }}</bdi></dd></div>
  </dl>
</template>

<style scoped>
.facts { display: grid; grid-template-columns: repeat(auto-fit, minmax(min(100%, 200px), 1fr)); gap: var(--space-3) var(--space-5); margin: 0; }
dt { font-size: var(--type-1); color: var(--text-2); }
dd { margin: var(--space-1) 0 0; font-size: var(--type-1); overflow-wrap: anywhere; }
/* In a hand two short facts stand beside each other. */
@media (max-width: 640px) { .facts { grid-template-columns: repeat(2, minmax(0, 1fr)); } }
</style>
