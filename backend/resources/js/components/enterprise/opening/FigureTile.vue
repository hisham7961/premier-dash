<script setup>
/* One figure as a block of its colour: what it is, how much, how far it moved, and its course where it has one. */
import { computed } from 'vue';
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
    rank: { type: String, default: null },
    grips: { type: Object, default: () => ({}) },
});
const count = computed(() => (unitOf(props.tile.value) === 'count' && placeOf(props.tile.value) > 0 && placeOf(props.tile.value) <= 400 ? placeOf(props.tile.value) : null));
/** Less than half of one in a hundred fills no dot: the figure says it, and a hundred empty dots would say nought. */
const share = computed(() => (unitOf(props.tile.value) === 'percent' && !(placeOf(props.tile.value) > 0 && placeOf(props.tile.value) < 0.5) ? placeOf(props.tile.value) : null));
const course = computed(() => (props.tile.course ?? []).map((value) => (value === null ? null : Number(value))));
</script>

<template>
  <Tile :title="tile.label" :hue="rank ? null : tile.hue" :rank="rank" :to="tile.link" :wide="12" :grips="grips" class="block-of">
    <p class="block-of__figure big" :class="{ 'block-of__figure--long': tile.signs > 9, 'block-of__figure--short': tile.signs <= 4 && tile.value?.state !== 'range', 'block-of__figure--few': tile.signs > 4 && tile.signs <= 6 && tile.value?.state !== 'range', 'block-of__figure--range': tile.value?.state === 'range' }"><BigFigure :metric="tile.value" /></p>
    <p v-if="tile.before || tile.moved" class="block-of__before"><ChangeBadge v-if="tile.moved" :percent="tile.change" :said="tile.moved" :favourable="tile.welcome" :unjudged="tile.welcome === null" /><span v-if="tile.before" class="figures">{{ tile.before }}</span></p>
    <p v-if="tile.note" class="block-of__note">{{ isolateFigures(tile.note) }}</p>
    <div class="block-of__mark" aria-hidden="true">
      <Tiny v-if="tile.hasCourse" :values="course" hue="chalk" :height="72" />
      <Hundred v-else-if="share !== null && share >= 0 && share <= 100" :value="tile.value.value" :label="tile.label" :across="20" />
      <DotCount v-else-if="count" :count="count" :lines="4" />
    </div>
  </Tile>
</template>

<style scoped>
.block-of { container-type: inline-size; }
/* With nothing drawn under it a figure stands at the foot of its piece, and what is free is over it. */
.block-of:not(:has(.block-of__mark > *)) .block-of__figure { margin-block-start: auto; }
.block-of__figure { margin: 0; font-size: var(--type-5); line-height: var(--leading-tight); font-weight: var(--weight-lead); }
.block-of__figure--long { font-size: var(--type-4); }
.block-of__before { display: flex; flex-wrap: wrap; align-items: center; gap: var(--space-1) var(--space-2); margin: var(--space-2) 0 0; font-size: var(--type-0); }
.block-of__note { margin: var(--space-2) 0 0; font-size: var(--type-1); line-height: var(--leading-body); }
.block-of__mark { margin-block-start: auto; padding-block-start: var(--space-3); }
.block-of__mark:not(:has(> *)) { display: none; }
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
