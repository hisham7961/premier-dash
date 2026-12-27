<script setup>
/* One thing of a list that opens where it stands: what it is and how it stands, then the rest of it. */
defineProps({ open: { type: Boolean, default: false } });
</script>

<template>
  <details class="fold" :open="open">
    <summary class="fold__head">
      <span class="fold__what"><slot name="what" /></span>
      <span class="fold__stands"><slot name="stands" /></span>
    </summary>
    <div class="fold__rest"><slot /></div>
  </details>
</template>

<style scoped>
.fold + .fold { border-block-start: 1px solid var(--border); }
.fold__head { display: flex; flex-wrap: wrap; align-items: baseline; gap: var(--space-1) 0; padding: var(--space-3) var(--space-4); }
.fold__head:hover { background: var(--surface-sunken); }
.fold__what { flex: 1 1 18rem; min-width: 0; font-size: var(--type-2); font-weight: 500; line-height: var(--leading-body); color: var(--text); }
.fold__stands { margin-inline-start: var(--space-4); display: flex; flex-wrap: wrap; align-items: center; gap: var(--space-1) var(--space-3); font-size: var(--type-1); color: var(--text-muted); }
.fold__rest { display: grid; gap: var(--space-3); padding-block: var(--space-1) var(--space-4); padding-inline: calc(var(--space-4) + var(--space-5)) var(--space-4); }
@media (max-width: 640px) { .fold__rest { padding-inline: var(--space-4); } }
</style>
