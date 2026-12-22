<script setup>
/*
 * One record opened by its address, or why it is not on this page.
 *
 * Another legal entity's record is not found, and saying "error" would send the reader to report a
 * fault.
 */
import { computed } from 'vue';
import ResourceState from '../ResourceState.vue';
import StateBlock from '../StateBlock.vue';
import { useLegalEntityStore } from '../../stores/legalEntities.js';

const props = defineProps({
    resource: { type: Object, required: true },
    /** What to say when it is not here. */
    title: { type: String, required: true },
    body: { type: String, required: true },
});

const directory = useLegalEntityStore();

const missing = computed(() => props.resource.error.value?.status === 404
    || (directory.state === 'ready' && directory.entity === null));
</script>

<template>
  <StateBlock v-if="missing" state="empty" :title="title" :body="body" :retryable="false" />
  <ResourceState v-else :resource="resource" :rows="6"><slot /></ResourceState>
</template>
