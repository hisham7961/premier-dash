<script setup>
/*
 * Every version of the authorities' forms, or of their taxonomies, that is described here: whose it
 * is, which periods it is for, whether filings may use it and whether one ever proved it right. They lead on the days they are for; the
 * first that nobody approved is on the signal.
 */
import { computed } from 'vue';
import { useRouter } from 'vue-router';
import DataTable from '../../DataTable.vue';
import OpenableName from '../../OpenableName.vue';
import DotCount from '../../layout/DotCount.vue';
import FilingsTabs from './FilingsTabs.vue';
import LeadArea from '../../layout/LeadArea.vue';
import LegalDialog from '../LegalDialog.vue';
import LegalPage from '../LegalPage.vue';
import NothingYet from '../NothingYet.vue';
import ResourceState from '../../ResourceState.vue';
import Sheet from '../../layout/Sheet.vue';
import SheetPart from '../../layout/SheetPart.vue';
import StatusChip from '../../StatusChip.vue';
import Tile from '../../layout/Tile.vue';
import VersionSpans from './VersionSpans.vue';
import UiButton from '../../UiButton.vue';
import { filingForms, taxonomies } from '../../../api/endpoints.js';
import { useDialog } from '../../../composables/useDialog.js';
import { useCompanyResource } from '../../../composables/useLegalScope.js';
import { usePublishedActs } from '../../../composables/usePublishedActs.js';
import { inLocale } from '../../../lib/bilingual.js';
import { periodsOf } from '../../../lib/filings.js';
import { formatDate } from '../../../lib/format.js';
import { onSignal } from '../../../lib/signal.js';
import { useAuthStore } from '../../../stores/auth.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    /** `forms` or `taxonomies`. */
    kind: { type: String, required: true },
});

const TONES = { approved: 'positive', retired: 'neutral', draft: 'warning' };

const { t, tn, locale } = useI18n();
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

const inUse = computed(() => rows.value.filter(({ status }) => status === 'approved').length);
/** Written and not approved: it waits for the word of somebody, or for whoever writes it. */
const waits = computed(() => rows.value.find(({ status }) => status === 'draft') ?? null);
/** Each authority, with how many versions are described for it and how many of them filings may use. */
const places = computed(() => [...Map.groupBy(rows.value, (row) => said(row, 'authority'))].map(([name, all]) => ({ name, all: all.length, inUse: all.filter(({ status }) => status === 'approved').length })));
const spans = computed(() => rows.value.map((row) => ({
    key: row.id, name: said(row, 'title'), about: `${row.code} ${row.version}`, from: row.effective_from, until: row.effective_to,
    isOpen: row.status === 'draft', isRetired: row.status === 'retired', to: acts.page(row.id),
})));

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
      <template v-if="rows.length > 0">
        <LeadArea form="step" :label="t(`legal.filing.tabs.${kind}`)" :statement="tn('legal.filing.published.inUse', inUse)">
          <VersionSpans :versions="spans" />
          <template #beside="{ grips }">
            <Tile v-bind="onSignal(waits && (mayWrite || auth.can('legal.approve_rules')))" :title="waits ? said(waits, 'status_label') : t('legal.filing.published.places')" :to="waits ? acts.page(waits.id) : null" :grips="grips">
              <template v-if="waits">
                <p class="large"><bdi>{{ said(waits, 'title') }}</bdi></p>
                <p class="says">{{ t('legal.filing.versionOf', { n: waits.version }) }}</p>
                <p class="says">{{ t(waits.request_id === null ? 'legal.filing.published.draftWhy' : 'legal.filing.published.waitingWhy') }}</p>
              </template>
              <p v-for="place in places" v-else :key="place.name" class="large"><bdi>{{ place.name }}</bdi></p>
            </Tile>
          </template>
          <template v-if="waits" #others>
            <Tile :title="t('legal.filing.published.places')" hue="sky"><div v-for="place in places" :key="place.name" class="place"><bdi>{{ place.name }}</bdi><DotCount :count="place.inUse" :of="place.all" :lines="3" /></div></Tile>
          </template>
        </LeadArea>
        <p v-if="rows.some(({ status, test_only: invented }) => status === 'approved' && !invented)" class="proof">{{ t(`legal.filing.${kind}.proof`) }}</p>
        <Sheet :title="t(`legal.filing.tabs.${kind}`)" quiet><SheetPart flush>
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
        </SheetPart></Sheet>
      </template>
      <NothingYet v-else :text="t(`legal.filing.${kind}.none`)">
        <UiButton v-if="mayWrite" :loading="dialog.opening.value !== null" @click="dialog.ask(acts.describe)">{{ t(`legal.filing.${kind}.describe`) }}</UiButton>
      </NothingYet>
    </ResourceState>

    <LegalDialog :dialog="dialog" />
  </LegalPage>
</template>

<style scoped>
.large { margin: 0; font-size: var(--figure-small); font-weight: var(--weight-lead); line-height: var(--leading-head); }
.says { margin: var(--space-1) 0 0; font-size: var(--type-1); line-height: var(--leading-body); }
.place { display: grid; grid-template-columns: minmax(0, 1fr); gap: var(--space-3); padding-block: var(--space-2); font-size: var(--type-3); font-weight: var(--weight-name); line-height: var(--leading-head); }
.what { font-weight: var(--weight-name); color: var(--text); text-decoration: none; }
.what:hover { text-decoration: underline; }
.proof { margin: 0; max-width: 44rem; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-2); }
.under { display: block; margin-block-start: var(--space-1); font-size: var(--type-0); line-height: var(--leading-body); font-weight: var(--weight-text); color: var(--text-2); }
</style>
