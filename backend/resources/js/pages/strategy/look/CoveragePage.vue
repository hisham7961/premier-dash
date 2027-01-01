<script setup>
/*
 * How much of what is followed is really seen: the figure of all of it, so that a list with gaps is never read as a full view, and under it a
 * column of balls for each standing. A press on one leaves only what is in it, and that is the one filter here. What nobody can open stands on
 * the signal. Then each thing on the days up to now, and what nobody is to look at as names at the end, because no day is missed there.
 */
import { computed } from 'vue';
import CenterRegion from '../../../components/strategy/CenterRegion.vue';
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
import StandMark from '../../../components/marks/StandMark.vue';
import UiButton from '../../../components/UiButton.vue';
import UiIcon from '../../../components/UiIcon.vue';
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
/** What nobody is to look at now: a suggestion, and what rests. */
const RESTS = ['suggested', 'snoozed', 'paused', 'stopped'];
const picked = computed(() => stands.value.find(({ code }) => code === filters.value.stands) ?? null);
const columns = computed(() => stands.value.map((one) => ({ key: one.code, name: said(one, locale.value), count: one.count, says: word('pick', { what: said(one, locale.value) }) })).sort((one, other) => standOrder(one.key) - standOrder(other.key)));
const lanes = computed(() => (all.value?.items ?? []).filter((item) => filters.value.stands === '' || item.stands.code === filters.value.stands).sort((one, other) => standOrder(one.stands.code) - standOrder(other.stands.code)).map((item) => words.lane(item, { list: true, tries: true })));
const looked = computed(() => lanes.value.filter(({ stand }) => !RESTS.includes(stand)));
const resting = computed(() => lanes.value.filter(({ stand }) => RESTS.includes(stand)));
const refused = computed(() => (all.value?.items ?? []).filter(({ stands: { code } }) => ['cannot', 'held'].includes(code)).slice(0, 1).map((item) => ({ key: item.id, kind: said(item.stands, locale.value), title: item.name, note: isolateFigures(words.trouble(item) ?? words.seen(item)), to: `/strategy/watched/${item.id}` })));
const cost = computed(() => [
    { key: 'renders', label: word('renders'), value: count(all.value.cost.renders) },
    { key: 'searches', label: word('searches'), value: count(all.value.cost.searches) },
    { key: 'paid', label: word('paid'), value: paidOf(all.value.cost.paid, locale.value) ?? t('strategy.look.run.nothing') },
    { key: 'expected', label: word('expected'), value: count(all.value.cost.pages_expected) },
]);
</script>

<template>
  <StrategyPage :title="t('strategy.look.pages.coverage')" :subtitle="word('subtitle')">
    <template #ways>
      <OpenableLink class="way" to="/strategy/watchlists">{{ t('strategy.look.pages.watchlists') }}</OpenableLink>
      <OpenableLink class="way" to="/strategy/sources">{{ word('toSources') }}</OpenableLink>
    </template>
    <ResourceState :resource="coverage" :rows="6">
      <NothingYet v-if="all.items.length === 0" :text="word('none')" />
      <template v-else>
        <Gripping form="step" :rows="[150, 200]" :wide="8">
          <template #lead="{ grips }">
            <Tile rank="lead" :title="word('title')" :wide="12" :grips="grips">
              <p v-if="followed === 0" class="lead">{{ word('noneFollowed') }}</p>
              <p v-else class="lead"><b class="num">{{ count(fresh) }}</b> <span>{{ isolateFigures(word('leadSays', { all: count(followed) })) }}</span></p>
              <StandColumns :columns="columns" :label="word('stands')" :picked="filters.stands" @pick="set({ stands: $event })" />
              <template #foot><p class="note">{{ word('note') }}</p></template>
            </Tile>
          </template>
          <template #beside="{ grips }"><NeedsYou :title="word('stands')" :items="refused" :nothing="word('allSeen')" :grips="grips" /></template>
          <Tile :title="word('cost')" hue="sky" :wide="12">
            <p class="cost__lead"><b class="num">{{ count(all.cost.pages) }}</b><span>{{ word('pagesRead') }}</span></p>
            <p class="cost__since">{{ word('costSubtitle') }}</p>
            <dl class="cost"><div v-for="one in cost" :key="one.key"><dt>{{ one.label }}</dt><dd>{{ isolateFigures(one.value) }}</dd></div></dl>
          </Tile>
        </Gripping>

        <CenterRegion :title="word('each')" :subtitle="word('eachSubtitle')">
          <template v-if="picked" #actions><UiButton size="sm" :aria-label="t('app.takeOff', { what: said(picked, locale) })" @click="set({ stands: '' })">{{ said(picked, locale) }} <UiIcon name="close" :size="14" /></UiButton></template>
          <FirstFew v-if="looked.length > 0" v-slot="{ rows }" :rows="looked" :most="25"><SeenLanes class="each" :items="rows" :label="word('each')" :now="word('now')" /></FirstFew>
          <section v-if="resting.length > 0" class="resting" :class="{ 'resting--alone': looked.length === 0 }">
            <h3>{{ word('rests') }}</h3><p class="note">{{ word('restsNote') }}</p>
            <ul><li v-for="one in resting" :key="one.id"><StandMark :code="one.stand" /><span><OpenableLink :to="one.to"><bdi>{{ one.name }}</bdi></OpenableLink><small>{{ isolateFigures(one.says) }}</small></span></li></ul>
          </section>
          <NothingYet v-if="lanes.length === 0" :text="t('strategy.parts.region.narrowed')"><UiButton v-if="filters.stands !== '' && !picked" size="sm" @click="set({ stands: '' })">{{ t('strategy.parts.chart.showAll') }}</UiButton></NothingYet>
        </CenterRegion>
      </template>
    </ResourceState>
  </StrategyPage>
</template>

<style scoped>
.way { display: inline-flex; align-items: center; min-height: 40px; font-size: var(--type-1); font-weight: var(--weight-word); color: var(--text); }
.lead { display: flex; flex-wrap: wrap; align-items: baseline; gap: 0 var(--space-3); margin: 0 0 var(--space-4); font-size: var(--type-3); font-weight: var(--weight-word); line-height: var(--leading-head); }
.lead b { font-size: var(--type-7); font-weight: var(--weight-lead); line-height: var(--leading-tight); }
.each { --lane-name: 26rem; }
.resting { display: grid; gap: var(--space-1); margin-block-start: var(--space-5); padding-block-start: var(--space-4); border-block-start: 1px solid var(--line); }
.resting--alone { margin: 0; padding: 0; border: 0; }
.resting h3 { margin: 0; font-size: var(--type-2); font-weight: var(--weight-name); }
.resting ul { display: grid; grid-template-columns: repeat(auto-fill, minmax(min(100%, 19rem), 1fr)); gap: var(--space-4) var(--space-5); margin: var(--space-3) 0 0; padding: 0; list-style: none; }
.resting li { display: grid; grid-template-columns: 20px minmax(0, 1fr); gap: var(--space-3); font-size: var(--type-1); line-height: var(--leading-head); }
.resting a { font-size: var(--type-2); font-weight: var(--weight-word); color: var(--text); text-decoration: none; overflow-wrap: anywhere; }
.resting a:hover { text-decoration: underline; }
.resting small { display: block; font-size: var(--type-1); color: var(--text-3); }
.note { margin: 0; max-width: 46rem; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-3); }
.cost__lead { display: flex; align-items: baseline; gap: var(--space-2); margin: 0; font-size: var(--type-2); }
.cost__lead b { font-size: var(--type-5); font-weight: var(--weight-lead); line-height: var(--leading-tight); }
.cost__since { margin: var(--space-1) 0 var(--space-3); font-size: var(--type-1); line-height: var(--leading-head); }
.cost { display: grid; gap: var(--space-1); margin: 0; font-size: var(--type-1); }
.cost div { display: flex; justify-content: space-between; gap: var(--space-3); }
.cost dd { margin: 0; font-weight: var(--weight-figure); }
</style>
