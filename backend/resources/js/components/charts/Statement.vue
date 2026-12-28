<script setup>
/*
 * A statement: the table and its waterfall in one. Every line has its amount, how it changed and its place in the way
 * from the first total to the last; a line opens in its place and shows what is in it, on the same scale.
 *
 *     <Statement :rows="[{ key: 'revenue', name: 'Revenue', value: '1744916.709', isTotal: true, change: '1.7', parts: [{ key: 'a', name: 'Cedarline', value: '889000.000' }] }]" currency="KWD" />
 */
import { computed, nextTick, ref } from 'vue';
import ChartFrame from './ChartFrame.vue';
import { isolate, isolateFigures } from '../figureText.js';
import { useOpening } from './pointer.js';
import { figureProps, frameOf, frameProps, useSay } from './say.js';
import { known, percent, reach } from './scale.js';
import { walk } from '../../lib/waterfall.js';
import { formatPercent } from '../../lib/money.js';
import { remember } from '../../lib/motion.js';

const props = defineProps({
    ...frameProps,
    ...figureProps,
    /**
     * `[{ key, name, value, sign?, isTotal?, isUnknown?, change?, isBetter?, note?, to?, parts? }]`. `value` as the server sends it,
     * `sign` -1 for what is taken away. `change` is a per cent and `isBetter` says whether that is good, where anybody knows.
     * `isUnknown` hatches a line that is an amount nobody can place yet. `parts` are lines like it.
     */
    rows: { type: Array, required: true },
    /** What the changes are against. */
    against: { type: String, default: null },
    /** What the shares are of; the first total where nothing is said. */
    shareOf: { type: [String, Number], default: null },
    shareName: { type: String, default: null },
    height: { type: Number, default: 320 },
});
const opened = defineModel('opened', { type: Array, default: () => [] });

const say = useSay(props);
const { t, locale } = say;
const { opens } = useOpening();
const body = ref(null);
const signOf = (row) => (row.isTotal ? 0 : row.sign ?? (known(row.value) < 0 ? -1 : 1));
const walked = computed(() => walk(props.rows.map((row) => ({ ...row, sign: signOf(row) }))).map((row, index) => ({ ...row, link: props.rows[index].to ?? null })));
const scale = computed(() => reach(walked.value.flatMap(({ from, to }) => (from === null ? [] : [from, to])), { round: false }));
const whole = computed(() => known(props.shareOf) ?? Math.abs(walked.value.find((row) => !row.sign && row.span !== null)?.to ?? 0));
const hasChange = computed(() => props.rows.some((row) => known(row.change) !== null));
const isOpen = (row) => opened.value.includes(row.key);
const start = (value) => (value - scale.value.low) / scale.value.span;
const barOf = (from, to) => ({ insetInlineStart: percent(start(Math.min(from, to))), inlineSize: `max(2px, ${percent(Math.abs(to - from) / scale.value.span)})` });
/** The share stands behind its bar, before it where the bar reaches the edge, and in it where the bar takes the whole width. */
const besideOf = (from, to) => {
    const [begins, ends] = [start(Math.min(from, to)), start(Math.max(from, to))];

    return ends <= 0.84 ? { insetInlineStart: percent(ends), marginInlineStart: '8px' } : begins >= 0.16 ? { insetInlineEnd: percent(1 - begins), marginInlineEnd: '8px' } : { insetInlineStart: percent(begins), marginInlineStart: '10px', '--within': 1 };
};

/** The parts of a line walk within the stretch of the line itself. */
const lines = computed(() => walked.value.flatMap((row, index) => {
    const next = walked.value[index + 1];
    const own = { row, key: row.key, level: 0, bar: row.span === null ? null : barOf(row.from, row.to), beside: row.span === null ? null : besideOf(row.from, row.to), wire: row.to === null || !next || next.from === null ? null : percent(start(row.to)), share: row.span === null || !whole.value ? null : row.span / whole.value };
    if (!isOpen(row) || !row.parts?.length) return [own];
    let run = row.from ?? 0;
    const way = row.sign === 0 ? Math.sign(row.to ?? 1) || 1 : row.sign;

    return [own, ...row.parts.map((part) => {
        const amount = known(part.value);
        const from = run;
        if (amount !== null && row.span !== null) run += way * Math.abs(amount) * (amount < 0 && row.sign === 0 ? -1 : 1);

        return { row: { ...part, sign: row.sign, link: part.to ?? null }, key: `${row.key}/${part.key}`, level: 1, bar: amount === null || row.span === null ? null : barOf(from, run), beside: amount === null || row.span === null ? null : besideOf(from, run), wire: null, share: amount === null || !whole.value ? null : Math.abs(amount) / whole.value };
    })];
}));

/** What is taken away is written with its sign, whichever way the server sent it. */
const amountOf = (row) => { const amount = known(row.value); if (amount === null) return say.unknown(); const bare = String(row.value).replace(/^[-−]/, ''); return props.write ? props.write(row.value) : money(row.sign < 0 ? `-${bare}` : row.value); };
const money = (value) => isolate(say.full(value).replace(/[\u2066\u2069]/g, '').replace(props.currency ? ` ${props.currency}` : '', ''));
const changeOf = (row) => (known(row.change) === null ? '' : formatPercent(String(row.change), { locale: locale.value, signed: Number(row.change) !== 0, decimals: 1 }));
/** A shape beside the sign, so that up and down are read without colour. */
const SHAPES = { 1: 'M5 2 9.4 8.6H.6z', [-1]: 'M5 8.6.6 2h8.8z' };

async function toggle(row) {
    const settle = remember(body.value);
    opened.value = isOpen(row) ? opened.value.filter((key) => key !== row.key) : [...opened.value, row.key];
    await nextTick();
    settle();
}
</script>

<template>
  <ChartFrame v-bind="frameOf(props)" :notes="notes" :height="height" :state="state === 'ready' && rows.length === 0 ? 'empty' : state">
    <!-- It is a table already, and has no other one behind it. -->
    <div class="paper__room"><table role="table" class="paper" :class="{ 'has-change': hasChange }">
      <caption class="sr-only">{{ isolateFigures(label || title) }}</caption>
      <thead role="rowgroup"><tr role="row">
        <th role="columnheader" scope="col">{{ t('chart.kit.name') }}</th>
        <th role="columnheader" scope="col" class="paper__figure">{{ t('chart.kit.amount') }}<small v-if="currency">{{ currency }}</small></th>
        <th v-if="hasChange" role="columnheader" scope="col" class="paper__figure paper__change">{{ against ?? t('chart.kit.change') }}</th>
        <th role="columnheader" scope="col" class="paper__way">{{ shareName ?? t('chart.kit.share') }}</th>
      </tr></thead>
      <tbody ref="body" role="rowgroup">
        <tr v-for="line in lines" :key="line.key" role="row" :class="{ 'is-total': line.level === 0 && line.row.sign === 0, 'is-part': line.level === 1, 'is-open': line.level === 0 && isOpen(line.row), 'is-unsure': line.row.isUnknown, 'is-rise': line.row.sign > 0 }">
          <th role="rowheader" scope="row">
            <button v-if="line.level === 0 && line.row.parts?.length" type="button" :aria-expanded="isOpen(line.row)" @click="toggle(line.row)"><i aria-hidden="true" />{{ isolateFigures(line.row.name) }}</button>
            <router-link v-else-if="opens(line.row.link)" :to="opens(line.row.link)">{{ isolateFigures(line.row.name) }}</router-link>
            <span v-else>{{ isolateFigures(line.row.name) }}</span>
            <small v-if="line.row.note">{{ isolateFigures(line.row.note) }}</small>
          </th>
          <td role="cell" class="paper__figure">{{ amountOf(line.row) }}</td>
          <td v-if="hasChange" role="cell" class="paper__figure paper__change" :class="{ 'is-better': line.row.isBetter === true, 'is-worse': line.row.isBetter === false }"><span v-if="known(line.row.change) !== null" class="paper__move" dir="ltr"><svg v-if="SHAPES[Math.sign(known(line.row.change))]" viewBox="0 0 10 10" aria-hidden="true"><path :d="SHAPES[Math.sign(known(line.row.change))]" /></svg>{{ changeOf(line.row) }}</span></td>
          <td role="cell" class="paper__way">
            <span class="paper__track" :class="{ 'is-full': line.beside?.['--within'] }">
              <i v-if="line.bar" class="paper__bar" :style="line.bar" aria-hidden="true" />
              <i v-if="line.wire && !isOpen(line.row)" class="paper__wire" :style="{ insetInlineStart: line.wire }" aria-hidden="true" />
              <em v-if="line.share !== null && line.beside" :style="line.beside">{{ say.share(line.share) }}</em>
            </span>
          </td>
        </tr>
      </tbody>
    </table></div>
  </ChartFrame>
</template>

<style scoped>
.paper__room { container-type: inline-size; }
.paper { inline-size: 100%; border-collapse: collapse; font-size: var(--type-1); }
.paper :is(th, td) { padding-block: 0; padding-inline: 0 var(--space-4); block-size: 44px; text-align: start; font-weight: 400; vertical-align: middle; border-block-start: 1px solid var(--line); }
.paper thead th { block-size: 32px; border: 0; color: var(--text-3); font-size: var(--type-0); vertical-align: bottom; padding-block-end: var(--space-2); }
.paper .paper__figure { direction: ltr; text-align: end; white-space: nowrap; inline-size: 1%; }
.paper small { color: var(--text-3); font-size: var(--type-0); }
.paper thead small { margin-inline-start: 6px; }
.paper tbody th small { display: block; }
.paper tbody th { min-inline-size: 9rem; }
/*
 * A figure cell is forced left to right so the digits read in their own order, and its logical padding then falls on
 * the physical right whichever way the page runs. So the space between the figures and the drawing is kept here, on a
 * cell that follows the page: in Arabic the heading of this column otherwise touched the heading of the amount.
 */
.paper .paper__way { inline-size: 46%; padding-inline: var(--space-4) 0; }
.is-total :is(th, .paper__figure:not(.paper__change)) { font-weight: 500; }
.paper__move svg { display: inline-block; inline-size: 0.6em; block-size: 0.6em; margin-inline-end: 0.4em; fill: currentColor; }
.paper .is-total :is(th, td) { border-block-start-color: var(--edge); }
.paper button { display: inline-flex; align-items: center; gap: var(--space-2); min-block-size: 44px; margin: 0; padding: 0; border: 0; background: none; color: inherit; font: inherit; text-align: start; cursor: pointer; }
.paper button:focus-visible { outline: 2px solid var(--signal-ink); outline-offset: 2px; border-radius: 4px; }
/* A plus that becomes a minus: its upright turns until it lies on the other. */
.paper button i { position: relative; flex: none; inline-size: 11px; block-size: 11px; color: var(--text-3); }
.paper button i::before, .paper button i::after { content: ''; position: absolute; inset-inline: 0; inset-block-start: 5px; block-size: 1.5px; background: currentColor; transition: transform var(--time-quick) var(--spring); }
.paper button i::after { transform: rotate(90deg); }
.paper button[aria-expanded='true'] i::after { transform: none; }
@media (hover: hover) { .paper button:hover { text-decoration: underline; text-underline-offset: 4px; } }
.paper tbody tr:not(.is-part) th > :is(span, a) { padding-inline-start: 19px; }
.is-part :is(th, td) { color: var(--text-2); border-block-start-color: color-mix(in srgb, var(--line) 55%, transparent); }
.is-part th { padding-inline-start: 36px; }
.paper__track { position: relative; display: block; block-size: 44px; }
.paper__bar { position: absolute; inset-block: 11px; border-radius: 7px; background: var(--out); }
.is-rise .paper__bar { background: var(--in); }
.is-total .paper__bar { background: var(--body); box-shadow: inset 0 0 0 1px color-mix(in srgb, var(--edge) 60%, transparent); }
tr:last-child.is-total .paper__bar { background: var(--bone); }
.is-part .paper__bar { inset-block: 17px; opacity: 0.8; }
.is-unsure .paper__bar { background: var(--hatching); box-shadow: inset 0 0 0 1px var(--edge); }
.paper__wire { position: absolute; inset-block: 33px -11px; inline-size: 1px; background: var(--edge); }
.paper__track em { position: absolute; inset-block: 0; display: grid; align-items: center; font-style: normal; font-size: var(--type-0); color: var(--text-2); white-space: nowrap; }
.is-total .paper__track em { color: var(--text); }
.is-better { color: var(--in); }
.is-worse { color: var(--out); }
/* In a narrow place, on a phone or in a panel: the name and the amount, how it changed under the amount, and the bar under both. */
@container (max-width: 600px) {
    .paper, .paper :is(thead, tbody) { display: block; }
    .paper tr { display: grid; grid-template-columns: minmax(0, 1fr) auto; }
    .paper tbody tr { border-block-start: 1px solid var(--line); padding-block: 2px 8px; }
    .paper tbody tr.is-total { border-block-start-color: var(--edge); }
    .paper :is(th, td) { grid-column: 2; padding-inline-end: 0; }
    .paper tbody :is(th, td) { border: 0; block-size: auto; }
    .paper :is(thead, tbody) .paper__figure { inline-size: auto; }
    .paper .paper__figure { justify-self: end; }
    .paper tbody .paper__figure { align-self: center; }
    .paper tbody .paper__change:empty { display: none; }
    .paper tr > :first-child { grid-column: 1; grid-row: 1 / 3; min-inline-size: 0; padding-inline-end: var(--space-3); }
    .paper tbody tr > :first-child { display: grid; align-content: center; min-block-size: 40px; }
    .paper thead :is(th, .paper__change) { block-size: auto; padding-block-end: 0; }
    .paper tbody .paper__change { font-size: var(--type-0); }
    .paper thead .paper__way { display: none; }
    .paper tbody .paper__way { grid-column: 1 / -1; inline-size: auto; }
    .paper__track { block-size: 16px; }
    .paper__track.is-full { block-size: 32px; }
    .paper__bar, .is-part .paper__bar { inset-block: 3px auto; block-size: 10px; border-radius: 5px; }
    .is-full em { inset-block-start: 14px; margin-inline-start: 0 !important; }
    .paper__wire { display: none; }
}
</style>
