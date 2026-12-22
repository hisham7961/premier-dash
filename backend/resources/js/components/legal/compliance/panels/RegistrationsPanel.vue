<script setup>
/* Registrations and licences on the entity's own file that belong to this duty. */
import { computed } from 'vue';
import DataTable from '../../../DataTable.vue';
import DateDue from '../DateDue.vue';
import PageSection from '../../../PageSection.vue';
import StatusChip from '../../../StatusChip.vue';
import { useI18n } from '../../../../i18n/index.js';
import { said } from '../../../../lib/compliance.js';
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
</script>

<template>
  <PageSection :title="t('legal.compliance.registration.title')" :framed="rows.length > 0">
    <p v-if="rows.length === 0" class="none">{{ t('legal.compliance.registration.none') }}</p>
    <DataTable v-else :columns="columns" :rows="rows">
      <template #cell-kind="{ row }">
        {{ t(`legal.entities.regKind.${row.kind}`, {}, row.kind) }}
        <span class="where">{{ said(row.jurisdiction, locale, 'name') }}</span>
      </template>
      <template #cell-authority="{ row }"><bdi>{{ said(row, locale, 'authority') || t('legal.compliance.notRecorded') }}</bdi></template>
      <template #cell-registered_on="{ value }">{{ value ? formatDate(value, locale) : t('legal.compliance.notRecorded') }}</template>
      <template #cell-ends_on="{ row }">
        <DateDue v-if="row.ends_on" :on="row.ends_on" />
        <span v-else>{{ t('legal.compliance.registration.noEnd') }}</span>
        <StatusChip v-if="row.lapsed" tone="danger" :label="t('legal.compliance.registration.lapsed')" />
      </template>
    </DataTable>
  </PageSection>
</template>

<style scoped>
.none { margin: 0; font-size: 13.5px; line-height: 1.7; color: var(--text-muted); }
.where { display: block; font-size: 13px; font-weight: 450; color: var(--text-muted); }
</style>
