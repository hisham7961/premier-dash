<script setup>
/*
 * The structure of a group, its policy or its accounts: what is in force today in full, what is being
 * prepared, and every version there has been. A version is never changed once it is decided, so what
 * a report was worked out with can always be read again.
 */
import { computed, watch } from 'vue';
import ChartPaper from '../../components/consolidation/ChartPaper.vue';
import DataTable from '../../components/DataTable.vue';
import GroupPage from '../../components/consolidation/GroupPage.vue';
import LegalDialog from '../../components/legal/LegalDialog.vue';
import NothingYet from '../../components/legal/NothingYet.vue';
import PageSection from '../../components/PageSection.vue';
import PolicyFacts from '../../components/consolidation/PolicyFacts.vue';
import ResourceState from '../../components/ResourceState.vue';
import RowList from '../../components/legal/RowList.vue';
import StatusChip from '../../components/StatusChip.vue';
import StructurePaper from '../../components/consolidation/StructurePaper.vue';
import TablePager from '../../components/TablePager.vue';
import UiButton from '../../components/UiButton.vue';
import { isolateFigures } from '../../components/figureText.js';
import { consolidation as api } from '../../api/endpoints.js';
import { asWritten } from '../../lib/bilingual.js';
import { GOVERNS, PAPER_PAGES, said, STATUS_TONES } from '../../lib/consolidation.js';
import { formatDate, formatNumber } from '../../lib/format.js';
import { useAddressFilters } from '../../composables/useAddressFilters.js';
import { useGroup } from '../../composables/useGroup.js';
import { usePaperDrafting } from '../../composables/usePaperDrafting.js';
import { useResource } from '../../composables/useResource.js';
import { useI18n } from '../../i18n/index.js';

const props = defineProps({
    /** structures | policies | charts */
    kind: { type: String, required: true },
});

const { t, locale } = useI18n();
const { id, group, may } = useGroup();
const { asked, set } = useAddressFilters(['page']);
const { dialog, draftVersion } = usePaperDrafting();
const word = (key, params) => t(`consolidation.versions.${key}`, params);
const number = (n) => formatNumber(n, { locale: locale.value });

/** Somebody who holds only part of the group is shown none of what was decided about the whole. */
const holdsAll = computed(() => group.value.holds_all);
const governs = computed(() => group.value.governs?.[GOVERNS[props.kind]] ?? null);
const inHand = computed(() => group.value.in_hand?.[GOVERNS[props.kind]] ?? null);
const drafts = computed(() => may.value.prepare && !group.value.archived_at && inHand.value === null);

const current = useResource((signal) => api.paper(id.value, props.kind, governs.value.id, signal));
watch(() => governs.value?.id, (paper) => {
    current.clear();
    if (paper) current.load();
}, { immediate: true });

const listed = useResource((signal) => api.papers(id.value, props.kind, asked.value, signal));
watch(asked, () => { if (holdsAll.value) listed.load(); }, { immediate: true });
const meta = computed(() => listed.data.value.meta);

const pageOf = (paper) => ({ name: PAPER_PAGES[props.kind], params: { group: id.value, paper: paper.id } });
const hand = computed(() => (inHand.value === null ? [] : [{
    key: inHand.value.id,
    name: t(`consolidation.paper.names.${props.kind}`, { n: number(inHand.value.number) }),
    to: pageOf(inHand.value),
    about: [t('consolidation.overview.writtenBy', { name: asWritten(inHand.value.prepared_by), on: formatDate(inHand.value.prepared_at, locale.value) })],
    state: said(inHand.value.status, locale.value),
    tone: STATUS_TONES[inHand.value.status.code],
}]));

const columns = computed(() => [
    { key: 'number', label: word('version'), primary: true },
    { key: 'effective_from', label: word('from'), nowrap: true },
    { key: 'status', label: word('status') },
    { key: 'prepared_by', label: word('prepared') },
    { key: 'decided_by', label: word('decided') },
]);
</script>

<template>
  <GroupPage :subtitle="word(`subtitle.${kind}`)">
    <template #actions>
      <UiButton v-if="drafts" size="sm" variant="primary" :loading="dialog.opening.value === kind" @click="draftVersion(kind)">{{ t(`consolidation.drafting.new.${kind}`) }}</UiButton>
    </template>

    <template v-if="holdsAll">
      <PageSection v-if="hand.length > 0" :title="word('inHand')"><RowList :rows="hand" /></PageSection>

      <NothingYet v-if="governs === null" :text="t(`consolidation.overview.none.${kind}`)" />
      <template v-else>
        <p class="governs">{{ isolateFigures(t('consolidation.overview.inForce', { version: number(governs.number), from: formatDate(governs.effective_from, locale), name: asWritten(governs.decided_by) })) }} <router-link :to="pageOf(governs)">{{ word('open') }}</router-link></p>
        <ResourceState :resource="current" :rows="6">
          <StructurePaper v-if="kind === 'structures'" :paper="current.data.value.data" />
          <PageSection v-else-if="kind === 'policies'" :title="t('consolidation.paper.says')"><PolicyFacts :policy="current.data.value.data" /></PageSection>
          <ChartPaper v-else :paper="current.data.value.data" />
        </ResourceState>
      </template>

      <PageSection v-if="!(listed.data.value?.meta.total === 0)" :title="word('all')" framed>
        <ResourceState :resource="listed" :rows="3">
          <DataTable :columns="columns" :rows="listed.data.value.data">
            <template #cell-number="{ row }"><router-link :to="pageOf(row)" class="open">{{ isolateFigures(t(`consolidation.paper.names.${kind}`, { n: number(row.number) })) }}</router-link></template>
            <template #cell-effective_from="{ value }"><span class="figures">{{ formatDate(value, locale) }}</span></template>
            <template #cell-status="{ value }"><StatusChip :tone="STATUS_TONES[value.code]" :label="said(value, locale)" /></template>
            <template #cell-prepared_by="{ row }"><bdi>{{ row.prepared_by }}</bdi><span class="aside figures">{{ formatDate(row.prepared_at, locale) }}</span></template>
            <template #cell-decided_by="{ row }"><template v-if="row.decided_at"><bdi>{{ row.decided_by }}</bdi><span class="aside figures">{{ formatDate(row.decided_at, locale) }}</span></template></template>
          </DataTable>
          <TablePager v-if="meta.last_page > 1" :meta="meta" :per-page-options="[meta.per_page]" class="pager" @page="set({ page: $event })" />
        </ResourceState>
      </PageSection>
    </template>
    <NothingYet v-else :text="t('consolidation.forWholeOnly')" />
    <LegalDialog :dialog="dialog" />
  </GroupPage>
</template>

<style scoped>
.governs { margin: 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-muted); }
.governs a, .open { font-weight: 500; color: var(--brand-ink); text-decoration-line: underline; }
.open { text-decoration: none; }
.open:hover { text-decoration: underline; }
.aside { display: block; font-size: var(--type-0); color: var(--text-muted); }
.pager { padding-inline: var(--space-4); }
</style>
