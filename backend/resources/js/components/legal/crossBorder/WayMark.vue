<script setup>
/*
 * A way from one end to another, as wide as its place: an end somebody recorded is full, one nobody named is an open ring, and the line
 * between them is whole only where its direction is settled. It is a picture only, so the words stand beside it.
 */
defineProps({
    from: { type: Boolean, default: false },
    to: { type: Boolean, default: false },
    /** Its direction is settled. */
    sure: { type: Boolean, default: false },
});
</script>

<template>
  <span class="way" :class="{ 'way--sure': sure }" aria-hidden="true"><i class="way__end" :class="{ 'is-known': from }" /><i class="way__line" /><i class="way__end" :class="{ 'is-known': to }" /></span>
</template>

<style scoped>
.way { --ink: var(--text-3); display: inline-flex; align-items: center; inline-size: 56px; color: var(--ink); }
.way--sure { --ink: var(--sky); }
.way__end { flex: none; box-sizing: border-box; inline-size: 10px; block-size: 10px; border: 1.5px solid currentColor; border-radius: 50%; }
.way__end.is-known { background: currentColor; }
.way__line { flex: 1; border-block-start: 2px dashed currentColor; }
.way--sure .way__line { border-block-start: 4px solid currentColor; }
</style>
