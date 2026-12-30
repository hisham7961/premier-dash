<script setup>
/*
 * Several companies beside one another by what each part of the center says of them, under the matter it belongs to. In a line every company has a
 * bar on the scale of that line: of a hundred where it is reckoned of a hundred, else of the most any of them has. One company's answer never
 * stands in for another's. What is nought with all of them, or known of none, leaves the grid and is named under it.
 */
import { computed } from 'vue';
import FactCell from './FactCell.vue';
import OpenableName from '../../OpenableName.vue';
import Untold from '../../ui/Untold.vue';
import { formatDate, formatList } from '../../../lib/format.js';
import { isolateFigures } from '../../figureText.js';
import { pageOf } from '../../../lib/strategy/group.js';
import { sentenceOf } from '../../../lib/strategy/words.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    /** `{ matters, nought, unknown }` of `laidByMatter`. */
    laid: { type: Object, required: true },
    /** `[{ id, name, isPlanned }]` */
    companies: { type: Array, required: true },
});
const { t, locale } = useI18n();
const word = (key, values) => t(`strategy.group.stand.${key}`, values);
const nought = computed(() => (props.laid.nought.length > 0 ? word('noughtOfAll', { what: formatList(props.laid.nought.map((title) => sentenceOf(title, locale.value)), locale.value) }) : null));
/** Why a line is known of nobody, and the lines it holds for. */
const unknown = computed(() => {
    const by = new Map();
    for (const line of props.laid.unknown) {
        const why = [...new Set(line.of.map((of) => sentenceOf(of.fact?.why_none ?? of.why_none, locale.value)).filter(Boolean))].join(' ') || t('strategy.parts.notKnown');
        by.set(why, [...(by.get(why) ?? []), sentenceOf(line.title, locale.value)]);
    }

    return [...by].map(([why, names]) => ({ why, names }));
});
</script>

<template>
  <div class="beside" :class="{ 'beside--many': companies.length > 3 }" :style="{ '--companies': companies.length }">
    <table v-if="laid.matters.length > 0">
      <caption class="sr-only">{{ t('strategy.group.lines.caption') }}</caption>
      <thead><tr>
        <th scope="col"><span class="sr-only">{{ t('strategy.parts.compare.line') }}</span></th>
        <th v-for="one in companies" :key="one.id" scope="col"><OpenableName :to="pageOf('/strategy/knowledge', one.id)"><bdi>{{ one.name }}</bdi></OpenableName></th>
      </tr></thead>
      <tbody v-for="matter in laid.matters" :key="matter.key" :class="`hue-${matter.hue}`">
        <tr class="beside__matter"><th scope="rowgroup" :colspan="companies.length + 1">{{ word(`matters.${matter.key}`) }}</th></tr>
        <tr v-for="line in matter.lines" :key="line.key">
          <th scope="row">{{ sentenceOf(line.title, locale) }}<small v-if="line.asOf">{{ isolateFigures(t('strategy.group.lines.asOf', { day: formatDate(line.asOf, locale) })) }}</small></th>
          <td v-for="one in companies" :key="one.id">
            <span class="beside__whose" aria-hidden="true"><bdi>{{ one.name }}</bdi></span>
            <div class="beside__says">
              <FactCell v-if="line.of[one.id]" :of="line.of[one.id].of" :day="line.asOf === null" />
              <i v-if="line.of[one.id]?.share" class="beside__bar" aria-hidden="true"><span :style="{ inlineSize: `${line.of[one.id].share}%` }" /></i>
            </div>
          </td>
        </tr>
      </tbody>
    </table>
    <p v-if="nought">{{ nought }}</p>
    <section v-if="unknown.length > 0"><h3>{{ t('strategy.group.lines.unknown') }}</h3><Untold :groups="unknown" /></section>
  </div>
</template>

<style scoped>
.beside { display: grid; grid-template-columns: minmax(0, 1fr); gap: var(--space-4); font-size: var(--type-1); line-height: var(--leading-body); }
.beside p { margin: 0; color: var(--text-2); }
.beside h3 { margin: 0 0 var(--space-2); font-size: var(--type-2); font-weight: var(--weight-name); }
table { inline-size: 100%; border-collapse: collapse; table-layout: fixed; }
th, td { padding: var(--space-2) var(--space-3); vertical-align: top; text-align: start; overflow-wrap: anywhere; }
th:first-child { padding-inline-start: 0; }
td:last-child, thead th:last-child { padding-inline-end: 0; }
thead th { padding-block-end: var(--space-3); font-size: var(--type-2); font-weight: var(--weight-name); line-height: var(--leading-head); vertical-align: bottom; }
thead th:first-child { inline-size: 24%; }
tbody th { font-weight: var(--weight-text); color: var(--text-2); }
tbody th small { display: block; font-size: var(--type-1); color: var(--text-3); }
.beside__matter th { padding-block: var(--space-5) var(--space-1); font-size: var(--type-2); font-weight: var(--weight-name); color: var(--text); }
.beside__whose { display: none; }
.beside__says { display: grid; grid-template-columns: 8rem minmax(0, 1fr); align-items: start; gap: var(--space-1) var(--space-3); }
.beside__says > :first-child:last-child { grid-column: 1 / -1; }
.beside__bar { display: block; block-size: 12px; margin-block-start: 6px; border-radius: var(--corner-pill); background: color-mix(in srgb, var(--ring-rest) 55%, transparent); }
.beside__bar span { display: block; min-inline-size: 6px; block-size: 100%; border-radius: var(--corner-pill); background: linear-gradient(to right, var(--hue-deep), var(--hue)); }
[dir='rtl'] .beside__bar span { background: linear-gradient(to left, var(--hue-deep), var(--hue)); }
.beside--many .beside__says { grid-template-columns: minmax(0, 1fr); }
.beside--many .beside__bar { margin-block-start: 0; }
@media (max-width: 719px) {
  /* A hand reads one question after the other, the companies under it. */
  table, tbody, tr, th, td { display: block; }
  thead { position: absolute; inline-size: 1px; block-size: 1px; overflow: hidden; clip-path: inset(50%); }
  th, td { padding: 0; }
  tbody tr { padding-block: var(--space-2) var(--space-3); }
  tbody th { margin-block-end: var(--space-2); font-size: var(--type-2); font-weight: var(--weight-name); color: var(--text); }
  tbody th small { font-weight: var(--weight-text); }
  .beside__matter { padding-block: var(--space-4) 0; }
  .beside__matter th { padding: 0; font-size: var(--type-3); }
  td { display: grid; grid-template-columns: minmax(0, 2fr) minmax(0, 3fr); gap: var(--space-3); margin-block-end: var(--space-2); }
  .beside__says { grid-template-columns: minmax(0, 1fr); }
  .beside__bar { margin-block-start: 0; }
  .beside__whose { display: block; color: var(--text-3); }
}
</style>
