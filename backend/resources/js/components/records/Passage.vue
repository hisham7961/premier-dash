<script setup>
/*
 * What went from one step of business to the next in a span of days: ordered, invoiced, collected; each a lane against the largest, with its
 * own figure at the end. It stands in the corner of a record's head (`RecordHead`, slot `standing`).
 *
 *     <Passage :title="t('customers.inPeriod')" :period="…" :items="[{ key, name, metric, hue }]" />
 *
 * Each figure is the server's own, and one it could not state says so in the server's words and has no lane.
 */
import { computed } from 'vue';
import FigureText from '../ui/FigureText.vue';
import Lanes from './Lanes.vue';
import { isAvailable } from '../../lib/metric.js';

const props = defineProps({
    title: { type: String, required: true },
    period: { type: String, default: null },
    items: { type: Array, required: true },
});
const lanes = computed(() => props.items.filter(({ metric }) => metric).map((one) => ({ ...one, value: isAvailable(one.metric) ? one.metric.value : null })));
</script>

<template>
  <div class="passage">
    <p class="passage__name">{{ title }}{{ ' ' }}<bdi v-if="period">{{ period }}</bdi></p>
    <Lanes :label="title" :items="lanes" :say="String" thin><template #say="{ item }"><FigureText :metric="item.metric" /></template></Lanes>
  </div>
</template>

<style scoped>
.passage { min-inline-size: 0; }
.passage__name { margin: 0 0 var(--space-2); font-size: var(--type-2); font-weight: var(--weight-name); }
.passage__name bdi { color: var(--text-3); font-weight: var(--weight-text); }
</style>
