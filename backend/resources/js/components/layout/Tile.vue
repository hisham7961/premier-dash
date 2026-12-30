<script setup>
/*
 * One matter that leads, or that opens. At most six in the first screen.
 *
 *     <Tile :title="…" period="Dec 2026" :wide="4" to="/treasury"> … </Tile>
 *     <Tile :title="…" hue="violet" />          a whole block of colour: the matter it is about, two or three in a window
 *     <Tile :title="…" icon="abc" tint="amber" />     charcoal or white, with the mark of its matter before the name
 *
 * With `to` its corner is cut out for the round button that leads there, and the tile grows into that page. An address the
 * reader may not open leaves the tile whole. `rank`: `lead` stays black in the light theme, `signal` is the one block of lime,
 * `glass` lies over a drawing, `quiet` has no ground. Slots: `acts` in the head, `foot` at the bottom.
 */
import { computed, provide, ref, useId, useSlots } from 'vue';
import Piece from './Piece.vue';
import RoundWay from './RoundWay.vue';
import UiIcon from '../UiIcon.vue';
import { useFillsDown } from '../../composables/useFillsDown.js';
import { useMayAct } from '../../composables/useMayAct.js';
import { useOpenable } from '../../composables/useOpenable.js';

const props = defineProps({
    title: { type: String, required: true },
    /** The days or the scope the matter is about, quiet beside its name. */
    period: { type: String, default: null },
    to: { type: [String, Object], default: null },
    /** Of twelve columns. */
    wide: { type: Number, default: 4 },
    /** Rows of the grid it runs over in a wide window. */
    tall: { type: Number, default: 1 },
    rank: { type: String, default: null }, // lead | signal | glass | quiet
    level: { type: Number, default: 2 },
    hue: { type: String, default: null },
    /** A mark by `lib/icons.js` before the name, in the hue `tint`. */
    icon: { type: String, default: null },
    tint: { type: String, default: null },
    /** Corners given to a neighbour that grips into this one (`Gripping`). */
    grips: { type: Object, default: () => ({}) },
    /** What it says is being fetched, and nothing of it is there yet. As a number: how high it will stand, so that nothing under it moves. */
    loading: { type: [Boolean, Number], default: false },
});

const openable = useOpenable();
const way = computed(() => openable(props.to));
const heading = useId();
/* A table that stands in it is called what it is called. */
provide('table.named', { 'aria-labelledby': heading });
const mayAct = useMayAct();
const slots = useSlots();
/** What waits is on lime for whoever can take it on. To a reader who may only look the same words stand on graphite. */
const ground = computed(() => {
    const own = props.hue ?? ({ lead: 'ink', signal: 'lime', glass: 'glass', quiet: 'bare' })[props.rank] ?? null;

    return own === 'lime' && !mayAct.value && !slots.acts ? 'graphite' : own;
});
/** Where nobody knows how high it will stand, what stands under it waits for it. */
const waits = ref(null);
useFillsDown(computed(() => (props.loading === true ? waits.value : null)));
</script>

<template>
  <Piece
    as="section" class="tile" :hue="ground" :grips="grips" :cuts="way && ground !== 'bare' ? { te: [60, 60] } : {}"
    :class="{ 'on-signal': ground === 'lime', 'tile--opens': way, 'tile--row': wide > 7, 'tile--quiet': ground === 'bare' }"
    :style="{ '--of-twelve': wide, '--tall': tall }" :aria-labelledby="heading" :aria-busy="loading ? 'true' : null" :data-grows="way ? '' : null"
  >
    <header class="tile__head">
      <span v-if="icon" class="tile__mark" :class="tint ? `hue-${tint}` : null" aria-hidden="true"><UiIcon :name="icon" :size="18" /></span>
      <component :is="`h${level}`" :id="heading" class="tile__title">{{ title }}<span v-if="period" class="tile__period">{{ ' ' }}<bdi>{{ period }}</bdi></span></component>
      <div v-if="$slots.acts" class="tile__acts"><slot name="acts" /></div>
    </header>
    <div class="tile__body"><span v-if="loading" ref="waits" class="tile__waits" :class="{ 'tile__waits--stands': loading > 1 }" :style="loading > 1 ? { minBlockSize: `${loading}px` } : null" aria-hidden="true"><i /><i /></span><slot v-else /></div>
    <footer v-if="$slots.foot && !loading" class="tile__foot"><slot name="foot" /></footer>
    <template v-if="way" #cut><RoundWay :to="way" :labelledby="heading" /></template>
  </Piece>
</template>

<style scoped>
.tile { --control-ground: var(--up); --table-inset: 0px; display: flex; flex-direction: column; min-width: 0; padding: var(--space-4) var(--space-5) var(--space-5); }
.tile__head { display: flex; align-items: center; gap: var(--space-2) var(--space-2); min-height: 36px; margin-block-end: var(--space-2); }
/* The room for the round button, and under its cut the same distance as from any other edge. */
.tile--opens > .tile__head { padding-inline-end: var(--space-7); margin-block-end: var(--space-5); }
.tile__mark { display: grid; place-items: center; flex: none; inline-size: 36px; block-size: 36px; border-radius: var(--corner-small); background: color-mix(in srgb, var(--hue, var(--text)) 18%, transparent); color: var(--hue-ink, var(--text)); }
.block > .tile__head .tile__mark { background: var(--control); color: var(--on); }
.tile__title { min-width: 0; margin: 0; margin-inline-end: auto; font-size: var(--type-2); line-height: var(--leading-head); font-weight: var(--weight-name); overflow-wrap: anywhere; }
.tile__period { color: var(--text-3); font-weight: var(--weight-text); }
.tile__acts { display: flex; flex: none; align-items: center; gap: var(--space-2); }
.tile__body { display: flex; flex: 1 1 auto; flex-direction: column; min-width: 0; }
.tile__body > :deep(*) { flex: none; }
.tile__foot { margin-block-start: var(--space-4); }
.tile--quiet { padding: var(--space-2) var(--space-1); }
.tile--quiet > :deep(.piece__cut) { inset-block-start: 0; inset-inline-end: 0; inline-size: 50px; block-size: 50px; }

/* What it holds is on its way: the figure and the drawing keep their places. */
.tile__waits { display: grid; gap: var(--space-4); }
.tile__waits i { display: block; block-size: var(--type-5); max-inline-size: 60%; border-radius: var(--corner-small); background: var(--ring-rest); animation: breathe 1.2s ease-in-out infinite; }
.tile__waits i + i { block-size: 72px; max-inline-size: none; border-radius: var(--corner-inner); animation-delay: 160ms; }
.tile__waits--stands { grid-template-rows: auto 1fr; }
.tile__waits--stands i + i { block-size: auto; }

/* The light on its edge answers the pointer where it opens. */
.tile :deep(.piece__path) { transition: stroke-opacity var(--time-quick) var(--spring); }
@media (hover: hover) { .tile--opens:hover { --lit-b: color-mix(in srgb, var(--text) 22%, transparent); } }
@media (max-width: 640px) { .tile { padding: var(--space-4); } }
@media (min-width: 720px) { .tile--row { grid-column: 1 / -1; } }
@media (min-width: 1100px) { .tile { grid-column: span var(--of-twelve); grid-row: span var(--tall); } }
@media (max-width: 899px) { .tile__head { flex-wrap: wrap; } .tile__acts { flex: 0 1 auto; flex-wrap: wrap; min-inline-size: 0; } }
</style>
