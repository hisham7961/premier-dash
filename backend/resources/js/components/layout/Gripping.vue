<script setup>
/*
 * Two pieces that grip into each other, and what stands round them: the first window of a page.
 *
 *     <Gripping form="step">
 *         <template #lead="{ grips }"><Tile rank="lead" :wide="12" :grips="grips" …/></template>
 *         <template #beside="{ grips }"><NeedsYou :grips="grips" …/></template>
 *         <Tile hue="violet" …/><Tile hue="azure" …/>
 *     </Gripping>
 *
 * `step`  the lead stands at the start over two rows, and what stands beside it reaches over its shoulder with a tongue 82 high;
 *         one or two pieces stand under that one.
 * `bay`   the lead takes the whole width, and what stands beside it rises into its foot at the end. The others stand in the row under
 *         the lead, beside the piece that rises.
 *
 * What stands beside tells its own part of the bargain: `--reach` is how far the tongue goes over the lead, and what it writes
 * under the tongue keeps that far from its start. In a room under 1080 the pieces come apart, each whole, in the order they are
 * written.
 */
import { onBeforeUnmount, onMounted, provide, ref } from 'vue';

const props = defineProps({
    form: { type: String, default: 'step' },
    /** Of twelve columns: what the lead takes in a `step`, what the piece beside it takes in a `bay`. */
    wide: { type: Number, default: 7 },
    /** How far the piece beside reaches into the lead: over it in a `step`, up into it in a `bay`. */
    reach: { type: Number, default: 176 },
    /** What stands beside is read before the lead, and where the pieces come apart it stands above it. */
    besideFirst: Boolean,
    /** In a `bay`: the pieces under the lead are as wide as each other, where the first has no more to say than the next. */
    even: Boolean,
    /** The pieces under the one beside stand over each other and not next to each other: for two that say a line or two each. */
    stacked: Boolean,
    /** The pair is all there is on the page now: it takes the window, up to 620, and what it draws stands in the middle of it. */
    fills: Boolean,
    /** The least height of each row; one alone says that there is no second. */
    rows: { type: Array, default: () => [200, 208] },
});

const GAP = 10;
const TONGUE = 82;
const host = ref(null);
/** It spans the page: as wide as that stands, and measured once it is there, so that it comes in the shape it keeps. */
const isWide = ref((globalThis.document?.querySelector?.('main')?.clientWidth ?? 0) >= 1080);
provide('gripping', isWide);
let watching = null;
const measure = () => { if (host.value) isWide.value = host.value.offsetWidth >= 1080; };
onMounted(() => { measure(); if (typeof ResizeObserver !== 'undefined') { watching = new ResizeObserver(measure); watching.observe(host.value); } });
onBeforeUnmount(() => watching?.disconnect());

const LEAD = { plain: () => ({}), step: () => ({ te: [props.reach, TONGUE + GAP] }), bay: () => ({ be: [(w) => (w + GAP) * (props.wide / 12), props.reach + GAP] }) };
const BESIDE = { plain: () => ({}), step: () => ({ bs: [props.reach, -TONGUE] }), bay: () => ({}) };
</script>

<template>
  <div ref="host" class="gripping" :class="[`gripping--${form}`, { 'is-gripping': isWide, 'gripping--even': even, 'gripping--stacked': stacked, 'gripping--fills': fills }]" :style="{ '--lead-wide': wide, '--reach': isWide && form === 'step' ? `${reach}px` : '0px', '--rise': `${reach}px`, '--row-1': `${rows[0]}px`, '--row-2': `${rows[1] ?? 0}px` }">
    <div v-if="$slots.beside && besideFirst" class="gripping__beside"><slot name="beside" :grips="BESIDE[form]()" /></div>
    <div class="gripping__lead"><slot name="lead" :grips="$slots.beside ? LEAD[form]() : {}" /></div>
    <div v-if="$slots.beside && !besideFirst" class="gripping__beside"><slot name="beside" :grips="BESIDE[form]()" /></div>
    <div v-if="$slots.default" class="gripping__others"><slot /></div>
  </div>
</template>

<style scoped>
.gripping { display: grid; grid-template-columns: minmax(0, 1fr); gap: var(--space-2); }
.gripping > div { display: grid; min-width: 0; }
.gripping__others { grid-template-columns: minmax(0, 1fr); gap: var(--space-2); }
/* Whatever stands in a place fills it: how wide a tile asks to be is for a grid of twelve. */
.gripping > div > :deep(*) { grid-column: auto !important; }
@media (min-width: 720px) { .gripping:not(.is-gripping) > .gripping__others { grid-template-columns: repeat(2, minmax(0, 1fr)); } }
@media (min-width: 720px) { .gripping:not(.is-gripping) > .gripping__others > :deep(:only-child), .gripping:not(.is-gripping) > .gripping__others > :deep(:nth-child(odd):last-child) { grid-column: 1 / -1 !important; } }
/* What the lead writes keeps clear of the corner it gives away. */
.is-gripping.gripping--step > .gripping__lead :deep(> .tile > .tile__head) { padding-inline-end: var(--reach); }
/* What it writes under its name stands clear of the tongue over it; and under the tongue the neighbour keeps clear of the lead. */
.is-gripping.gripping--step > .gripping__lead :deep(> .tile > .tile__head) { min-block-size: 80px; }
.is-gripping.gripping--step > .gripping__beside :deep(> .tile > :is(.tile__body, .tile__foot)) { padding-inline-start: var(--reach); }
/* The room it keeps clear of lies over the lead, and whatever is pressed there is the lead's. */
.is-gripping.gripping--step > .gripping__beside, .is-gripping.gripping--step > .gripping__beside :deep(> :is(.tile, .needs)), .is-gripping.gripping--step > .gripping__beside :deep(> .tile > :is(.tile__body, .tile__foot)) { pointer-events: none; }
.is-gripping.gripping--step > .gripping__beside :deep(> .tile > :is(.tile__body, .tile__foot) > *), .is-gripping.gripping--step > .gripping__beside :deep(> .tile > :not(.tile__body, .tile__foot, .piece__form)), .is-gripping.gripping--step > .gripping__beside :deep(> .needs > *) { pointer-events: auto; }
.is-gripping.gripping--bay > .gripping__lead { --clear: calc((100% + 10px) * var(--lead-wide) / 12); }
.is-gripping:not(.gripping--plain) { grid-template-columns: repeat(12, minmax(0, 1fr)); grid-template-rows: minmax(var(--row-1), auto) minmax(var(--row-2), auto); }

/* What waits is as high as its words: whatever the lead is higher than the two, the piece under it takes. */
.is-gripping.gripping--step:has(> .gripping__beside > :is(.needs, .on-signal, .first)):has(> .gripping__others:not(:empty)) { grid-template-rows: minmax(var(--row-1), auto) minmax(var(--row-2), 1fr); }
.is-gripping.gripping--fills { min-block-size: clamp(0px, calc(100dvh - 220px), 620px); }
.is-gripping.gripping--fills > .gripping__lead :deep(.tile__body) { justify-content: center; }
.is-gripping.gripping--step > .gripping__lead { grid-column: 1 / span var(--lead-wide); grid-row: 1 / 3; }
.is-gripping.gripping--step > .gripping__beside { grid-column: calc(var(--lead-wide) + 1) / -1; grid-row: 1; margin-inline-start: calc(-1 * var(--reach)); }
/*
 * What stands beside is a box with a corner given away, and a box takes every press on it: the lead under that corner is pressed as
 * well, so the corner is cut from the box and not from the drawing alone, round where the drawing is round. Nothing else of it is cut, neither its shade nor what
 * opens out of it.
 */
/* A menu that opens out of a piece lies over the pieces after it. */
.gripping > div:has(.drop__panel) { position: relative; z-index: 2; }
.is-gripping > .gripping__beside:has(+ .gripping__lead) { position: relative; z-index: 1; }
.is-gripping.gripping--step > .gripping__beside:not(:has([aria-expanded='true'])) { --far: 2000px; --in: calc(var(--reach) - 5px); --under: 87px; clip-path: polygon(calc(-1 * var(--far)) calc(-1 * var(--far)), calc(100% + var(--far)) calc(-1 * var(--far)), calc(100% + var(--far)) calc(100% + var(--far)), calc(-1 * var(--far)) calc(100% + var(--far)), calc(-1 * var(--far)) 100%, calc(var(--in)) 100%, calc(var(--in)) calc(var(--under) + 28px), calc(var(--in) - 28px) var(--under), calc(-1 * var(--far)) var(--under)); }
[dir='rtl'] .is-gripping.gripping--step > .gripping__beside:not(:has([aria-expanded='true'])) { clip-path: polygon(calc(100% - (-1 * var(--far))) calc(-1 * var(--far)), calc(100% - (100% + var(--far))) calc(-1 * var(--far)), calc(100% - (100% + var(--far))) calc(100% + var(--far)), calc(100% - (-1 * var(--far))) calc(100% + var(--far)), calc(100% - (-1 * var(--far))) 100%, calc(100% - (var(--in))) 100%, calc(100% - (var(--in))) calc(var(--under) + 28px), calc(100% - (var(--in) - 28px)) var(--under), calc(100% - (-1 * var(--far))) var(--under)); }
/* With nothing beside it the lead takes the whole width, and the others stand in a row under it. */
.is-gripping.gripping--step:not(:has(> .gripping__beside)) { grid-template-rows: none; }
.is-gripping.gripping--step:not(:has(> .gripping__beside)) > .gripping__lead { grid-column: 1 / -1; grid-row: 1; }
.is-gripping.gripping--step:not(:has(> .gripping__beside)) > .gripping__lead :deep(> .tile > .tile__head) { padding-inline-end: 0; min-block-size: 0; }
/* With nothing under it, or a slot that came to nothing, what stands beside the lead is as tall as the lead. */
.is-gripping.gripping--step:not(:has(> .gripping__others:not(:empty))) > .gripping__beside { grid-row: 1 / 3; }
.is-gripping.gripping--step > .gripping__others { grid-column: calc(var(--lead-wide) + 1) / -1; grid-row: 2; grid-auto-flow: column; grid-template-columns: none; grid-auto-columns: minmax(0, 1fr); }
.is-gripping.gripping--step > .gripping__others > :deep(:first-child:nth-last-child(2)) { grid-column: span 3 !important; }
.is-gripping.gripping--step > .gripping__others > :deep(:last-child:nth-child(2)) { grid-column: span 2 !important; }
.is-gripping.gripping--step.gripping--stacked > .gripping__others { grid-auto-flow: row; grid-template-columns: minmax(0, 1fr); }
.is-gripping.gripping--step.gripping--stacked > .gripping__others > :deep(:nth-child(n):nth-last-child(n)) { grid-column: 1 / -1 !important; }

.is-gripping.gripping--step:not(:has(> .gripping__beside)) > .gripping__others { grid-column: 1 / -1; }

.is-gripping.gripping--bay > .gripping__lead { grid-column: 1 / -1; grid-row: 1; }
.is-gripping.gripping--bay > .gripping__beside { grid-column: calc(13 - var(--lead-wide)) / -1; grid-row: 2; margin-block-start: calc(-1 * var(--rise)); }
.is-gripping.gripping--bay > .gripping__others { grid-column: 1 / span calc(12 - var(--lead-wide)); grid-row: 2; grid-auto-flow: column; grid-template-columns: none; grid-auto-columns: minmax(0, 1fr); }
.is-gripping.gripping--bay:not(.gripping--even) > .gripping__others > :deep(:first-child:nth-last-child(2)) { grid-column: span 2 !important; }
</style>
