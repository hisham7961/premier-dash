<script setup>
/*
 * What is followed and how far it is really seen: a column for on time, late, never yet, refused and waiting, which can be pressed to see only
 * what is in it. What is seen on time is said of all of it, so that a list with gaps is never read as a full view. What nobody can open stands
 * on the signal. Then each thing up to today: when it was seen, and since when it should have been.
 */
import { computed } from 'vue';
import CenterRegion from '../../../components/strategy/CenterRegion.vue';
import FilterBar from '../../../components/legal/FilterBar.vue';
import FirstFew from '../../../components/FirstFew.vue';
import Gripping from '../../../components/layout/Gripping.vue';
import NeedsYou from '../../../components/layout/NeedsYou.vue';
import NothingYet from '../../../components/legal/NothingYet.vue';
import OpenableLink from '../../../components/legal/OpenableLink.vue';
import ResourceState from '../../../components/ResourceState.vue';
import SeenLanes from '../../../components/strategy/look/SeenLanes.vue';
import StandColumns from '../../../components/strategy/look/StandColumns.vue';
import StrategyPage from '../../../components/strategy/StrategyPage.vue';
import Tile from '../../../components/layout/Tile.vue';
import UiField from '../../../components/UiField.vue';
import UiSelect from '../../../components/UiSelect.vue';
import { formatNumber } from '../../../lib/format.js';
import { isolateFigures } from '../../../components/figureText.js';
import { paidOf, standOrder } from '../../../lib/strategy/look.js';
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
const columns = computed(() => stands.value.map((one) => ({ key: one.code, name: said(one, locale.value), count: one.count, says: word('pick', { what: said(one, locale.value) }) })).sort((one, other) => standOrder(one.key) - standOrder(other.key)));
const lanes = computed(() => (all.value?.items ?? []).filter((item) => filters.value.stands === '' || item.stands.code === filters.value.stands).sort((one, other) => standOrder(one.stands.code) - standOrder(other.stands.code)).map((item) => words.lane(item, { list: true, tries: true })));
const refused = computed(() => lanes.value.map(({ item }) => item).filter(({ stands: { code } }) => ['cannot', 'held'].includes(code)).slice(0, 1).map((item) => ({ key: item.id, kind: said(item.stands, locale.value), title: item.name, note: isolateFigures(words.trouble(item) ?? words.seen(item)), to: `/strategy/watched/${item.id}` })));
const cost = computed(() => [
    { key: 'renders', label: word('renders'), value: count(all.value.cost.renders) },
    { key: 'searches', label: word('searches'), value: count(all.value.cost.searches) },
    { key: 'paid', label: word('paid'), value: paidOf(all.value.cost.paid, locale.value) ?? t('strategy.look.run.nothing') },
    { key: 'expected', label: word('expected'), value: count(all.value.cost.pages_expected) },
]);
</script>

<template>
  <StrategyPage :title="t('strategy.look.pages.coverage')" :subtitle="word('subtitle')">
    <template #actions>
      <OpenableLink class="way" to="/strategy/watchlists">{{ t('strategy.look.pages.watchlists') }}</OpenableLink>
      <OpenableLink class="way" to="/strategy/sources">{{ word('toSources') }}</OpenableLink>
    </template>
    <ResourceState :resource="coverage" :rows="6">
      <NothingYet v-if="all.items.length === 0" :text="word('none')" />
      <template v-else>
        <Gripping form="step" :rows="[190, 176]" :wide="8">
          <template #lead="{ grips }">
            <Tile rank="lead" :title="word('title')" :wide="12" :grips="grips">
              <p class="lead">{{ isolateFigures(lead) }}</p>
              <StandColumns :columns="columns" :label="word('stands')" :picked="filters.stands" @pick="set({ stands: $event })" />
              <template #foot><p class="note">{{ word('note') }}</p></template>
            </Tile>
          </template>
          <template #beside="{ grips }"><NeedsYou :title="word('stands')" :items="refused" :nothing="word('allSeen')" :grips="grips" /></template>
          <Tile :title="word('cost')" :period="word('costSubtitle')" hue="sky" :wide="12">
            <p class="cost__lead"><b class="num">{{ count(all.cost.pages) }}</b><span>{{ word('pagesRead') }}</span></p>
            <dl class="cost"><div v-for="one in cost" :key="one.key"><dt>{{ one.label }}</dt><dd>{{ isolateFigures(one.value) }}</dd></div></dl>
          </Tile>
        </Gripping>

        <CenterRegion :title="word('each')" :subtitle="word('eachSubtitle')">
          <FilterBar class="filters"><UiField :label="word('stands')" for-id="coverage-stands"><UiSelect id="coverage-stands" :options="options" :model-value="filters.stands" @update:model-value="set({ stands: $event })" /></UiField></FilterBar>
          <FirstFew v-if="lanes.length > 0" v-slot="{ rows }" :rows="lanes" :most="25"><SeenLanes :items="rows" :label="word('each')" /></FirstFew>
          <NothingYet v-else :text="t('strategy.parts.region.narrowed')" />
        </CenterRegion>
      </template>
    </ResourceState>
  </StrategyPage>
</template>

<style scoped>
.way { display: inline-flex; align-items: center; min-height: 40px; font-size: var(--type-1); font-weight: var(--weight-word); color: var(--text); }
.filters { margin-block-end: var(--space-4); }
.lead { margin: 0; max-inline-size: 30rem; font-size: var(--type-4); font-weight: var(--weight-figure); line-height: var(--leading-head); }
.note { margin: 0; max-width: 46rem; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-3); }
.cost__lead { display: flex; align-items: baseline; gap: var(--space-2); margin: 0 0 var(--space-3); font-size: var(--type-2); }
.cost__lead b { font-size: var(--type-5); font-weight: var(--weight-lead); line-height: var(--leading-tight); }
.cost { display: grid; gap: var(--space-1); margin: 0; font-size: var(--type-1); }
.cost div { display: flex; justify-content: space-between; gap: var(--space-3); }
.cost dd { margin: 0; font-weight: var(--weight-figure); }
</style>
