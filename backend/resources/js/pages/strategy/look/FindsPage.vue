<script setup>
/*
 * What was found outside. Everything stands on one scale of how well it fits, with the best that waits for an answer on the signal. Then all of it
 * by name under what its fit comes to. How well each fits is worked out; whether it is one of ours to follow is a person's answer. A weak lead is
 * called one, and a fit that could not be worked out is no nought.
 */
import { computed } from 'vue';
import CenterRegion from '../../../components/strategy/CenterRegion.vue';
import DotCount from '../../../components/layout/DotCount.vue';
import FilterBar from '../../../components/legal/FilterBar.vue';
import FitField from '../../../components/strategy/look/FitField.vue';
import FoundPlaces from '../../../components/strategy/look/FoundPlaces.vue';
import Gripping from '../../../components/layout/Gripping.vue';
import NeedsYou from '../../../components/layout/NeedsYou.vue';
import NothingYet from '../../../components/legal/NothingYet.vue';
import OpenableLink from '../../../components/legal/OpenableLink.vue';
import ResourceState from '../../../components/ResourceState.vue';
import RefusalNote from '../../../components/legal/RefusalNote.vue';
import SearchField from '../../../components/legal/SearchField.vue';
import SegmentedTabs from '../../../components/SegmentedTabs.vue';
import StrategyPage from '../../../components/strategy/StrategyPage.vue';
import TablePager from '../../../components/TablePager.vue';
import Tile from '../../../components/layout/Tile.vue';
import UiButton from '../../../components/UiButton.vue';
import UiField from '../../../components/UiField.vue';
import UiSelect from '../../../components/UiSelect.vue';
import { optionsFrom } from '../../../lib/strategy/look.js';
import { formatDate, formatFacts, formatNumber } from '../../../lib/format.js';
import { inLocale } from '../../../lib/bilingual.js';
import { isolateFigures } from '../../../components/figureText.js';
import { pointsOf, sentencesOf, shareOf } from '../../../lib/strategy/words.js';
import { said } from '../../../lib/legalDuty.js';
import { useAct } from '../../../composables/useAct.js';
import { useAuthStore } from '../../../stores/auth.js';
import { useI18n } from '../../../i18n/index.js';
import { useStrategyApi, useStrategyResource } from '../../../composables/useStrategyView.js';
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

/** Everything there is, whatever the list under it is narrowed to; of one research where the page was opened for that. */
const lately = useStrategyResource((ask) => ask('/finds', { per_page: 100, ...(filters.value.run_id ? { run_id: filters.value.run_id } : {}) }), { also: () => filters.value.run_id });
const all = computed(() => lately.data.value?.data ?? []);
/** A page of a hundred is what is drawn: where there are more, what is counted here is of the latest alone and says so. */
const inAll = computed(() => Math.max(all.value.length, lately.data.value?.meta?.total ?? 0));
const isPart = computed(() => inAll.value > all.value.length);
const nameOf = (one) => inLocale(one, 'name', locale.value);
const ANSWERS = { confirmed: 'yes', suggested: 'waits' };
const answerOf = ({ decision }) => ANSWERS[decision.code] ?? 'no';
const field = computed(() => all.value.map((one) => ({
    id: one.id, to: `/strategy/finds/${one.id}`, answer: answerOf(one), fit: one.relevance === null ? null : Number(one.relevance),
    name: [nameOf(one), one.relevance === null ? word('noFit') : `${pointsOf(one.relevance, locale.value)} ${word('outOf')}`, said(one.decision, locale.value)].join('. '),
})));
const legend = computed(() => ['yes', 'waits', 'no'].filter((key) => all.value.some((one) => answerOf(one) === key)).map((key) => ({ key, name: word(`answers.${key}`) })));
/** The one that fits best of those nobody has answered. */
const waiting = computed(() => all.value.filter((one) => answerOf(one) === 'waits').sort((some, other) => Number(other.relevance ?? -1) - Number(some.relevance ?? -1)));
const first = computed(() => waiting.value.slice(0, 1).map((one) => ({ key: one.id, kind: said(one.decision, locale.value), title: nameOf(one), to: `/strategy/finds/${one.id}`, note: isolateFigures([formatFacts([said(one.kind, locale.value), one.host], locale.value), ...sentencesOf(one.why, locale.value).slice(0, 2)].map((line) => line.replace(/\.$/, '')).join('. ')) })));
const yes = computed(() => all.value.filter((one) => answerOf(one) === 'yes').length);
const isWaiting = computed(() => lately.data.value === null && lately.error.value === null);
/** Nothing was ever found: there is nothing to choose among. */
const isBare = computed(() => lately.data.value !== null && all.value.length === 0 && !isNarrowed.value);

/** Enough to know which one to open. The page of a find says all of it. */
const lines = (some, most) => [...new Set(some.flatMap((one) => sentencesOf(one, locale.value).slice(0, most)))].join(' ');
const findOf = (one, name) => ({
    id: one.id, to: `/strategy/finds/${one.id}`, as: said(one.kind, locale.value), state: said(one.decision, locale.value), answer: answerOf(one),
    about: formatFacts([nameOf(one) === name ? null : nameOf(one), formatDate(one.found_on, locale.value), one.relevance === null ? null : word('known', { share: shareOf(one.coverage, locale.value) })].filter(Boolean), locale.value),
});
/** A place is met once, however often it was found: its fit and its reasons are the same each time, and what differs is as what it was found. */
function placesOf(some, inAll) {
    const held = new Map();
    some.forEach((one) => { const key = [one.host ?? nameOf(one), one.relevance].join('|'); held.set(key, [...(held.get(key) ?? []), one]); });

    return [...held].map(([key, finds]) => {
        const speaks = lines(finds.map(({ why }) => why), 2);
        const against = inAll === null ? lines(finds.map((one) => one.against), 1) : null;

        return {
            key, name: nameOf(finds[0]), host: formatFacts([...new Set(finds.map(nameOf))].slice(1).concat(finds[0].host ?? []), locale.value), fit: finds[0].relevance === null ? null : pointsOf(finds[0].relevance, locale.value), isGuess: finds.some((one) => one.is_exploratory),
            for: speaks ? word('for', { why: speaks }) : null, against: against ? word('against', { why: against }) : null, finds: finds.map((one) => findOf(one, nameOf(finds[0]))),
        };
    });
}
const HUES = { strong: 'teal', weak: 'amber', set_aside: 'graphite' };
/** What speaks first against every find of a group, where it holds several places: said once at its head. */
function againstAll(some) {
    const each = some.map((one) => lines([one.against], 1));
    return new Set(some.map(nameOf)).size > 1 && each[0] !== '' && each.every((one) => one === each[0]) ? each[0] : null;
}
const strengths = computed(() => (meta.value?.strengths ?? []).map((one) => {
    const some = list.rows.value.filter(({ strength }) => strength.code === one.code);
    const inAll = againstAll(some);

    return { key: one.code, name: said(one, locale.value), means: [one.code === 'weak' ? word('weak') : null, inAll ? word('against', { why: inAll }) : null].filter(Boolean).join(' '), hue: HUES[one.code] ?? 'sky', open: one.code !== 'strong', places: placesOf(some, inAll) };
}).filter(({ places }) => places.length > 0));

async function matchAgain() {
    if (await run(() => center.post('/finds/match-again', {}))) useUiStore().toast(word('matching'), 'success');
}
</script>

<template>
  <StrategyPage :title="t('strategy.look.pages.finds')" :subtitle="word('subtitle')">
    <template #ways>
      <OpenableLink class="way" to="/strategy/exclusions">{{ t('strategy.look.pages.exclusions') }}</OpenableLink>
    </template>
    <template #actions>
      <UiButton v-if="auth.can('strategy.evaluate_sources')" :loading="busy" @click="matchAgain">{{ word('matchAgain') }}</UiButton>
    </template>
    <RefusalNote :reasons="refusals" />

    <Gripping v-if="isWaiting || all.length > 0" form="step" :rows="[176, 150]" :wide="8">
      <template #lead="{ grips }"><Tile rank="lead" :title="word('field')" :period="isPart ? word('latestOf', { n: count(all.length), all: count(inAll) }) : null" :wide="12" :grips="grips" :loading="isWaiting"><FitField :finds="field" :label="word('field')" :ends="[word('least'), word('mostly')]" :unknown="word('unknown')" :legend="legend" /></Tile></template>
      <template #beside="{ grips }"><NeedsYou v-if="!isWaiting" :title="word('answers.waits')" :items="first" :nothing="isPart ? word('noneOfLatest', { n: count(all.length) }) : word('noneWaits')" :unsure="isPart" :grips="grips" :more="first.length > 0 || isPart ? { label: word('waiting'), to: { path: '/strategy/finds', query: { decision: 'suggested' } } } : null" /></template>
      <Tile :title="word('counted')" hue="teal" :wide="12" :loading="isWaiting"><p class="yes"><b class="num">{{ count(yes) }}</b><span>{{ isolateFigures(word(isPart ? 'ofLatest' : 'ofFound', { all: count(all.length) })) }}</span></p><DotCount :count="yes" :of="all.length" :lines="3" /></Tile>
    </Gripping>

    <NothingYet v-if="isBare" :text="word('none')" :means="word('noneMeans')"><OpenableLink class="way" to="/strategy/research">{{ word('toResearch') }}</OpenableLink></NothingYet>
    <!-- What narrows the list stands outside of its answer: where that fails, the narrowing it failed over can be taken away. -->
    <CenterRegion v-else :title="word('title')">
      <div v-if="meta" class="tabs"><SegmentedTabs :options="tabs" :model-value="filters.strength" :aria-label="word('strength')" @update:model-value="set({ strength: $event })" /></div>
      <FilterBar class="filters" :hidden="[filters.kind, filters.closeness, filters.sort].filter(Boolean).length">
        <SearchField id="finds-search" :label="word('search')" :model-value="filters.search" @update:model-value="set({ search: $event })" />
        <UiField :label="word('decision')" for-id="finds-decision"><UiSelect id="finds-decision" :options="choices('decisions')" :model-value="filters.decision" @update:model-value="set({ decision: $event })" /></UiField>
        <template #more>
          <UiField :label="t('strategy.look.kind')" for-id="finds-kind"><UiSelect id="finds-kind" :options="choices('kinds')" :model-value="filters.kind" @update:model-value="set({ kind: $event })" /></UiField>
          <UiField :label="word('closeness')" for-id="finds-closeness"><UiSelect id="finds-closeness" :options="choices('closeness')" :model-value="filters.closeness" @update:model-value="set({ closeness: $event })" /></UiField>
          <UiField :label="word('order')" for-id="finds-order"><UiSelect id="finds-order" :options="orders" :model-value="filters.sort" @update:model-value="set({ sort: $event })" /></UiField>
        </template>
      </FilterBar>
      <p v-if="filters.run_id" class="note">{{ word('ofOneRun') }} <UiButton size="sm" variant="ghost" @click="set({ run_id: null })">{{ word('ofAll') }}</UiButton></p>
      <ResourceState :resource="resource">
      <FoundPlaces v-if="list.rows.value.length > 0" :strengths="strengths" :out-of="word('outOf')" :unknown="word('noFit')" :guess="t('strategy.look.exploratory')" />
      <div v-else class="nothing">
        <p class="note">{{ isNarrowed ? t('strategy.parts.region.narrowed') : word('none') }}</p>
        <UiButton v-if="isNarrowed" size="sm" @click="clear()">{{ word('ofAll') }}</UiButton>
      </div>
      <TablePager v-if="meta && meta.last_page > 1" :meta="meta" @page="set({ page: $event })" @per-page="set({ per_page: $event })" />
      </ResourceState>
    </CenterRegion>
  </StrategyPage>
</template>

<style scoped>
.way { display: inline-flex; align-items: center; min-height: 40px; font-size: var(--type-1); font-weight: var(--weight-word); color: var(--text); }
.tabs { margin-block-end: var(--space-3); max-width: 100%; overflow-x: auto; }
.filters { margin-block-end: var(--space-4); }
.note { margin: 0; max-width: 46rem; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-3); }
.nothing { display: flex; flex-wrap: wrap; align-items: center; gap: var(--space-2) var(--space-4); padding-block: var(--space-3); }
.yes { display: flex; align-items: baseline; gap: var(--space-2); margin: auto 0 0; font-size: var(--type-2); }
.yes b { font-size: var(--type-5); font-weight: var(--weight-lead); line-height: var(--leading-tight); }
</style>
