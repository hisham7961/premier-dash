<script setup>
/*
 * How long money is out: the days it lies in goods and the days customers take, one after the other, and under them the days
 * suppliers wait. What reaches beyond is the figure of the block. `turn`: { plus, less }, each as `useTiles` reads it.
 */
import { computed } from 'vue';
import BigFigure from './BigFigure.vue';
import OpenableName from '../../OpenableName.vue';
import { isolateFigures } from '../../figureText.js';
import { placeOf } from '../../../lib/enterprise/figures.js';

const props = defineProps({ turn: { type: Object, required: true } });
const long = computed(() => props.turn.plus.reduce((sum, { value }) => sum + placeOf(value), 0));
const rows = computed(() => [{ key: 'plus', parts: props.turn.plus }, { key: 'less', parts: props.turn.less }]);
const share = (value) => `${(placeOf(value) / long.value) * 100}%`;
</script>

<template>
  <div class="turn">
    <dl v-for="row in rows" :key="row.key" class="turn__row" :class="`turn__row--${row.key}`">
      <div v-for="one in row.parts" :key="one.key" class="turn__part" :style="{ '--long': share(one.value) }">
        <i aria-hidden="true" />
        <dt><OpenableName :to="one.link">{{ one.label }}</OpenableName></dt>
        <dd class="big"><BigFigure :metric="one.value" /></dd>
        <dd v-if="one.note" class="turn__note">{{ isolateFigures(one.note) }}</dd>
      </div>
      <span v-if="row.key === 'less'" class="turn__out" aria-hidden="true" />
    </dl>
  </div>
</template>

<style scoped>
.turn { display: grid; gap: var(--space-5); }
.turn__row { display: flex; gap: var(--space-1); margin: 0; }
.turn__part { flex: 0 1 var(--long); min-inline-size: 0; }
.turn__part > i { display: block; block-size: 44px; margin-block-end: var(--space-3); border-radius: var(--corner-inner); background: currentColor; }
.turn__part + .turn__part > i { opacity: 0.72; }
.turn__row--less .turn__part > i { opacity: 0.45; }
/* What nobody else waits for: the days the figure over it counts. */
.turn__out { flex: 1 1 0; block-size: 44px; border: 2px dashed currentColor; border-radius: var(--corner-inner); }
.turn dt { font-size: var(--type-1); line-height: var(--leading-head); }
.turn dd { margin: var(--space-1) 0 0; font-size: var(--type-4); }
.turn .turn__note { font-size: var(--type-0); line-height: var(--leading-body); }
@media (max-width: 640px) { .turn__part > i, .turn__out { block-size: 30px; } }
</style>
