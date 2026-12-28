<script setup>
/* Our offers beside theirs. What does not compare says why and shows no distance; the price it was recorded at stands either way. A second view holds which of theirs belongs to which of ours. */
import { computed, ref, watch } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import CenterRegion from '../../../components/strategy/CenterRegion.vue';
import CompareCell from '../../../components/strategy/rivals/CompareCell.vue';
import CompareTable from '../../../components/strategy/CompareTable.vue';
import FoldedPart from '../../../components/legal/FoldedPart.vue';
import GapsNote from '../../../components/strategy/GapsNote.vue';
import MatchList from '../../../components/strategy/rivals/MatchList.vue';
import NothingYet from '../../../components/legal/NothingYet.vue';
import OfferBeside from '../../../components/strategy/rivals/OfferBeside.vue';
import OpenableLink from '../../../components/legal/OpenableLink.vue';
import OursCell from '../../../components/strategy/rivals/OursCell.vue';
import PickSeveral from '../../../components/legal/PickSeveral.vue';
import SaidLines from '../../../components/strategy/SaidLines.vue';
import SegmentedTabs from '../../../components/SegmentedTabs.vue';
import StrategyPage from '../../../components/strategy/StrategyPage.vue';
import UiButton from '../../../components/UiButton.vue';
import UiField from '../../../components/UiField.vue';
import { asWritten, inLocale } from '../../../lib/bilingual.js';
import { formatDate, formatList, formatNumber } from '../../../lib/format.js';
import { listIn } from '../../../lib/strategy/rivals.js';
import { useI18n } from '../../../i18n/index.js';
import { useStrategyResource } from '../../../composables/useStrategyView.js';

const { t, locale } = useI18n();
const route = useRoute();
const router = useRouter();
const word = (key, values) => t(`strategy.rivals.compare.${key}`, values);
const view = computed(() => (route.query.view === 'matches' ? 'matches' : 'prices'));
const asked = computed((before) => (route.name === 'strategy.rivalsCompare' || !before ? { offers: listIn(route.query.offer ?? route.query.offers), rivals: listIn(route.query.rivals).filter((id) => /^\d+$/.test(id)), price: route.query.price === 'offer' ? 'offer' : 'list' } : before));
const inFull = computed(() => route.query.offer ?? null);
const set = (changes) => router.replace({ path: route.path, query: Object.fromEntries(Object.entries({ ...route.query, ...changes }).filter(([, value]) => value !== undefined && value !== null && value !== '')) });

const beside = useStrategyResource((ask) => ask('/rival-comparisons', asked.value), { also: () => asked.value, ready: () => view.value === 'prices' });
const answer = computed(() => beside.data.value ?? null);
/** What can be chosen stays there while other rows are on their way. */
const meta = ref(null);
watch(beside.data, (now) => { if (now) meta.value = now.meta; }, { immediate: true });
const offers = computed({ get: () => asked.value.offers, set: (chosen) => set({ offers: chosen.join(',') }) });
const rivals = computed({ get: () => asked.value.rivals.map(Number), set: (chosen) => set({ rivals: chosen.join(',') }) });
const optionsOf = (all, key) => (all ?? []).map((one) => ({ value: one[key], label: inLocale(one, 'name', locale.value) }));

const rows = computed(() => answer.value?.data.rows ?? []);
/** Those who have something beside one of ours come first, and the others keep their order behind them. */
const rivalsShown = computed(() => {
    const has = (one) => rows.value.some((row) => row.cells.some((cell) => cell.party_id === one.id && cell.state !== 'nothing_like_it'));

    return [...(answer.value?.data.rivals ?? [])].sort((one, other) => Number(has(other)) - Number(has(one)));
});
const things = computed(() => [{ key: 'ours', name: word('ours') }, ...rivalsShown.value.map((one) => ({ key: String(one.id), name: inLocale(one, 'name', locale.value), to: `/strategy/competitors/${one.id}`, note: one.state === 'suggested' ? t('strategy.rivals.words.states.suggested') : null }))]);
/** Whom nothing is known of that matches one of ours. One alone keeps its own words. */
const noneOf = (row) => {
    const keys = row.cells.filter(({ state }) => state === 'nothing_like_it').map((cell) => String(cell.party_id));

    return keys.length < 2 ? null : { keys, says: word('nothingAt', { names: formatList(keys.map((key) => asWritten(things.value.find((one) => one.key === key)?.name ?? '')), locale.value) }) };
};
const lines = computed(() => rows.value.map((row) => ({ none: noneOf(row), key: row.offer.key, label: inLocale(row.offer, 'name', locale.value), note: t(`strategy.rivals.words.item_kinds.${row.offer.kind}`), facts: { ours: { row }, ...Object.fromEntries(row.cells.map((cell) => [String(cell.party_id), { cell }])) } })));
const views = computed(() => ['prices', 'matches'].map((value) => ({ value, label: word(`views.${value}`) })));
const prices = computed(() => ['list', 'offer'].map((value) => ({ value, label: t(`strategy.rivals.words.price_kinds.${value}`) })));
const showOne = (key) => ({ path: route.path, query: { ...route.query, offer: key } });
</script>

<template>
  <StrategyPage :title="t('strategy.rivals.pages.comparisons')" :subtitle="word('subtitle')">
    <template #actions><OpenableLink class="way" to="/strategy/competitors">{{ t('strategy.rivals.pages.competitors') }}</OpenableLink></template>
    <div class="tabs"><SegmentedTabs :options="views" :model-value="view" :aria-label="word('view')" @update:model-value="set({ view: $event === 'matches' ? 'matches' : null, offer: null, page: null, state: null, verdict: null })" /></div>

    <MatchList v-if="view === 'matches'" />
    <template v-else>
      <div v-if="meta" class="chosen">
        <UiField v-if="!inFull" :label="word('chooseOffers')" for-id="compare-offers"><PickSeveral id="compare-offers" v-model="offers" :options="optionsOf(meta.offers_to_choose, 'key')" /></UiField>
        <UiField :label="word('chooseRivals')" for-id="compare-rivals"><PickSeveral id="compare-rivals" v-model="rivals" :options="optionsOf(meta.rivals_to_choose, 'id')" /></UiField>
        <SegmentedTabs :options="prices" :model-value="asked.price" :aria-label="word('priceKind')" @update:model-value="set({ price: $event === 'offer' ? 'offer' : null })" />
      </div>
      <UiButton v-if="inFull" class="back" size="sm" @click="set({ offer: null })">{{ word('allOffers') }}</UiButton>

      <CenterRegion :title="word(asked.price === 'offer' ? 'titleOffer' : 'title')" :subtitle="meta ? word('asOf', { day: formatDate(meta.as_of, locale) }) : null" :resource="beside" :rows="6">
        <CompareTable v-if="lines.length > 0 && things.length > 1" :things="things" :lines="lines" :caption="word('title')">
          <template v-for="line in lines" :key="line.key" #[`cell-${line.key}`]="{ fact }">
            <OursCell v-if="fact?.row" :row="fact.row" :to="inFull ? null : showOne(line.key)" />
            <CompareCell v-else-if="fact?.cell" :cell="fact.cell" :kind="asked.price" />
          </template>
        </CompareTable>
        <NothingYet v-else-if="meta?.rivals_to_choose.length === 0" :text="word('noRivals')"><OpenableLink class="way" to="/strategy/competitors">{{ word('toDirectory') }}</OpenableLink></NothingYet>
        <NothingYet v-else-if="meta?.offers_to_choose.length === 0" :text="word('noOffers')"><OpenableLink class="way" to="/strategy/knowledge">{{ t('strategy.rivals.directory.toProfile') }}</OpenableLink></NothingYet>
        <NothingYet v-else :text="word('none')" />
        <template v-if="answer"><SaidLines class="notes" :said="answer.meta.notes" /><FoldedPart v-if="answer.meta.readiness.gaps.length > 0" :label="t('strategy.rivals.directory.gaps', { n: formatNumber(answer.meta.readiness.gaps.length, { locale }) })"><GapsNote :gaps="answer.meta.readiness.gaps" /></FoldedPart></template>
      </CenterRegion>
      <OfferBeside v-if="inFull && rows.length === 1" :row="rows[0]" :rivals="answer.data.rivals" :kind="asked.price" />
    </template>
  </StrategyPage>
</template>

<style scoped>
.way { display: inline-flex; align-items: center; min-height: 40px; font-size: var(--type-1); font-weight: 500; color: var(--brand-ink); }
.tabs { max-width: 100%; overflow-x: auto; }
.back { justify-self: start; width: fit-content; }
.chosen { display: flex; flex-wrap: wrap; align-items: end; gap: var(--space-3) var(--space-4); }
.chosen > :deep(.field) { flex: 1 1 15rem; max-width: 26rem; }
.notes { margin-block: var(--space-3) var(--space-2); }
</style>
