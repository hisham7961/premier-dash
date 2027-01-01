<script setup>
/* One figure as a block of its colour: what it is, how much, how far it moved, and its course where it has one. */
import { computed, onBeforeUnmount, onMounted, ref } from 'vue';
import BigFigure from './BigFigure.vue';
import ChangeBadge from '../../ChangeBadge.vue';
import DotCount from '../../layout/DotCount.vue';
import Hundred from '../../marks/Hundred.vue';
import Tile from '../../layout/Tile.vue';
import Tiny from '../../marks/Tiny.vue';
import { isolateFigures } from '../../figureText.js';
import { placeOf, unitOf } from '../../../lib/enterprise/figures.js';

const props = defineProps({
    /** As `useTiles` reads it. */
    tile: { type: Object, required: true },
    /** Another figure of the page that lies within this one: `{ tile, share }`, drawn as the part it is and told under it. */
    part: { type: Object, default: null },
    rank: { type: String, default: null },
    grips: { type: Object, default: () => ({}) },
});
const count = computed(() => (unitOf(props.tile.value) === 'count' && placeOf(props.tile.value) > 0 && placeOf(props.tile.value) <= 400 ? placeOf(props.tile.value) : null));
/** Less than half of one in a hundred fills no dot: the figure says it, and a hundred empty dots would say nought. */
const share = computed(() => (unitOf(props.tile.value) === 'percent' && !(placeOf(props.tile.value) > 0 && placeOf(props.tile.value) < 0.5) ? placeOf(props.tile.value) : null));
const course = computed(() => (props.tile.course ?? []).map((value) => (value === null ? null : Number(value))));

/** In a piece with as much room under its figure as it is wide the hundred stand ten by ten. */
const mark = ref(null);
const across = ref(20);
let watching = null;
onMounted(() => {
    if (!mark.value || share.value === null || typeof ResizeObserver === 'undefined') return;
    watching = new ResizeObserver(() => { const { clientWidth: wide, clientHeight: high } = mark.value ?? {}; if (wide > 0) across.value = high >= wide + 12 ? 10 : 20; });
    watching.observe(mark.value);
});
onBeforeUnmount(() => watching?.disconnect());
</script>

<template>
  <Tile :title="tile.label" :hue="rank ? null : tile.hue" :rank="rank" :to="tile.link" :wide="12" :grips="grips" class="block-of">
    <p class="block-of__figure big" :class="{ 'block-of__figure--long': tile.signs > 9, 'block-of__figure--short': tile.signs <= 4 && tile.value?.state !== 'range', 'block-of__figure--few': tile.signs > 4 && tile.signs <= 6 && tile.value?.state !== 'range', 'block-of__figure--range': tile.value?.state === 'range' }"><BigFigure :metric="tile.value" /></p>
    <p v-if="tile.before || tile.moved" class="block-of__before"><ChangeBadge v-if="tile.moved" :percent="tile.change" :said="tile.moved" :favourable="tile.welcome" :unjudged="tile.welcome === null" /><span v-if="tile.before" class="figures">{{ tile.before }}</span></p>
    <p v-if="tile.note" class="block-of__note">{{ isolateFigures(tile.note) }}</p>
    <div v-if="part" class="block-of__part">
      <div class="block-of__band" aria-hidden="true"><i :style="{ inlineSize: `${part.share}%` }" /></div>
      <p><span>{{ part.tile.label }}</span> <strong class="big"><BigFigure :metric="part.tile.value" /></strong></p>
      <p v-if="part.tile.note" class="block-of__within">{{ isolateFigures(part.tile.note) }}</p>
    </div>
    <div v-else ref="mark" class="block-of__mark" aria-hidden="true">
      <Tiny v-if="tile.hasCourse" :values="course" hue="chalk" :height="72" :most="440" />
      <Hundred v-else-if="share !== null && share >= 0 && share <= 100" :value="tile.value.value" :label="tile.label" :across="across" />
      <DotCount v-else-if="count" :count="count" :lines="4" />
    </div>
  </Tile>
</template>

<style scoped>
.block-of { container-type: inline-size; }
/* What lies within the figure, as long as it is of it. */
.block-of__part { margin-block-start: auto; padding-block-start: var(--space-4); }
.block-of__band { block-size: var(--space-5); overflow: hidden; border-radius: var(--corner-pill); background: color-mix(in srgb, var(--on) 14%, transparent); }
.block-of__band i { display: block; block-size: 100%; border-radius: inherit; background: var(--on); }
.block-of__part p { display: flex; flex-wrap: wrap; align-items: baseline; justify-content: space-between; gap: 0 var(--space-3); margin: var(--space-2) 0 0; font-size: var(--type-1); line-height: var(--leading-body); }
.block-of__part strong { font-size: var(--type-3); }
.block-of__part .block-of__within { margin: 0; }
/* With nothing drawn under it a figure stands at the foot of its piece, and what is free is over it. */
.block-of:not(:has(.block-of__mark > *, .block-of__part)) .block-of__figure { margin-block-start: auto; }
.block-of__figure { margin: 0; font-size: var(--type-5); line-height: var(--leading-tight); font-weight: var(--weight-lead); }
.block-of__figure--long { font-size: var(--type-4); }
.block-of__before { display: flex; flex-wrap: wrap; align-items: center; gap: var(--space-1) var(--space-2); margin: var(--space-2) 0 0; font-size: var(--type-0); }
.block-of__note { margin: var(--space-2) 0 0; font-size: var(--type-1); line-height: var(--leading-body); }
.block-of__mark { margin-block-start: auto; padding-block-start: var(--space-3); }
.block-of__mark:not(:has(> *)) { display: none; }
/* A hundred dots stand at the foot of the room that is left. */
.block-of__mark:has(> .hundred) { display: grid; flex: 1 1 auto; align-items: end; }
/* A course takes the height its piece has left. */
.block-of__mark:has(> .tiny) { display: grid; flex: 1 1 auto; max-block-size: 440px; }
@container (min-width: 300px) { .block-of__figure--long { font-size: var(--type-5); } }
@container (min-width: 420px) { .block-of__figure--long { font-size: var(--type-6); } }
/* A figure of a few signs in a block with room for more is as loud as the block: its colour is not left to say it alone. */
@container (min-width: 240px) { .block-of__figure--short { font-size: var(--type-6); line-height: var(--leading-tight); } }
@container (min-width: 420px) { .block-of__figure--short { font-size: var(--type-7); line-height: var(--leading-tight); } }
@container (min-width: 300px) { .block-of__figure--few { font-size: var(--type-6); line-height: var(--leading-tight); } }
@container (min-width: 420px) { .block-of:not(:has(.block-of__mark > *)) .block-of__figure--few { font-size: var(--type-7); } }
/* From one amount to another: two figures and two currencies on one line where they can. */
.block-of .block-of__figure--range { font-size: var(--type-3); }
</style>
