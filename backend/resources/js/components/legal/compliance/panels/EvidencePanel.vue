<script setup>
/* Every document something here rests on: the exact version, what it supports, and how long it is kept. */
import ReportsPanel from './ReportsPanel.vue';

defineProps({
    entity: { type: Number, required: true },
    actions: { type: Object, required: true },
    version: { type: Number, default: 0 },
});
</script>

<template>
  <ReportsPanel only="evidence" :entity="entity" :actions="actions" :version="version" />
</template>
