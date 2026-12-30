<script setup>
/*
 * A page of the AI Workforce Center: the way back from a record, its title, and its content. Which office
 * it is about and what it is narrowed to stands above it in the frame, and is not drawn here again.
 */
import { computed, provide } from 'vue';
import LegalTrail from '../legal/LegalTrail.vue';
import PageBody from '../PageBody.vue';
import PageHeader from '../PageHeader.vue';

const props = defineProps({
    title: { type: String, required: true },
    subtitle: { type: String, default: null },
    /** Whose record is open, beside the way back from it. */
    whose: { type: String, default: null },
    /** What only the record knows of the list it belongs to, as `LegalTrail` takes it. */
    within: { type: Object, default: null },
});
provide('table.named', computed(() => ({ 'aria-label': props.title })));
</script>

<template>
  <PageBody>
    <PageHeader :title="title" :subtitle="subtitle">
      <template #way><LegalTrail :whose="whose" :within="within" :title="title" /></template>
      <template #actions><slot name="actions" /></template>
    </PageHeader>
    <slot />
  </PageBody>
</template>
