<script setup>
/* What was written about several companies, a line each: its name and how it stands, what kind of thing it is, whom it is about and when it changed. */
import OpenableName from '../../OpenableName.vue';
import StatusChip from '../../StatusChip.vue';
import { isolateFigures } from '../../figureText.js';

defineProps({
    /** `[{ key, name, to, kind, hue, companies, changed, state, tone }]` */
    rows: { type: Array, required: true },
});
</script>

<template>
  <ul class="written">
    <li v-for="row in rows" :key="row.key">
      <p class="written__kind"><i :class="`hue-${row.hue}`" aria-hidden="true" />{{ row.kind }}</p>
      <div><OpenableName class="written__name" :to="row.to"><bdi>{{ row.name }}</bdi></OpenableName><p v-if="row.companies">{{ isolateFigures(row.companies) }}</p></div>
      <div class="written__state"><StatusChip :tone="row.tone" :label="row.state" /><p>{{ isolateFigures(row.changed) }}</p></div>
    </li>
  </ul>
</template>

<style scoped>
.written { display: grid; gap: var(--space-6); margin: 0; padding: 0; list-style: none; }
.written li { display: grid; grid-template-columns: minmax(0, 2fr) minmax(0, 6fr) auto; align-items: start; gap: var(--space-2) var(--space-5); }
.written p { margin: 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-3); }
.written .written__kind { display: flex; align-items: baseline; gap: var(--space-2); font-size: var(--type-2); color: var(--text-2); }
.written__kind i { flex: none; inline-size: 12px; block-size: 12px; border-radius: var(--corner-mark); background: var(--hue); }
.written__name { font-size: var(--type-4); font-weight: var(--weight-name); line-height: var(--leading-head); overflow-wrap: anywhere; }
.written__state { display: grid; justify-items: end; gap: var(--space-1); }
@media (max-width: 900px) { .written li { grid-template-columns: minmax(0, 1fr); } .written__state { display: flex; flex-wrap: wrap; align-items: center; gap: var(--space-1) var(--space-3); } }
</style>
