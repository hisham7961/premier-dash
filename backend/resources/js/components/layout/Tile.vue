<script setup>
/*
 * One matter that leads, or that opens. At most six in the first screen.
 *
 *     <Tile :title="…" period="Dec 2026" :wide="4" to="/treasury"> … </Tile>
 *
 * With `to` its corner is cut out for the round button that leads there, and the tile grows into that page. An address the
 * reader may not open leaves the tile whole. `rank`: `lead` keeps graphite in the light theme, `signal` is the one thing of
 * the screen that needs somebody now. Slots: `acts` in the head, `foot` at the bottom.
 */
import { computed, useId } from 'vue';
import { RouterLink } from 'vue-router';
import TileGround from './TileGround.vue';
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
    /** The hue its matter has: a breath of it in the corner, and its mark before the name. */
    hue: { type: String, default: null },
    icon: { type: String, default: null },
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
    <TileGround v-if="rank !== 'signal'" :cut="Boolean(way)" :hue="hue" />
    <header class="tile__head">
      <span v-if="icon" class="tile__icon" :style="hue ? { '--of-a': `var(--${hue}-a)`, '--of-b': `var(--${hue}-b)` } : null" aria-hidden="true"><UiIcon :name="icon" :size="17" /></span>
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
    padding: 15px 20px 14px;
    border-radius: var(--corner-tile);
}
.tile:not(.on-signal) { background: none; color: var(--text); }
.tile > :not(.ground) { position: relative; z-index: 1; }
.tile__head { display: flex; align-items: center; gap: var(--space-2); min-height: 32px; margin-block-end: var(--space-2); }
.tile__icon { display: grid; place-items: center; flex: none; inline-size: 32px; block-size: 32px; border-radius: 10px; background: linear-gradient(150deg, var(--of-a, var(--up)), var(--of-b, var(--up))); color: #04181f; box-shadow: inset 0 1px 0 rgb(255 255 255 / 0.5); }
.tile__acts { margin-inline-start: auto; }
.tile--opens .tile__head { padding-inline-end: var(--space-7); }
.tile__title { min-width: 0; margin: 0; font-size: var(--type-2); line-height: var(--leading-head); font-weight: 600; overflow-wrap: anywhere; }
.tile__period { color: var(--text-3); font-weight: 400; }
.tile__acts { display: flex; flex: none; align-items: center; gap: var(--space-2); }
.tile__body { flex: 1 1 auto; min-width: 0; }
.tile__foot { margin-block-start: var(--space-4); }

/* The corner is cut out of the outline itself (`TileGround`), so whatever ground lies beneath is seen through it. */
.tile > .tile__corner { position: absolute; inset-block-start: 0; inset-inline-end: 0; inline-size: 44px; block-size: 44px; }
.tile__way {
    position: absolute;
    inset-block-start: 0;
    inset-inline-end: 0;
    display: grid;
    place-items: center;
    inline-size: 44px;
    block-size: 44px;
    border-radius: var(--corner-pill);
    background: linear-gradient(165deg, var(--tile-a), var(--tile-b));
    box-shadow: inset 0 0 0 1px var(--rim-b), inset 0 1px 0 var(--rim-a), var(--tile-shade);
    color: var(--text);
    transition: background-color var(--time-quick) var(--spring), color var(--time-quick) var(--spring);
}
@media (hover: hover) { .tile__way:hover { background: var(--accent); color: var(--on-accent); } }
@media (max-width: 640px) { .tile { padding: var(--space-4); } }
@media (min-width: 720px) { .tile--row { grid-column: 1 / -1; } }
@media (min-width: 1100px) { .tile { grid-column: span var(--wide); grid-row: span var(--tall); } }
@media (max-width: 899px) { .tile__head { flex-wrap: wrap; } .tile__acts { flex: 0 1 auto; flex-wrap: wrap; } }
</style>
