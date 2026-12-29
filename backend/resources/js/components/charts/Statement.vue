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
import { toneOf } from './looks.js';
import { walk } from '../../lib/waterfall.js';
import { formatPercent } from '../../lib/money.js';
import { remember } from '../../lib/motion.js';

const props = defineProps({
    ...frameProps,
    ...figureProps,
    /**
     * `[{ key, name, value, sign?, isTotal?, isUnknown?, isGuess?, hue?, say?, change?, isBetter?, note?, to?, parts? }]`. `value` as the server sends it,
     * `sign` -1 for what is taken away. `change` is a per cent and `isBetter` says whether that is good, where anybody knows.
     * `isUnknown` hatches a line that is an amount nobody can place yet, `isGuess` one the server calls an estimate. `hue` is its matter: without it a total is violet,
     * what is taken amber and what is added teal. `say` is written in place of the amount where the line is only the step between two sums. `parts` are lines like it.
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
const barOf = (from, to) => ({ insetInlineStart: percent(start(Math.min(from, to))), inlineSize: to === from ? 0 : `max(2px, ${percent(Math.abs(to - from) / scale.value.span)})` });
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
const amountOf = (row) => { if (row.say) return row.say; const amount = known(row.value); if (amount === null) return say.unknown(); const bare = String(row.value).replace(/^[-−]/, ''); return props.write ? props.write(row.value) : money(row.sign < 0 ? `-${bare}` : row.value); };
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
    <div class="panel__room"><table role="table" class="panel" :class="{ 'has-change': hasChange }">
      <caption class="sr-only">{{ isolateFigures(label || title) }}</caption>
      <thead role="rowgroup"><tr role="row">
        <th role="columnheader" scope="col">{{ t('chart.kit.name') }}</th>
        <th role="columnheader" scope="col" class="panel__figure">{{ t('chart.kit.amount') }}<small v-if="currency">{{ currency }}</small></th>
        <th v-if="hasChange" role="columnheader" scope="col" class="panel__figure panel__change">{{ against ?? t('chart.kit.change') }}</th>
        <th role="columnheader" scope="col" class="panel__way">{{ shareName ?? t('chart.kit.share') }}</th>
      </tr></thead>
      <tbody ref="body" role="rowgroup">
        <tr v-for="line in lines" :key="line.key" role="row" :class="{ 'is-total': line.level === 0 && line.row.sign === 0, 'is-part': line.level === 1, 'is-open': line.level === 0 && isOpen(line.row), 'is-unsure': line.row.isUnknown, 'is-rise': line.row.sign > 0 }">
          <th role="rowheader" scope="row">
            <button v-if="line.level === 0 && line.row.parts?.length" type="button" :aria-expanded="isOpen(line.row)" @click="toggle(line.row)"><i aria-hidden="true" />{{ isolateFigures(line.row.name) }}</button>
            <router-link v-else-if="opens(line.row.link)" :to="opens(line.row.link)">{{ isolateFigures(line.row.name) }}</router-link>
            <span v-else>{{ isolateFigures(line.row.name) }}</span>
            <small v-if="line.row.note">{{ isolateFigures(line.row.note) }}</small>
          </th>
          <td role="cell" class="panel__figure" :class="{ 'is-said': line.row.say }">{{ amountOf(line.row) }}</td>
          <td v-if="hasChange" role="cell" class="panel__figure panel__change" :class="{ 'is-better': line.row.isBetter === true, 'is-worse': line.row.isBetter === false }"><span v-if="known(line.row.change) !== null" class="panel__move" dir="ltr"><svg v-if="SHAPES[Math.sign(known(line.row.change))]" viewBox="0 0 10 10" aria-hidden="true"><path :d="SHAPES[Math.sign(known(line.row.change))]" /></svg>{{ changeOf(line.row) }}</span></td>
          <td role="cell" class="panel__way">
            <span class="panel__track" :class="{ 'is-full': line.beside?.['--within'] }">
              <i v-if="line.bar" class="panel__bar mk is-along mk--on" :class="{ 'is-ahead': line.row.isUnknown || line.row.isGuess }" :style="line.row.hue ? { ...line.bar, ...toneOf(line.row.hue) } : line.bar" aria-hidden="true" />
              <i v-if="line.wire && !isOpen(line.row)" class="panel__wire" :style="{ insetInlineStart: line.wire }" aria-hidden="true" />
              <em v-if="line.share !== null && line.beside" :style="line.beside">{{ say.share(line.share) }}</em>
            </span>
          </td>
        </tr>
      </tbody>
    </table></div>
  </ChartFrame>
</template>

<style scoped>
.panel__room { container-type: inline-size; }
.panel { inline-size: 100%; border-collapse: collapse; font-size: var(--type-1); }
/*
 * No ruling between the lines: each keeps the height of a row of its own and its figure stands at the point, which is
 * what holds one apart from the next. The only hairline is the one under the head, and the stronger rule over a total.
 */
.panel :is(th, td) { padding-block: 0; padding-inline: 0 var(--space-4); block-size: 44px; text-align: start; font-weight: 400; vertical-align: middle; border-block: 0; }
.panel thead th { block-size: 32px; border-block-end: 0; color: var(--text-3); font-size: var(--type-0); vertical-align: bottom; padding-block-end: var(--space-2); }
.panel .panel__figure { direction: ltr; text-align: end; white-space: nowrap; inline-size: 1%; }
.panel .is-said { direction: inherit; font-size: var(--type-0); color: var(--text-2); }
.panel small { color: var(--text-3); font-size: var(--type-0); }
.panel thead small { margin-inline-start: 6px; }
.panel tbody th small { display: block; }
.panel tbody th { min-inline-size: 9rem; }
/*
 * A figure cell is forced left to right so the digits read in their own order, and its logical padding then falls on
 * the physical right whichever way the page runs. So the space between the figures and the drawing is kept here, on a
 * cell that follows the page: in Arabic the heading of this column otherwise touched the heading of the amount.
 */
.panel .panel__way { inline-size: 46%; padding-inline: var(--space-4) 0; }
.is-total :is(th, .panel__figure:not(.panel__change)) { font-weight: var(--weight-figure); }
.panel__move svg { display: inline-block; inline-size: 0.6em; block-size: 0.6em; margin-inline-end: 0.4em; fill: currentColor; }
/* What the lines above come to: the one stronger rule a statement has. */
.panel .is-total :is(th, td) { border-block-start: 0; }
.panel button { display: inline-flex; align-items: center; gap: var(--space-2); min-block-size: 44px; margin: 0; padding: 0; border: 0; background: none; color: inherit; font: inherit; text-align: start; cursor: pointer; }
.panel button:focus-visible { outline: 2px solid var(--signal-ink); outline-offset: 2px; border-radius: var(--corner-mark); }
/* A plus that becomes a minus: its upright turns until it lies on the other. */
.panel button i { position: relative; flex: none; inline-size: 11px; block-size: 11px; color: var(--text-3); }
.panel button i::before, .panel button i::after { content: ''; position: absolute; inset-inline: 0; inset-block-start: 5px; block-size: 1.5px; background: currentColor; transition: transform var(--time-quick) var(--spring); }
.panel button i::after { transform: rotate(90deg); }
.panel button[aria-expanded='true'] i::after { transform: none; }
@media (hover: hover) { .panel button:hover { text-decoration: underline; text-underline-offset: 4px; } }
.panel tbody tr:not(.is-part) th > :is(span, a, small) { display: block; padding-inline-start: 19px; }
.is-part :is(th, td) { color: var(--text-2); }
.is-part th { padding-inline-start: 36px; }
.panel__track { position: relative; display: block; block-size: 44px; }
.panel__bar { position: absolute; inset-block: 8px; border-radius: var(--corner-small); }
.panel tr { --a: var(--amber-lit); --b: var(--amber-hue); --c: var(--amber-deep); }
.panel tr.is-rise { --a: var(--teal-lit); --b: var(--teal-hue); --c: var(--teal-deep); }
.panel tr.is-total { --a: var(--violet-lit); --b: var(--violet-hue); --c: var(--violet-deep); }
.is-part .panel__bar { inset-block: 16px; border-radius: var(--corner-mark); opacity: 0.8; }
.panel__wire { position: absolute; inset-block: 33px -11px; inline-size: 0; border-inline-start: 1.5px dashed var(--rest-lit); }
.panel__track em { position: absolute; inset-block: 0; display: grid; align-items: center; font-style: normal; font-size: var(--type-0); color: var(--text-2); white-space: nowrap; }
.is-total .panel__track em { color: var(--text); font-weight: var(--weight-name); }
.is-total .panel__track.is-full em { color: white; }
/* On a hatched bar the share has a plate of its own, as every word on hatching, and so has one that no total's violet carries. */
.panel tr:not(.is-total) .panel__track.is-full em, .is-total .panel__track.is-full .is-ahead ~ em { inset-block: 11px auto; block-size: 22px; padding-inline: var(--space-2); border-radius: var(--corner-mark); background: var(--behind); color: var(--text); }
.is-better { color: var(--in); }
.is-worse { color: var(--out); }
/* In a narrow place, on a phone or in a panel: the name and the amount, how it changed under the amount, and the bar under both. */
@container (max-width: 600px) {
    .panel, .panel :is(thead, tbody) { display: block; }
    .panel tr { display: grid; grid-template-columns: minmax(0, 1fr) auto; }
    /* Narrow, a line is held apart by the room round it, and the head keeps the one hairline it had. */
    .panel thead tr { border-block-end: 1px solid var(--line); padding-block-end: var(--space-2); }
    .panel tbody tr { padding-block: var(--space-2) var(--space-3); }
    .panel tbody tr.is-total { border-block-start: 1px solid var(--edge); padding-block-start: var(--space-3); }
    .panel :is(th, td) { grid-column: 2; padding-inline-end: 0; }
    .panel thead th { border: 0; }
    .panel tbody :is(th, td) { border: 0; block-size: auto; }
    .panel :is(thead, tbody) .panel__figure { inline-size: auto; }
    .panel .panel__figure { justify-self: end; }
    .panel tbody .panel__figure { align-self: center; }
    .panel tbody .panel__change:empty { display: none; }
    .panel tr > :first-child { grid-column: 1; grid-row: 1 / 3; min-inline-size: 0; padding-inline-end: var(--space-3); }
    .panel tbody tr > :first-child { display: grid; align-content: center; min-block-size: 40px; }
    .panel thead :is(th, .panel__change) { block-size: auto; padding-block-end: 0; }
    .panel tbody .panel__change { font-size: var(--type-0); }
    .panel thead .panel__way { display: none; }
    .panel tbody .panel__way { grid-column: 1 / -1; inline-size: auto; }
    .panel__track { block-size: 16px; }
    .panel__track.is-full { block-size: 32px; }
    .panel__bar, .is-part .panel__bar { inset-block: 3px auto; block-size: 10px; border-radius: var(--corner-mark); }
    .is-total .panel__track.is-full em, .is-total .panel__track.is-full .is-ahead ~ em { inset-block: 14px 0; block-size: auto; padding-inline: 0; background: none; color: var(--text); }
    .is-full em { inset-block-start: 14px; margin-inline-start: 0 !important; }
    .panel__wire { display: none; }
}
</style>
