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
.fold summary { width: fit-content; padding-block: 6px; font-size: 13.5px; font-weight: 600; color: var(--text-muted); cursor: pointer; }
.fold summary:hover { color: var(--text); }
.fold__within { margin-block-start: 6px; }
.fold--part { background: var(--surface); border: 1px solid var(--border); border-radius: var(--radius-lg); }
.fold--part summary {
    display: grid;
    grid-template-columns: minmax(0, 1fr) auto;
    align-items: center;
    column-gap: 16px;
    width: auto;
    min-height: 56px;
    padding: 10px 16px;
    list-style: none;
}
.fold--part summary::-webkit-details-marker { display: none; }
/* A corner drawn out of two borders, turned over once the part is open. */
.fold--part summary::after {
    content: '';
    grid-column: 2;
    grid-row: 1 / span 2;
    width: 8px;
    height: 8px;
    margin-inline-end: 3px;
    border: solid currentcolor;
    border-width: 0 2px 2px 0;
    transform: rotate(45deg) translate(-1.4px, -1.4px);
}
.fold--part[open] > summary::after { transform: rotate(225deg) translate(-1.4px, -1.4px); }
.fold--part .fold__label { grid-column: 1; font-size: 15px; line-height: 1.6; color: var(--text); }
.fold--part .fold__says { grid-column: 1; font-weight: 400; font-size: 13px; line-height: 1.6; }
.fold--part > .fold__within { margin: 0; padding: 0 16px 16px; }
@media (max-width: 640px) { .fold--part > .fold__within { padding: 0 10px 10px; } }
</style>
