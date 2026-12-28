<script setup>
/*
 * One matter that leads, or that opens. At most six in the first screen.
 *
 *     <Tile :title="t('dash.cash')" period="Dec 2026" :wide="4" to="/treasury"> … </Tile>
 *
 * With `to` its corner is cut out for the round button that leads there, and the tile grows into that page. An address the
 * reader may not open leaves the tile whole. `rank`: `lead` keeps graphite in the light theme, `signal` is the one thing of
 * the screen that needs somebody now. Slots: `acts` in the head, `foot` at the bottom.
 */
import { computed, useId } from 'vue';
import { RouterLink } from 'vue-router';
import UiIcon from '../UiIcon.vue';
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
    rank: { type: String, default: null }, // lead | signal
    level: { type: Number, default: 2 },
});

const openable = useOpenable();
const way = computed(() => openable(props.to));
const heading = useId();
</script>

<template>
  <section
    class="tile"
    :class="{ ink: rank === 'lead', 'on-signal': rank === 'signal', 'tile--opens': way, 'tile--row': wide > 7 }"
    :style="{ '--wide': wide, '--tall': tall }"
    :aria-labelledby="heading"
    :data-grows="way ? '' : null"
  >
    <header class="tile__head">
      <component :is="`h${level}`" :id="heading" class="tile__title">{{ title }}<span v-if="period" class="tile__period">{{ ' ' }}<bdi>{{ period }}</bdi></span></component>
      <div v-if="$slots.acts" class="tile__acts"><slot name="acts" /></div>
    </header>
    <div class="tile__body"><slot /></div>
    <footer v-if="$slots.foot" class="tile__foot"><slot name="foot" /></footer>
    <span v-if="way" class="tile__corner"><RouterLink :to="way" class="tile__way" :aria-labelledby="heading"><UiIcon name="opens" class="mirror" :size="18" /></RouterLink></span>
  </section>
</template>

<style scoped>
.tile {
    --control-ground: var(--up);
    --table-inset: 0px;
    position: relative;
    display: flex;
    flex-direction: column;
    min-width: 0;
    padding: var(--space-5);
    border-radius: var(--corner-tile);
}
.tile:not(.on-signal) { background: var(--tile); color: var(--text); }
.tile__head { display: flex; align-items: baseline; justify-content: space-between; gap: var(--space-3); margin-block-end: var(--space-3); }
.tile--opens .tile__head { padding-inline-end: var(--space-7); }
.tile__title { min-width: 0; margin: 0; font-size: var(--type-2); line-height: var(--leading-head); font-weight: 500; overflow-wrap: anywhere; }
.tile__period { color: var(--text-3); font-weight: 400; }
.tile__acts { display: flex; flex: none; align-items: center; gap: var(--space-2); }
.tile__body { flex: 1 1 auto; min-width: 0; }
.tile__foot { margin-block-start: var(--space-4); }

/* The corner is cut out of the tile by the ground it lies on, with a round to either side of the cut. */
.tile__corner {
    position: absolute;
    inset-block-start: 0;
    inset-inline-end: 0;
    inline-size: 56px;
    block-size: 56px;
    background: var(--ground);
    border-end-start-radius: var(--space-6);
}
.tile__corner::before,
.tile__corner::after {
    content: '';
    position: absolute;
    inline-size: 20px;
    block-size: 20px;
    background: radial-gradient(circle at 0 100%, transparent 19.5px, var(--ground) 20px);
}
.tile__corner::before { inset-block-start: 0; inset-inline-end: 100%; }
.tile__corner::after { inset-block-start: 100%; inset-inline-end: 0; }
[dir='rtl'] .tile__corner::before,
[dir='rtl'] .tile__corner::after { transform: scaleX(-1); }
.tile__way {
    position: absolute;
    inset-block-start: 0;
    inset-inline-end: 0;
    display: grid;
    place-items: center;
    inline-size: 48px;
    block-size: 48px;
    border-radius: var(--corner-pill);
    background: var(--tile);
    color: var(--text);
    transition: background-color var(--time-quick) var(--spring), color var(--time-quick) var(--spring);
}
@media (hover: hover) { .tile__way:hover { background: var(--bone); color: var(--on-bone); } }
@media (max-width: 640px) { .tile { padding: var(--space-4); } }
@media (min-width: 720px) { .tile--row { grid-column: 1 / -1; } }
@media (min-width: 1100px) { .tile { grid-column: span var(--wide); grid-row: span var(--tall); } }
</style>
