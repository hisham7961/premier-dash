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
import { isolateFigures } from '../figureText.js';
import { hueOf } from './looks.js';
import { useOpening } from './pointer.js';
import { figureProps, frameOf, frameProps, useSay } from './say.js';
import { down, known, percent, reach } from './scale.js';
import { goesFrom, remember } from '../../lib/motion.js';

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
    height: { type: Number, default: 200 },
    bare: { type: Boolean, default: false },
});
const at = defineModel('at', { type: [String, Number], default: null });

const say = useSay(props);
const { t } = say;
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
const legend = computed(() => (has('before') ? [{ key: 'before', name: t('chart.kit.before'), look: 'line', colour: 'var(--third)' }] : []));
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
    <div class="bars">
      <div v-if="strip.length > 1" class="bars__strip" aria-hidden="true"><i v-for="one in strip" :key="one.item.key" :class="{ 'is-unsure': one.item.isUnsure, 'is-away': at !== null && at !== one.item.key }" :style="{ flexGrow: one.share, '--of': one.colour }" /></div>
      <ol ref="list" class="bars__list" :class="{ 'is-ranked': ranked, 'is-parts': whole, 'is-plain': plain }">
        <li v-for="one in shown" :key="one.item.key" class="bars__row" :class="{ 'is-at': at === one.item.key }" @pointerenter="at = one.item.key" @pointerleave="at = null">
          <span v-if="ranked || whole" class="bars__mark" aria-hidden="true"><i v-if="whole" :class="{ 'is-unsure': one.item.isUnsure }" :style="{ '--of': one.colour }" /><slot v-else name="mark" :item="one.item" :index="one.index">{{ one.index + 1 }}</slot></span>
          <span class="bars__name">
            <slot name="name" :item="one.item" :index="one.index"><component :is="opens(one.item.to) ? 'router-link' : 'span'" :to="opens(one.item.to) ?? undefined" @focus="at = one.item.key" @blur="at = null"><bdi>{{ one.item.name }}</bdi></component></slot>
            <small v-if="one.item.note || $slots.note"><slot name="note" :item="one.item" :index="one.index"><bdi>{{ one.item.note }}</bdi></slot></small>
          </span>
          <span class="bars__figure figure-column"><slot name="figure" :item="one.item" :index="one.index">{{ say.full(one.item.value) }}</slot><small v-if="shares && one.share !== null">{{ say.share(one.share) }}</small></span>
          <span class="bars__track" aria-hidden="true">
            <i v-if="one.value !== null && one.value !== 0" :data-bar="one.item.key" class="bars__bar" :class="{ 'is-below': one.value < 0, 'is-unsure': one.item.isUnsure }" :style="{ insetInlineStart: percent(one.begins), inlineSize: `max(4px, ${percent(one.length)})`, ...(one.colour ? { '--of': one.colour } : {}) }" />
            <i v-else-if="one.value === null" class="bars__none" />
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
.bars__mark i { display: block; inline-size: 12px; block-size: 12px; border-radius: 3px; background: var(--of); }
.bars__name { grid-column: name; min-inline-size: 0; line-height: var(--leading-head); }
.bars__name :is(a, span) { color: var(--text); overflow-wrap: anywhere; }
.bars__name a { text-decoration: underline; text-decoration-color: var(--edge); text-underline-offset: 4px; }
.bars__name a:focus-visible { outline: 2px solid var(--signal-ink); outline-offset: 2px; border-radius: 4px; }
.bars__row small { display: block; color: var(--text-3); font-size: var(--type-0); }
/* To the right in both languages, so that the points stand under each other. */
.bars__figure { grid-column: figure; text-align: var(--side-of-figures); font-weight: 500; white-space: nowrap; font-variant-numeric: tabular-nums; }
.bars__track { grid-column: track; grid-row: 1; position: relative; block-size: 22px; }
.bars__bar { position: absolute; inset-block: 0; border-radius: 4px 11px 11px 4px; background: var(--of, var(--body)); border-inline-end: 2px solid var(--of, var(--text-3)); }
:dir(rtl) > .bars__bar { border-radius: 11px 4px 4px 11px; }
.bars__bar.is-below { border: 0; background: var(--out); border-radius: 11px 4px 4px 11px; }
:dir(rtl) > .bars__bar.is-below { border-radius: 4px 11px 11px 4px; }
.is-plain .bars__bar.is-below { background: var(--of, var(--body)); }
.is-at:not(.is-parts .is-at) .bars__bar:not(.is-below) { background: var(--grooves-across), var(--bone); }
.is-at .bars__bar.is-below { background: var(--grooves-across), var(--out); }
.is-plain .is-at .bars__bar.is-below { background: var(--grooves-across), var(--bone); }
.bars__bar.is-unsure, .bars__mark i.is-unsure, .bars__strip i.is-unsure { color: var(--of, var(--edge)); background: var(--hatching-own); box-shadow: inset 0 0 0 1.5px var(--of, var(--edge)); }
.bars__none { position: absolute; inset: 0; border-radius: 11px; background: var(--hatching); opacity: 0.4; }
.bars__nought { position: absolute; inset-block: -11px; inline-size: 1px; background: var(--edge); }
.bars__was { position: absolute; inset-block: -4px; inline-size: 2px; margin-inline-start: -1px; border-radius: 1px; background: var(--third); }
.bars__more { min-block-size: 44px; padding: 0; border: 0; background: none; color: var(--text-2); font: inherit; font-size: var(--type-0); text-decoration: underline; text-underline-offset: 4px; cursor: pointer; }
.bars__more:focus-visible { outline: 2px solid var(--signal-ink); outline-offset: 2px; border-radius: 4px; }
.bars__strip { display: flex; gap: 2px; block-size: 36px; margin-block-end: var(--space-3); }
.bars__strip i { flex: 1 1 0; min-inline-size: 3px; border-radius: 6px; background: var(--of); transition: opacity var(--time-quick); }
.bars__strip i:first-child { border-start-start-radius: 14px; border-end-start-radius: 14px; }
.bars__strip i:last-child { border-start-end-radius: 14px; border-end-end-radius: 14px; }
.bars__strip i.is-away { opacity: 0.35; }
.bars__list.is-parts { grid-template-columns: [mark] auto [name] minmax(0, 1fr) [figure] auto; column-gap: var(--space-3); }
/* Parts of a whole read down their figures, held apart by the room between them and not by a rule. */
.is-parts .bars__row { min-block-size: 44px; }
.is-parts .bars__track { display: none; }
@container (max-width: 560px) {
    .bars__list { grid-template-columns: [name] minmax(0, 1fr) [figure] auto; column-gap: var(--space-3); }
    .bars__list.is-ranked { grid-template-columns: [mark] auto [name] minmax(0, 1fr) [figure] auto; }
    .bars__row { row-gap: 6px; padding-block: 9px; }
    .bars__mark { align-self: start; padding-block-start: 2px; }
    .bars__track { grid-column: name / -1; grid-row: 2; block-size: 12px; }
    .bars__nought { position: absolute; inset-block: -11px; inline-size: 1px; background: var(--edge); }
.bars__was { inset-block: -3px; }
}
</style>
