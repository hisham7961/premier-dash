<script setup>
/* Every report asked for on a group, the newest first, of one kind or of both. */
import { computed, watch } from 'vue';
import ClosedPart from '../../components/ClosedPart.vue';
import GroupPage from '../../components/consolidation/GroupPage.vue';
import LegalDialog from '../../components/legal/LegalDialog.vue';
import NothingYet from '../../components/legal/NothingYet.vue';
import ReportsTable from '../../components/consolidation/ReportsTable.vue';
import ResourceState from '../../components/ResourceState.vue';
import SegmentedTabs from '../../components/SegmentedTabs.vue';
import TablePager from '../../components/TablePager.vue';
import UiButton from '../../components/UiButton.vue';
import { consolidation as api } from '../../api/endpoints.js';
import { useAddressFilters } from '../../composables/useAddressFilters.js';
import { useGroup } from '../../composables/useGroup.js';
import { useReportAsking } from '../../composables/useReportAsking.js';
import { useResource } from '../../composables/useResource.js';
import { useI18n } from '../../i18n/index.js';

const { t } = useI18n();
const { id, group, may } = useGroup();
const { dialog: asking, askForReport } = useReportAsking();
const { asked, filters, set } = useAddressFilters(['kind', 'page']);

const listed = useResource((signal) => api.reports(id.value, asked.value, signal));
watch(asked, () => listed.load(), { immediate: true });

const reports = computed(() => listed.data.value.data);
const meta = computed(() => listed.data.value.meta);
const kinds = computed(() => ['', 'combined', 'formal'].map((value) => ({ value, label: t(`consolidation.reports.${value || 'both'}`) })));
const asks = computed(() => !group.value.archived_at && may.value.see_figures && group.value.companies.length > 0);
</script>

<template>
  <GroupPage :subtitle="t('consolidation.reports.subtitle')">
    <template #actions>
      <UiButton v-if="asks" variant="primary" size="sm" :loading="asking.opening.value === 'report'" @click="askForReport">{{ t('consolidation.ask.title') }}</UiButton>
    </template>

    <ClosedPart part="figures" />
    <SegmentedTabs :model-value="filters.kind" :options="kinds" :aria-label="t('consolidation.reports.kind')" class="kinds" @update:model-value="set({ kind: $event, page: null })" />
    <ResourceState :resource="listed" :rows="6">
      <template v-if="reports.length > 0">
        <div class="framed"><ReportsTable :reports="reports" /></div>
        <TablePager v-if="meta.last_page > 1" :meta="meta" :per-page-options="[meta.per_page]" @page="set({ page: $event })" />
      </template>
      <NothingYet v-else :text="t(filters.kind ? 'consolidation.reports.noneOfKind' : 'consolidation.overview.noReports')" />
    </ResourceState>
    <LegalDialog :dialog="asking" />
  </GroupPage>
</template>

<style scoped>
.kinds { align-self: flex-start; }
@media (min-width: 641px) {
    .framed { overflow: hidden; background: var(--surface); border: 1px solid var(--border); border-radius: var(--radius-lg); }
}
</style>
