<script setup>
/* What is finished with, behind a line that says how much of it there is. */
import { isolateFigures } from '../figureText.js';

defineProps({ label: { type: String, required: true } });
</script>

<template>
  <details class="fold">
    <summary>{{ isolateFigures(label) }}</summary>
    <div class="fold__within"><slot /></div>
  </details>
</template>

<style scoped>
.fold summary { width: fit-content; padding-block: 6px; font-size: 13.5px; font-weight: 600; color: var(--text-muted); cursor: pointer; }
.fold summary:hover { color: var(--text); }
.fold__within { margin-block-start: 6px; }
</style>
