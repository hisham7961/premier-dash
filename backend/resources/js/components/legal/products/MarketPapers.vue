<script setup>
/* The registrations, licences and certificates kept for one product in one market. */
import { computed } from 'vue';
import DataTable from '../../DataTable.vue';
import NothingYet from '../NothingYet.vue';
import PageSection from '../../PageSection.vue';
import StatusChip from '../../StatusChip.vue';
import UiButton from '../../UiButton.vue';
import { formatDate } from '../../../lib/format.js';
import { inLocale } from '../../../lib/bilingual.js';
import { endingSoon, paperTone } from '../../../lib/legalProducts.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    file: { type: Object, required: true },
    /** From `useFileActs()`. */
    acts: { type: Object, required: true },
    /** The form being fetched, by name. */
    opening: { type: String, default: null },
});
const { t, locale } = useI18n();

/** The papers somebody can be asked to renew, by their number, each with its day. */
const ends = computed(() => (props.acts.mayAssign ? endingSoon(props.file, 'document') : new Map()));

const columns = computed(() => [
    { key: 'kind', label: t('legal.shared.kind'), primary: true },
    { key: 'status', label: t('legal.shared.status') },
    { key: 'authority', label: t('legal.products.file.authority') },
    { key: 'expires_on', label: t('legal.products.file.expiresOn'), nowrap: true },
    { key: 'covers', label: t('legal.products.file.covers'), prose: true },
    ...(props.acts.mayWrite || ends.value.size > 0 ? [{ key: 'act', label: '', align: 'end' }] : []),
]);

/** An approval with no expiry on record has none recorded, which is not the same as having none. */
const expiry = (row) => (row.expires_on ? formatDate(row.expires_on, locale.value) : row.status === 'approved' ? t('legal.products.file.noExpiry') : '—');

const COVERS = { versions_agree: 'coversThis', versions_differ: 'coversOther', version_binding_unknown: 'coversUnknown' };
const covers = (row) => (COVERS[row.matches_the_current_version] ? t(`legal.products.file.${COVERS[row.matches_the_current_version]}`) : null);
</script>

<template>
  <PageSection :title="t('legal.products.file.papers')" :framed="file.documents.length > 0">
    <template v-if="acts.mayWrite" #actions>
      <UiButton size="sm" :loading="opening === 'paper'" @click="acts.addPaper()">{{ t('legal.products.file.addPaper') }}</UiButton>
    </template>
    <NothingYet v-if="file.documents.length === 0" :text="t('legal.products.file.papersNone')" />
    <DataTable v-else :columns="columns" :rows="file.documents">
      <template #cell-kind="{ row }">
        {{ t(`legal.products.file.paperKind.${row.kind}`) }}
        <span v-if="row.number" class="under"><bdi>{{ row.number }}</bdi></span>
        <span v-if="row.standard_reference" class="under"><bdi>{{ row.standard_reference }}</bdi></span>
      </template>
      <template #cell-status="{ value }"><StatusChip :tone="paperTone(value)" :label="t(`legal.products.file.paperStatus.${value}`)" /></template>
      <template #cell-authority="{ row }">{{ inLocale(row, 'authority', locale) ?? t('legal.shared.notRecorded') }}</template>
      <template #cell-expires_on="{ row }">{{ expiry(row) }}</template>
      <template #cell-covers="{ row }"><span class="quiet">{{ covers(row) ?? t('legal.shared.notRecorded') }}</span></template>
      <template #cell-act="{ row }">
        <div class="acts">
          <UiButton v-if="acts.mayWrite" size="sm" variant="ghost" :loading="opening === `paper-${row.id}`" @click="acts.changePaper(row)">{{ t('legal.products.file.changePaper') }}</UiButton>
          <UiButton v-if="ends.has(row.id)" size="sm" variant="ghost" :loading="opening === `renew-document-${row.id}`" @click="acts.renew(ends.get(row.id), row.number)">{{ t('legal.products.file.assignRenewal') }}</UiButton>
        </div>
      </template>
    </DataTable>
  </PageSection>
</template>

<style scoped>
.under { display: block; margin-block-start: var(--space-1); font-size: var(--type-0); color: var(--text-muted); }
.quiet { font-size: var(--type-1); color: var(--text-muted); }
.acts { display: flex; flex-wrap: wrap; justify-content: flex-end; }
</style>
