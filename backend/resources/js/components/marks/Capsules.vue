<script setup>
/*
 * How far each of these stands in each of those: a table whose cells are capsules, filled as far as they reach of a hundred, with the
 * figure beside the fill, or in it where the fill holds it whole. A column is one matter and keeps its hue. What is not known is hatched and says so; more than a hundred fills the
 * capsule and closes it with the colour of what is chosen.
 *
 *     <Capsules :rows="[{ key, name, to }]" :columns="[{ key, name, hue }]" :cells="{ [row]: { [column]: { share, say, to } } }" :label="…" />
 */
import { groundOf, hueAt, nameOf } from '../charts/looks.js';
import { computed, ref } from 'vue';
import { useOpening } from '../charts/pointer.js';
import { known, wideAs } from '../charts/scale.js';
import { useWidth } from '../charts/width.js';
import { useSays } from './says.js';

const props = defineProps({ rows: { type: Array, required: true }, columns: { type: Array, required: true }, cells: { type: Object, required: true }, label: { type: String, required: true } });
const { missing } = useSays({});
const { opens } = useOpening();
const cellOf = (row, column) => props.cells[row.key]?.[column.key] ?? {};
const share = (cell) => known(cell.share);
const host = ref(null);
const width = useWidth(host, 620);
/** As wide as one capsule is about: beside the names where there is room, and all of the width under them where there is none. */
const each = computed(() => Math.max(78, (width.value > 520 ? width.value * 0.7 : width.value) / Math.max(1, props.columns.length) - 8));
const partOf = (cell) => Math.min(1, Math.max(0, (share(cell) ?? 0) / 100));
/** In one ink always: in the fill where it holds the whole figure, else beside it, and where neither side has the room on a plate at the end. */
const placeOf = (cell) => { const need = wideAs(cell.say, 8.2) + 20; return partOf(cell) * each.value >= need ? 'in' : (1 - partOf(cell)) * each.value >= need ? 'beside' : 'plate'; };
</script>

<template>
  <div ref="host" class="caps" :style="{ '--columns': columns.length }" tabindex="0" role="region" :aria-label="label">
    <table>
      <thead><tr><td /><th v-for="column in columns" :key="column.key" scope="col">{{ column.name }}</th></tr></thead>
      <tbody>
        <tr v-for="(row, r) in rows" :key="row.key">
          <th scope="row"><component :is="opens(row.to) ? 'router-link' : 'span'" :to="opens(row.to) ?? undefined" dir="auto">{{ row.name }}</component></th>
          <td v-for="(column, c) in columns" :key="column.key">
            <component :is="opens(cellOf(row, column).to) ? 'router-link' : 'span'" :to="opens(cellOf(row, column).to) ?? undefined" class="caps__one" :class="{ 'is-none': share(cellOf(row, column)) === null, 'is-over': share(cellOf(row, column)) > 100 }" :style="{ '--of': groundOf(column.hue ?? hueAt(c)), '--ink-of': `var(--${nameOf(column.hue) ?? hueAt(c)}-on)`, '--part': `${(partOf(cellOf(row, column)) * 100).toFixed(2)}%`, '--n': r + c }">
              <span v-if="share(cellOf(row, column)) === null"><span class="caps__word">{{ missing() }}</span><span class="caps__dash" aria-hidden="true">–</span></span>
              <template v-else><i v-if="share(cellOf(row, column)) > 0" aria-hidden="true" /><span class="caps__say" :class="`is-${placeOf(cellOf(row, column))}`"><span class="num">{{ cellOf(row, column).say }}</span></span></template>
            </component>
          </td>
        </tr>
      </tbody>
    </table>
  </div>
</template>

<style scoped>
.caps { container-type: inline-size; overflow-x: auto; border-radius: var(--corner-small); }
.caps table { inline-size: 100%; border-collapse: separate; border-spacing: 8px; }
.caps thead :is(th, td) { padding: 0; font-size: var(--type-0); font-weight: var(--weight-word); line-height: var(--leading-head); color: var(--text-2); text-align: start; vertical-align: bottom; }
.caps tbody th { position: sticky; inset-inline-start: 0; z-index: 1; inline-size: 30%; min-inline-size: 104px; padding: 0; background: linear-gradient(var(--fill-a), var(--fill-b)); background-attachment: fixed; font-size: var(--type-1); font-weight: var(--weight-word); line-height: var(--leading-head); text-align: start; }
.caps th a { color: inherit; text-underline-offset: 3px; }
.caps td { min-inline-size: 78px; padding: 0; }
.caps__one { position: relative; display: grid; align-content: center; block-size: 40px; border-radius: var(--corner-inner); overflow: hidden; background: var(--rest); color: var(--text); font-size: var(--type-1); font-weight: var(--weight-name); line-height: var(--leading-tight); text-decoration: none; }
.caps__one i { position: absolute; inset-block: 0; inset-inline-start: 0; inline-size: max(var(--part), 8px); border-radius: var(--corner-inner); background: var(--of); }
.caps__one > span { position: relative; display: block; padding-inline: 14px; }
.caps__one .caps__say { position: absolute; display: grid; align-content: center; inset-block: 0; inline-size: max-content; padding-inline: 10px; }
.caps__say.is-in { inset-inline-end: calc(100% - var(--part)); color: var(--ink-of); }
.caps__say.is-beside { inset-inline-start: var(--part); }
.caps__one .caps__say.is-plate { inset-block: 9px; inset-inline-end: 9px; padding-inline: var(--space-2); border-radius: var(--corner-small); background: var(--fill-b); line-height: var(--leading-body); }
.caps__one.is-none { background: repeating-linear-gradient(135deg, var(--hatch) 0 1.5px, transparent 1.5px 7px); box-shadow: inset 0 0 0 1.5px var(--rest-lit); color: var(--text-2); font-size: var(--type-0); font-weight: var(--weight-word); }
.caps__one.is-none i, .caps__dash.caps__dash { display: none; }
.caps__one.is-none > span { display: grid; align-content: center; inline-size: max-content; max-inline-size: 100%; block-size: 22px; margin: 9px auto; padding-inline: var(--space-2); border-radius: var(--corner-small); background: var(--fill-b); line-height: var(--leading-body); }
.caps__one.is-over { box-shadow: 0 0 0 2px var(--fill-b), 0 0 0 4px var(--now); }
.caps__one:is(a):hover { box-shadow: 0 0 0 2px var(--fill-b), 0 0 0 4px var(--of); }
/* Narrow: the name stands over its line of capsules, so that all of them are seen at once. */
@container (max-width: 520px) {
    .caps table { border-spacing: 5px 6px; }
    .caps thead td { display: none; }
    .caps tbody tr { display: grid; grid-template-columns: repeat(var(--columns), minmax(0, 1fr)); gap: var(--space-2) var(--space-1); padding: 6px 5px; }
    .caps thead tr { display: grid; grid-template-columns: repeat(var(--columns), minmax(0, 1fr)); gap: var(--space-1); padding: 6px 5px 0; }
    .caps :is(table, thead, tbody) { display: block; }
    .caps tbody th { position: static; grid-column: 1 / -1; inline-size: auto; background: none; }
    .caps td { min-inline-size: 0; }
    .caps__one { block-size: 34px; border-radius: var(--corner-inner); font-size: var(--type-0); }
    .caps__one i { border-radius: var(--corner-inner); }
    .caps__one > span { padding-inline: 10px; }
    .caps__one.is-none > span { margin: var(--space-2) auto; padding-inline: var(--space-2); }
    .caps__dash.caps__dash { display: block; }
    .caps__word { position: absolute; inline-size: 1px; block-size: 1px; overflow: hidden; clip-path: inset(50%); }
}
@media (prefers-reduced-motion: no-preference) { .caps__one i { transform-origin: 0 50%; animation: caps-in var(--time-slow) var(--spring) calc(var(--n) * var(--time-quick)) backwards; } .caps__one i:dir(rtl) { transform-origin: 100% 50%; } }
@keyframes caps-in { from { transform: scaleX(0.1); } }
</style>
