<script setup>
/*
 * An authority's form as it lays it out: each field under its section, its number in a box before its words, and beside it what stands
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
.sheet { width: 100%; border-collapse: separate; border-spacing: 0; font-size: var(--type-2); line-height: var(--leading-body); }
.sheet th { font-weight: var(--weight-text); text-align: start; }
.sheet th, .sheet td { padding: var(--space-3) var(--table-inset, var(--space-5)); vertical-align: top; }
.sheet td { width: 45%; padding-inline-start: 0; text-align: end; color: var(--text); overflow-wrap: anywhere; }
.sheet__value { display: flex; flex-wrap: wrap; justify-content: flex-end; gap: var(--space-1) var(--space-3); }
.sheet__said { flex: 1 1 11rem; min-width: 0; }
.sheet__acts { display: flex; gap: var(--space-1); margin-block: calc(-1 * var(--space-1)); }
.sheet tr + tr > * { border-block-start: 1px solid var(--line); }
.sheet .sheet__section { padding-block: var(--space-5) var(--space-2); font-size: var(--type-3); font-weight: var(--weight-name); color: var(--text); }
.sheet tbody:first-of-type .sheet__section { padding-block-start: var(--space-3); }
.sheet .sheet__section bdi { display: inline-block; }
.sheet__field { display: grid; gap: 0 var(--space-3); }
.sheet__field--numbered { grid-template-columns: 4rem minmax(0, 1fr); align-items: baseline; }
.sheet__key { justify-self: start; min-inline-size: 2.75rem; max-inline-size: 100%; padding-inline: var(--space-2); border: 1.5px solid var(--hatch); border-radius: var(--corner-mark); font-size: var(--type-1); font-weight: var(--weight-figure); text-align: center; overflow-wrap: anywhere; }
.sheet__label { color: var(--text); }
.sheet__field--numbered .sheet__note { grid-column: 2; }
.sheet__note { font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-2); }
@media (max-width: 640px) {
    .sheet { font-size: var(--type-1); }
    .sheet__field--numbered { grid-template-columns: 2.75rem minmax(0, 1fr); gap: 0 var(--space-2); }
    .sheet__key { min-inline-size: 2.25rem; padding-inline: var(--space-1); font-size: var(--type-0); }
    .sheet td { width: 42%; }
    .sheet__acts { margin-block: 0; margin-inline-end: calc(-1 * var(--space-3)); }
}
</style>
