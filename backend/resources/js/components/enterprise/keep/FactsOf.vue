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
.facts { display: grid; grid-template-columns: repeat(auto-fit, minmax(min(100%, 200px), 1fr)); gap: 12px 24px; margin: 0; }
dt { font-size: 13px; color: var(--text-muted); }
dd { margin: 2px 0 0; font-size: 14px; overflow-wrap: anywhere; }
</style>
