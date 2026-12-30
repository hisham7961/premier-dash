<script setup>
/*
 * The structure of a group, its policy or its accounts: which version governs today and since when, the one being prepared beside it on the
 * signal, then what the one in force says in full, and every version there has been. A version is never changed once it is decided, so what a
 * report was worked out with can always be read again.
 */
import { computed, watch } from 'vue';
import ChartPaper from '../../components/consolidation/ChartPaper.vue';
import GroupPage from '../../components/consolidation/GroupPage.vue';
import LegalDialog from '../../components/legal/LegalDialog.vue';
import NothingYet from '../../components/legal/NothingYet.vue';
import PolicyFacts from '../../components/consolidation/PolicyFacts.vue';
import ResourceState from '../../components/ResourceState.vue';
import Sheet from '../../components/layout/Sheet.vue';
import SheetPart from '../../components/layout/SheetPart.vue';
import StatusChip from '../../components/StatusChip.vue';
import StructurePaper from '../../components/consolidation/StructurePaper.vue';
import TablePager from '../../components/TablePager.vue';
import Tile from '../../components/layout/Tile.vue';
import TileGrid from '../../components/layout/TileGrid.vue';
import DotCount from '../../components/layout/DotCount.vue';
import UiButton from '../../components/UiButton.vue';
import PageComing from '../../components/layout/PageComing.vue';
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

/** How many accounts of the companies stand nowhere in the chart in force, as the server counts them by company. */
const unplaced = computed(() => (props.kind === 'charts' ? (current.data.value?.data.companies ?? []).reduce((all, one) => all + (one.not_placed ?? 0), 0) : 0));

const listed = useResource((signal) => api.papers(id.value, props.kind, asked.value, signal));
watch(asked, () => { if (holdsAll.value) listed.load(); }, { immediate: true });
const meta = computed(() => listed.data.value.meta);

const pageOf = (paper) => ({ name: PAPER_PAGES[props.kind], params: { group: id.value, paper: paper.id } });
/** The one in force is told in full above: the list is for the others. */
const hasOthers = computed(() => { const data = listed.data.value; return !data || data.meta.total > 1 || data.data.some((paper) => paper.id !== governs.value?.id); });
const versions = computed(() => listed.data.value.data.map((paper) => ({
    key: paper.id, to: pageOf(paper), number: number(paper.number), isNow: paper.id === governs.value?.id,
    from: formatDate(paper.effective_from, locale.value), status: paper.status,
    prepared: t('consolidation.overview.writtenBy', { name: asWritten(paper.prepared_by), on: formatDate(paper.prepared_at, locale.value) }),
    decided: paper.decided_at ? t('consolidation.matches.decidedBy', { name: asWritten(paper.decided_by), on: formatDate(paper.decided_at, locale.value) }) : null,
})));
</script>

<template>
  <GroupPage :subtitle="word(`subtitle.${kind}`)">
    <template #actions>
      <UiButton v-if="drafts && unplaced === 0" size="sm" variant="primary" :loading="dialog.opening.value === kind" @click="draftVersion(kind)">{{ t(`consolidation.drafting.new.${kind}`) }}</UiButton>
    </template>

    <template v-if="holdsAll">
      <TileGrid>
        <Tile rank="lead" :wide="inHand || unplaced > 0 ? 8 : 12" :title="word('inForce')" :to="governs ? pageOf(governs) : null">
          <div v-if="governs" class="now">
            <span class="now__number big num"><span class="sr-only">{{ t('consolidation.overview.versionWord') }}</span>{{ number(governs.number) }}</span>
            <p><b>{{ t('consolidation.paper.names.' + kind, { n: number(governs.number) }) }}</b><span>{{ t('consolidation.overview.inForceSince', { from: formatDate(governs.effective_from, locale), name: asWritten(governs.decided_by) }) }}</span><span v-if="current.data.value">{{ t('consolidation.overview.writtenBy', { name: asWritten(current.data.value.data.prepared_by), on: formatDate(current.data.value.data.prepared_at, locale) }) }}</span></p>
          </div>
          <NothingYet v-else :text="t(`consolidation.overview.none.${kind}`)" />
        </Tile>
        <Tile v-if="inHand" rank="signal" :wide="4" :title="word('inHand')" :to="pageOf(inHand)">
          <p class="hand big">{{ said(inHand.status, locale) }}</p>
          <template #foot><p class="hand__by">{{ t(`consolidation.paper.names.${kind}`, { n: number(inHand.number) }) }}. {{ t('consolidation.overview.writtenBy', { name: asWritten(inHand.prepared_by), on: formatDate(inHand.prepared_at, locale) }) }}</p></template>
        </Tile>
        <!-- Accounts the chart in force has no place for stand on their own in every report: only a new version changes that, so it is begun from here. -->
        <Tile v-if="!inHand && unplaced > 0" rank="signal" :wide="4" :title="word('unplaced')">
          <p class="hand big num">{{ number(unplaced) }}</p>
          <DotCount :count="unplaced" :lines="2" />
          <template #foot>
            <p class="hand__by">{{ word('unplacedBody') }}</p>
            <UiButton v-if="drafts" size="sm" variant="primary" class="hand__act" :loading="dialog.opening.value === kind" @click="draftVersion(kind)">{{ t(`consolidation.drafting.new.${kind}`) }}</UiButton>
          </template>
        </Tile>
      </TileGrid>

      <ResourceState v-if="governs" :resource="current">
        <template #coming="{ state, closed, again }"><PageComing :state="state" :told="closed" form="whole" @retry="again" /></template>
        <StructurePaper v-if="kind === 'structures'" :paper="current.data.value.data" />
        <Sheet v-else-if="kind === 'policies'" :title="t('consolidation.paper.says')"><SheetPart><PolicyFacts :policy="current.data.value.data" /></SheetPart></Sheet>
        <ChartPaper v-else :paper="current.data.value.data" />
      </ResourceState>

      <Sheet v-if="hasOthers" :title="word('all')">
        <SheetPart>
          <ResourceState :resource="listed" :rows="3">
            <ul class="versions">
              <li v-for="one in versions" :key="one.key">
                <router-link :to="one.to">
                  <span class="versions__number num" :class="{ 'is-now': one.isNow }"><span class="sr-only">{{ t('consolidation.overview.versionWord') }}</span>{{ one.number }}</span>
                  <span class="versions__from"><small>{{ word('from') }}</small><b>{{ one.from }}</b></span>
                  <span class="versions__by"><span>{{ one.prepared }}</span><span v-if="one.decided">{{ one.decided }}</span></span>
                  <StatusChip v-if="one.status.code !== 'approved'" class="versions__state" :tone="STATUS_TONES[one.status.code]" :label="said(one.status, locale)" />
                </router-link>
              </li>
            </ul>
            <TablePager v-if="meta.last_page > 1" :meta="meta" :per-page-options="[meta.per_page]" @page="set({ page: $event })" />
          </ResourceState>
        </SheetPart>
      </Sheet>
    </template>
    <NothingYet v-else :text="t('consolidation.forWholeOnly')" />
    <LegalDialog :dialog="dialog" />
  </GroupPage>
</template>

<style scoped>
.hand__act { margin-block-start: var(--space-3); }
.now { display: flex; align-items: center; gap: var(--space-5); }
.now__number { flex: none; display: grid; place-items: center; min-inline-size: 132px; block-size: 132px; padding-inline: var(--space-4); border-radius: var(--corner-inner); background: var(--violet-fill); color: var(--violet-on); font-size: var(--type-7); font-weight: var(--weight-lead); }
.now p { display: grid; gap: var(--space-1); margin: 0; min-inline-size: 0; line-height: var(--leading-head); }
.now b { font-size: var(--type-4); font-weight: var(--weight-name); }
.now p span { font-size: var(--type-2); color: var(--text-2); }
.hand { margin: 0; font-size: var(--type-5); font-weight: var(--weight-lead); line-height: var(--leading-head); }
.hand__by { margin: 0; font-size: var(--type-1); line-height: var(--leading-body); }
/* A row stays within one span of the eye: its number, its day and its state do not stand a hand apart. */
.versions { max-inline-size: 52rem; margin: 0; padding: 0; list-style: none; }
.versions a { display: grid; grid-template-columns: 48px minmax(8rem, 1fr) minmax(0, 2fr) 9rem; align-items: center; gap: var(--space-2) var(--space-5); padding-block: var(--space-3); color: inherit; text-decoration: none; }
.versions a:hover b { text-decoration: underline; text-underline-offset: 4px; }
.versions__number { display: grid; place-items: center; block-size: 48px; border-radius: var(--corner-small); background: var(--ring-rest); font-size: var(--type-3); font-weight: var(--weight-lead); }
.versions__number.is-now { background: var(--violet-fill); color: var(--violet-on); }
.versions__from { display: grid; line-height: var(--leading-head); }
.versions__from b { font-size: var(--type-2); font-weight: var(--weight-name); }
.versions small, .versions__by { font-size: var(--type-1); color: var(--text-3); }
.versions__by { display: grid; line-height: var(--leading-body); }
@media (max-width: 640px) {
    .now { align-items: flex-start; gap: var(--space-4); }
    .now__number { min-inline-size: 84px; block-size: 84px; font-size: var(--type-6); }
    .now b { font-size: var(--type-3); }
    .versions a { grid-template-columns: 48px minmax(0, 1fr) auto; }
    .versions__by { grid-column: 2 / -1; }
    .versions__state { grid-area: 1 / 3; }
}
</style>
