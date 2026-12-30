<script setup>
/*
 * A page of the strategic center: the way back from a record, its title, and its content. Whom it is
 * about and what it is narrowed to stands above it in the frame, and is not drawn here again.
 */
import { useRoute } from 'vue-router';
import LegalTrail from '../legal/LegalTrail.vue';
import PageBody from '../PageBody.vue';
import PageHeader from '../PageHeader.vue';
import { giveName } from '../../composables/useActedOn.js';

const props = defineProps({
    title: { type: String, required: true },
    /** What is told of a record under its name: one line, or several things beside each other. */
    subtitle: { type: [String, Array], default: null },
    /** Whose record is open, beside the way back from it. */
    whose: { type: String, default: null },
    /** What only the record knows of the list it belongs to, as `LegalTrail` takes it. */
    within: { type: Object, default: null },
    /** It is one of several pages that stand beside each other as tabs, and those lead back already. */
    isPart: { type: Boolean, default: false },
});
const route = useRoute();
/** The page of one record is called like it. */
giveName(() => (route.meta.page?.within ? props.title : null));
</script>

<template>
  <PageBody>
    <PageHeader :title="title" :subtitle="subtitle">
      <template v-if="!isPart" #way><LegalTrail :whose="whose" :within="within" /></template>
      <template #actions><slot name="actions" /></template>
    </PageHeader>
    <slot />
  </PageBody>
</template>
