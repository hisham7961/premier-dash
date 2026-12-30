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

/** A box of the form has a short number of its own. A line this platform adds has only the key it is kept under, which is read out and not drawn. */
const isBox = ({ key }) => String(key).length <= 10;
const sections = computed(() => bySection(props.lines, (line) => line.section));
</script>

<template>
  <table class="sheet" role="table">
    <caption class="sr-only">{{ caption }}</caption>
    <thead class="sr-only" role="rowgroup"><tr role="row"><th role="columnheader" v-for="head in heads" :key="head" scope="col">{{ head }}</th></tr></thead>
    <tbody v-for="(section, at) in sections" :key="at" role="rowgroup">
      <tr v-if="section.title" role="row"><th colspan="2" scope="rowgroup" role="rowheader" class="sheet__section"><bdi>{{ section.title }}</bdi></th></tr>
      <tr v-for="line in section.lines" :key="line.key" role="row">
        <th scope="row" role="rowheader">
          <div class="sheet__field" :class="{ 'sheet__field--numbered': numbered }">
            <span v-if="numbered" :class="isBox(line) ? 'sheet__key' : 'sheet__added'"><bdi :class="{ 'sr-only': !isBox(line) }">{{ line.key }}</bdi></span>
            <span class="sheet__label">{{ isolateFigures(line.label) }}</span>
            <span v-if="line.note" class="sheet__note">{{ isolateFigures(line.note) }}</span>
          </div>
        </th>
        <td role="cell">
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
.sheet .sheet__section { padding-block: var(--space-5) var(--space-2); font-size: var(--type-3); font-weight: var(--weight-name); color: var(--text); }
.sheet tbody:first-of-type .sheet__section { padding-block-start: var(--space-3); }
/* The last line keeps off the round foot of the piece it stands in. */
.sheet tbody:last-of-type tr:last-child > * { padding-block-end: var(--space-5); }
.sheet .sheet__section bdi { display: inline-block; }
.sheet__field { display: grid; gap: 0 var(--space-3); }
.sheet__field--numbered { grid-template-columns: 4rem minmax(0, 1fr); align-items: baseline; }
.sheet__key { justify-self: start; min-inline-size: 2.75rem; max-inline-size: 100%; padding-inline: var(--space-2); border: 1.5px solid var(--hatch); border-radius: var(--corner-mark); font-size: var(--type-1); font-weight: var(--weight-figure); text-align: center; white-space: nowrap; }
.sheet__label { color: var(--text); }
.sheet__field--numbered .sheet__note { grid-column: 2; }
.sheet__note { font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-2); }
/* On a phone the name and what stands there share the line, and what is said of the field has the whole width under both. */
@media (max-width: 640px) {
    .sheet { font-size: var(--type-1); }
    .sheet tbody tr { display: grid; grid-template-columns: minmax(2.75rem, max-content) minmax(0, 1fr) minmax(min-content, 46%); align-items: baseline; gap: var(--space-1) var(--space-3); padding: var(--space-3) var(--table-inset, var(--space-4)); }
    .sheet tbody :is(th, td) { padding: 0; }
    .sheet tbody:last-of-type tr:last-child > * { padding: 0; }
    .sheet tbody:last-of-type tr:last-child { padding-block-end: var(--space-5); }
    .sheet th[scope='row'], .sheet__field { display: contents; }
    .sheet .sheet__section { grid-column: 1 / -1; padding: var(--space-3) 0 0; }
    .sheet__key { min-inline-size: 2.25rem; padding-inline: var(--space-1); font-size: var(--type-0); }
    .sheet__label { overflow-wrap: anywhere; }
    .sheet__field:not(.sheet__field--numbered) .sheet__label { grid-column: 1 / 3; }
    .sheet td { grid-area: 1 / 3; width: auto; }
    .sheet .sheet__note, .sheet__field--numbered .sheet__note { grid-column: 1 / -1; grid-row: 2; }
    .sheet__acts { margin-block: 0; margin-inline-end: calc(-1 * var(--space-3)); }
}
</style>
