<script setup>
/*
 * Lines over several companies, one column for each: a figure and its bar on the scale of the line. Lines of one matter stand under its name and
 * take its hue. In a hand every line stands by itself and names whose each figure is.
 *
 *     <LinesBeside :columns="[{ key, name, to, note }]" :groups="[{ key, name, hue, lines: [{ key, label, note }] }]" :caption="…" :share="(line, column) => 0 to 100 or null">
 *         <template #cell="{ line, column }">…</template>
 *     </LinesBeside>
 */
import OpenableName from '../../OpenableName.vue';
import { isolateFigures } from '../../figureText.js';
import { useI18n } from '../../../i18n/index.js';

defineProps({
    columns: { type: Array, required: true },
    groups: { type: Array, required: true },
    /** What is compared, for whoever hears the table. */
    caption: { type: String, required: true },
    share: { type: Function, default: () => null },
});
const { t } = useI18n();
</script>

<template>
  <table class="lines" :class="{ 'lines--many': columns.length > 3 }">
    <caption class="sr-only">{{ caption }}</caption>
    <thead><tr>
      <th scope="col"><span class="sr-only">{{ t('strategy.parts.compare.line') }}</span></th>
      <th v-for="one in columns" :key="one.key" scope="col"><OpenableName :to="one.to"><bdi>{{ one.name }}</bdi></OpenableName><small v-if="one.note"><bdi>{{ one.note }}</bdi></small></th>
    </tr></thead>
    <tbody v-for="group in groups" :key="group.key" :class="`hue-${group.hue}`">
      <tr v-if="group.name" class="lines__matter"><th scope="rowgroup" :colspan="columns.length + 1">{{ group.name }}</th></tr>
      <tr v-for="line in group.lines" :key="line.key">
        <th scope="row">{{ line.label }}<small v-if="line.note">{{ isolateFigures(line.note) }}</small></th>
        <td v-for="one in columns" :key="one.key">
          <span class="lines__whose" aria-hidden="true"><bdi>{{ one.name }}</bdi></span>
          <div class="lines__says">
            <slot name="cell" :line="line" :column="one" />
            <i v-if="share(line, one)" class="lines__bar" aria-hidden="true"><span :style="{ inlineSize: `${share(line, one)}%` }" /></i>
          </div>
        </td>
      </tr>
    </tbody>
  </table>
</template>

<style scoped>
table { font-size: var(--type-1); line-height: var(--leading-body); inline-size: 100%; border-collapse: collapse; table-layout: fixed; }
th, td { padding: var(--space-2) var(--space-3); vertical-align: top; text-align: start; overflow-wrap: anywhere; }
th:first-child { padding-inline-start: 0; }
td:last-child, thead th:last-child { padding-inline-end: 0; }
thead th { padding-block-end: var(--space-3); font-size: var(--type-2); font-weight: var(--weight-name); line-height: var(--leading-head); vertical-align: bottom; }
thead th:first-child { inline-size: 24%; }
tbody th { font-weight: var(--weight-text); color: var(--text-2); }
th small { display: block; font-size: var(--type-1); font-weight: var(--weight-text); color: var(--text-3); }
.lines__matter th { padding-block: var(--space-5) var(--space-1); font-size: var(--type-2); font-weight: var(--weight-name); color: var(--text); }
.lines__whose { display: none; }
.lines__says { display: grid; grid-template-columns: var(--lines-figure, 8rem) minmax(0, 1fr); align-items: start; gap: var(--space-1) var(--space-3); }
.lines__says > :first-child:last-child { grid-column: 1 / -1; }
.lines__bar { display: block; block-size: 12px; margin-block-start: 6px; border-radius: var(--corner-pill); background: color-mix(in srgb, var(--ring-rest) 55%, transparent); }
.lines__bar span { display: block; min-inline-size: 6px; block-size: 100%; border-radius: var(--corner-pill); background: linear-gradient(to right, var(--hue-deep), var(--hue)); }
[dir='rtl'] .lines__bar span { background: linear-gradient(to left, var(--hue-deep), var(--hue)); }
.lines--many .lines__says { grid-template-columns: minmax(0, 1fr); }
.lines--many .lines__bar { margin-block-start: 0; }
@media (max-width: 719px) {
  /* A hand reads one question after the other, the companies under it. */
  table, tbody, tr, th, td { display: block; }
  thead { position: absolute; inline-size: 1px; block-size: 1px; overflow: hidden; clip-path: inset(50%); }
  th, td { padding: 0; }
  tbody tr { padding-block: var(--space-2) var(--space-3); }
  tbody th { margin-block-end: var(--space-2); font-size: var(--type-2); font-weight: var(--weight-name); color: var(--text); }
  th small { font-weight: var(--weight-text); }
  .lines__matter { padding-block: var(--space-4) 0; }
  .lines__matter th { padding: 0; font-size: var(--type-3); }
  td { display: grid; grid-template-columns: minmax(0, 2fr) minmax(0, 3fr); gap: var(--space-3); margin-block-end: var(--space-2); }
  .lines__says { grid-template-columns: minmax(0, 1fr); }
  .lines__bar { margin-block-start: 0; }
  .lines__whose { display: block; color: var(--text-3); }
}
</style>
