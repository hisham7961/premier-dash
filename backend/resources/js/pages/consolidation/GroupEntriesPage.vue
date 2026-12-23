<script setup>
/*
 * Entries that belong to the group and to no company's books: what was paid for a company taken out
 * against its net worth, a profit on goods still inside the group, and the like. They are kept here
 * and never sent to Odoo, and count once somebody other than whoever wrote them has approved them.
 */
import { computed, watch } from 'vue';
import AmountCell from '../../components/consolidation/AmountCell.vue';
import DataTable from '../../components/DataTable.vue';
import GroupPage from '../../components/consolidation/GroupPage.vue';
import LegalDialog from '../../components/legal/LegalDialog.vue';
import NothingYet from '../../components/legal/NothingYet.vue';
import ResourceState from '../../components/ResourceState.vue';
import StatusChip from '../../components/StatusChip.vue';
import TablePager from '../../components/TablePager.vue';
import UiButton from '../../components/UiButton.vue';
import { isolateFigures } from '../../components/figureText.js';
import { consolidation as api } from '../../api/endpoints.js';
import { said, STATUS_TONES } from '../../lib/consolidation.js';
import { formatDate, formatNumber } from '../../lib/format.js';
import { useAddressFilters } from '../../composables/useAddressFilters.js';
import { useGroup } from '../../composables/useGroup.js';
import { usePaperDrafting } from '../../composables/usePaperDrafting.js';
import { useResource } from '../../composables/useResource.js';
import { useI18n } from '../../i18n/index.js';

const { t, locale } = useI18n();
const { id, group, may } = useGroup();
const { asked, set } = useAddressFilters(['page']);
const { dialog, draftEntry } = usePaperDrafting();
const word = (key, params) => t(`consolidation.entries.${key}`, params);
const number = (n) => formatNumber(n, { locale: locale.value });

const reads = computed(() => group.value.holds_all && may.value.see_figures);
const listed = useResource((signal) => api.papers(id.value, 'entries', asked.value, signal));
watch(asked, () => { if (reads.value) listed.load(); }, { immediate: true });
const entries = computed(() => listed.data.value.data);
const meta = computed(() => listed.data.value.meta);

const prepares = computed(() => may.value.prepare && !group.value.archived_at);
/** An entry is in the currency of the policy and on the accounts of the group, so both have to be there first. */
const waitsFor = computed(() => ['policy', 'chart'].filter((what) => !group.value.governs?.[what]).map((what) => ({ policy: 'policies', chart: 'charts' })[what]));

const columns = computed(() => [
    { key: 'number', label: word('number'), nowrap: true },
    { key: 'reason', label: word('what'), primary: true },
    { key: 'effective_from', label: word('on'), nowrap: true },
    { key: 'status', label: word('status') },
    { key: 'total', label: word('total'), numeric: true },
]);
const pageOf = (entry) => ({ name: 'consolidation.entry', params: { group: id.value, paper: entry.id } });
</script>

<template>
  <GroupPage :subtitle="word('subtitle')">
    <template #actions>
      <UiButton v-if="reads && prepares && waitsFor.length === 0" size="sm" variant="primary" :loading="dialog.opening.value === 'entries'" @click="draftEntry">{{ t('consolidation.drafting.new.entries') }}</UiButton>
    </template>

    <NothingYet v-if="!reads" :text="t(group.holds_all ? 'consolidation.noFigures' : 'consolidation.forWholeOnly')" />
    <template v-else>
      <NothingYet v-if="prepares && waitsFor.length > 0" :text="word('waits')">
        <router-link v-for="kind in waitsFor" :key="kind" :to="`/finance/consolidation/${id}/${kind}`" class="open">{{ t(`consolidation.tabs.${kind}`) }}</router-link>
      </NothingYet>
      <ResourceState :resource="listed" :rows="5">
        <template v-if="entries.length > 0">
          <div class="framed">
            <DataTable :columns="columns" :rows="entries">
              <template #cell-number="{ row }"><router-link :to="pageOf(row)" class="open">{{ isolateFigures(t('consolidation.paper.names.entries', { n: number(row.number) })) }}</router-link></template>
              <template #cell-reason="{ row }">
                <bdi>{{ row.reason }}</bdi>
                <span class="aside">{{ said(row.kind, locale) }}</span>
                <span v-if="row.reverses" class="aside">{{ isolateFigures(t('consolidation.paper.reverses', { n: number(row.reverses.number) })) }}</span>
                <span v-else-if="row.reversed_by" class="aside">{{ isolateFigures(t(row.reversed_by.status?.code === 'approved' ? 'consolidation.paper.reversedBy' : 'consolidation.paper.beingReversed', { n: number(row.reversed_by.number) })) }}</span>
              </template>
              <template #cell-effective_from="{ value }"><span class="figures">{{ formatDate(value, locale) }}</span></template>
              <template #cell-status="{ value }"><StatusChip :tone="STATUS_TONES[value.code]" :label="said(value, locale)" /></template>
              <template #cell-total="{ value }"><AmountCell :metric="value" /></template>
            </DataTable>
          </div>
          <TablePager v-if="meta.last_page > 1" :meta="meta" :per-page-options="[meta.per_page]" @page="set({ page: $event })" />
        </template>
        <NothingYet v-else-if="waitsFor.length === 0 || !prepares" :text="word('none')" />
      </ResourceState>
    </template>
    <LegalDialog :dialog="dialog" />
  </GroupPage>
</template>

<style scoped>
.open { font-weight: 600; color: var(--brand-ink); text-decoration: none; }
.open:hover { text-decoration: underline; }
.aside { display: block; font-size: 12.5px; font-weight: 400; color: var(--text-muted); }
@media (min-width: 641px) {
    .framed { overflow: hidden; background: var(--surface); border: 1px solid var(--border); border-radius: var(--radius-lg); }
}
</style>
