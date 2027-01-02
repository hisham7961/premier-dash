<script setup>
/*
 * Market gaps: what is asked for and not served well, a shelf for each kind with a place for each gap. The one that has waited longest for our
 * word stands on the signal, and what we could do about all of them beside it. Then their names under their kind. One opens in its place.
 */
import { computed } from 'vue';
import CenterRegion from '../../../components/strategy/CenterRegion.vue';
import CouldOffer from '../../../components/strategy/markets/CouldOffer.vue';
import FilterBar from '../../../components/legal/FilterBar.vue';
import GapNames from '../../../components/strategy/markets/GapNames.vue';
import GapRecord from '../../../components/strategy/markets/GapRecord.vue';
import GapShelves from '../../../components/strategy/markets/GapShelves.vue';
import Gripping from '../../../components/layout/Gripping.vue';
import LegalDialog from '../../../components/legal/LegalDialog.vue';
import NeedsYou from '../../../components/layout/NeedsYou.vue';
import NoteLine from '../../../components/ui/NoteLine.vue';
import NothingYet from '../../../components/legal/NothingYet.vue';
import OpenedRecord from '../../../components/strategy/know/OpenedRecord.vue';
import ResourceState from '../../../components/ResourceState.vue';
import SearchField from '../../../components/legal/SearchField.vue';
import StrategyPage from '../../../components/strategy/StrategyPage.vue';
import TablePager from '../../../components/TablePager.vue';
import Tile from '../../../components/layout/Tile.vue';
import UiButton from '../../../components/UiButton.vue';
import UiField from '../../../components/UiField.vue';
import UiSelect from '../../../components/UiSelect.vue';
import { asWritten, inLocale } from '../../../lib/bilingual.js';
import { formatDate, formatFacts, formatNumber } from '../../../lib/format.js';
import { isolateFigures } from '../../../components/figureText.js';
import { labelOf, pagerOf } from '../../../lib/strategy/markets.js';
import { sentencesOf } from '../../../lib/strategy/words.js';
import { useAuthStore } from '../../../stores/auth.js';
import { useDialog } from '../../../composables/useDialog.js';
import { useI18n } from '../../../i18n/index.js';
import { useMarketChoices, useMarketForms } from '../../../composables/useMarketForms.js';
import { useRoute, useRouter } from 'vue-router';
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

const all = (lines) => sentencesOf(lines, locale.value).join(' ');
const nameOf = (one) => inLocale(one, 'subject', locale.value);
const at = (one) => ({ path: '/strategy/gaps', query: { ...route.query, gap: one.id } });
const marketOf = (one) => (one.market ? asWritten(inLocale(one.market, 'name', locale.value)) : null);
const day = (value) => formatDate(value, locale.value);
const seen = (one) => (one.first_seen_on === one.last_seen_on ? word('seenOnce', { day: day(one.last_seen_on) }) : word('seenFrom', { from: day(one.first_seen_on), to: day(one.last_seen_on) }));
const STAND = { suggested: 'waits', confirmed: 'yes' };
const daysOpen = (one) => Math.max(0, Math.round((Date.now() - Date.parse(one.first_seen_on)) / 86_400_000));
/** By kind, the kind with most of them first, and in it what has been missing longest. */
const byKind = computed(() => [...new Set(rows.value.map(({ kind }) => kind.value))]
    .map((key) => rows.value.filter((one) => one.kind.value === key).sort((one, other) => one.first_seen_on.localeCompare(other.first_seen_on)))
    .sort((one, other) => other.length - one.length));
const shelves = computed(() => byKind.value.map((gaps) => ({
    key: gaps[0].kind.value, name: labelOf(gaps[0].kind, locale.value), count: formatNumber(gaps.length, { locale: locale.value }),
    places: gaps.map((one) => ({ id: one.id, to: at(one), name: nameOf(one), days: daysOpen(one), stand: STAND[one.state.value] ?? 'no' })),
})));
const legend = computed(() => {
    const names = { waits: word('waits'), yes: word('yes'), no: word('no') };

    return Object.keys(names).filter((key) => rows.value.some(({ state }) => (STAND[state.value] ?? 'no') === key)).map((key) => ({ key, name: names[key] }));
});
/** What every one of a kind says is said by the kind, where there are several. */
const kinds = computed(() => byKind.value.map((gaps) => {
    const shared = (key) => (gaps.length > 1 && gaps.every((one) => all(one[key]) === all(gaps[0][key])) ? all(gaps[0][key]) : null);
    const [says, against] = [shared('asked'), shared('against')];

    return {
        key: gaps[0].kind.value, name: labelOf(gaps[0].kind, locale.value), says, against,
        rows: gaps.map((one) => ({
            id: one.id, to: at(one), name: nameOf(one), says: says === null ? all(one.asked) : null, against: against === null ? all(one.against) : null,
            seen: formatFacts([marketOf(one), seen(one), one.state.value === 'suggested' ? null : labelOf(one.state, locale.value)], locale.value),
        })),
    };
}));
const SURE = { high: 0, medium: 1, low: 2 };
const waiting = computed(() => rows.value.filter(({ state }) => state.value === 'suggested').sort((one, other) => other.last_seen_on.localeCompare(one.last_seen_on) || (SURE[one.confidence?.level] ?? 3) - (SURE[other.confidence?.level] ?? 3) || one.first_seen_on.localeCompare(other.first_seen_on)));
const asks = computed(() => waiting.value.slice(0, 1).map((one) => ({
    key: one.id, kind: word('waits'), figure: pager.value ? null : { metric: { state: 'ok', value: String(waiting.value.length) }, kind: 'count' }, title: nameOf(one), to: at(one),
    note: isolateFigures([all(one.asked), word('since', { day: day(one.first_seen_on) })].join(' ')),
})));
/** What could be done, each said once with how many it would answer. */
const could = computed(() => {
    const said = new Map();
    for (const one of rows.value.filter(({ state }) => ['suggested', 'confirmed'].includes(state.value))) {
        const text = all(one.could);
        if (text) said.set(text, (said.get(text) ?? 0) + 1);
    }

    return [...said].map(([text, count]) => ({ text, count })).sort((one, other) => other.count - one.count).slice(0, 3);
});
const any = computed(() => ({ value: '', label: t('strategy.markets.any') }));
const pager = computed(() => pagerOf(meta.value, 50));
/** Every gap is in view: only then may it be said that none of them waits. */
const isWhole = computed(() => pager.value === null && !isNarrowed.value && !meta.value?.withheld);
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
      <ResourceState :resource="resource" :rows="8">
        <Gripping v-if="rows.length > 0" form="step" :rows="[190, 176]" :wide="8">
          <template #lead="{ grips }">
            <Tile rank="lead" :title="word('byKind')" :period="word('tall')" :wide="12" :grips="grips">
              <GapShelves :shelves="shelves" :label="word('byKind')" :legend="legend" />
              <template #foot><p class="note">{{ [word('note'), meta?.withheld ? t('strategy.parts.region.withheld') : null].filter(Boolean).join(' ') }}</p></template>
            </Tile>
          </template>
          <template #beside="{ grips }"><CouldOffer v-if="asks.length === 0" :ways="could" :grips="grips" /><NeedsYou v-else :title="word('waits')" :items="asks" :nothing="word('noneWaits')" :grips="grips" /></template>
          <CouldOffer v-if="asks.length > 0" :ways="could" />
          <NeedsYou v-else-if="isWhole" :title="word('waits')" :nothing="word('noneWaits')" />
        </Gripping>
        <CenterRegion v-if="rows.length > 0" :title="word('title')">
          <GapNames :kinds="kinds" />
          <TablePager v-if="pager" :meta="pager" :per-page-options="[50]" @page="set({ page: $event })" />
        </CenterRegion>
        <NothingYet v-else :text="isNarrowed ? t('strategy.parts.region.narrowed') : word('none')"><UiButton v-if="isNarrowed" size="sm" @click="clear()">{{ t('strategy.markets.showAll') }}</UiButton></NothingYet>
        <NoteLine v-if="rows.length === 0 && meta?.withheld" :notes="[t('strategy.parts.region.withheld')]" />
      </ResourceState>
    </template>
    <LegalDialog :dialog="dialog" />
  </StrategyPage>
</template>

<style scoped>
.note { margin: 0; max-width: 46rem; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-3); }
</style>
