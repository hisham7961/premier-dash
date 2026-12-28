<script setup>
/*
 * Research outside: what came of it, what to look for next and in which words, and every word that ever left.
 * The form is folded until somebody wants to look for something, and open where nothing was looked for yet.
 * Nothing leaves before its words were shown (`ResearchPlanned`).
 */
import { computed } from 'vue';
import { useRouter } from 'vue-router';
import CenterRegion from '../../../components/strategy/CenterRegion.vue';
import FilterBar from '../../../components/legal/FilterBar.vue';
import GapsNote from '../../../components/strategy/GapsNote.vue';
import OpenableLink from '../../../components/legal/OpenableLink.vue';
import ResearchAsk from '../../../components/strategy/look/ResearchAsk.vue';
import ResearchReport from '../../../components/strategy/board/ResearchReport.vue';
import RowList from '../../../components/legal/RowList.vue';
import SearchesThatLeft from '../../../components/strategy/look/SearchesThatLeft.vue';
import StrategyPage from '../../../components/strategy/StrategyPage.vue';
import TablePager from '../../../components/TablePager.vue';
import UiField from '../../../components/UiField.vue';
import UiSelect from '../../../components/UiSelect.vue';
import WaysOut from '../../../components/strategy/WaysOut.vue';
import { formatDate, formatNumber } from '../../../lib/format.js';
import { optionsFrom, RUN_TONES } from '../../../lib/strategy/look.js';
import { said } from '../../../lib/legalDuty.js';
import { useAuthStore } from '../../../stores/auth.js';
import { useI18n } from '../../../i18n/index.js';
import { useStrategyList } from '../../../composables/useStrategyList.js';
import { useStrategyResource } from '../../../composables/useStrategyView.js';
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
/** Known only once the list has come: a form that opened before would fold again before the reader's eyes. */
const isFirst = computed(() => runs.resource.data.value !== null && runs.rows.value.length === 0 && !runs.isNarrowed.value);

const any = computed(() => ({ value: '', label: t('strategy.look.any') }));
const kinds = computed(() => [any.value, ...optionsFrom(runs.meta.value?.kinds, locale.value)]);
const states = computed(() => [any.value, ...optionsFrom(runs.meta.value?.states, locale.value)]);
const rows = computed(() => runs.rows.value.map((run) => ({
    key: run.id, name: word('one', { kind: said(run.kind, locale.value), day: formatDate(run.asked_on, locale.value) }), to: `/strategy/research/runs/${run.id}`,
    state: said(run.state, locale.value), tone: RUN_TONES[run.state.code],
    about: [
        [run.asked_by ? word('askedBy', { name: run.asked_by.name }) : word('askedByItself'), tn('strategy.look.finds.count', run.finds, { n: count(run.finds) }), run.steps_over < run.steps ? word('steps', { over: count(run.steps_over), all: count(run.steps) }) : null].filter(Boolean).join('. '),
        said(run.reason, locale.value),
        run.is_exploratory ? t('strategy.look.exploratory') : null,
    ],
})));
</script>

<template>
  <StrategyPage :title="t('strategy.look.pages.research')" :subtitle="word('subtitle')">
    <template #actions>
      <OpenableLink class="way" to="/strategy/exclusions">{{ t('strategy.look.pages.exclusions') }}</OpenableLink>
      <ResearchReport />
    </template>

    <ResearchAsk v-if="mayAsk && known.data.value" :open="isFirst" :known="known.data.value.data" @begun="(id) => router.push(`/strategy/research/runs/${id}`)" />

    <CenterRegion :title="word('runs')" :subtitle="word('runsSubtitle')" :resource="runs.resource">
      <FilterBar v-if="rows.length > 0 || runs.isNarrowed.value" class="filters">
        <UiField :label="t('strategy.look.kind')" for-id="runs-kind"><UiSelect id="runs-kind" :options="kinds" :model-value="runs.filters.value.kind" @update:model-value="runs.set({ kind: $event })" /></UiField>
        <UiField :label="t('strategy.look.state')" for-id="runs-state"><UiSelect id="runs-state" :options="states" :model-value="runs.filters.value.state" @update:model-value="runs.set({ state: $event })" /></UiField>
      </FilterBar>
      <RowList v-if="rows.length > 0" :rows="rows" />
      <p v-else class="note">{{ runs.isNarrowed.value ? t('strategy.parts.region.narrowed') : word('noRuns') }}</p>
      <TablePager v-if="runs.meta.value?.last_page > 1" :meta="runs.meta.value" :per-page-options="[runs.meta.value.per_page]" @page="runs.set({ page: $event })" />
    </CenterRegion>

    <CenterRegion :title="word('ready')" :subtitle="word('readySubtitle')" :resource="known">
      <template #default="{ answer }">
        <p v-if="answer.data.is_exploratory" class="note">{{ t('strategy.look.exploratory') }}</p>
        <GapsNote v-if="answer.data.readiness.gaps.length > 0" :gaps="answer.data.readiness.gaps" />
        <WaysOut :ways="answer.data.ways" />
        <p v-if="!mayAsk" class="note">{{ word('mayNotAsk') }}</p>
      </template>
    </CenterRegion>

    <SearchesThatLeft />
  </StrategyPage>
</template>

<style scoped>
.filters { margin-block-end: var(--space-3); }
.way { display: inline-flex; align-items: center; min-height: 40px; font-size: var(--type-1); font-weight: 500; color: var(--brand-ink); }
.note { margin: 0 0 var(--space-2); max-width: 46rem; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-muted); }
</style>
