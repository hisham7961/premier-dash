<script setup>
/*
 * The register of recalls, or of reports of harm: those still open unless the reader asks for all,
 * a page at a time.
 */
import { computed } from 'vue';
import DataTable from '../../DataTable.vue';
import NothingYet from '../NothingYet.vue';
import ResourceState from '../../ResourceState.vue';
import SegmentedTabs from '../../SegmentedTabs.vue';
import TablePager from '../../TablePager.vue';
import { useCompanyResource } from '../../../composables/useLegalScope.js';
import { useListQuery } from '../../../composables/useListQuery.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    label: { type: String, required: true },
    columns: { type: Array, required: true },
    /** `(params, signal) => Promise`: the register. */
    load: { type: Function, required: true },
    /** Where a row opens: its id is put after it. */
    path: { type: String, required: true },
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
const shown = computed(() => [{ value: 'open', label: t('legal.products.onlyOpen') }, { value: 'all', label: t('app.all') }]);
</script>

<template>
  <section class="cases" :aria-label="label">
    <SegmentedTabs :model-value="query.show" :options="shown" :aria-label="t('legal.shared.status')" @update:model-value="setFilter('show', $event)" />
    <ResourceState :resource="list" :rows="4">
      <NothingYet v-if="rows.length === 0" :text="query.show === 'open' ? t('legal.products.noneOpen') : none"><slot /></NothingYet>
      <template v-else>
        <div class="framed">
          <DataTable :columns="columns" :rows="rows" :sort="meta.sort" :direction="meta.direction" :row-to="(row) => `${path}/${row.id}`" @sort="setSort">
            <template v-for="column in columns" :key="column.key" #[`cell-${column.key}`]="{ row }"><slot :name="column.key" :row="row" /></template>
          </DataTable>
        </div>
        <TablePager v-if="meta.last_page > 1" :meta="meta" @page="setPage" @per-page="setPerPage" />
      </template>
    </ResourceState>
  </section>
</template>

<style scoped>
.cases { display: grid; gap: var(--space-3); justify-items: start; }
.cases > :not(:first-child), .cases :deep(.stateblock) { inline-size: 100%; }
@media (min-width: 641px) {
    .framed { overflow: hidden; background: var(--surface); border-radius: var(--radius-lg); }
}
</style>
