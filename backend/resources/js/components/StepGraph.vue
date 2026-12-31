<script setup>
/*
 * Things of which some wait for others, side by side in the columns they begin in, with a line from each to what waits
 * for it, drawn by `charts/Network.vue`. Where there is no room for the columns the same things stand under one another
 * in the same order, and what waits for what is told by the words of the slot alone, which say it either way.
 *
 *     <StepGraph :columns="[{ key: '1', title: 'At once', nodes: [{ key: 'market' }] }]" :edges="[['market', 'fit']]">
 *       <template #default="{ node }">…</template>
 *     </StepGraph>
 */
import { computed } from 'vue';
import Network from './charts/Network.vue';

const props = defineProps({
    /** `[{ key, title, nodes: [{ key, … }] }]`, in the order they are read in. */
    columns: { type: Array, required: true },
    /** Pairs of keys: the second waits for the first. Or `{ from, to, weight?, isAside? }` as `charts/Network.vue` takes them. */
    edges: { type: Array, default: () => [] },
    label: { type: String, required: true },
});
const links = computed(() => props.edges.map((edge) => (Array.isArray(edge) ? { from: edge[0], to: edge[1] } : edge)));
</script>

<template>
  <Network :columns="columns" :links="links" :label="label" bare>
    <template #default="{ node }"><slot :node="node" /></template>
  </Network>
</template>
