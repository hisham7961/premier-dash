<script setup>
/*
 * A few amounts of one matter under each other on one scale, each with its name and its figure: what was planned, what happened, where it is
 * going. Full is what holds or happened, hatched what is seen to come, grey hatching what nobody knows. One under nought is told and has no bar.
 */
import { computed } from 'vue';
import Stretch from '../../marks/Stretch.vue';
import ViewFigure from '../ViewFigure.vue';
import { isAvailable } from '../../../lib/metric.js';

const props = defineProps({
    /** `[{ key, name, metric, look: 'full' | 'open' | 'rest', hue, isSaid }]`; `isSaid`: its figure leads the piece already. */
    amounts: { type: Array, required: true },
});
const most = computed(() => Math.max(0, ...props.amounts.filter(({ metric }) => isAvailable(metric)).map(({ metric }) => Number(metric.value))) || 1);
const drawn = computed(() => props.amounts.map((one) => {
    const known = isAvailable(one.metric);

    return { ...one, look: known ? one.look : 'unknown', wide: known ? Math.max(Number(one.metric.value) > 0 ? 0.6 : 0, (Number(one.metric.value) / most.value) * 100) : 100 };
}));
</script>

<template>
  <ul class="amounts">
    <li v-for="one in drawn" :key="one.key">
      <span class="amounts__name">{{ one.name }}</span>
      <span v-if="!one.isSaid" class="amounts__figure"><ViewFigure :metric="one.metric" /></span>
      <span v-if="one.wide > 0" class="amounts__bar" aria-hidden="true"><Stretch :look="one.look" :hue="one.hue" :round="6" :style="{ inlineSize: `${one.wide}%` }" /></span>
    </li>
  </ul>
</template>

<style scoped>
.amounts { display: grid; gap: var(--space-4); margin: 0; padding: 0; list-style: none; }
.amounts li { display: grid; grid-template-columns: minmax(0, 1fr) auto; align-items: end; gap: var(--space-1) var(--space-4); }
.amounts__name { font-size: var(--type-1); line-height: var(--leading-head); color: var(--text-2); }
.amounts__figure { font-size: var(--type-3); font-weight: var(--weight-figure); line-height: var(--leading-tight); text-align: end; }
.amounts__bar { grid-column: 1 / -1; block-size: 26px; border-radius: var(--corner-mark); }
.amounts__bar > * { block-size: 100%; }
</style>
