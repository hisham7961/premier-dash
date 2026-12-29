<script setup>
/* Figures that are read and not looked at: side by side on one piece, each with its movement and its note. `facts` as `useTiles` reads them. */
import BigFigure from './BigFigure.vue';
import ChangeBadge from '../../ChangeBadge.vue';
import OpenableName from '../../OpenableName.vue';
import Piece from '../../layout/Piece.vue';
import { isolateFigures } from '../../figureText.js';

defineProps({ facts: { type: Array, required: true }, /** It stands under a block and beside the lead, narrow and tall. */ narrow: Boolean });
</script>

<template>
  <Piece as="dl" class="facts" :class="{ 'facts--narrow': narrow }">
    <div v-for="one in facts" :key="one.key" class="facts__one">
      <dt><OpenableName :to="one.link">{{ one.label }}</OpenableName></dt>
      <dd class="big facts__value"><BigFigure :metric="one.value" /></dd>
      <dd v-if="one.moved || one.before || one.note" class="facts__small"><ChangeBadge v-if="one.moved" :percent="one.change" :said="one.moved" :favourable="one.welcome" :unjudged="one.welcome === null" /><span v-if="one.before" class="figures">{{ one.before }}</span>{{ ' ' }}<span v-if="one.note">{{ isolateFigures(one.note) }}</span></dd>
    </div>
  </Piece>
</template>

<style scoped>
.facts { display: grid; grid-template-columns: repeat(auto-fit, minmax(min(100%, 168px), 1fr)); align-content: center; gap: var(--space-1); margin: 0; padding: var(--space-2); }
.facts--narrow { grid-template-columns: repeat(2, minmax(0, 1fr)); align-content: space-evenly; }
.facts__one { min-width: 0; padding: var(--space-3) var(--space-4); }
.facts__one dt { color: var(--text-2); font-size: var(--type-1); line-height: var(--leading-head); }
.facts__one dd { margin: var(--space-2) 0 0; }
.facts__value { font-size: var(--figure-middle); }
.facts__one .facts__small { margin: var(--space-1) 0 0; color: var(--text-3); font-size: var(--type-0); line-height: var(--leading-body); }
.facts__one :deep(a) { color: inherit; text-decoration-color: var(--edge); text-underline-offset: 0.3em; }
@media (max-width: 640px) { .facts { grid-template-columns: repeat(2, minmax(0, 1fr)); } .facts__one { padding: var(--space-3); } }
</style>
