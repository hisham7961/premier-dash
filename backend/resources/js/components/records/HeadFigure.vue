<script setup>
/*
 * A second figure at the end of a register's head: what it is, the figure, and how it moved against the period before.
 *
 *     <HeadFigure :label="t('records.soldThisYear')" :metric="totals.excluding_tax" :movement="comparison.confirmed_orders" />
 *
 * `kind` is that of `FigureText`. What the server did not send is not drawn, so a reader without the figure sees none.
 */
import ChangeBadge from '../ChangeBadge.vue';
import FigureText from '../ui/FigureText.vue';

defineProps({
    label: { type: String, required: true },
    metric: { type: Object, default: null },
    kind: { type: String, default: 'money' },
    movement: { type: Object, default: null },
});
</script>

<template>
  <div v-if="metric" class="hf">
    <p class="hf__label">{{ label }}</p>
    <p class="hf__figure"><FigureText :metric="metric" :kind="kind" :compact="kind === 'money'" :decimals="kind === 'money' ? 1 : null" reason /></p>
    <ChangeBadge v-if="movement" :percent="movement.percent" :points="movement.points" :direction="movement.direction" :favourable="movement.favourable" show-label />
  </div>
</template>

<style scoped>
.hf__label { margin: 0; font-size: var(--type-2); font-weight: var(--weight-word); color: var(--text-2); }
.hf__figure { margin: 2px 0 6px; font-size: var(--type-6); font-weight: var(--weight-lead); letter-spacing: -0.035em; line-height: var(--leading-tight); }
.hf__figure :deep(.fig__code) { font-size: var(--type-1); letter-spacing: 0; }
@media (max-width: 1239px) { .hf__figure { font-size: var(--type-5); } }
</style>
