<script setup>
/* Who could supply, make, distribute or sell with the company, as far as the public or somebody of the company told. Nobody is written to from here. */
import { computed } from 'vue';
import { useRouter } from 'vue-router';
import CenterRegion from '../../../components/strategy/CenterRegion.vue';
import DataTable from '../../../components/DataTable.vue';
import FilterBar from '../../../components/legal/FilterBar.vue';
import LegalDialog from '../../../components/legal/LegalDialog.vue';
import NothingYet from '../../../components/legal/NothingYet.vue';
import OpenableLink from '../../../components/legal/OpenableLink.vue';
import OpenableName from '../../../components/OpenableName.vue';
import SearchField from '../../../components/legal/SearchField.vue';
import StatusChip from '../../../components/StatusChip.vue';
import StrategyPage from '../../../components/strategy/StrategyPage.vue';
import TablePager from '../../../components/TablePager.vue';
import UiButton from '../../../components/UiButton.vue';
import UiField from '../../../components/UiField.vue';
import UiSelect from '../../../components/UiSelect.vue';
import { countryOptions } from '../../../lib/countries.js';
import { formatFacts, formatList } from '../../../lib/format.js';
import { inLocale } from '../../../lib/bilingual.js';
import { isolateFigures } from '../../../components/figureText.js';
import { labelOf, pagerOf, STATE_TONES } from '../../../lib/strategy/markets.js';
import { pointsOf, shareOf } from '../../../lib/strategy/words.js';
import { useAuthStore } from '../../../stores/auth.js';
import { useDialog } from '../../../composables/useDialog.js';
import { useI18n } from '../../../i18n/index.js';
import { useMarketChoices, useMarketForms } from '../../../composables/useMarketForms.js';
import { useStrategyApi } from '../../../composables/useStrategyView.js';
import { useStrategyList } from '../../../composables/useStrategyList.js';

const { t, locale } = useI18n();
const auth = useAuthStore();
const router = useRouter();
const center = useStrategyApi();
const choices = useMarketChoices();
const forms = useMarketForms(choices);
const word = (key, values) => t(`strategy.markets.partners.${key}`, values);
const mayJudge = computed(() => auth.can('strategy.evaluate_sources'));

// `works_in` is the country in the address: the frame has a filter of its own by the name of `country`.
const list = useStrategyList((ask, { works_in: country, ...params }) => ask('/partners', { ...params, ...(country ? { country } : {}) }), ['words', 'role', 'state', 'works_in']);
const { resource, meta, rows, filters, set, clear, isNarrowed } = list;
const dialog = useDialog((made) => (made?.data?.id ? router.push(`/strategy/partners/${made.data.id}`) : resource.load()));
const link = (one) => `/strategy/partners/${one.id}`;
const columns = computed(() => [
    { key: 'name', label: t('strategy.markets.form.partnerName'), primary: true, prose: true }, { key: 'places', label: t('strategy.markets.form.worksIn'), prose: true },
    { key: 'fit', label: word('fit'), numeric: true }, { key: 'known', label: t('strategy.markets.ranking.known'), numeric: true }, { key: 'state', label: t('strategy.markets.entries.state') },
]);
const about = (one) => formatFacts([formatList(one.roles.filter(({ value }) => value !== 'competitor').map((role) => labelOf(role, locale.value)), locale.value), one.is_a_competitor_too ? word('competitorToo') : null], locale.value);
const any = computed(() => ({ value: '', label: t('strategy.markets.any') }));
const pager = computed(() => pagerOf(meta.value, 25));
const name = () => dialog.ask(forms.namePartner((body) => center.post('/partners', body)));
</script>

<template>
  <StrategyPage :title="t('strategy.markets.pages.partners')" :subtitle="word('subtitle')">
    <template #actions>
      <OpenableLink class="way" to="/strategy/research">{{ word('toResearch') }}</OpenableLink>
      <UiButton v-if="mayJudge" variant="primary" :disabled="choices.resource.data.value === null" @click="name">{{ word('name') }}</UiButton>
    </template>
    <FilterBar>
      <SearchField id="partners-words" :label="word('search')" :model-value="filters.words" @update:model-value="set({ words: $event })" />
      <UiField :label="t('strategy.markets.form.role')" for-id="partners-role"><UiSelect id="partners-role" :options="[any, ...choices.options('roles')]" :model-value="filters.role" @update:model-value="set({ role: $event })" /></UiField>
      <UiField :label="t('strategy.markets.entries.state')" for-id="partners-state"><UiSelect id="partners-state" :options="[any, ...choices.options('partner_states')]" :model-value="filters.state" @update:model-value="set({ state: $event })" /></UiField>
      <UiField :label="t('strategy.markets.form.worksIn')" for-id="partners-country"><UiSelect id="partners-country" :options="[any, ...countryOptions(locale)]" :model-value="filters.works_in" @update:model-value="set({ works_in: $event })" /></UiField>
    </FilterBar>
    <CenterRegion :title="word('title')" :subtitle="word('note')" :resource="resource">
      <DataTable v-if="rows.length > 0" :columns="columns" :rows="rows" :row-to="link">
        <template #cell-name="{ row }"><span class="party"><OpenableName :to="link(row)"><bdi>{{ inLocale(row, 'name', locale) }}</bdi></OpenableName><small>{{ about(row) }}</small></span></template>
        <template #cell-places="{ row }">{{ row.markets.length > 0 ? formatList(row.markets.map((place) => inLocale(place, 'name', locale)), locale) : t('strategy.parts.notKnown') }}</template>
        <template #cell-fit="{ row }"><bdi v-if="pointsOf(row.fit?.value, locale)" class="score">{{ isolateFigures(t('strategy.parts.score.of', { value: pointsOf(row.fit.value, locale) })) }}</bdi><span v-else class="none">{{ t('strategy.markets.ranking.noScore') }}</span></template>
        <template #cell-known="{ row }"><span v-if="shareOf(row.fit?.coverage, locale)" class="num">{{ shareOf(row.fit.coverage, locale) }}</span><span v-else class="none">{{ t('strategy.parts.notKnown') }}</span></template>
        <template #cell-state="{ row }"><StatusChip :tone="STATE_TONES[row.state.value]" :label="labelOf(row.state, locale)" /></template>
      </DataTable>
      <NothingYet v-else :text="isNarrowed ? t('strategy.parts.region.narrowed') : word('none')">
        <UiButton v-if="isNarrowed" size="sm" @click="clear()">{{ t('strategy.markets.showAll') }}</UiButton>
        <OpenableLink v-else class="way" to="/strategy/research">{{ word('toResearch') }}</OpenableLink>
      </NothingYet>
      <TablePager v-if="pager" :meta="pager" :per-page-options="[25]" @page="set({ page: $event })" />
    </CenterRegion>
    <LegalDialog :dialog="dialog" />
  </StrategyPage>
</template>

<style scoped>
.way { display: inline-flex; align-items: center; min-height: 40px; font-size: var(--type-1); font-weight: 500; color: var(--brand-ink); }
.party { display: grid; justify-items: start; gap: var(--space-1); min-width: 0; font-weight: 500; overflow-wrap: anywhere; }
.party small { font-size: var(--type-1); font-weight: 400; line-height: var(--leading-body); color: var(--text-muted); }
.score { font-weight: 500; }
.none { color: var(--text-muted); }
</style>
