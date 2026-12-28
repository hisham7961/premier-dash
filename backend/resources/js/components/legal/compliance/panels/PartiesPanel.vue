<script setup>
/* Whom the entity's file names as owner, director or bank, and whether somebody has verified them. */
import { computed } from 'vue';
import DataTable from '../../../DataTable.vue';
import DateDue from '../DateDue.vue';
import ListedMark from '../ListedMark.vue';
import PageSection from '../../../PageSection.vue';
import StatusChip from '../../../StatusChip.vue';
import { useI18n } from '../../../../i18n/index.js';
import { said } from '../../../../lib/compliance.js';
import { formatDate, formatNumber } from '../../../../lib/format.js';

const props = defineProps({ module: { type: Object, required: true }, entity: { type: Number, required: true } });

const { t, locale } = useI18n();

const parties = computed(() => props.module.on_file.parties);
const documents = computed(() => props.module.on_file.party_documents ?? []);

const columns = computed(() => [
    { key: 'name', label: t('legal.compliance.party.name'), primary: true },
    { key: 'party', label: t('legal.compliance.party.role') },
    { key: 'since', label: t('legal.compliance.party.since') },
    { key: 'verified', label: t('legal.compliance.party.verified') },
]);
const documentColumns = computed(() => [
    { key: 'title', label: t('legal.compliance.party.document'), primary: true },
    { key: 'version', label: t('legal.compliance.party.version'), numeric: true },
    { key: 'expires_on', label: t('legal.compliance.registration.until') },
]);
</script>

<template>
  <PageSection :title="t('legal.compliance.party.title')" :framed="parties.length > 0">
    <p v-if="parties.length === 0" class="none">{{ t('legal.compliance.party.none') }}</p>
    <DataTable v-else :columns="columns" :rows="parties">
      <template #cell-name="{ row }">
        <bdi>{{ row.withheld ? t('legal.compliance.nameWithheld') : row.name }}</bdi>
        <ListedMark v-if="row.listed" :mark="row.listed" :entity="entity" />
      </template>
      <template #cell-party="{ row }">{{ said(row, locale) }}</template>
      <template #cell-since="{ value }">{{ value ? formatDate(value, locale) : t('legal.compliance.notRecorded') }}</template>
      <template #cell-verified="{ row }">
        <StatusChip :tone="row.verified ? 'positive' : 'info'" :label="t(row.verified ? 'legal.compliance.party.isVerified' : 'legal.compliance.party.notVerified')" />
        <span v-if="row.verified" class="who"><bdi>{{ row.verified_by }}</bdi> <span v-if="row.verified_at">{{ formatDate(row.verified_at, locale) }}</span></span>
      </template>
    </DataTable>
  </PageSection>
  <PageSection v-if="documents.length > 0" :title="t('legal.compliance.party.documents')" framed>
    <DataTable :columns="documentColumns" :rows="documents">
      <template #cell-title="{ row }"><bdi>{{ row.withheld ? t('legal.compliance.evidence.titleWithheld') : said(row, locale, 'title') }}</bdi></template>
      <template #cell-version="{ value }">{{ formatNumber(value, { locale }) }}</template>
      <template #cell-expires_on="{ value }">
        <DateDue v-if="value" :on="value" />
        <template v-else>{{ t('legal.compliance.registration.noEnd') }}</template>
      </template>
    </DataTable>
  </PageSection>
</template>

<style scoped>
.none { margin: 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-muted); }
.who { display: inline-flex; gap: 0 var(--space-2); margin-inline-start: var(--space-2); font-size: var(--type-1); color: var(--text-muted); }
</style>
