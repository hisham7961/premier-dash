<script setup>
/*
 * What is followed and how far it is really seen: on time, late, never yet, refused, waiting for money.
 * What is seen on time is said of all of it, so that a list with gaps is never read as a full view.
 */
import { computed } from 'vue';
import CenterRegion from '../../../components/strategy/CenterRegion.vue';
import DataTable from '../../../components/DataTable.vue';
import FactList from '../../../components/legal/FactList.vue';
import FilterBar from '../../../components/legal/FilterBar.vue';
import OpenableLink from '../../../components/legal/OpenableLink.vue';
import StatusChip from '../../../components/StatusChip.vue';
import StrategyPage from '../../../components/strategy/StrategyPage.vue';
import UiField from '../../../components/UiField.vue';
import UiSelect from '../../../components/UiSelect.vue';
import { formatNumber } from '../../../lib/format.js';
import { inLocale } from '../../../lib/bilingual.js';
import { paidOf, STANDS_TONES } from '../../../lib/strategy/look.js';
import { said } from '../../../lib/legalDuty.js';
import { useAddressFilters } from '../../../composables/useAddressFilters.js';
import { useI18n } from '../../../i18n/index.js';
import { useStrategyResource } from '../../../composables/useStrategyView.js';
import { useWatchedWords } from '../../../composables/useWatchedWords.js';

const { t, locale } = useI18n();
const words = useWatchedWords();
const word = (key, values) => t(`strategy.look.coverage.${key}`, values);
const count = (value) => formatNumber(value, { locale: locale.value });

const coverage = useStrategyResource((ask) => ask('/coverage'));
const { filters, set } = useAddressFilters(['stands']);
const all = computed(() => coverage.data.value?.data ?? null);
/** A suggestion is not followed yet, so it is no gap. */
const stands = computed(() => (all.value?.stands ?? []).filter(({ count: n }) => n > 0));
const followed = computed(() => stands.value.filter(({ code }) => code !== 'suggested').reduce((sum, one) => sum + one.count, 0));
const fresh = computed(() => stands.value.find(({ code }) => code === 'fresh')?.count ?? 0);
/** Nothing that is followed is no share of nothing: it is said, and no count stands for it. */
const lead = computed(() => word(followed.value === 0 ? 'noneFollowed' : 'lead', { fresh: count(fresh.value), all: count(followed.value) }));

const options = computed(() => [{ value: '', label: t('strategy.look.any') }, ...stands.value.map((one) => ({ value: one.code, label: t('strategy.look.run.each', { what: said(one, locale.value), n: count(one.count) }) }))]);
const columns = computed(() => [
    { key: 'name', label: word('what'), prose: true },
    { key: 'stands', label: word('stands') },
    { key: 'seen', label: word('seen') },
    { key: 'last', label: word('last'), prose: true },
    { key: 'next', label: word('next') },
]);
/** The last try with what became of it, or why there is none. */
function lastOf(item) {
    if (item.stands.code === 'suggested') return word('notTried');
    if (item.last.asked_at === null) return ['snoozed', 'paused'].includes(item.stands.code) ? words.trouble(item) : word('notTried');

    return word('lastIs', { when: words.at(item.last.asked_at), what: said(item.last.reason, locale.value) ?? said(item.last.came_to, locale.value) ?? '–' });
}
const rows = computed(() => (all.value?.items ?? []).filter((item) => filters.value.stands === '' || item.stands.code === filters.value.stands).map((item) => ({
    id: item.id, item, name: item.name, of: [said(item.kind, locale.value), inLocale(item.list, 'name', locale.value)].join('. '),
    seen: words.at(item.seen_at) ?? t('strategy.look.item.notSeen'),
    last: lastOf(item), next: item.next_at && Date.parse(item.next_at) <= Date.now() ? word('due') : words.at(item.next_at) ?? word('noNext'),
})));
const cost = computed(() => [
    { key: 'pages', label: word('pagesRead'), value: count(all.value.cost.pages), sentence: true },
    { key: 'renders', label: word('renders'), value: count(all.value.cost.renders), sentence: true },
    { key: 'searches', label: word('searches'), value: count(all.value.cost.searches), sentence: true },
    { key: 'paid', label: word('paid'), value: paidOf(all.value.cost.paid, locale.value) ?? t('strategy.look.run.nothing'), sentence: true },
    { key: 'expected', label: word('expected'), value: count(all.value.cost.pages_expected), sentence: true },
]);
</script>

<template>
  <StrategyPage :title="t('strategy.look.pages.coverage')" :subtitle="word('subtitle')">
    <template #actions>
      <OpenableLink class="way" to="/strategy/watchlists">{{ t('strategy.look.pages.watchlists') }}</OpenableLink>
      <OpenableLink class="way" to="/strategy/sources">{{ word('toSources') }}</OpenableLink>
    </template>
    <CenterRegion framed :title="word('title')" :resource="coverage" :is-empty="(answer) => answer.data.items.length === 0" :empty="word('none')">
      <div class="inside">
        <p class="lead">{{ lead }}</p>
        <ul class="stands"><li v-for="one in stands" :key="one.code"><StatusChip :tone="STANDS_TONES[one.code]" :label="said(one, locale)" /><span class="num">{{ count(one.count) }}</span></li></ul>
        <p class="note">{{ word('note') }}</p>
      </div>
    </CenterRegion>

    <CenterRegion v-if="all && all.items.length > 0" framed :title="word('each')" :subtitle="word('eachSubtitle')">
      <FilterBar class="filters"><UiField :label="word('stands')" for-id="coverage-stands"><UiSelect id="coverage-stands" :options="options" :model-value="filters.stands" @update:model-value="set({ stands: $event })" /></UiField></FilterBar>
      <DataTable :columns="columns" :rows="rows" :row-to="(row) => `/strategy/watched/${row.id}`" :most="25" :empty-text="t('strategy.parts.region.narrowed')">
        <template #cell-name="{ row }"><bdi>{{ row.name }}</bdi><small>{{ row.of }}</small></template>
        <template #cell-stands="{ row }"><StatusChip :tone="STANDS_TONES[row.item.stands.code]" :label="said(row.item.stands, locale)" /></template>
      </DataTable>
    </CenterRegion>
    <CenterRegion v-if="all && all.items.length > 0" :title="word('cost')" :subtitle="word('costSubtitle')"><FactList :facts="cost" /></CenterRegion>
  </StrategyPage>
</template>

<style scoped>
.way { display: inline-flex; align-items: center; min-height: 40px; font-size: var(--type-1); font-weight: 500; color: var(--brand-ink); }
.inside, .filters { padding: var(--space-4) var(--space-5); }
.filters { padding-block-end: var(--space-1); }
@media (max-width: 640px) { .inside, .filters { padding: 0; } .filters { margin-block-end: var(--space-3); } }
.lead { margin: 0; font-size: var(--type-4); font-weight: 500; line-height: var(--leading-body); color: var(--text); }
.stands { display: flex; flex-wrap: wrap; gap: var(--space-2) var(--space-4); margin: var(--space-2) 0; padding: 0; list-style: none; }
.stands li { display: flex; align-items: center; gap: var(--space-2); font-size: var(--type-2); font-weight: 500; color: var(--text); }
.note { margin: 0; max-width: 46rem; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-muted); }
small { display: block; font-size: var(--type-0); line-height: var(--leading-body); color: var(--text-muted); }
</style>
