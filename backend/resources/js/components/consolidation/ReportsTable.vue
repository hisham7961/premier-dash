<script setup>
/* The reports of a group: what each is, over which days, how it stands, and who asked for it. */
import { computed } from 'vue';
import DataTable from '../DataTable.vue';
import StatusChip from '../StatusChip.vue';
import { asWritten } from '../../lib/bilingual.js';
import { formatDateRange, formatDateTime } from '../../lib/format.js';
import { said, standingOf } from '../../lib/consolidation.js';
import { useGroup } from '../../composables/useGroup.js';
import { useI18n } from '../../i18n/index.js';

defineProps({ reports: { type: Array, required: true } });

const { t, locale } = useI18n();
const { id, may } = useGroup();

const columns = computed(() => [
    { key: 'kind', label: t('consolidation.reports.kind'), primary: true },
    { key: 'period', label: t('consolidation.reports.period'), nowrap: true },
    { key: 'reach', label: t('consolidation.reports.reach') },
    { key: 'state', label: t('consolidation.reports.state') },
    { key: 'asked_by', label: t('consolidation.reports.asked') },
]);
// Every figure of a report is behind keys of its own, and a page that could only refuse is not offered.
const pageOf = (run) => ({ name: 'consolidation.report', params: { group: id.value, report: run.id } });
</script>

<template>
  <DataTable :columns="columns" :rows="reports" :empty-text="t('consolidation.reports.none')">
    <template #cell-kind="{ row }">
      <router-link v-if="may.see_figures" :to="pageOf(row)" class="open">{{ said(row.kind, locale) }}</router-link>
      <template v-else>{{ said(row.kind, locale) }}</template>
    </template>
    <template #cell-period="{ row }"><span class="figures">{{ formatDateRange(row.period.from, row.period.to, locale) }}</span></template>
    <template #cell-reach="{ row }">{{ said(row.reach, locale) }}<span v-if="row.currency" class="aside"><bdi>{{ row.currency }}</bdi></span></template>
    <template #cell-state="{ row }">
      <span class="standing"><StatusChip v-for="one in standingOf(row, { t, locale })" :key="one.label" :tone="one.tone" :label="one.label" /></span>
    </template>
    <template #cell-asked_by="{ row }">
      <bdi>{{ asWritten(row.asked_by) }}</bdi>
      <span class="aside figures">{{ formatDateTime(row.asked_at, locale) }}</span>
    </template>
  </DataTable>
</template>

<style scoped>
.open { font-weight: 500; color: var(--brand-ink); text-decoration-line: underline; }
.open:hover { text-decoration: underline; }
.standing { display: inline-flex; flex-wrap: wrap; gap: var(--space-1); }
.aside { display: block; font-size: var(--type-0); color: var(--text-muted); }
</style>
