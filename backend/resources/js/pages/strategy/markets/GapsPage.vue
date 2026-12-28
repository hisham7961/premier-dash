<script setup>
/* Market gaps: what is asked for and not served well, what we could offer, and on which evidence. One opens in its place on the page. */
import { computed } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import CenterRegion from '../../../components/strategy/CenterRegion.vue';
import DataTable from '../../../components/DataTable.vue';
import FilterBar from '../../../components/legal/FilterBar.vue';
import GapRecord from '../../../components/strategy/markets/GapRecord.vue';
import LegalDialog from '../../../components/legal/LegalDialog.vue';
import NothingYet from '../../../components/legal/NothingYet.vue';
import OpenedRecord from '../../../components/strategy/know/OpenedRecord.vue';
import OpenableName from '../../../components/OpenableName.vue';
import SearchField from '../../../components/legal/SearchField.vue';
import StatusChip from '../../../components/StatusChip.vue';
import StrategyPage from '../../../components/strategy/StrategyPage.vue';
import TablePager from '../../../components/TablePager.vue';
import UiButton from '../../../components/UiButton.vue';
import UiField from '../../../components/UiField.vue';
import UiSelect from '../../../components/UiSelect.vue';
import { asWritten, inLocale } from '../../../lib/bilingual.js';
import { formatDate, formatFacts } from '../../../lib/format.js';
import { isolateFigures } from '../../../components/figureText.js';
import { labelOf, pagerOf, STATE_TONES } from '../../../lib/strategy/markets.js';
import { sentencesOf } from '../../../lib/strategy/words.js';
import { useAuthStore } from '../../../stores/auth.js';
import { useDialog } from '../../../composables/useDialog.js';
import { useI18n } from '../../../i18n/index.js';
import { useMarketChoices, useMarketForms } from '../../../composables/useMarketForms.js';
import { useStrategyApi, useStrategyResource } from '../../../composables/useStrategyView.js';
import { useStrategyList } from '../../../composables/useStrategyList.js';

const { t, locale } = useI18n();
const auth = useAuthStore();
const route = useRoute();
const router = useRouter();
const center = useStrategyApi();
const choices = useMarketChoices();
const forms = useMarketForms(choices);
const word = (key, values) => t(`strategy.markets.gaps.${key}`, values);
const mayJudge = computed(() => auth.can('strategy.evaluate_sources'));

// `of` names the market in the address: the frame has a filter of its own by the name of `market`.
const list = useStrategyList((ask, { of, ...params }) => ask('/market-gaps', { ...params, ...(of ? { market: of } : {}) }), ['words', 'state', 'kind', 'of', 'offer']);
const { resource, meta, rows, filters, set, clear, isNarrowed } = list;
const chosen = computed(() => (/^\d+$/.test(route.query.gap ?? '') ? route.query.gap : null));
const gap = useStrategyResource((ask) => ask(`/market-gaps/${chosen.value}`), { ready: () => chosen.value !== null, also: () => chosen.value });
const open = (id) => router.push({ query: { ...route.query, gap: id } });
const dialog = useDialog((made) => { resource.load(); if (made?.data?.id) open(made.data.id); });
const reload = () => Promise.all([gap.load(), resource.load()]);

const columns = computed(() => [
    { key: 'subject', label: word('subject'), primary: true, prose: true }, { key: 'asked', label: t('strategy.markets.gap.asked'), prose: true }, { key: 'against', label: t('strategy.markets.gap.against'), prose: true },
    { key: 'state', label: t('strategy.markets.entries.state') }, { key: 'seen', label: word('lastSeen') },
]);
const about = (one) => formatFacts([labelOf(one.kind, locale.value), one.market ? asWritten(inLocale(one.market, 'name', locale.value)) : null], locale.value);
const first = (lines) => sentencesOf(lines, locale.value)[0] ?? t('strategy.parts.notKnown');
const any = computed(() => ({ value: '', label: t('strategy.markets.any') }));
const pager = computed(() => pagerOf(meta.value, 50));
const enter = () => dialog.ask(forms.enterGap((body) => center.post('/market-gaps', body), filters.value.of ? { market_id: Number(filters.value.of) } : {}));
</script>

<template>
  <StrategyPage :title="t('strategy.markets.pages.gaps')" :subtitle="word('subtitle')">
    <template v-if="mayJudge" #actions><UiButton variant="primary" :disabled="choices.resource.data.value === null" @click="enter">{{ word('enter') }}</UiButton></template>
    <OpenedRecord v-if="chosen" v-slot="{ one }" :resource="gap" :back="word('back')" @back="open(undefined)"><GapRecord :gap="one" :offer-name="choices.offerName" :may-judge="mayJudge" @done="reload" /></OpenedRecord>
    <template v-else>
      <FilterBar :hidden="[filters.kind, filters.offer].filter(Boolean).length">
        <SearchField id="gaps-words" :label="word('search')" :model-value="filters.words" @update:model-value="set({ words: $event })" />
        <UiField :label="t('strategy.markets.form.market')" for-id="gaps-market"><UiSelect id="gaps-market" :options="[any, ...choices.markets.value.map((one) => ({ ...one, value: String(one.value) }))]" :model-value="filters.of" @update:model-value="set({ of: $event })" /></UiField>
        <UiField :label="t('strategy.markets.entries.state')" for-id="gaps-state"><UiSelect id="gaps-state" :options="[any, ...choices.options('gap_states')]" :model-value="filters.state" @update:model-value="set({ state: $event })" /></UiField>
        <template #more>
          <UiField :label="t('strategy.markets.form.gapKind')" for-id="gaps-kind"><UiSelect id="gaps-kind" :options="[any, ...choices.options('gap_kinds')]" :model-value="filters.kind" @update:model-value="set({ kind: $event })" /></UiField>
          <UiField :label="t('strategy.markets.form.offer')" for-id="gaps-offer"><UiSelect id="gaps-offer" :options="[any, ...choices.offers.value]" :model-value="filters.offer" @update:model-value="set({ offer: $event })" /></UiField>
        </template>
      </FilterBar>
      <CenterRegion :title="word('title')" :subtitle="word('note')" :resource="resource" :withheld="(answer) => answer.meta.withheld">
        <DataTable v-if="rows.length > 0" :columns="columns" :rows="rows">
          <template #cell-subject="{ row }"><span class="named"><OpenableName :to="{ path: '/strategy/gaps', query: { ...route.query, gap: row.id } }"><bdi>{{ inLocale(row, 'subject', locale) }}</bdi></OpenableName><small>{{ isolateFigures(about(row)) }}</small></span></template>
          <template #cell-asked="{ row }">{{ isolateFigures(first(row.asked)) }}</template>
          <template #cell-against="{ row }">{{ isolateFigures(first(row.against)) }}</template>
          <template #cell-state="{ row }"><StatusChip :tone="STATE_TONES[row.state.value]" :label="labelOf(row.state, locale)" /></template>
          <template #cell-seen="{ row }"><bdi>{{ formatDate(row.last_seen_on, locale) }}</bdi></template>
        </DataTable>
        <NothingYet v-else :text="isNarrowed ? t('strategy.parts.region.narrowed') : word('none')"><UiButton v-if="isNarrowed" size="sm" @click="clear()">{{ t('strategy.markets.showAll') }}</UiButton></NothingYet>
        <TablePager v-if="pager" :meta="pager" :per-page-options="[50]" @page="set({ page: $event })" />
      </CenterRegion>
    </template>
    <LegalDialog :dialog="dialog" />
  </StrategyPage>
</template>

<style scoped>
.named { display: grid; justify-items: start; gap: var(--space-1); min-width: 0; font-weight: 500; overflow-wrap: anywhere; }
.named a { color: var(--text); }
.named small { font-size: var(--type-1); font-weight: 400; line-height: var(--leading-body); color: var(--text-muted); }
</style>
