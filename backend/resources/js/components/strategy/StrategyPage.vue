<script setup>
/*
 * A page of the strategic center: the way back from a record, its title, and its content. Whom it is
 * about and what it is narrowed to stands above it in the frame, and is not drawn here again.
 *
 * What can be done on it goes into `actions`, and the pages it leads to besides into `ways`: at a desk they stand before the acts, and in a hand at
 * the foot of the page, so that the one act has its room beside what the page is asked for and the first figure stands a row higher.
 */
import { useRoute } from 'vue-router';
import LegalTrail from '../legal/LegalTrail.vue';
import PageBody from '../PageBody.vue';
import PageHeader from '../PageHeader.vue';
import { useI18n } from '../../i18n/index.js';
import { useNarrow } from '../../composables/useNarrow.js';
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
const { t } = useI18n();
const narrow = useNarrow('row');
/** The page of one record is called like it. */
giveName(() => (route.meta.page?.within ? props.title : null));
</script>

<template>
  <PageBody>
    <PageHeader :title="title" :subtitle="subtitle">
      <template v-if="!isPart" #way><LegalTrail :whose="whose" :within="within" /></template>
      <template #actions><slot v-if="!narrow" name="ways" /><slot name="actions" /></template>
    </PageHeader>
    <slot />
    <nav v-if="narrow && $slots.ways" class="ways" :aria-label="t('strategy.parts.ways')"><slot name="ways" /></nav>
  </PageBody>
</template>

<style scoped>
.ways { display: flex; flex-wrap: wrap; gap: var(--space-1) var(--space-5); padding-inline: var(--space-2); }
</style>
