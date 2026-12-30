<script setup>
/*
 * Changed texts: those waiting for a person, those announced and not in force yet, and those settled. How many wait in all stands large
 * before the choice, whichever of the three is looked at, as the sources themselves count them.
 */
import { computed } from 'vue';
import ChangeRows from './ChangeRows.vue';
import FigureText from '../../ui/FigureText.vue';
import ResourceState from '../../ResourceState.vue';
import SegmentedTabs from '../../SegmentedTabs.vue';
import Tile from '../../layout/Tile.vue';
import { legalChanges as api } from '../../../api/endpoints.js';
import { counted } from '../../../lib/legalDuty.js';
import { useCompanyResource } from '../../../composables/useLegalScope.js';
import { useI18n } from '../../../i18n/index.js';

/** `open`, `toCome` or `decided`. */
const which = defineModel({ type: String, default: 'open' });
const props = defineProps({
    /** The place the center is narrowed to, as the parameters of a request. */
    within: { type: Object, default: () => ({}) },
    /** How many changed texts wait for a decision, over every source in sight. */
    waiting: { type: Number, default: null },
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
  <Tile class="feed" :rank="shown === 'open' && rows.length > 0 ? 'signal' : null" :wide="5" :title="t('legal.change.title')">
    <div class="head">
      <p v-if="waiting !== null && waiting > 0" class="held big"><span class="sr-only">{{ t('legal.source.waiting') }}{{ ' ' }}</span><FigureText :metric="counted(waiting)" kind="count" /></p>
      <SegmentedTabs :model-value="shown" :options="FEEDS.map((value) => ({ value, label: t(`legal.change.feed.${value}`) }))" :aria-label="t('legal.change.title')" @update:model-value="which = $event" />
    </div>
    <ResourceState :resource="feed" :rows="3">
      <ChangeRows v-if="rows.length > 0" :changes="rows" :most="rows.length > 3 ? 2 : 3" />
      <p v-else class="none">{{ t(`legal.change.none.${shown}`) }}</p>
    </ResourceState>
  </Tile>
</template>

<style scoped>
.head { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: var(--space-3) var(--space-5); margin-block-end: var(--space-5); }
.held { margin: 0; font-size: var(--type-7); font-weight: var(--weight-lead); line-height: var(--leading-tight); }
/* One change alone fills the piece: what it says at the head, and its day, whom it concerns and with whom it lies at the foot. */
@media (min-width: 720px) {
    .feed :deep(.tile__body) { display: flex; flex-direction: column; }
    .feed :deep(.changes:has(> :only-child)) { display: grid; flex: 1; }
    .feed :deep(.changes > :only-child) { grid-template-rows: auto 1fr auto; }
}
.none { margin: 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-2); }
</style>
