<script setup>
/* Registrations and licences on the entity's own file that belong to this duty. */
import { computed } from 'vue';
import DataTable from '../../../DataTable.vue';
import DateDue from '../DateDue.vue';
import PageSection from '../../../PageSection.vue';
import StatusChip from '../../../StatusChip.vue';
import { useI18n } from '../../../../i18n/index.js';
import { said } from '../../../../lib/compliance.js';
import { saidIn } from '../../../../lib/bilingual.js';
import { formatDate } from '../../../../lib/format.js';

const props = defineProps({ module: { type: Object, required: true } });

const { t, locale } = useI18n();

const columns = computed(() => [
    { key: 'kind', label: t('legal.compliance.registration.kind'), primary: true },
    { key: 'number', label: t('legal.compliance.registration.number'), mono: true },
    { key: 'authority', label: t('legal.compliance.registration.authority') },
    { key: 'registered_on', label: t('legal.compliance.registration.from') },
    { key: 'ends_on', label: t('legal.compliance.registration.until') },
]);
const rows = computed(() => props.module.on_file.registrations);
/** Where a registration for a tax is withheld from this reader, nobody is said to have left anything out. */
const unsaid = (row) => t(row.withheld_because ? 'legal.compliance.withheld' : 'legal.compliance.notRecorded');
</script>

<template>
  <PageSection :title="t('legal.compliance.registration.title')" :framed="rows.length > 0">
    <p v-if="rows.length === 0" class="none">{{ t('legal.compliance.registration.none') }}</p>
    <DataTable v-else :columns="columns" :rows="rows">
      <template #cell-kind="{ row }">
        {{ said(row, locale) }}
        <span class="where">{{ saidIn(row.withheld_because, locale) ?? said(row.jurisdiction, locale, 'name') }}</span>
      </template>
      <template #cell-number="{ row }"><bdi>{{ row.withheld_because ? t('legal.compliance.withheld') : row.number || t('legal.compliance.notRecorded') }}</bdi></template>
      <template #cell-authority="{ row }"><bdi>{{ said(row, locale, 'authority') || unsaid(row) }}</bdi></template>
      <template #cell-registered_on="{ row }">{{ row.registered_on ? formatDate(row.registered_on, locale) : unsaid(row) }}</template>
      <template #cell-ends_on="{ row }">
        <span v-if="row.withheld_because">{{ unsaid(row) }}</span>
        <DateDue v-else-if="row.ends_on" :on="row.ends_on" />
        <span v-else>{{ t('legal.compliance.registration.noEnd') }}</span>
        <StatusChip v-if="row.lapsed" tone="danger" :label="t('legal.compliance.registration.lapsed')" />
      </template>
    </DataTable>
  </PageSection>
</template>

<style scoped>
.none { margin: 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-muted); }
.where { display: block; font-size: var(--type-1); font-weight: 400; color: var(--text-muted); }
</style>
