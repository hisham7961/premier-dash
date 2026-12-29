<script setup>
/* Where a role in a brand holds: a field for each place, full where a document proves it and hatched where none does. `lands` is `[{ id, place, role, says, isProven }]`. */
defineProps({ lands: { type: Array, required: true } });
</script>

<template>
  <ul class="lands"><li v-for="one in lands" :key="one.id" :class="{ 'is-proven': one.isProven }"><b>{{ one.place }}</b><span>{{ one.role }}</span><small>{{ one.says }}</small></li></ul>
</template>

<style scoped>
.lands { display: flex; flex-wrap: wrap; gap: var(--space-2); inline-size: 100%; margin: var(--space-2) 0 0; padding: 0; list-style: none; }
.lands li { flex: 1 1 9rem; display: grid; align-content: end; gap: var(--space-1); min-block-size: 118px; padding: var(--space-4); border-radius: var(--corner-inner); background: repeating-linear-gradient(135deg, var(--teal-hue) 0 2px, transparent 2px 12px), var(--ring-rest); font-size: var(--type-1); line-height: var(--leading-head); }
.lands .is-proven { background: linear-gradient(var(--teal-lit), var(--teal-deep)); color: var(--teal-on); }
.lands li > * { justify-self: start; padding-inline: var(--space-2); border-radius: var(--corner-mark); background: var(--tile); }
.lands .is-proven > * { padding-inline: 0; background: none; }
.lands b { font-size: var(--type-3); font-weight: var(--weight-name); }
.lands small { font-size: var(--type-0); }
</style>
