<script setup>
/*
 * An authority's form as it lays it out: each field under its section, and beside it what stands
 * there. What that is, a value or where one comes from, is for whoever draws it to say.
 */
import { computed } from 'vue';
import { isolateFigures } from '../../figureText.js';
import { bySection } from '../../../lib/filings.js';

const props = defineProps({
    /** `{ key, label, section, note? }`, and whatever else the `value` slot reads. */
    lines: { type: Array, required: true },
    /** The authority numbers its fields. What has no number of its own is only named. */
    numbered: { type: Boolean, default: true },
    /** What the table is, and what its two columns hold: read out, and not drawn. */
    caption: { type: String, required: true },
    heads: { type: Array, required: true },
});

const sections = computed(() => bySection(props.lines, (line) => line.section));
</script>

<template>
  <table class="sheet">
    <caption class="sr-only">{{ caption }}</caption>
    <thead class="sr-only"><tr><th v-for="head in heads" :key="head" scope="col">{{ head }}</th></tr></thead>
    <tbody v-for="(section, at) in sections" :key="at">
      <tr v-if="section.title"><th colspan="2" scope="rowgroup" class="sheet__section"><bdi>{{ section.title }}</bdi></th></tr>
      <tr v-for="line in section.lines" :key="line.key">
        <th scope="row">
          <div class="sheet__field" :class="{ 'sheet__field--numbered': numbered }">
            <span v-if="numbered" class="sheet__key"><bdi>{{ line.key }}</bdi></span>
            <span class="sheet__label">{{ isolateFigures(line.label) }}</span>
            <span v-if="line.note" class="sheet__note">{{ isolateFigures(line.note) }}</span>
          </div>
        </th>
        <td>
          <div class="sheet__value">
            <div class="sheet__said"><slot name="value" :line="line" /></div>
            <div v-if="$slots.acts" class="sheet__acts"><slot name="acts" :line="line" /></div>
          </div>
        </td>
      </tr>
    </tbody>
  </table>
</template>

<style scoped>
.sheet {
    width: 100%;
    border-collapse: separate;
    border-spacing: 0;
    background: var(--surface);
    border: 1px solid var(--border);
    border-radius: var(--radius-lg);
    font-size: 14px;
    line-height: 1.7;
}
.sheet th { font-weight: 400; text-align: start; }
.sheet th, .sheet td { padding: 10px 16px; vertical-align: top; }
.sheet td { width: 45%; text-align: end; color: var(--text); overflow-wrap: anywhere; }
.sheet__value { display: flex; flex-wrap: wrap; justify-content: flex-end; gap: 4px 12px; }
.sheet__said { flex: 1 1 11rem; min-width: 0; }
.sheet__acts { display: flex; gap: 4px; margin-block: -3px; }
.sheet tbody + tbody tr:first-child > *, .sheet tr + tr > * { border-block-start: 1px solid var(--border); }
.sheet .sheet__section { padding-block: 14px 8px; font-size: 13px; font-weight: 600; color: var(--text-muted); }
.sheet .sheet__section bdi { display: inline-block; }
.sheet__field { display: grid; gap: 0 12px; }
.sheet__field--numbered { grid-template-columns: 4.5rem minmax(0, 1fr); }
.sheet__key { font-size: 12.5px; line-height: 1.9; color: var(--text-muted); overflow-wrap: anywhere; }
.sheet__label { color: var(--text); }
.sheet__field--numbered .sheet__note { grid-column: 2; }
.sheet__note { font-size: 12.5px; line-height: 1.65; color: var(--text-muted); }
@media (max-width: 640px) {
    .sheet__field--numbered { grid-template-columns: minmax(0, 1fr); }
    .sheet__field--numbered .sheet__note { grid-column: 1; }
    .sheet th, .sheet td { padding-inline: 12px; }
    .sheet td { width: 48%; }
    .sheet__acts { margin-block: 0; margin-inline-end: -10px; }
}
</style>
