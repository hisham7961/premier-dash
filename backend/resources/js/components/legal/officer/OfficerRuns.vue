<script setup>
/* Every time it worked for this entity, the latest first, with what each run left behind. The only one there was is told over the page already. */
import { computed } from 'vue';
import DataTable from '../../DataTable.vue';
import ListNotes from '../ListNotes.vue';
import NameCell from '../NameCell.vue';
import PageSection from '../../PageSection.vue';
import ResourceState from '../../ResourceState.vue';
import StatusChip from '../../StatusChip.vue';
import TablePager from '../../TablePager.vue';
import { legalOfficer as api } from '../../../api/endpoints.js';
import { formatDate, formatDateTime, formatNumber } from '../../../lib/format.js';
import { said } from '../../../lib/legalDuty.js';
import { RUN_TONES } from '../../../lib/legalOfficer.js';
import { useI18n } from '../../../i18n/index.js';
import { useUsualState } from '../../../composables/useUsualState.js';
import { useLegalList } from '../../../composables/useLegalList.js';

const { t, locale } = useI18n();
const list = useLegalList(api.runs, []);
const { rows, meta, resource } = list;

/** More than the last run, or no answer that says so. */
const isMore = computed(() => (meta.value ? meta.value.total !== 1 : resource.state.value !== 'loading' && resource.state.value !== 'idle'));

const columns = computed(() => [
    { key: 'started_at', label: t('legal.officer.runs.when'), nowrap: true, primary: true },
    { key: 'state', label: t('legal.officer.runs.state') },
    ...['read', 'made', 'moved'].map((key) => ({ key, label: t(`legal.officer.runs.${key}`), numeric: true })),
]);
const stateOf = (row) => ({ state: said(row.state, locale.value), tone: RUN_TONES[row.state.code] });
const { isSaid, usual } = useUsualState(() => rows.value.map(stateOf));
const count = (value) => formatNumber(value, { locale: locale.value });

defineExpose({ load: () => resource.load() });
</script>

<template>
  <PageSection v-if="isMore" :title="t('legal.officer.runs.title')">
    <ResourceState :resource="resource" :rows="4">
      <DataTable :columns="columns" :rows="rows" :row-to="(row) => row.to">
        <template #cell-started_at="{ row }">
          <NameCell :to="row.to" :name="formatDateTime(row.started_at, locale)" :under="[said(row.cause, locale), row.late_since && t('legal.officer.runs.late', { date: formatDate(row.late_since, locale) })]" />
        </template>
        <template #cell-state="{ row }"><StatusChip v-if="isSaid(stateOf(row))" :tone="RUN_TONES[row.state.code]" :label="said(row.state, locale)" /><span v-else class="sr-only">{{ said(row.state, locale) }}</span></template>
        <template #cell-read="{ value }">{{ count(value) }}</template>
        <template #cell-made="{ value }">{{ count(value) }}</template>
        <template #cell-moved="{ value }">{{ count(value) }}</template>
      </DataTable>
      <ListNotes v-if="usual.length > 0" :notes="usual" class="under" />
      <TablePager v-if="meta && meta.last_page > 1" :meta="meta" @page="list.set({ page: $event })" @per-page="list.set({ per_page: $event })" />
    </ResourceState>
  </PageSection>
</template>

<style scoped>
.under { padding: 0 var(--space-5); }
</style>
