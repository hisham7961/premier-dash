<script setup>
/* The drafts lead the page of contract texts: each on its way, with the way to those that ended. */
import DraftWays from './DraftWays.vue';
import TablePager from '../../TablePager.vue';
import Tile from '../../layout/Tile.vue';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    /** `{ list, over }`: the `useLegalList` of the drafts, and whether those that ended are shown. */
    of: { type: Object, required: true },
    grips: { type: Object, default: () => ({}) },
});
const { t } = useI18n();
const { list } = props.of;
</script>

<template>
  <Tile rank="lead" :title="t('legal.contractText.list.draft')" :wide="12" :grips="grips">
    <template #acts><router-link :to="list.address({ over: of.over.value ? undefined : '1' })" class="over">{{ t(`legal.contractText.list.${of.over.value ? 'hideOver' : 'showOver'}`) }}</router-link></template>
    <p class="about">{{ t('legal.contractText.list.draftAbout') }}</p>
    <DraftWays class="drafts" :rows="list.rows.value" />
    <TablePager v-if="list.meta.value?.last_page > 1" :meta="list.meta.value" @page="list.set({ page: $event })" @per-page="list.set({ per_page: $event })" />
  </Tile>
</template>

<style scoped>
.drafts { padding-block-start: var(--space-2); }
.about { margin: 0; max-width: 46rem; font-size: var(--type-1); line-height: var(--leading-body); }
.over { font-size: var(--type-1); font-weight: var(--weight-word); color: inherit; text-decoration-line: underline; }
</style>
