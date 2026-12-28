<script setup>
/* Who competes with the company, how close each is to it, and what weighed a lot at them lately. Whom the research suggested is no competitor before a person says so. */
import { computed } from 'vue';
import { useRouter } from 'vue-router';
import CenterRegion from '../../../components/strategy/CenterRegion.vue';
import DataTable from '../../../components/DataTable.vue';
import FilterBar from '../../../components/legal/FilterBar.vue';
import FoldedPart from '../../../components/legal/FoldedPart.vue';
import GapsNote from '../../../components/strategy/GapsNote.vue';
import LegalDialog from '../../../components/legal/LegalDialog.vue';
import NothingHere from '../../../components/strategy/NothingHere.vue';
import OpenableLink from '../../../components/legal/OpenableLink.vue';
import RowList from '../../../components/legal/RowList.vue';
import SearchField from '../../../components/legal/SearchField.vue';
import SegmentedTabs from '../../../components/SegmentedTabs.vue';
import StatusChip from '../../../components/StatusChip.vue';
import StrategyPage from '../../../components/strategy/StrategyPage.vue';
import TablePager from '../../../components/TablePager.vue';
import UiButton from '../../../components/UiButton.vue';
import UiField from '../../../components/UiField.vue';
import UiSelect from '../../../components/UiSelect.vue';
import { countryName } from '../../../lib/countries.js';
import { formatDate, formatList, formatNumber } from '../../../lib/format.js';
import { inLocale } from '../../../lib/bilingual.js';
import { isolateFigures } from '../../../components/figureText.js';
import { inTheWayOfThePage, labelOf, PARTY_TONES } from '../../../lib/strategy/rivals.js';
import { pointsOf, sentenceOf, shareOf } from '../../../lib/strategy/words.js';
import { useAuthStore } from '../../../stores/auth.js';
import { useDialog } from '../../../composables/useDialog.js';
import { useI18n } from '../../../i18n/index.js';
import { useRivalForms } from '../../../composables/useRivalForms.js';
import { useStrategyApi, useStrategyResource } from '../../../composables/useStrategyView.js';
import { useStrategyList } from '../../../composables/useStrategyList.js';

const { t, locale } = useI18n();
const auth = useAuthStore();
const center = useStrategyApi();
const router = useRouter();
const { choices, fields } = useRivalForms();
const word = (key, values) => t(`strategy.rivals.directory.${key}`, values);
const count = (value) => formatNumber(value, { locale: locale.value });

const list = useStrategyList((ask, params) => ask('/rivals', params), ['state', 'kind', 'words'], { opens: { state: 'all' } });
const { resource, meta, filters, set } = list;
/** What weighed most at them, the newest first: the page answers with this before it lists anybody. */
const news = useStrategyResource((ask) => ask('/rival-changes', { weight: 'material', per_page: 3 }));
const lately = computed(() => (news.data.value?.data ?? []).slice(0, 3).map((one) => ({ key: one.id, name: inTheWayOfThePage(isolateFigures(sentenceOf(one.said, locale.value)), locale.value), to: `/strategy/changes?change=${one.id}`, about: [t('strategy.rivals.changes.seenOn', { day: formatDate(one.seen_on, locale.value) })] })));
const dialog = useDialog((answer) => { if (answer?.data) router.push(`/strategy/competitors/${answer.data.id}`); });
const name = () => dialog.ask(() => ({ title: word('name'), body: word('nameNote'), size: 'lg', action: word('name'), said: word('named'), fields: fields.rival.value, send: (body) => center.post('/rivals', body) }));
const mayName = computed(() => auth.can('strategy.manage_watchlists'));

const tabs = computed(() => [{ value: '', label: word('live') }, ...choices('states', ['suggested', 'confirmed', 'excluded', 'rejected']).slice(1), { value: 'all', label: t('strategy.parts.region.everything') }]);
const columns = computed(() => [['name', { primary: true }], ['fit', { numeric: true, sentence: true }], ['markets'], ['items', { numeric: true }], ['changes', { numeric: true, sentence: true }], ['read', { nowrap: true }]].map(([key, more]) => ({ key, label: word(`columns.${key}`), ...more })));
const rows = computed(() => list.rows.value.map((one) => ({
    id: one.id, one, name: inLocale(one, 'name', locale.value), kind: labelOf(one.kind, locale.value),
    fit: one.fit?.value ? isolateFigures(word('fit', { value: pointsOf(one.fit.value, locale.value), share: shareOf(one.fit.coverage, locale.value) })) : word('noFit'),
    // One engine works out both. A kind that somebody said is no answer of it.
    before: sentenceOf(one.fit?.out_of_date ?? (one.kind.is_said_by_a_person ? null : one.kind.out_of_date), locale.value),
    markets: one.markets?.length ? formatList(one.markets.slice(0, 3).map((code) => countryName(code, locale.value)), locale.value) : t('strategy.parts.notKnown'),
    items: count(one.items), changes: one.material_changes > 0 ? count(one.material_changes) : word('noChange'),
    read: one.last_read_at ? formatDate(one.last_read_at, locale.value) : word(one.pages > 0 ? 'neverRead' : 'noPage'),
})));
</script>

<template>
  <StrategyPage :title="t('strategy.rivals.pages.competitors')" :subtitle="word('subtitle')">
    <template #actions>
      <OpenableLink class="way" to="/strategy/comparisons">{{ t('strategy.rivals.pages.comparisons') }}</OpenableLink>
      <OpenableLink class="way" to="/strategy/changes">{{ t('strategy.rivals.pages.changes') }}</OpenableLink>
      <UiButton v-if="mayName" variant="primary" @click="name">{{ word('name') }}</UiButton>
    </template>

    <CenterRegion :title="word('news')" :resource="news" :rows="3" :is-empty="(answer) => answer.data.length === 0" :empty="word('noNews')"><RowList :rows="lately" /></CenterRegion>

    <CenterRegion :title="word('title')" :resource="resource" :rows="6" :withheld="(answer) => answer.meta.withheld">
      <div class="tabs"><SegmentedTabs :options="tabs" :model-value="filters.state" :aria-label="word('state')" @update:model-value="set({ state: $event })" /></div>
      <FilterBar class="narrow">
        <SearchField id="rivals-search" :label="word('search')" :model-value="filters.words" @update:model-value="set({ words: $event })" />
        <UiField :label="word('columns.kind')" for-id="rivals-kind"><UiSelect id="rivals-kind" :options="choices('kinds', ['direct', 'indirect', 'aspirational', 'open'])" :model-value="filters.kind" @update:model-value="set({ kind: $event })" /></UiField>
      </FilterBar>
      <DataTable v-if="rows.length > 0" :columns="columns" :rows="rows" :row-to="(row) => `/strategy/competitors/${row.id}`">
        <template #cell-name="{ row }">
          <OpenableLink class="name" :to="`/strategy/competitors/${row.id}`"><bdi>{{ row.name }}</bdi></OpenableLink>
          <span class="line">{{ row.kind }}</span>
          <span v-if="row.one.domain" class="line" dir="ltr">{{ row.one.domain }}</span>
          <span v-if="row.one.our_company" class="line">{{ t('strategy.rivals.standing.ourCompany', { name: inLocale(row.one.our_company, 'name', locale) }) }}</span>
          <StatusChip v-if="row.one.state.value !== 'confirmed'" :tone="PARTY_TONES[row.one.state.value]" :label="labelOf(row.one.state, locale)" />
        </template>
        <template #cell-fit="{ row }"><div>{{ row.fit }}<span v-if="row.before" class="line">{{ row.before }}</span></div></template>
        <template #cell-read="{ row }"><div>{{ row.read }}<span v-if="row.one.pages_not_read > 0" class="line">{{ word('notRead', { n: count(row.one.pages_not_read), of: count(row.one.pages) }) }}</span></div></template>
      </DataTable>
      <NothingHere v-else :list="list" :none="word('none')" :opens-with="word('live')"><UiButton v-if="mayName" size="sm" @click="name">{{ word('name') }}</UiButton></NothingHere>
      <TablePager v-if="meta && meta.last_page > 1" :meta="meta" @page="set({ page: $event })" @per-page="set({ per_page: $event })" />
      <FoldedPart v-if="meta?.readiness.gaps.length > 0" class="gaps" :label="word('gaps', { n: count(meta.readiness.gaps.length) })"><p class="note">{{ word('gapsNote') }}</p><GapsNote :gaps="meta.readiness.gaps" /><OpenableLink class="way" to="/strategy/knowledge">{{ word('toProfile') }}</OpenableLink></FoldedPart>
    </CenterRegion>
    <LegalDialog :dialog="dialog" />
  </StrategyPage>
</template>

<style scoped>
.narrow { margin-block-end: var(--space-3); }
.way { display: inline-flex; align-items: center; min-height: 40px; font-size: var(--type-1); font-weight: 500; color: var(--brand-ink); }
.tabs { margin-block-end: var(--space-3); max-width: 100%; overflow-x: auto; }
.name { font-weight: 500; color: var(--brand-ink); text-decoration: none; overflow-wrap: anywhere; }
.line { display: block; width: fit-content; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-muted); }
.note { margin: 0 0 var(--space-2); max-width: 46rem; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-muted); }
.gaps { margin-block-start: var(--space-3); }
</style>
