<script setup>
/*
 * Things in an order, each with a thick bar, its figure and its share. What is below nought runs the other way from
 * the same line. When the order changes the rows move to their new places.
 *
 *     <Bars :items="[{ key: 7, name: 'Sidra', value: '288110.500', note: 'CR-1041', to: '/customers/7' }]" currency="KWD" shares />
 *
 * Slots: `mark`, `name`, `figure`, `note`, each with `{ item, index }`, for a page that says more than a name and a figure.
 */
import { computed, nextTick, ref, watch } from 'vue';
import ChartFrame from './ChartFrame.vue';
import EstimateMark from '../EstimateMark.vue';
import { isolateFigures } from '../figureText.js';
import { hueOf, toneOf } from './looks.js';
import { useOpening } from './pointer.js';
import { figureProps, frameOf, frameProps, useSay } from './say.js';
import { down, known, percent, reach } from './scale.js';
import { useWidth } from './width.js';
import { formatNumber, quantityDecimals } from '../../lib/format.js';
import { goesFrom, remember } from '../../lib/motion.js';
import { isAvailable } from '../../lib/metric.js';
import { useI18n } from '../../i18n/index.js';

const props = defineProps({
    ...frameProps,
    ...figureProps,
    /** `[{ key, name, value, note?, share?, before?, colour?, isRest?, isUnsure?, to? }]` in the order they are shown. `share` from 0 to 1. */
    items: { type: Array, required: true },
    /** Numbers in front. */
    ranked: { type: Boolean, default: false },
    /** The share of all beside the figure. Only where these are all, or every item brings its own. */
    shares: { type: Boolean, default: false },
    /** Bars as long as a share of the whole, and one strip over them that holds all: for parts of a whole. */
    whole: { type: Boolean, default: false },
    /** The largest there may be, where the bars do not measure each other. */
    most: { type: [Number, String], default: null },
    /** Falling below nought is no worse than standing above it: days before a date, for instance. */
    plain: { type: Boolean, default: false },
    /** So many at first, and the others by a button. */
    first: { type: Number, default: null },
    /** The dictionary key of what is counted beside each figure ('sales.orders'): an item brings its `count` as the metric it arrives as. One nobody knows is left out and is no count of nought. */
    counted: { type: String, default: null },
    /** The hue of the matter, for bars that have none of their own. */
    hue: { type: String, default: null },
    height: { type: Number, default: 200 },
    bare: { type: Boolean, default: false },
});
const at = defineModel('at', { type: [String, Number], default: null });

const say = useSay(props);
const { t, tn, locale } = useI18n();
const { opens } = useOpening();
const scale = computed(() => reach([...props.items.flatMap(({ value, before }) => [value, before]), props.most], { round: false }));
const nought = computed(() => 1 - down(0, scale.value));
const all = computed(() => props.items.reduce((sum, { value }) => sum + Math.max(0, known(value) ?? 0), 0));
const has = (field) => props.items.some((item) => item[field] !== null && item[field] !== undefined && item[field] !== '');
const lines = computed(() => props.items.map((item, index) => {
    const value = known(item.value);
    const [one, other] = value === null ? [nought.value, nought.value] : [nought.value, 1 - down(value, scale.value)];

    return { item, index, value, begins: Math.min(one, other), length: Math.abs(other - one), was: known(item.before) === null ? null : 1 - down(item.before, scale.value), share: item.share ?? (value === null || all.value === 0 || value < 0 ? null : value / all.value), colour: item.colour ?? (props.whole ? (item.isRest ? 'var(--text-3)' : hueOf(index)) : null) };
}));
/** The whole phrase comes from the dictionary: a figure with a noun glued to it is wrong in Arabic. */
const countOf = ({ count }) => (props.counted !== null && isAvailable(count) ? tn(props.counted, Number(count.value), { n: formatNumber(count.value, { locale: locale.value, decimals: quantityDecimals(count.value) }) }) : null);
const legend = computed(() => (has('before') ? [{ key: 'before', name: t('chart.kit.before'), look: 'line', colour: 'var(--text)' }] : []));
const isAll = ref(false);
/** One or two more are shown rather than hidden behind a button. */
const isCut = computed(() => props.first !== null && props.items.length > props.first + 2);
const shown = computed(() => (isCut.value && !isAll.value ? lines.value.slice(0, props.first) : lines.value));
const strip = computed(() => (props.whole ? lines.value.filter(({ value }) => value > 0) : []));
const table = computed(() => props.table ?? {
    head: [t('chart.kit.name'), t('chart.kit.amount'), ...(props.shares ? [t('chart.kit.share')] : []), ...(has('before') ? [t('chart.kit.before')] : [])],
    rows: lines.value.map(({ item, share }) => ({ key: item.key, cells: [item.note ? `${item.name} (${item.note})` : item.name, say.full(item.value), ...(props.shares ? [say.share(share)] : []), ...(has('before') ? [say.full(item.before)] : [])] })),
});

/* Rows go to their new places, bars from their old length to the new one. */
const list = ref(null);
const host = ref(null);
const width = useWidth(host);
const lengths = () => new Map(lines.value.map(({ item, begins, length }) => [String(item.key), { at: begins, length }]));
let was = lengths();
let settle = null;
watch(lines, () => { settle = list.value ? remember(list.value) : null; }, { flush: 'pre' });
watch(lines, () => {
    const now = lengths();
    const before = was;
    was = now;
    settle?.();
    nextTick(() => list.value?.querySelectorAll('[data-bar]').forEach((el) => goesFrom(el, before.get(el.dataset.bar), now.get(el.dataset.bar), { axis: 'x' })));
}, { flush: 'post' });
</script>

<template>
  <ChartFrame v-bind="frameOf(props)" :bare="bare" :legend="legend" :notes="notes" :table="table" :height="height" :state="state === 'ready' && items.length === 0 ? 'empty' : state">
    <div ref="host" class="bars" :style="toneOf(hue)">
      <div v-if="strip.length > 1" class="bars__strip" aria-hidden="true">
        <i v-for="(one, index) in strip" :key="one.item.key" class="mk is-along mk--on" :class="{ 'is-ahead': one.item.isUnsure, 'is-quiet': at !== null && at !== one.item.key, 'is-large': one.share * width > 170 }" :style="{ flexGrow: one.share, '--n': index, ...toneOf(one.colour) }" @pointerenter="at = one.item.key" @pointerleave="at = null"><b v-if="shares && one.share * width > 52">{{ say.share(one.share, one.share * width > 80 ? 1 : 0) }}</b></i>
      </div>
      <ol ref="list" class="bars__list" :class="{ 'is-ranked': ranked, 'is-parts': whole, 'is-plain': plain }">
        <li v-for="one in shown" :key="one.item.key" class="bars__row" :class="{ 'is-at': at === one.item.key, 'is-away': at !== null && at !== one.item.key }" :style="toneOf(one.colour)" @pointerenter="at = one.item.key" @pointerleave="at = null">
          <span v-if="ranked || whole" class="bars__mark" aria-hidden="true"><i v-if="whole" class="mk" :class="{ 'is-ahead': one.item.isUnsure }" /><slot v-else name="mark" :item="one.item" :index="one.index">{{ one.index + 1 }}</slot></span>
          <span class="bars__name">
            <slot name="name" :item="one.item" :index="one.index"><component :is="opens(one.item.to) ? 'router-link' : 'span'" :to="opens(one.item.to) ?? undefined" @focus="at = one.item.key" @blur="at = null"><bdi>{{ one.item.name }}</bdi></component></slot>
            <small v-if="one.item.note || $slots.note"><slot name="note" :item="one.item" :index="one.index"><bdi>{{ one.item.note }}</bdi></slot></small>
          </span>
          <span class="bars__figure figure-column"><slot name="figure" :item="one.item" :index="one.index">{{ say.full(one.item.value) }}</slot><small v-if="shares && one.share !== null">{{ say.share(one.share) }}</small><small v-if="countOf(one.item)" class="bars__count">{{ countOf(one.item) }} <EstimateMark :metric="one.item.count" /></small></span>
          <span class="bars__track" aria-hidden="true">
            <i v-if="one.value !== null && one.value !== 0" :data-bar="one.item.key" class="bars__bar mk is-along mk--on" :class="{ 'is-below': one.value < 0, 'is-ahead': one.item.isUnsure }" :style="{ '--n': one.index, insetInlineStart: percent(one.begins), inlineSize: `max(6px, ${percent(one.length)})` }" />
            <i v-else-if="one.value === null" class="bars__none mk is-none" />
            <i v-if="nought > 0.001" class="bars__nought" :style="{ insetInlineStart: percent(nought) }" />
            <i v-if="one.was !== null" class="bars__was" :style="{ insetInlineStart: percent(one.was) }" />
          </span>
        </li>
      </ol>
      <button v-if="isCut" type="button" class="bars__more" @click="isAll = !isAll">{{ isAll ? t('chart.kit.showFewer') : isolateFigures(t('chart.kit.showAll', { n: say.count(items.length) })) }}</button>
    </div>
  </ChartFrame>
</template>

<style scoped>
.bars { container-type: inline-size; min-inline-size: 0; }
.bars__list { margin: 0; padding: 0; list-style: none; }
/* One grid for all rows: bars of rows that each had their own would each have another scale. */
.bars__list { display: grid; grid-template-columns: [name] minmax(0, 15rem) [track] minmax(0, 1fr) [figure] auto; column-gap: var(--space-4); }
.bars__list.is-ranked { grid-template-columns: [mark] auto [name] minmax(0, 15rem) [track] minmax(0, 1fr) [figure] auto; }
.bars__row { grid-column: 1 / -1; display: grid; grid-template-columns: subgrid; align-items: center; min-block-size: 44px; padding-block: var(--space-1); }
.bars__mark { grid-column: mark; min-inline-size: 1.4em; color: var(--text-3); font-size: var(--type-0); font-variant-numeric: tabular-nums; }
.bars__mark i { position: relative; display: block; inline-size: 13px; block-size: 13px; border-radius: var(--corner-mark); background: var(--b); }
.bars__name { grid-column: name; min-inline-size: 0; line-height: var(--leading-head); }
.bars__name :is(a, span) { color: var(--text); overflow-wrap: anywhere; }
.bars__name a { text-decoration: underline; text-decoration-color: var(--edge); text-underline-offset: 4px; }
.bars__name a:focus-visible { outline: 2px solid var(--signal-ink); outline-offset: 2px; border-radius: var(--corner-mark); }
.bars__row small { display: block; color: var(--text-3); font-size: var(--type-0); }
/* To the right in both languages, so that the points stand under each other. */
.bars__figure { grid-column: figure; text-align: var(--side-of-figures); font-weight: var(--weight-name); white-space: nowrap; font-variant-numeric: tabular-nums; }
.bars__figure small { font-weight: 400; }
.bars__track { grid-column: track; grid-row: 1; position: relative; block-size: 26px; border-radius: var(--corner-small); background: color-mix(in srgb, var(--ring-rest) 55%, transparent); }
.bars__row.is-away .bars__track { opacity: 0.55; }
.bars__track { transition: opacity var(--time-base) var(--spring); }
.bars__bar { position: absolute; inset-block: 0; border-radius: var(--corner-mark) var(--corner-small) var(--corner-small) var(--corner-mark); }
:dir(rtl) > .bars__bar { border-radius: var(--corner-small) var(--corner-mark) var(--corner-mark) var(--corner-small); }
.bars__bar.is-below { --a: var(--coral-lit); --b: var(--coral-hue); --c: var(--coral-deep); border-radius: var(--corner-small) var(--corner-mark) var(--corner-mark) var(--corner-small); background: linear-gradient(270deg, var(--c), var(--b) 50%, var(--a)); }
:dir(rtl) > .bars__bar.is-below { border-radius: var(--corner-mark) var(--corner-small) var(--corner-small) var(--corner-mark); background: linear-gradient(90deg, var(--c), var(--b) 50%, var(--a)); }
.is-plain .bars__bar.is-below { --a: inherit; --b: inherit; --c: inherit; }
.bars__none { position: absolute; inset: 0; border-radius: var(--corner-small); }
.bars__nought { position: absolute; inset-block: -13px; inline-size: 1.5px; background: var(--rest-lit); }
.bars__was { position: absolute; inset-block: -4px; inline-size: 3px; margin-inline-start: -1.5px; border-radius: 2px; background: var(--text); box-shadow: 0 0 0 2px var(--behind); }
.bars__more { min-block-size: 44px; padding: 0; border: 0; background: none; color: var(--text-2); font: inherit; font-size: var(--type-0); text-decoration: underline; text-underline-offset: 4px; cursor: pointer; }
.bars__more:focus-visible { outline: 2px solid var(--signal-ink); outline-offset: 2px; border-radius: var(--corner-mark); }
/* A whole laid out in loose parts, each with its share in it where there is room. */
.bars__strip { display: flex; gap: var(--space-1); block-size: 64px; margin-block-end: var(--space-4); }
.bars__strip i { --round: 18px; position: relative; display: grid; place-items: center; flex: 1 1 0; min-inline-size: 4px; border-radius: min(18px, 50%) / 18px; transition: opacity var(--time-base) var(--spring); overflow: hidden; font-style: normal; }
.bars__strip b { font-size: var(--type-1); font-weight: var(--weight-name); color: var(--foot); }
.bars__strip .is-large b { font-size: var(--type-5); font-weight: var(--weight-figure); }
.bars__strip .is-ahead b { padding: 0 6px; border-radius: var(--corner-mark); background: var(--behind); color: var(--text); }
.bars__list.is-parts { grid-template-columns: [mark] auto [name] minmax(0, 1fr) [figure] auto; column-gap: var(--space-3); }
/* Parts of a whole read down their figures, held apart by the room between them and not by a rule. */
.is-parts .bars__row { min-block-size: 44px; }
.is-parts .bars__track { display: none; }
@container (max-width: 560px) {
    .bars__list { grid-template-columns: [name] minmax(0, 1fr) [figure] auto; column-gap: var(--space-3); }
    .bars__list.is-ranked { grid-template-columns: [mark] auto [name] minmax(0, 1fr) [figure] auto; }
    .bars__row { row-gap: var(--space-2); padding-block: var(--space-2); }
    .bars__mark { align-self: start; padding-block-start: 2px; }
    .bars__track { grid-column: name / -1; grid-row: 2; block-size: 12px; }
    .bars__was { inset-block: -3px; }
    /* In a list of parts the mark is the first sign of its name and stands on its line. */
    .is-parts .bars__mark { align-self: center; padding: 0; }
}
</style>
