<script setup>
/* Changed texts: those waiting for a person, those announced and not in force yet, and those settled. */
import { computed } from 'vue';
import ChangeRows from './ChangeRows.vue';
import PageSection from '../../PageSection.vue';
import ResourceState from '../../ResourceState.vue';
import SegmentedTabs from '../../SegmentedTabs.vue';
import { legalChanges as api } from '../../../api/endpoints.js';
import { useCompanyResource } from '../../../composables/useLegalScope.js';
import { useI18n } from '../../../i18n/index.js';

/** `open`, `toCome` or `decided`. */
const which = defineModel({ type: String, default: 'open' });
const props = defineProps({
    /** The place the center is narrowed to, as the parameters of a request. */
    within: { type: Object, default: () => ({}) },
});

const { t } = useI18n();
const FEEDS = ['open', 'toCome', 'decided'];

const ask = {
    open: (signal) => api.list({ state: 'open', ...props.within }, signal),
    toCome: (signal) => api.toCome(props.within, signal),
    decided: (signal) => api.list({ state: 'all', ...props.within }, signal),
};
const shown = computed(() => (FEEDS.includes(which.value) ? which.value : 'open'));
const feed = useCompanyResource((signal) => ask[shown.value](signal), () => JSON.stringify([shown.value, props.within]));
const rows = computed(() => (feed.data.value?.data ?? []).filter(({ state }) => shown.value !== 'decided' || state.code !== 'open'));
</script>

<template>
  <PageSection :title="t('legal.change.title')" :framed="rows.length > 0">
    <template #actions>
      <SegmentedTabs :model-value="shown" :options="FEEDS.map((value) => ({ value, label: t(`legal.change.feed.${value}`) }))" :aria-label="t('legal.change.title')" @update:model-value="which = $event" />
    </template>
    <ResourceState :resource="feed" :rows="3">
      <ChangeRows v-if="rows.length > 0" :changes="rows" :most="10" />
      <p v-else class="none">{{ t(`legal.change.none.${shown}`) }}</p>
    </ResourceState>
  </PageSection>
</template>

<style scoped>
.none {
    margin: 0;
    padding: var(--space-4) var(--space-4);
    font-size: var(--type-1);
    line-height: var(--leading-body);
    color: var(--text-muted);
    background: var(--surface);
    border-radius: var(--radius-lg);
}
</style>
