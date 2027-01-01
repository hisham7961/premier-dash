<script setup>
/*
 * Research outside. What each of the last searches found leads, with the next one to begin on the signal and what it may take beside its button;
 * its form opens under them, and at once where nothing was looked for yet. Nothing leaves before its words were shown (`ResearchPlanned`). Then
 * what research can work with, every search by what it looked for behind a fold, and every word that ever left.
 */
import { computed, ref } from 'vue';
import CenterRegion from '../../../components/strategy/CenterRegion.vue';
import DotCount from '../../../components/layout/DotCount.vue';
import FilterBar from '../../../components/legal/FilterBar.vue';
import FoldedPart from '../../../components/legal/FoldedPart.vue';
import GapsNote from '../../../components/strategy/GapsNote.vue';
import Gripping from '../../../components/layout/Gripping.vue';
import ListNotes from '../../../components/legal/ListNotes.vue';
import NothingYet from '../../../components/legal/NothingYet.vue';
import OpenableLink from '../../../components/legal/OpenableLink.vue';
import ResearchAsk from '../../../components/strategy/look/ResearchAsk.vue';
import ResearchReport from '../../../components/strategy/board/ResearchReport.vue';
import ResourceState from '../../../components/ResourceState.vue';
import RunsByKind from '../../../components/strategy/look/RunsByKind.vue';
import RunColumns from '../../../components/strategy/look/RunColumns.vue';
import SearchesThatLeft from '../../../components/strategy/look/SearchesThatLeft.vue';
import StrategyPage from '../../../components/strategy/StrategyPage.vue';
import TablePager from '../../../components/TablePager.vue';
import Tile from '../../../components/layout/Tile.vue';
import UiButton from '../../../components/UiButton.vue';
import UiField from '../../../components/UiField.vue';
import UiSelect from '../../../components/UiSelect.vue';
import WaysOut from '../../../components/strategy/WaysOut.vue';
import { formatDate, formatDay, formatNumber } from '../../../lib/format.js';
import { isolateFigures } from '../../../components/figureText.js';
import { optionsFrom, RUN_TONES } from '../../../lib/strategy/look.js';
import { said } from '../../../lib/legalDuty.js';
import { useAuthStore } from '../../../stores/auth.js';
import { useI18n } from '../../../i18n/index.js';
import { useRouter } from 'vue-router';
import { useStrategyList } from '../../../composables/useStrategyList.js';
import { useStrategyResource } from '../../../composables/useStrategyView.js';
import { useUsualState } from '../../../composables/useUsualState.js';
import { useWhileUnderWay } from '../../../composables/useWhileUnderWay.js';

const router = useRouter();
const { t, tn, locale } = useI18n();
const auth = useAuthStore();
const word = (key, values) => t(`strategy.look.research.${key}`, values);
const count = (value) => formatNumber(value, { locale: locale.value });

const known = useStrategyResource((ask) => ask('/research'));
const mayAsk = computed(() => auth.can('strategy.manage_watchlists'));

const runs = useStrategyList((ask, params) => ask('/research/runs', { per_page: 10, ...params }), ['kind', 'state'], { under: 'runs' });
useWhileUnderWay(() => runs.rows.value.some(({ state }) => ['waiting', 'running'].includes(state.code)), () => runs.resource.load());
/** A search that did not end as it should is not left behind a fold. */
const isUneven = computed(() => runs.rows.value.some(({ state }) => state.code !== 'finished'));
/** Known only once the list has come: a form that opened before would fold again before the reader's eyes. */
const isFirst = computed(() => runs.resource.data.value !== null && runs.rows.value.length === 0 && !runs.isNarrowed.value);

/** The last searches, whatever the list under them is narrowed to. */
const lately = useStrategyResource((ask) => ask('/research/runs', { per_page: 20 }));
const drawn = computed(() => [...(lately.data.value?.data ?? [])].reverse().map((run) => ({
    id: run.id, to: `/strategy/research/runs/${run.id}`, kind: said(run.kind, locale.value), day: formatDay(run.asked_on, locale.value), finds: run.finds, count: count(run.finds), isOver: !['waiting', 'running', 'paused'].includes(run.state.code),
    state: run.state.code === 'finished' ? null : said(run.state, locale.value),
    says: [tn('strategy.look.finds.count', run.finds, { n: count(run.finds) }), run.state.code === 'finished' ? said(run.state, locale.value) : null].filter(Boolean).join('. '),
})));
/** What research can work with did not come: then nothing is counted of it, and the region under this says so as well. */
const hasFailed = computed(() => known.data.value === null && known.error.value !== null);
const isAsking = ref(false);
const isOpen = computed(() => isAsking.value);
const searching = computed(() => (known.data.value?.data.ways ?? []).filter(({ does }) => does === 'search'));
const working = computed(() => searching.value.filter((one) => one.state === 'ready' && !one.is_held).length);
/** The words of the profile it may use, by the part they stand in. */
const words = computed(() => {
    const some = new Map();
    for (const one of known.data.value?.data.public_words ?? []) some.set(one.section, [...(some.get(one.section) ?? []), locale.value === 'ar' ? one.ar ?? one.en : one.en ?? one.ar]);

    return [...some].map(([section, list]) => ({ section, name: t(`strategy.look.sections.${section}`), list }));
});

const any = computed(() => ({ value: '', label: t('strategy.look.any') }));
const kinds = computed(() => [any.value, ...optionsFrom(runs.meta.value?.kinds, locale.value)]);
const states = computed(() => [any.value, ...optionsFrom(runs.meta.value?.states, locale.value)]);
const rows = computed(() => runs.rows.value.map((run) => ({
    id: run.id, finds: tn('strategy.look.finds.count', run.finds, { n: count(run.finds) }), isNone: run.finds === 0, kind: said(run.kind, locale.value), day: formatDate(run.asked_on, locale.value), to: `/strategy/research/runs/${run.id}`,
    state: said(run.state, locale.value), tone: RUN_TONES[run.state.code],
    about: [
        [run.asked_by ? word('askedBy', { name: run.asked_by.name }) : word('askedByItself'), run.steps_over < run.steps ? word('steps', { over: count(run.steps_over), all: count(run.steps) }) : null].filter(Boolean).join('. '),
        said(run.reason, locale.value),
        run.is_exploratory ? t('strategy.look.exploratory') : null,
    ].filter(Boolean),
})));
const { isSaid, usual } = useUsualState(() => rows.value);
</script>

<template>
  <StrategyPage :title="t('strategy.look.pages.research')" :subtitle="word('subtitle')">
    <template #ways><OpenableLink class="way" to="/strategy/exclusions">{{ t('strategy.look.pages.exclusions') }}</OpenableLink></template>
    <template #actions><ResearchReport /></template>

    <!-- The first search is asked for from here; what it may use and by which ways stands under it. -->
    <NothingYet v-if="isFirst && !isAsking" leads shape="columns" :text="word('noRuns')" :means="mayAsk ? t('strategy.look.ask.subtitle') : word('mayNotAsk')"><UiButton v-if="mayAsk" :disabled="known.data.value === null" @click="isAsking = true">{{ t('strategy.look.ask.title') }}</UiButton></NothingYet>
    <Gripping v-else-if="!isFirst" form="step" :rows="[176, 150]" :wide="8">
      <template #lead="{ grips }"><Tile rank="lead" :title="word('lately')" :wide="12" :grips="grips" :loading="lately.data.value === null && lately.error.value === null"><RunColumns v-if="drawn.length > 0" :runs="drawn" :label="word('lately')" /><ResourceState v-else-if="lately.data.value === null" :resource="lately" :rows="2" /><p v-else class="calm">{{ word('noRuns') }}</p></Tile></template>
      <template #beside="{ grips }">
        <Tile v-if="mayAsk" :rank="hasFailed ? null : 'signal'" :title="word('newOne')" :wide="12" :grips="grips" :loading="known.data.value === null && known.error.value === null">
          <template v-if="known.data.value"><p class="ask__says">{{ t('strategy.look.ask.subtitle') }}</p><p class="ask__cost">{{ isolateFigures(word('usually', { searches: count(known.data.value.data.limits.usual.searches), pages: count(known.data.value.data.limits.usual.pages) })) }}</p>
          <div><UiButton variant="primary" :aria-expanded="isOpen" @click="isAsking = !isOpen">{{ isAsking ? word('close') : t('strategy.look.ask.title') }}</UiButton></div></template>
          <ResourceState v-else :resource="known" :rows="1" />
        </Tile>
        <Tile v-else :title="word('newOne')" :wide="12" :grips="grips"><p class="ask__cost">{{ word('mayNotAsk') }}</p></Tile>
      </template>
      <Tile v-if="!hasFailed" :title="word('waysTitle')" hue="sky" :wide="12" to="/strategy/sources" :loading="known.data.value === null && known.error.value === null"><p class="ways"><b class="num">{{ count(working) }}</b><span>{{ isolateFigures(word('waysOf', { all: count(searching.length) })) }}</span></p><DotCount :count="working" :of="searching.length" :lines="2" /></Tile>
    </Gripping>

    <ResearchAsk v-if="mayAsk && known.data.value" :open="isOpen" :known="known.data.value.data" @begun="(id) => router.push(`/strategy/research/runs/${id}`)" />

    <CenterRegion :title="word('ready')" :subtitle="word('readySubtitle')" :resource="known">
      <template #default="{ answer }">
        <p v-if="answer.data.is_exploratory" class="note">{{ t('strategy.look.exploratory') }}</p>
        <GapsNote v-if="answer.data.readiness.gaps.length > 0" :gaps="answer.data.readiness.gaps" />
        <h3 v-if="words.length > 0" class="words__title">{{ word('mayUse') }}</h3>
        <dl v-if="words.length > 0" class="words"><div v-for="one in words" :key="one.section"><dt>{{ one.name }}</dt><dd><bdi v-for="text in one.list" :key="text"><q>{{ text }}</q></bdi></dd></div></dl>
        <WaysOut counted :ways="answer.data.ways" />
      </template>
    </CenterRegion>

    <!-- The last searches are drawn over this, each with its day and its finds: who began each, its state and those before them are one press away. -->
    <FoldedPart v-if="!isFirst" :label="word('runs')" :says="word('runsSubtitle')" :open="runs.isNarrowed.value || isUneven || runs.resource.error.value !== null">
      <FilterBar v-if="rows.length > 0 || runs.isNarrowed.value" class="filters">
        <UiField :label="t('strategy.look.kind')" for-id="runs-kind"><UiSelect id="runs-kind" :options="kinds" :model-value="runs.filters.value.kind" @update:model-value="runs.set({ kind: $event })" /></UiField>
        <UiField :label="t('strategy.look.state')" for-id="runs-state"><UiSelect id="runs-state" :options="states" :model-value="runs.filters.value.state" @update:model-value="runs.set({ state: $event })" /></UiField>
      </FilterBar>
      <ResourceState :resource="runs.resource">
        <template v-if="rows.length > 0"><RunsByKind :runs="rows.map((row) => (isSaid(row) ? row : { ...row, state: null }))" /><ListNotes v-if="usual.length > 0" :notes="usual" /></template>
        <p v-else class="note">{{ runs.isNarrowed.value ? t('strategy.parts.region.narrowed') : word('noRuns') }}</p>
        <TablePager v-if="runs.meta.value?.last_page > 1" :meta="runs.meta.value" :per-page-options="[runs.meta.value.per_page]" @page="runs.set({ page: $event })" />
      </ResourceState>
    </FoldedPart>

    <!-- Words leave for a watchlist as well, before anybody asked for a search of their own. -->
    <SearchesThatLeft :only-some="isFirst" />
  </StrategyPage>
</template>

<style scoped>
.filters { margin-block-end: var(--space-3); }
.way { display: inline-flex; align-items: center; min-height: 40px; font-size: var(--type-1); font-weight: var(--weight-word); color: var(--text); }
.note { margin: 0 0 var(--space-2); max-width: 46rem; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-3); }
.calm { margin: auto 0; font-size: var(--type-4); font-weight: var(--weight-figure); line-height: var(--leading-head); }
.ask__says { margin: 0; font-size: var(--type-2); font-weight: var(--weight-name); line-height: var(--leading-body); }
.ask__cost { margin: var(--space-2) 0 var(--space-3); font-size: var(--type-1); line-height: var(--leading-body); }
.ways { display: flex; align-items: baseline; gap: var(--space-2); margin: auto 0 0; font-size: var(--type-2); }
.ways b { font-size: var(--type-5); font-weight: var(--weight-lead); line-height: var(--leading-tight); }
.words__title { margin: 0 0 var(--space-3); font-size: var(--type-2); font-weight: var(--weight-name); }
.words { columns: 14rem 4; column-gap: var(--space-5); margin: 0; }
.words div { break-inside: avoid; padding-block-end: var(--space-4); }
.words dt { font-size: var(--type-1); color: var(--text-3); }
.words dd { display: flex; flex-wrap: wrap; gap: 0 var(--space-3); margin: 0; font-size: var(--type-2); font-weight: var(--weight-word); line-height: var(--leading-read); }
</style>
