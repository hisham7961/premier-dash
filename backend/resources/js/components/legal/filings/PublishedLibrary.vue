<script setup>
/*
 * Every version of the authorities' forms, or of their taxonomies, that is described here: whose it
 * is, which periods it is for, whether filings may use it and whether one ever proved it right.
 */
import { computed } from 'vue';
import { useRouter } from 'vue-router';
import DataTable from '../../DataTable.vue';
import OpenableName from '../../OpenableName.vue';
import FilingsTabs from './FilingsTabs.vue';
import LegalDialog from '../LegalDialog.vue';
import LegalPage from '../LegalPage.vue';
import NothingYet from '../NothingYet.vue';
import ResourceState from '../../ResourceState.vue';
import StatusChip from '../../StatusChip.vue';
import UiButton from '../../UiButton.vue';
import { filingForms, taxonomies } from '../../../api/endpoints.js';
import { useDialog } from '../../../composables/useDialog.js';
import { useCompanyResource } from '../../../composables/useLegalScope.js';
import { usePublishedActs } from '../../../composables/usePublishedActs.js';
import { inLocale } from '../../../lib/bilingual.js';
import { periodsOf } from '../../../lib/filings.js';
import { formatDate } from '../../../lib/format.js';
import { useAuthStore } from '../../../stores/auth.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    /** `forms` or `taxonomies`. */
    kind: { type: String, required: true },
});

const TONES = { approved: 'positive', retired: 'neutral', draft: 'warning' };

const { t, locale } = useI18n();
const auth = useAuthStore();
const router = useRouter();
const acts = usePublishedActs(props.kind);

const library = useCompanyResource((signal) => (props.kind === 'forms' ? filingForms.list(signal) : taxonomies.list(null, signal)));
const rows = computed(() => library.data.value?.data ?? []);
const said = (row, key) => inLocale(row, key, locale.value);

const columns = computed(() => [
    { key: 'title', label: t(`legal.filing.${props.kind}.one`), primary: true },
    { key: 'authority', label: t('legal.filing.authority') },
    { key: 'covers', label: t('legal.filing.published.covers') },
    { key: 'status', label: t('legal.filing.stage') },
]);

const dialog = useDialog((answer) => router.push(acts.page(answer.data.id)));
const mayWrite = computed(() => auth.can('legal.manage_jurisdictions'));
</script>

<template>
  <LegalPage :title="t(`legal.filing.tabs.${kind}`)" :subtitle="t(`legal.filing.${kind}.subtitle`)">
    <template v-if="mayWrite && rows.length > 0" #actions>
      <UiButton variant="primary" :loading="dialog.opening.value !== null" @click="dialog.ask(acts.describe)">{{ t(`legal.filing.${kind}.describe`) }}</UiButton>
    </template>
    <FilingsTabs />

    <ResourceState :resource="library" :rows="6">
      <p v-if="rows.some(({ status, test_only: invented }) => status === 'approved' && !invented)" class="proof">{{ t(`legal.filing.${kind}.proof`) }}</p>
      <div v-if="rows.length > 0" class="framed">
        <DataTable :columns="columns" :rows="rows" :row-to="(row) => acts.page(row.id)">
          <template #cell-title="{ row }">
            <OpenableName :to="acts.page(row.id)" class="what" @click.stop><bdi>{{ said(row, 'title') }}</bdi></OpenableName>
            <span class="under"><bdi>{{ row.code }}</bdi></span>
            <span class="under">{{ t('legal.filing.versionOf', { n: row.version }) }}</span>
            <span v-if="row.test_only" class="under">{{ t('legal.filing.published.invented') }}</span>
          </template>
          <template #cell-authority="{ row }"><bdi>{{ said(row, 'authority') }}</bdi></template>
          <template #cell-covers="{ row }">{{ periodsOf(row, { t, locale }) }}</template>
          <template #cell-status="{ row }">
            <StatusChip :tone="row.request_id === null ? TONES[row.status] : 'info'" :label="said(row, 'status_label')" />
            <span v-if="row.proven_on" class="under">{{ t('legal.filing.published.provenOn', { date: formatDate(row.proven_on, locale) }) }}</span>
            <span v-else-if="row.status === 'approved' && !row.test_only" class="under">{{ t('legal.filing.published.notProvenYet') }}</span>
          </template>
        </DataTable>
      </div>
      <NothingYet v-else :text="t(`legal.filing.${kind}.none`)">
        <UiButton v-if="mayWrite" :loading="dialog.opening.value !== null" @click="dialog.ask(acts.describe)">{{ t(`legal.filing.${kind}.describe`) }}</UiButton>
      </NothingYet>
    </ResourceState>

    <LegalDialog :dialog="dialog" />
  </LegalPage>
</template>

<style scoped>
.what { font-weight: 500; color: var(--text); text-decoration: none; }
.what:hover { color: var(--brand-ink); text-decoration: underline; }
.proof { margin: 0 0 var(--space-3); max-width: 44rem; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-muted); }
.under { display: block; margin-block-start: var(--space-1); font-size: var(--type-0); line-height: var(--leading-body); font-weight: 400; color: var(--text-muted); }
@media (min-width: 641px) {
    .framed { overflow: hidden; background: var(--surface); border-radius: var(--radius-lg); }
}
</style>
