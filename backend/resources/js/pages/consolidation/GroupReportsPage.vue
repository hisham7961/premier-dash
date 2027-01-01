<script setup>
/*
 * Until when is the group added up, and which months are missing? Every report asked for, the newest first, of one kind or of both, on one
 * line of time.
 */
import { computed, watch } from 'vue';
import ClosedPart from '../../components/ClosedPart.vue';
import GroupPage from '../../components/consolidation/GroupPage.vue';
import LegalDialog from '../../components/legal/LegalDialog.vue';
import NothingYet from '../../components/legal/NothingYet.vue';
import ReportPeriods from '../../components/consolidation/ReportPeriods.vue';
import ResourceState from '../../components/ResourceState.vue';
import SegmentedTabs from '../../components/SegmentedTabs.vue';
import TablePager from '../../components/TablePager.vue';
import Tile from '../../components/layout/Tile.vue';
import UiButton from '../../components/UiButton.vue';
import PageComing from '../../components/layout/PageComing.vue';
import { consolidation as api } from '../../api/endpoints.js';
import { formatDate } from '../../lib/format.js';
import { useAddressFilters } from '../../composables/useAddressFilters.js';
import { useNarrow } from '../../composables/useNarrow.js';
import { useGroup } from '../../composables/useGroup.js';
import { useReportAsking } from '../../composables/useReportAsking.js';
import { useResource } from '../../composables/useResource.js';
import { useI18n } from '../../i18n/index.js';

const { t, locale } = useI18n();
const { id, group, may } = useGroup();
const { dialog: asking, askForReport } = useReportAsking();
const { asked, filters, set } = useAddressFilters(['kind', 'page']);
const narrow = useNarrow('row');

const listed = useResource((signal) => api.reports(id.value, asked.value, signal));
watch(asked, () => listed.load(), { immediate: true });

const reports = computed(() => listed.data.value.data);
const meta = computed(() => listed.data.value.meta);
const kinds = computed(() => ['', 'combined', 'formal'].map((value) => ({ value, label: t(`consolidation.reports.${value || 'both'}`) })));
/** The last day of the latest report that is ready. A later page of the list does not know it. */
const until = computed(() => (Number(filters.value.page || 1) > 1 ? null : reports.value.filter(({ state }) => state.code === 'completed').map(({ period }) => period.to).sort().at(-1) ?? null));
const asks = computed(() => !group.value.archived_at && may.value.see_figures && group.value.companies.length > 0);
</script>

<template>
  <GroupPage :purpose="t('consolidation.reports.subtitle')">
    <template #actions>
      <UiButton v-if="asks" variant="primary" size="sm" :loading="asking.opening.value === 'report'" @click="askForReport">{{ t('consolidation.ask.title') }}</UiButton>
    </template>

    <ClosedPart part="figures" />
    <ResourceState :resource="listed">
      <template #coming="{ state, closed, again }"><SegmentedTabs v-if="state !== 'loading' && filters.kind" class="kinds" :model-value="filters.kind" :options="kinds" :aria-label="t('consolidation.reports.kind')" @update:model-value="set({ kind: $event, page: null })" /><PageComing :state="state" :told="closed" form="whole" @retry="again" /></template>
      <Tile rank="lead" :wide="12" :title="t('consolidation.reports.until')">
        <template v-if="!narrow" #acts><SegmentedTabs :model-value="filters.kind" :options="kinds" :aria-label="t('consolidation.reports.kind')" @update:model-value="set({ kind: $event, page: null })" /></template>
        <p v-if="until" class="until big">{{ formatDate(until, locale) }}</p>
        <!-- In a hand the day stands under its name and the choice under the day. -->
        <SegmentedTabs v-if="narrow" class="kinds" :model-value="filters.kind" :options="kinds" :aria-label="t('consolidation.reports.kind')" @update:model-value="set({ kind: $event, page: null })" />
        <ReportPeriods v-if="reports.length > 0" :reports="reports" :label="t('consolidation.tabs.reports')" />
        <NothingYet v-else :text="t(filters.kind ? 'consolidation.reports.noneOfKind' : 'consolidation.overview.noReports')">
          <UiButton v-if="asks && !filters.kind" size="sm" @click="askForReport">{{ t('consolidation.ask.title') }}</UiButton>
        </NothingYet>
        <template v-if="meta.last_page > 1" #foot><TablePager :meta="meta" :per-page-options="[meta.per_page]" @page="set({ page: $event })" /></template>
      </Tile>
    </ResourceState>
    <LegalDialog :dialog="asking" />
  </GroupPage>
</template>

<style scoped>
.kinds { margin-block-end: var(--space-4); }
.until { margin: 0 0 var(--space-6); font-size: var(--type-6); font-weight: var(--weight-lead); }
@media (max-width: 640px) { .until { margin-block-end: var(--space-4); font-size: var(--type-5); } }
</style>
