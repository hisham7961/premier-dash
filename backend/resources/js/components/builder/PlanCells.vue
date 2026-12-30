<script setup>
/** How many parts a template brings, as so many cells that share the rows out among them. Which part stands where is seen when it is made. */
defineProps({ count: { type: Number, required: true }, hue: { type: String, default: 'violet' } });
</script>

<template>
  <span class="plan" :class="`hue-${hue}`" aria-hidden="true"><i v-for="n in count" :key="n" /><i v-if="!count" class="is-none" /></span>
</template>

<style scoped>
.plan { display: flex; flex-wrap: wrap; align-content: stretch; gap: var(--space-1); min-block-size: 60px; }
.plan i { flex: 1 1 22%; min-block-size: 28px; border-radius: var(--corner-mark); background: linear-gradient(165deg, var(--hue-lit), var(--hue)); }
.plan .is-none { background: none; box-shadow: inset 0 0 0 2px var(--rest); }
</style>
