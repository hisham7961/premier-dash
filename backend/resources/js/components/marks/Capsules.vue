<script setup>
/*
 * How far each of these stands in each of those: a table whose cells are capsules, filled as far as they reach of a hundred, with the
 * figure in them. A column is one matter and keeps its hue. What is not known is hatched and says so; more than a hundred fills the
 * capsule and closes it with the colour of what is chosen.
 *
 *     <Capsules :rows="[{ key, name, to }]" :columns="[{ key, name, hue }]" :cells="{ [row]: { [column]: { share, say, to } } }" :label="…" />
 */
import { hueAt, nameOf } from '../charts/looks.js';
import { useOpening } from '../charts/pointer.js';
import { known } from '../charts/scale.js';
import { useSays } from './says.js';

const props = defineProps({ rows: { type: Array, required: true }, columns: { type: Array, required: true }, cells: { type: Object, required: true }, label: { type: String, required: true } });
const { missing } = useSays({});
const { opens } = useOpening();
const cellOf = (row, column) => props.cells[row.key]?.[column.key] ?? {};
const share = (cell) => known(cell.share);
</script>

<template>
  <div class="caps" :style="{ '--columns': columns.length }" tabindex="0" role="region" :aria-label="label">
    <table>
      <thead><tr><td /><th v-for="column in columns" :key="column.key" scope="col">{{ column.name }}</th></tr></thead>
      <tbody>
        <tr v-for="(row, r) in rows" :key="row.key">
          <th scope="row"><component :is="opens(row.to) ? 'router-link' : 'span'" :to="opens(row.to) ?? undefined" dir="auto">{{ row.name }}</component></th>
          <td v-for="(column, c) in columns" :key="column.key">
            <component :is="opens(cellOf(row, column).to) ? 'router-link' : 'span'" :to="opens(cellOf(row, column).to) ?? undefined" class="caps__one" :class="{ 'is-none': share(cellOf(row, column)) === null, 'is-over': share(cellOf(row, column)) > 100 }" :style="{ '--of': `var(--${nameOf(column.hue) ?? hueAt(c)}-hue)`, '--ink-of': `var(--${nameOf(column.hue) ?? hueAt(c)}-on)`, '--part': `${Math.min(100, Math.max(0, share(cellOf(row, column)) ?? 0))}%`, '--n': r + c }">
              <i aria-hidden="true" /><span class="num"><template v-if="share(cellOf(row, column)) !== null">{{ cellOf(row, column).say }}</template><template v-else><span class="caps__word">{{ missing() }}</span><span class="caps__dash" aria-hidden="true">–</span></template></span><span v-if="share(cellOf(row, column)) !== null" class="num is-in" aria-hidden="true">{{ cellOf(row, column).say }}</span>
            </component>
          </td>
        </tr>
      </tbody>
    </table>
  </div>
</template>

<style scoped>
.caps { container-type: inline-size; overflow-x: auto; border-radius: 16px; }
.caps table { inline-size: 100%; border-collapse: separate; border-spacing: 8px 8px; margin: -8px; }
.caps thead :is(th, td) { padding: 0; font-size: var(--type-0); font-weight: var(--weight-word); line-height: var(--leading-head); color: var(--text-2); text-align: start; vertical-align: bottom; }
.caps tbody th { position: sticky; inset-inline-start: 0; z-index: 1; inline-size: 30%; min-inline-size: 104px; padding: 0; background: linear-gradient(var(--fill-a), var(--fill-b)); background-attachment: fixed; font-size: var(--type-1); font-weight: var(--weight-word); line-height: var(--leading-head); text-align: start; }
.caps th a { color: inherit; text-underline-offset: 3px; }
.caps td { min-inline-size: 78px; padding: 0; }
.caps__one { position: relative; display: block; block-size: 40px; border-radius: 20px; overflow: hidden; background: var(--rest); color: var(--text); font-size: var(--type-1); font-weight: var(--weight-name); line-height: 40px; text-decoration: none; }
.caps__one i { position: absolute; inset-block: 0; inset-inline-start: 0; inline-size: max(var(--part), 14px); border-radius: 20px; background: var(--of); }
.caps__one > span { position: relative; display: block; padding-inline: 14px; text-align: start; }
/* The figure runs from left to right in either language, and begins where the capsule does. */
.caps__one:dir(rtl) > span { text-align: end; }
/* The figure in the ink of the fill where the fill lies under it, and in the ink of the piece beside it. */
.caps__one .is-in { position: absolute; inset: 0; color: var(--ink-of); clip-path: inset(0 calc(100% - var(--part)) 0 0); }
.caps__one:dir(rtl) .is-in { clip-path: inset(0 0 0 calc(100% - var(--part))); }
.caps__one.is-none { background: repeating-linear-gradient(135deg, var(--hatch) 0 1.5px, transparent 1.5px 7px); box-shadow: inset 0 0 0 1.5px var(--rest-lit); color: var(--text-2); font-size: var(--type-0); font-weight: var(--weight-word); }
.caps__one.is-none i, .caps__dash.caps__dash { display: none; }
.caps__one.is-none > span { inline-size: max-content; max-inline-size: 100%; block-size: 22px; margin: 9px auto; padding-inline: 8px; border-radius: 11px; background: var(--fill-b); line-height: 22px; }
.caps__one.is-over { box-shadow: 0 0 0 2px var(--fill-b), 0 0 0 4px var(--now); }
.caps__one:is(a):hover { box-shadow: 0 0 0 2px var(--fill-b), 0 0 0 4px var(--of); }
/* Narrow: the name stands over its line of capsules, so that all of them are seen at once. */
@container (max-width: 520px) {
    .caps table { border-spacing: 5px 6px; margin: -6px -5px; }
    .caps thead td { display: none; }
    .caps tbody tr { display: grid; grid-template-columns: repeat(var(--columns), minmax(0, 1fr)); gap: 6px 5px; padding: 6px 5px; }
    .caps thead tr { display: grid; grid-template-columns: repeat(var(--columns), minmax(0, 1fr)); gap: 5px; padding: 6px 5px 0; }
    .caps :is(table, thead, tbody) { display: block; }
    .caps tbody th { position: static; grid-column: 1 / -1; inline-size: auto; background: none; }
    .caps td { min-inline-size: 0; }
    .caps__one { block-size: 34px; border-radius: 17px; line-height: 34px; font-size: var(--type-0); }
    .caps__one i { border-radius: 17px; }
    .caps__one > span { padding-inline: 10px; }
    .caps__one.is-none > span { margin: 6px auto; padding-inline: 8px; }
    .caps__dash.caps__dash { display: block; }
    .caps__word { position: absolute; inline-size: 1px; block-size: 1px; overflow: hidden; clip-path: inset(50%); }
}
@media (prefers-reduced-motion: no-preference) { .caps__one i { transform-origin: 0 50%; animation: caps-in 480ms var(--spring) calc(var(--n) * 28ms) both; } .caps__one i:dir(rtl) { transform-origin: 100% 50%; } }
@keyframes caps-in { from { transform: scaleX(0.1); } }
</style>
