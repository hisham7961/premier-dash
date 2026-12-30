<script setup>
/*
 * The frame of the two registers of cases, recalls and reports of harm: the row of the pages with what narrows the list, those still
 * open unless the reader asks for all, and a page of them at a time. How the rows are drawn is each page's own, in the slot:
 * `{ rows, meta, isOpen, setSort }`.
 */
import { computed } from 'vue';
import NothingYet from '../NothingYet.vue';
import PageComing from '../../layout/PageComing.vue';
import ProductTabs from './ProductTabs.vue';
import ResourceState from '../../ResourceState.vue';
import SegmentedTabs from '../../SegmentedTabs.vue';
import TablePager from '../../TablePager.vue';
import { useCompanyResource } from '../../../composables/useLegalScope.js';
import { useListQuery } from '../../../composables/useListQuery.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    label: { type: String, required: true },
    /** `(params, signal) => Promise`: the register. */
    load: { type: Function, required: true },
    /** Said where none is open, and where none was ever recorded. */
    noneOpen: { type: String, required: true },
    none: { type: String, required: true },
});

const { t } = useI18n();

const { query, params, setPage, setPerPage, setSort, setFilter } = useListQuery({
    defaults: { show: 'open' },
    onChange: () => list.load(),
});
const list = useCompanyResource((signal) => {
    const { show, ...rest } = params();

    return props.load({ ...rest, ...(show === 'open' ? { open: 1 } : {}) }, signal);
});
defineExpose({ reload: () => list.load() });

const rows = computed(() => list.data.value?.data ?? []);
const meta = computed(() => list.data.value?.meta ?? {});
const isOpen = computed(() => query.show === 'open');
const shown = computed(() => [{ value: 'open', label: t('legal.products.onlyOpen') }, { value: 'all', label: t('app.all') }]);
</script>

<template>
  <ProductTabs>
    <SegmentedTabs :model-value="query.show" :options="shown" :aria-label="t('legal.shared.status')" @update:model-value="setFilter('show', $event)" />
  </ProductTabs>
  <div class="cases" role="group" :aria-label="label">
    <ResourceState :resource="list">
      <template #coming="{ state, closed }"><PageComing :state="state" :told="closed" form="step" @retry="list.load()" /></template>
      <NothingYet v-if="rows.length === 0" :text="isOpen ? noneOpen : none" shape="rows" />
      <template v-else>
        <slot :rows="rows" :meta="meta" :is-open="isOpen" :set-sort="setSort" />
        <TablePager v-if="meta.last_page > 1" :meta="meta" @page="setPage" @per-page="setPerPage" />
      </template>
    </ResourceState>
  </div>
</template>

<style scoped>
.cases { display: grid; gap: var(--space-4); }
.cases > * { min-width: 0; }
</style>
