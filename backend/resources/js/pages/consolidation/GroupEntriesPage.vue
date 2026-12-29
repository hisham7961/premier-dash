<script setup>
/*
 * Entries that belong to the group and to no company's books: what was paid for a company taken out against its net worth, a profit on goods
 * still inside the group, and the like. They are kept here and never sent to Odoo, and count once somebody other than whoever wrote them has
 * approved them. The one that is read stands beside the list with both of its sides; what may be done with it is on its own page.
 */
import { computed, watch } from 'vue';
import AmountCell from '../../components/consolidation/AmountCell.vue';
import EntryPaper from '../../components/consolidation/EntryPaper.vue';
import GroupPage from '../../components/consolidation/GroupPage.vue';
import LegalDialog from '../../components/legal/LegalDialog.vue';
import ListAndReading from '../../components/layout/ListAndReading.vue';
import NothingYet from '../../components/legal/NothingYet.vue';
import ResourceState from '../../components/ResourceState.vue';
import StatusChip from '../../components/StatusChip.vue';
import TablePager from '../../components/TablePager.vue';
import Tile from '../../components/layout/Tile.vue';
import TileGrid from '../../components/layout/TileGrid.vue';
import UiButton from '../../components/UiButton.vue';
import PageComing from '../../components/layout/PageComing.vue';
import { isolateFigures } from '../../components/figureText.js';
import { consolidation as api } from '../../api/endpoints.js';
import { said, STATUS_TONES } from '../../lib/consolidation.js';
import { formatDate, formatFacts, formatNumber } from '../../lib/format.js';
import { useAddressFilters } from '../../composables/useAddressFilters.js';
import { useGroup } from '../../composables/useGroup.js';
import { usePaperDrafting } from '../../composables/usePaperDrafting.js';
import { useOpened } from '../../composables/useOpened.js';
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

const { open, reads: read, ...opened } = useOpened('open', (entry, signal) => api.paper(id.value, 'entries', entry, signal));
const nameOf = (entry) => t('consolidation.paper.names.entries', { n: number(entry.number) });
/** Whether an entry undoes another, or was undone. */
const undoes = (entry) => {
    if (entry.reverses) return t('consolidation.paper.reverses', { n: number(entry.reverses.number) });

    return entry.reversed_by ? t(entry.reversed_by.status?.code === 'approved' ? 'consolidation.paper.reversedBy' : 'consolidation.paper.beingReversed', { n: number(entry.reversed_by.number) }) : null;
};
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
      <ResourceState :resource="listed">
        <template #coming="{ state, closed, again }"><PageComing :state="state" :told="closed" form="whole" @retry="again" /></template>
        <template v-if="entries.length > 0">
          <ListAndReading v-model:chosen="open" :items="entries" :label="t('consolidation.tabs.entries')" :name-of="nameOf" @reading="read">
            <template #item="{ item }">
              <span class="row">
                <b class="row__name"><bdi>{{ item.reason }}</bdi></b>
                <b class="row__figure"><AmountCell :metric="item.total" /></b>
                <span class="row__says">{{ isolateFigures(formatFacts([nameOf(item), formatDate(item.effective_from, locale), undoes(item)], locale)) }}</span>
                <StatusChip v-if="item.status.code !== 'approved'" :tone="STATUS_TONES[item.status.code]" :label="said(item.status, locale)" />
              </span>
            </template>
            <template #reading="{ item }">
              <TileGrid>
                <Tile rank="lead" :wide="12" :title="nameOf(item)" :period="formatDate(item.effective_from, locale)" :to="pageOf(item)">
                  <p class="read__sum big"><AmountCell :metric="item.total" /></p>
                  <p class="read__reason"><bdi>{{ item.reason }}</bdi></p>
                  <template #foot><StatusChip :tone="STATUS_TONES[item.status.code]" :label="said(item.status, locale)" /> <span v-if="undoes(item)" class="read__undoes">{{ isolateFigures(undoes(item)) }}</span></template>
                </Tile>
                <div class="read">
                <ResourceState :resource="opened" :rows="5">
                  <EntryPaper v-if="String(opened.data.value?.data.id) === String(item.id)" :paper="opened.data.value.data" />
                </ResourceState>
                </div>
              </TileGrid>
            </template>
            <template v-if="meta.last_page > 1" #foot><TablePager :meta="meta" :per-page-options="[meta.per_page]" @page="set({ page: $event })" /></template>
          </ListAndReading>
        </template>
        <NothingYet v-else-if="waitsFor.length === 0 || !prepares" :text="word('none')" />
      </ResourceState>
    </template>
    <LegalDialog :dialog="dialog" />
  </GroupPage>
</template>

<style scoped>
.open { color: inherit; font-weight: var(--weight-word); text-underline-offset: 4px; }
.row { display: grid; grid-template-columns: minmax(0, 1fr) auto; align-items: baseline; gap: var(--space-1) var(--space-3); }
.row__name { font-size: var(--type-2); font-weight: var(--weight-name); line-height: var(--leading-head); overflow-wrap: anywhere; }
.row__figure { font-weight: var(--weight-figure); }
.row__says { font-size: var(--type-1); color: var(--text-3); }
.read { grid-column: 1 / -1; min-inline-size: 0; }
.read__sum { margin: 0; font-size: var(--type-6); font-weight: var(--weight-lead); line-height: var(--leading-tight); }
.read__reason { max-inline-size: 60ch; margin: var(--space-3) 0 0; font-size: var(--type-2); line-height: var(--leading-body); color: var(--text-2); }
.read__undoes { font-size: var(--type-1); color: var(--text-2); }
</style>
