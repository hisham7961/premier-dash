<script setup>
/*
 * Where the company could go: markets held against each other by what is known of all of them, their numbers
 * as they were written down, and the papers on going into one. A place in the order is no recommendation.
 */
import { computed } from 'vue';
import CenterRegion from '../../../components/strategy/CenterRegion.vue';
import FilterBar from '../../../components/legal/FilterBar.vue';
import LegalDialog from '../../../components/legal/LegalDialog.vue';
import MarketEntryList from '../../../components/strategy/markets/MarketEntryList.vue';
import MarketRanking from '../../../components/strategy/markets/MarketRanking.vue';
import NothingYet from '../../../components/legal/NothingYet.vue';
import OpenableLink from '../../../components/legal/OpenableLink.vue';
import RawBeside from '../../../components/strategy/markets/RawBeside.vue';
import ResourceState from '../../../components/ResourceState.vue';
import StrategyPage from '../../../components/strategy/StrategyPage.vue';
import TablePager from '../../../components/TablePager.vue';
import UiButton from '../../../components/UiButton.vue';
import UiField from '../../../components/UiField.vue';
import UiSelect from '../../../components/UiSelect.vue';
import { formatNumber } from '../../../lib/format.js';
import { asWritten, inLocale } from '../../../lib/bilingual.js';
import { isolateFigures } from '../../../components/figureText.js';
import { pagerOf } from '../../../lib/strategy/markets.js';
import { pointsOf, shareOf } from '../../../lib/strategy/words.js';
import { useAuthStore } from '../../../stores/auth.js';
import { useDialog } from '../../../composables/useDialog.js';
import { useI18n } from '../../../i18n/index.js';
import { useMarketChoices, useMarketForms } from '../../../composables/useMarketForms.js';
import { useRouter } from 'vue-router';
import { useStrategyApi } from '../../../composables/useStrategyView.js';
import { useStrategyList } from '../../../composables/useStrategyList.js';

/** More columns than this are not read beside each other. */
const BESIDE = 4;

const { t, locale } = useI18n();
const auth = useAuthStore();
const router = useRouter();
const center = useStrategyApi();
const choices = useMarketChoices();
const forms = useMarketForms(choices);
const word = (key, values) => t(`strategy.markets.expansion.${key}`, values);
const count = (value) => formatNumber(value, { locale: locale.value });
const mayPrepare = computed(() => auth.can('strategy.prepare'));

const compared = useStrategyList((ask, { among, ...params }) => ask('/market-comparison', { ...params, ...(among ? { markets: among.split(',') } : {}) }), ['relation', 'kind', 'region', 'offer', 'buyers', 'model', 'among']);
const { filters, set, clear, isNarrowed } = compared;
const answer = computed(() => compared.resource.data.value?.data ?? null);
const papers = useStrategyList((ask, params) => ask('/market-entries', params), ['state'], { under: 'papers' });
/** No market is known: a comparison and a paper both begin with one. */
const isBare = computed(() => answer.value !== null && ranked.value.length === 0 && !isNarrowed.value);
const dialog = useDialog((made) => (made?.data?.id ? router.push(`/strategy/expansion/${made.data.id}`) : papers.resource.load()));

/** Those with a place first, in their order; the others as they came. */
const ranked = computed(() => {
    const place = (id) => { const at = answer.value.order.indexOf(id); return at < 0 ? answer.value.markets.length : at; };

    return answer.value === null ? [] : [...answer.value.markets].sort((one, other) => place(one.market.id) - place(other.market.id));
});
/** What leads is black in both grounds; an answer that did not come, or holds nothing, is not. */
const liesOnLead = computed(() => ranked.value.length > 0 || (compared.resource.data.value === null && compared.resource.error.value === null));
/** What the order comes to, in one sentence: who is in front, or how far the best known one still is from a place. */
const says = computed(() => {
    const first = ranked.value[0];
    if (!first) return null;
    const market = (one) => asWritten(inLocale(one.market, 'name', locale.value));
    if (first.score.value !== null) return isolateFigures(word('leads', { market: market(first), value: pointsOf(first.score.value, locale.value) }));
    const known = [...ranked.value].sort((one, other) => Number(other.score.coverage) - Number(one.score.coverage))[0];

    return Number(known.score.coverage) > 0 ? isolateFigures(word('noneRanked', { market: market(known), share: shareOf(known.score.coverage, locale.value) })) : null;
});
/** The first ones only, what the order comes to, and how it is to be read. */
const notes = computed(() => [
    compared.meta.value?.total > compared.meta.value?.shown ? isolateFigures(word('firstOnes', { n: count(compared.meta.value.shown), total: count(compared.meta.value.total) })) : null,
    says.value, word('rankingNote'),
].filter(Boolean));
const withNumbers = computed(() => ranked.value.filter(({ raw }) => raw.length > 0));
const beside = computed(() => (filters.value.among ? ranked.value : withNumbers.value).slice(0, filters.value.among ? undefined : BESIDE));

const any = computed(() => ({ value: '', label: t('strategy.markets.any') }));
const regions = computed(() => [...new Map([...(answer.value?.markets ?? [])].map(({ market }) => market.place?.region).filter(Boolean).map((one) => [one.code, { value: one.code, label: inLocale(one, 'name', locale.value) }])).values()]);
const narrowed = computed(() => [filters.value.region, filters.value.kind, filters.value.buyers, filters.value.model].filter(Boolean).length);

const choose = () => dialog.ask({
    title: word('choose'), body: word('chooseBody'), action: word('chooseDo'), said: null, held: { among: beside.value.map(({ market }) => market.id) }, after: () => {},
    fields: [{ key: 'among', type: 'several', label: word('chosen'), options: choices.markets.value, wide: true, required: true }],
    send: async ({ among }) => set({ among: (among ?? []).slice(0, 12).join(',') || undefined }),
});
const write = () => dialog.ask(forms.writeEntry((body) => center.post('/market-entries', body)));
</script>

<template>
  <StrategyPage :title="t('strategy.markets.pages.expansion')" :subtitle="word('subtitle')">
    <template #ways>
      <OpenableLink class="way" to="/strategy/markets">{{ word('allMarkets') }}</OpenableLink>
    </template>
    <template #actions>
      <UiButton v-if="mayPrepare" variant="primary" :disabled="choices.resource.data.value === null" @click="write">{{ word('write') }}</UiButton>
    </template>

    <FilterBar v-if="!isBare" :class="{ asked: liesOnLead }" :hidden="narrowed">
      <UiField :label="word('forOffer')" for-id="exp-offer"><UiSelect id="exp-offer" :options="[{ value: '', label: word('anyOffer') }, ...choices.offers.value]" :model-value="filters.offer" @update:model-value="set({ offer: $event })" /></UiField>
      <UiField :label="t('strategy.markets.ranking.relation')" for-id="exp-relation"><UiSelect id="exp-relation" :options="[any, ...choices.options('relations')]" :model-value="filters.relation" @update:model-value="set({ relation: $event })" /></UiField>
      <template #more>
        <UiField :label="t('strategy.markets.list.region')" for-id="exp-region"><UiSelect id="exp-region" :options="[any, ...regions]" :model-value="filters.region" @update:model-value="set({ region: $event })" /></UiField>
        <UiField :label="t('strategy.markets.form.kind')" for-id="exp-kind"><UiSelect id="exp-kind" :options="[any, ...choices.options('kinds')]" :model-value="filters.kind" @update:model-value="set({ kind: $event })" /></UiField>
        <UiField :label="t('strategy.markets.form.buyers')" for-id="exp-buyers"><UiSelect id="exp-buyers" :options="[any, ...choices.options('buyers', ['consumers', 'businesses'])]" :model-value="filters.buyers" @update:model-value="set({ buyers: $event })" /></UiField>
        <UiField :label="t('strategy.markets.form.models')" for-id="exp-model"><UiSelect id="exp-model" :options="[any, ...choices.options('models')]" :model-value="filters.model" @update:model-value="set({ model: $event })" /></UiField>
      </template>
    </FilterBar>
    <ResourceState :resource="compared.resource" :rows="8">
      <MarketRanking v-if="ranked.length > 0" :markets="ranked" :day="answer.on" :notes="notes" />
      <NothingYet v-else-if="isBare" shape="matrix" :text="word('none')" :means="papers.isFirst.value ? word('noPapers') : null"><OpenableLink class="way" to="/strategy/markets">{{ word('allMarkets') }}</OpenableLink></NothingYet>
      <CenterRegion v-else :title="word('ranking')">
        <NothingYet :text="isNarrowed ? t('strategy.parts.region.narrowed') : word('none')">
          <UiButton v-if="isNarrowed" size="sm" @click="clear()">{{ t('strategy.markets.showAll') }}</UiButton>
          <OpenableLink v-else class="way" to="/strategy/markets">{{ word('allMarkets') }}</OpenableLink>
        </NothingYet>
      </CenterRegion>
    </ResourceState>

    <CenterRegion v-if="ranked.length > 0" :title="word('numbers')" :subtitle="word('numbersNote')">
      <template #actions>
        <UiButton v-if="filters.among" size="sm" variant="ghost" @click="set({ among: undefined })">{{ t('strategy.markets.showAll') }}</UiButton>
        <UiButton size="sm" :disabled="choices.resource.data.value === null" @click="choose">{{ word('choose') }}</UiButton>
      </template>
      <p v-if="!filters.among && withNumbers.length > beside.length" class="note">{{ isolateFigures(word('besideOnes', { n: count(beside.length), total: count(withNumbers.length) })) }}</p>
      <RawBeside :markets="beside" :currency="answer.currency" />
    </CenterRegion>

    <CenterRegion v-if="!isBare || !papers.isFirst.value" :title="word('papers')" :subtitle="word('papersNote')" :resource="papers.resource">
      <template #actions><UiField :label="t('strategy.markets.entries.state')" for-id="exp-state"><UiSelect id="exp-state" :options="[any, ...choices.options('entry_states')]" :model-value="papers.filters.value.state" @update:model-value="papers.set({ state: $event })" /></UiField></template>
      <MarketEntryList v-if="papers.rows.value.length > 0" :entries="papers.rows.value" />
      <NothingYet v-else :text="papers.isNarrowed.value ? t('strategy.parts.region.narrowed') : word('noPapers')"><UiButton v-if="mayPrepare && !papers.isNarrowed.value" size="sm" :disabled="choices.resource.data.value === null" @click="write">{{ word('write') }}</UiButton></NothingYet>
      <TablePager v-if="pagerOf(papers.meta.value, 50)" :meta="pagerOf(papers.meta.value, 50)" :per-page-options="[50]" @page="papers.set({ page: $event })" />
    </CenterRegion>
    <LegalDialog :dialog="dialog" />
  </StrategyPage>
</template>

<style scoped>
.way { display: inline-flex; align-items: center; min-height: 40px; font-size: var(--type-1); font-weight: 500; color: var(--text); }
.note { margin: 0 0 var(--space-2); max-width: 46rem; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-3); }
/* In a hand all of it is one button. While nothing is set it lies in the head of what leads and takes no row of its own; opened, or with a choice in sight, it has its row again. */
@media (max-width: 600px) {
    .asked.filters--folded:not(.is-open, :has(.filters__chosen)) { z-index: 1; justify-content: end; align-items: start; block-size: 0; margin-block-end: calc(-1 * var(--space-2)); padding-inline-end: var(--space-3); translate: 0 var(--space-3); }
    .asked.filters--folded:not(.is-open, :has(.filters__chosen)) :deep(.filters__fold) { background: color-mix(in srgb, var(--on-trunk) 14%, transparent); color: var(--on-trunk); }
}
</style>
