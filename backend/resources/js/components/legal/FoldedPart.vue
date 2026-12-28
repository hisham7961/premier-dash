<script setup>
/*
 * What is finished with, behind a line that says how much of it there is. With `says` it is one of
 * several parts of a page that is read part by part: its name, and what opening it would show.
 */
import { isolateFigures } from '../figureText.js';

defineProps({ label: { type: String, required: true }, says: { type: String, default: null } });
</script>

<template>
  <details class="fold" :class="{ 'fold--part': says !== null }">
    <summary>
      <span class="fold__label">{{ isolateFigures(label) }}</span>
      <span v-if="says" class="fold__says">{{ isolateFigures(says) }}</span>
    </summary>
    <div class="fold__within"><slot /></div>
  </details>
</template>

<style scoped>
.fold summary { width: fit-content; min-height: 44px; padding-block: var(--space-2); font-size: var(--type-1); font-weight: 500; color: var(--text-2); cursor: pointer; }
.fold summary:hover { color: var(--text); }
.fold__within { margin-block-start: var(--space-2); }
.fold--part { background: var(--table-ground, var(--tile)); border-radius: var(--corner-tile); }
.fold--part summary {
    display: grid;
    grid-template-columns: auto minmax(0, 1fr);
    align-items: center;
    width: auto;
    min-height: 56px;
    padding: var(--space-4) var(--table-inset, var(--space-5));
}
.fold--part summary::before { grid-row: 1 / span 2; }
.fold--part .fold__label { grid-column: 2; font-size: var(--type-2); line-height: var(--leading-body); color: var(--text); }
.fold--part .fold__says { grid-column: 2; font-weight: 400; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-3); }
.fold--part > .fold__within { margin: 0; padding: 0 var(--table-inset, var(--space-5)) var(--space-5); }
@media (max-width: 640px) { .fold--part summary, .fold--part > .fold__within { padding-inline: var(--table-inset, var(--space-4)); } }
</style>
