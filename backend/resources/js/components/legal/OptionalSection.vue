<script setup>
/*
 * A part of a page that is there only when there is something in it.
 *
 * Nothing found draws nothing. A question that could not be answered is drawn and says so, because
 * a part that quietly stayed away would be read as "nothing".
 */
import { computed } from 'vue';
import PageSection from '../PageSection.vue';
import ResourceState from '../ResourceState.vue';

const props = defineProps({
    title: { type: String, required: true },
    subtitle: { type: String, default: null },
    /** From `useResource()`. */
    resource: { type: Object, required: true },
    /** How many things there are to show, once there is an answer. */
    count: { type: Number, required: true },
});

const drawn = computed(() => (props.resource.data.value !== null
    ? props.count > 0
    : !['idle', 'loading'].includes(props.resource.state.value)));
</script>

<template>
  <PageSection v-if="drawn" :title="title" :subtitle="count > 0 ? subtitle : null">
    <template v-if="$slots.actions" #actions><slot name="actions" /></template>
    <ResourceState :resource="resource"><slot /></ResourceState>
  </PageSection>
</template>
