<script setup>
/*
 * What explains and is the same on every visit: one mark with its name, opened by whoever asks.
 *
 *     <NoteMark :title="t('hint.workedOut')">...</NoteMark>
 */
import UiIcon from '../UiIcon.vue';

defineProps({ title: { type: String, required: true } });
</script>

<template>
  <details class="mark">
    <summary><UiIcon name="info" :size="16" class="mark__sign" />{{ title }}</summary>
    <div class="mark__body"><slot /></div>
  </details>
</template>

<style scoped>
.mark { min-width: 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-2); }
.mark summary { display: inline-flex; align-items: center; gap: var(--space-2); min-height: 32px; color: var(--text-3); }
.mark summary::before { content: none; }
.mark summary:hover,
.mark[open] summary { color: var(--text); }
.mark__sign { flex: none; }
.mark__body { display: grid; gap: var(--space-2); max-width: 70ch; padding-block: var(--space-2) var(--space-3); line-height: var(--leading-read); }
.mark__body :deep(p) { margin: 0; }
@media (pointer: coarse) { .mark summary { min-height: 44px; } }
</style>
