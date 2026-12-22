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
.fold__head { display: flex; flex-wrap: wrap; align-items: baseline; gap: 4px 16px; padding: 12px 16px; cursor: pointer; }
.fold__head::-webkit-details-marker { display: none; }
.fold__head:hover { background: var(--surface-sunken); }
.fold__what { flex: 1 1 18rem; min-width: 0; padding-inline-start: 1.25rem; font-size: 14.5px; font-weight: 600; line-height: 1.6; color: var(--text); }
.fold__what::before { content: '+'; display: inline-block; width: 1.25rem; margin-inline-start: -1.25rem; font-weight: 500; color: var(--text-muted); }
.fold[open] > .fold__head .fold__what::before { content: '\2212'; }
.fold__stands { display: flex; flex-wrap: wrap; align-items: center; gap: 4px 12px; font-size: 13.5px; color: var(--text-muted); }
.fold__rest { display: grid; gap: 14px; padding-block: 2px 18px; padding-inline: calc(16px + 1.25rem) 16px; }
@media (max-width: 640px) { .fold__rest { padding-inline: 16px; } }
</style>
