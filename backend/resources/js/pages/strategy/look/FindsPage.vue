<script setup>
/*
 * What was found outside. How well each fits is worked out; whether it is one of ours to follow is a
 * person's answer. A weak lead is called one, and a fit that could not be worked out is no nought.
 */
import { computed } from 'vue';
import CenterRegion from '../../../components/strategy/CenterRegion.vue';
import FilterBar from '../../../components/legal/FilterBar.vue';
import OpenableLink from '../../../components/legal/OpenableLink.vue';
import RefusalNote from '../../../components/legal/RefusalNote.vue';
import RowList from '../../../components/legal/RowList.vue';
import SearchField from '../../../components/legal/SearchField.vue';
import SegmentedTabs from '../../../components/SegmentedTabs.vue';
import StrategyPage from '../../../components/strategy/StrategyPage.vue';
import TablePager from '../../../components/TablePager.vue';
import UiButton from '../../../components/UiButton.vue';
import UiField from '../../../components/UiField.vue';
import UiSelect from '../../../components/UiSelect.vue';
import { DECISION_TONES, optionsFrom } from '../../../lib/strategy/look.js';
import { formatDate, formatNumber } from '../../../lib/format.js';
import { inLocale } from '../../../lib/bilingual.js';
import { pointsOf, sentencesOf, shareOf } from '../../../lib/strategy/words.js';
import { said } from '../../../lib/legalDuty.js';
import { useAct } from '../../../composables/useAct.js';
import { useAuthStore } from '../../../stores/auth.js';
import { useI18n } from '../../../i18n/index.js';
import { useStrategyApi } from '../../../composables/useStrategyView.js';
import { useStrategyList } from '../../../composables/useStrategyList.js';
import { useUiStore } from '../../../stores/ui.js';

const { t, locale } = useI18n();
const auth = useAuthStore();
const center = useStrategyApi();
const { busy, refusals, run } = useAct();
const word = (key, values) => t(`strategy.look.finds.${key}`, values);
const count = (value) => formatNumber(value, { locale: locale.value });

const list = useStrategyList((ask, params) => ask('/finds', params), ['strength', 'kind', 'decision', 'closeness', 'search', 'run_id', 'sort']);
const { resource, meta, filters, set, isNarrowed, clear } = list;

const tabs = computed(() => {
    const each = (meta.value?.strengths ?? []).map((one) => ({ value: one.code, label: t('strategy.look.run.each', { what: said(one, locale.value), n: count(one.count) }) }));
    const all = (meta.value?.strengths ?? []).reduce((sum, one) => sum + one.count, 0);

    return [{ value: '', label: t('strategy.look.run.each', { what: word('all'), n: count(all) }) }, ...each];
});
const any = computed(() => ({ value: '', label: t('strategy.look.any') }));
const choices = (name) => [any.value, ...optionsFrom(meta.value?.[name], locale.value)];
const orders = computed(() => [{ value: '', label: word('newest') }, { value: 'relevance', label: word('best') }]);

const fits = (one) => (one.relevance === null
    ? word('noFit')
    : word('fit', { strength: said(one.strength, locale.value), value: pointsOf(one.relevance, locale.value), share: shareOf(one.coverage, locale.value) }));
/** Enough to know which one to open. The page of a find says all of it. */
const lines = (all, most) => sentencesOf(all, locale.value).slice(0, most).join(' ');
const rows = computed(() => list.rows.value.map((one) => ({
    key: one.id, name: inLocale(one, 'name', locale.value), to: `/strategy/finds/${one.id}`, state: said(one.decision, locale.value), tone: DECISION_TONES[one.decision.code],
    about: [
        [said(one.kind, locale.value), one.host, word('foundOn', { day: formatDate(one.found_on, locale.value) })].filter(Boolean).join('. '),
        fits(one),
        one.strength.code === 'weak' ? word('weak') : null,
        one.why.length > 0 ? word('for', { why: lines(one.why, 2) }) : null,
        one.against.length > 0 ? word('against', { why: lines(one.against, 1) }) : null,
        one.is_exploratory ? t('strategy.look.exploratory') : null,
    ],
})));

async function matchAgain() {
    if (await run(() => center.post('/finds/match-again', {}))) useUiStore().toast(word('matching'), 'success');
}
</script>

<template>
  <StrategyPage :title="t('strategy.look.pages.finds')" :subtitle="word('subtitle')">
    <template #actions>
      <OpenableLink class="way" to="/strategy/exclusions">{{ t('strategy.look.pages.exclusions') }}</OpenableLink>
      <UiButton v-if="auth.can('strategy.evaluate_sources')" :loading="busy" @click="matchAgain">{{ word('matchAgain') }}</UiButton>
    </template>
    <RefusalNote :reasons="refusals" />

    <CenterRegion :title="word('title')" :resource="resource">
      <div v-if="meta" class="tabs"><SegmentedTabs :options="tabs" :model-value="filters.strength" :aria-label="word('strength')" @update:model-value="set({ strength: $event })" /></div>
      <FilterBar :hidden="[filters.kind, filters.closeness, filters.sort].filter(Boolean).length">
        <SearchField id="finds-search" :label="word('search')" :model-value="filters.search" @update:model-value="set({ search: $event })" />
        <UiField :label="word('decision')" for-id="finds-decision"><UiSelect id="finds-decision" :options="choices('decisions')" :model-value="filters.decision" @update:model-value="set({ decision: $event })" /></UiField>
        <template #more>
          <UiField :label="t('strategy.look.kind')" for-id="finds-kind"><UiSelect id="finds-kind" :options="choices('kinds')" :model-value="filters.kind" @update:model-value="set({ kind: $event })" /></UiField>
          <UiField :label="word('closeness')" for-id="finds-closeness"><UiSelect id="finds-closeness" :options="choices('closeness')" :model-value="filters.closeness" @update:model-value="set({ closeness: $event })" /></UiField>
          <UiField :label="word('order')" for-id="finds-order"><UiSelect id="finds-order" :options="orders" :model-value="filters.sort" @update:model-value="set({ sort: $event })" /></UiField>
        </template>
      </FilterBar>
      <p v-if="filters.run_id" class="note">{{ word('ofOneRun') }} <UiButton size="sm" variant="ghost" @click="set({ run_id: null })">{{ word('ofAll') }}</UiButton></p>
      <RowList v-if="rows.length > 0" :rows="rows" />
      <div v-else class="nothing">
        <p class="note">{{ isNarrowed ? t('strategy.parts.region.narrowed') : word('none') }}</p>
        <UiButton v-if="isNarrowed" size="sm" @click="clear()">{{ word('ofAll') }}</UiButton>
        <OpenableLink v-else class="way" to="/strategy/research">{{ word('toResearch') }}</OpenableLink>
      </div>
      <TablePager v-if="meta && meta.last_page > 1" :meta="meta" @page="set({ page: $event })" @per-page="set({ per_page: $event })" />
    </CenterRegion>
  </StrategyPage>
</template>

<style scoped>
.way { display: inline-flex; align-items: center; min-height: 40px; font-size: var(--type-1); font-weight: 500; color: var(--brand-ink); }
.tabs { margin-block-end: var(--space-3); max-width: 100%; overflow-x: auto; }
.note { margin: 0; max-width: 46rem; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-muted); }
.nothing { display: flex; flex-wrap: wrap; align-items: center; gap: var(--space-2) var(--space-4); padding-block: var(--space-3); }
</style>
