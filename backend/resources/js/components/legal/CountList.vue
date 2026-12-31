<script setup>
/*
 * A few counts under each other on a tile, each the way to its rows: the figure, what it counts, and its own colour only where
 * something is counted. One that is nought stays, quiet, for it says that nothing of that kind waits.
 *
 *     <CountList :items="[{ key, label, metric, kind?, to?, tone? }]" />
 *     <CountList :items="…" drawn />      each with its dots under it, where the counts are parts of one whole and have the piece to themselves
 */
import DotCount from '../layout/DotCount.vue';
import FigureText from '../ui/FigureText.vue';
import OpenableName from '../OpenableName.vue';

defineProps({ items: { type: Array, required: true }, drawn: Boolean });
const isNought = ({ metric }) => Number(metric.value) === 0;
</script>

<template>
  <dl class="counts">
    <div v-for="one in items" :key="one.key" :class="{ 'is-nought': isNought(one) }">
      <dt><OpenableName :to="one.to">{{ one.label }}</OpenableName></dt>
      <dd :class="one.tone && !isNought(one) ? `is-${one.tone}` : null"><FigureText :metric="one.metric" :kind="one.kind ?? 'count'" reason /></dd>
      <dd v-if="drawn && !isNought(one)" class="counts__dots" aria-hidden="true"><DotCount :count="Number(one.metric.value)" :lines="2" /></dd>
    </div>
  </dl>
</template>

<style scoped>
.counts { display: grid; gap: var(--space-3); margin: 0; }
.counts > div { display: flex; align-items: baseline; justify-content: space-between; gap: 0 var(--space-4); }
.counts > div:has(> .counts__dots) { flex-wrap: wrap; }
.counts dt { min-width: 0; font-size: var(--type-2); line-height: var(--leading-body); }
.counts dt :deep(a) { color: inherit; }
.counts dd { flex: none; margin: 0; font-size: var(--figure-small); font-weight: var(--weight-lead); line-height: var(--leading-tight); }
.counts .counts__dots { flex: 1 0 100%; margin-block-start: var(--space-2); }
.is-nought { color: var(--text-3); }
.is-danger { color: var(--critical); }
.is-warning { color: var(--warning-text); }
</style>
