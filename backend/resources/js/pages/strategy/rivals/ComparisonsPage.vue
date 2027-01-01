<script setup>
/*
 * Our offers beside theirs: first one scale with our price as the line down the middle and each of theirs as far from it as it lies, then
 * offer by offer what each pair rests on. What does not compare says why and shows no distance; the price it was recorded at stands either
 * way. A second view holds which of theirs belongs to which of ours.
 */
import { computed, ref, watch } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import BesideOurs from '../../../components/strategy/rivals/BesideOurs.vue';
import CenterRegion from '../../../components/strategy/CenterRegion.vue';
import CompareCell from '../../../components/strategy/rivals/CompareCell.vue';
import FigureValue from '../../../components/FigureValue.vue';
import FilterBar from '../../../components/legal/FilterBar.vue';
import FoldedPart from '../../../components/legal/FoldedPart.vue';
import GapsNote from '../../../components/strategy/GapsNote.vue';
import Gripping from '../../../components/layout/Gripping.vue';
import MatchList from '../../../components/strategy/rivals/MatchList.vue';
import NeedsYou from '../../../components/layout/NeedsYou.vue';
import NothingYet from '../../../components/legal/NothingYet.vue';
import OfferBeside from '../../../components/strategy/rivals/OfferBeside.vue';
import OpenableLink from '../../../components/legal/OpenableLink.vue';
import OursCell from '../../../components/strategy/rivals/OursCell.vue';
import PageComing from '../../../components/layout/PageComing.vue';
import PickSeveral from '../../../components/legal/PickSeveral.vue';
import PriceMove from '../../../components/strategy/rivals/PriceMove.vue';
import SaidLines from '../../../components/strategy/SaidLines.vue';
import SegmentedTabs from '../../../components/SegmentedTabs.vue';
import StrategyPage from '../../../components/strategy/StrategyPage.vue';
import Tile from '../../../components/layout/Tile.vue';
import UiButton from '../../../components/UiButton.vue';
import UiField from '../../../components/UiField.vue';
import UiSelect from '../../../components/UiSelect.vue';
import { asWritten, inLocale } from '../../../lib/bilingual.js';
import { formatDate, formatFacts, formatList, formatNumber } from '../../../lib/format.js';
import { labelOf, listIn, moneyOf } from '../../../lib/strategy/rivals.js';
import { isolateFigures } from '../../../components/figureText.js';
import { daysOf, sentenceOf } from '../../../lib/strategy/words.js';
import { useComing } from '../../../composables/useComing.js';
import { useI18n } from '../../../i18n/index.js';
import { useNarrow } from '../../../composables/useNarrow.js';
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
const isComing = useComing(beside);
/** What can be chosen stays there while other rows are on their way. */
const meta = ref(null);
watch(beside.data, (now) => { if (now) meta.value = now.meta; }, { immediate: true });
const offers = computed({ get: () => asked.value.offers, set: (chosen) => set({ offers: chosen.join(',') }) });
const rivals = computed({ get: () => asked.value.rivals.map(Number), set: (chosen) => set({ rivals: chosen.join(',') }) });
const optionsOf = (all, key) => (all ?? []).map((one) => ({ value: one[key], label: inLocale(one, 'name', locale.value) }));

const rows = computed(() => answer.value?.data.rows ?? []);
const nameOf = (id) => inLocale((answer.value?.data.rivals ?? []).find((one) => one.id === id), 'name', locale.value) ?? '';
const isSuggested = (id) => (answer.value?.data.rivals ?? []).find((one) => one.id === id)?.state === 'suggested';
/** Those that compare first, the lowest of them before the others, and then those that do not. */
const orderOf = ({ pair }) => (pair ? Number(pair.percent) : Infinity);
const offered = computed(() => rows.value.map((row) => {
    const some = row.cells.filter(({ state }) => state !== 'nothing_like_it').sort((one, other) => (orderOf(one) === orderOf(other) ? 0 : orderOf(one) - orderOf(other)));

    return {
        key: row.offer.key, row, name: inLocale(row.offer, 'name', locale.value), kind: t(`strategy.rivals.words.item_kinds.${row.offer.kind}`), cells: some.map((cell) => ({ cell, name: nameOf(cell.party_id), isSuggested: isSuggested(cell.party_id) })),
        nothing: row.cells.filter(({ state }) => state === 'nothing_like_it').map(({ party_id: id }) => asWritten(nameOf(id))),
    };
}).sort((one, other) => Number(other.cells.length > 0) - Number(one.cells.length > 0)));
/** Whom nothing at all is known of that matches any of ours is said once, and only the others offer by offer. */
const nothingAnywhere = computed(() => (offered.value.length < 2 ? [] : offered.value[0].nothing.filter((name) => offered.value.every(({ nothing }) => nothing.includes(name)))));
const nothingAt = (one) => { const names = one.nothing.filter((name) => !nothingAnywhere.value.includes(name)); return names.length === 0 ? null : word('nothingLike', { names: formatList(names, locale.value) }); };
const without = computed(() => offered.value.filter(({ cells }) => cells.length === 0));
const groups = computed(() => offered.value.map((one) => ({ key: one.key, name: one.name, to: inFull.value ? null : showOne(one.key), note: one.row.offer.price ? moneyOf(one.row.offer.price.amount, locale.value) : null, rows: one.cells.filter(({ cell }) => cell.state === 'compares').map(({ cell, name }) => ({ key: cell.party_id, name, percent: cell.pair.percent, isUnchecked: cell.match.state.value === 'suggested', to: `/strategy/competitors/${cell.party_id}?tab=items&item=${cell.item.id}` })) })).filter((one) => one.rows.length > 0));
const pairs = computed(() => groups.value.flatMap(({ rows: some }) => some));
/** The one that lies furthest below ours is what costs us customers first. */
const deepest = computed(() => {
    const all = offered.value.flatMap((one) => one.cells.filter(({ cell }) => cell.state === 'compares' && Number(cell.pair.percent) < 0).map((each) => ({ ...each, offer: one }))).sort((one, other) => Number(one.cell.pair.percent) - Number(other.cell.pair.percent));

    return all.slice(0, 1).map(({ cell, name, offer }) => ({ key: `${offer.key}-${cell.party_id}`, kind: word('deepest'), figure: { metric: { state: 'ok', value: cell.pair.percent }, kind: 'percent', decimals: 1 }, title: `${name}${locale.value === 'ar' ? '، ' : ', '}${offer.name}`, to: `/strategy/competitors/${cell.party_id}?tab=items&item=${cell.item.id}`, pair: cell.pair }));
});
/** What customers paid on average is not known of any of them: that is one line, and no word at each. */
const paidNowhere = computed(() => { const all = offered.value.flatMap(({ row }) => row.realized.map(({ figure }) => figure)); return all.length > 0 && all.every((one) => one?.state === 'unavailable') ? all[0] : null; });
const count = (value) => formatNumber(value, { locale: locale.value });
const views = computed(() => ['prices', 'matches'].map((value) => ({ value, label: word(`views.${value}`) })));
/** In a small window which of their prices is asked for stands with the other choices, behind one button. */
const narrow = useNarrow('row');
const prices = computed(() => ['list', 'offer'].map((value) => ({ value, label: t(`strategy.rivals.words.price_kinds.${value}`) })));
const showOne = (key) => ({ path: route.path, query: { ...route.query, offer: key } });
const reaches = computed(() => [word('reaches', { n: count(pairs.value.length), below: count(pairs.value.filter(({ percent }) => Number(percent) < 0).length) }), pairs.value.some(({ isUnchecked }) => isUnchecked) ? word('unchecked') : null].filter(Boolean).join(' '));
</script>

<template>
  <StrategyPage :title="t('strategy.rivals.pages.comparisons')" :subtitle="word('subtitle')">
    <template #actions><OpenableLink class="way" to="/strategy/competitors">{{ t('strategy.rivals.pages.competitors') }}</OpenableLink></template>
    <div class="chosen">
      <SegmentedTabs class="tabs" :options="views" :model-value="view" :aria-label="word('view')" @update:model-value="set({ view: $event === 'matches' ? 'matches' : null, offer: null, page: null, state: null, verdict: null })" />
      <template v-if="view === 'prices' && meta">
        <SegmentedTabs v-if="!narrow" :options="prices" :model-value="asked.price" :aria-label="word('priceKind')" @update:model-value="set({ price: $event === 'offer' ? 'offer' : null })" />
        <FilterBar class="narrow" :hidden="(inFull ? 0 : offers.length) + rivals.length + (narrow && asked.price === 'offer' ? 1 : 0)">
          <template #more>
            <UiField v-if="narrow" :label="word('priceKind')" for-id="compare-price"><UiSelect id="compare-price" :options="prices" :model-value="asked.price" @update:model-value="set({ price: $event === 'offer' ? 'offer' : null })" /></UiField>
            <UiField v-if="!inFull" :label="word('chooseOffers')" for-id="compare-offers"><PickSeveral id="compare-offers" v-model="offers" :options="optionsOf(meta.offers_to_choose, 'key')" /></UiField>
            <UiField :label="word('chooseRivals')" for-id="compare-rivals"><PickSeveral id="compare-rivals" v-model="rivals" :options="optionsOf(meta.rivals_to_choose, 'id')" /></UiField>
          </template>
        </FilterBar>
      </template>
    </div>

    <MatchList v-if="view === 'matches'" />
    <template v-else>
      <UiButton v-if="inFull" class="back" size="sm" @click="set({ offer: null })">{{ word('allOffers') }}</UiButton>

      <Gripping v-if="pairs.length > 0" form="step" :rows="[232, 120]">
        <template #lead="{ grips }">
          <Tile rank="lead" :title="word('scale')" :wide="12" :grips="grips"><BesideOurs :groups="groups" :label="word('scale')" />
            <template #foot><p class="note">{{ isolateFigures(reaches) }}</p></template>
          </Tile>
        </template>
        <template #beside="{ grips }">
          <NeedsYou :title="word('deepest')" :items="deepest" :nothing="word('noneBelow')" :grips="grips" :more="{ label: t('strategy.rivals.pages.changes'), to: '/strategy/changes' }">
            <template #first="{ item }"><PriceMove class="moved" :was="item.pair.ours" :is="item.pair.theirs" :names="[formatFacts([word('ours'), labelOf(item.pair.basis, locale)], locale), word('theirs')]" bars /></template>
          </NeedsYou>
        </template>
        <Tile :title="word('atLess')" :wide="12"><p class="note note--read">{{ word('sharedBasis') }}</p><SaidLines :said="answer.meta.notes" /></Tile>
      </Gripping>
      <PageComing v-else-if="isComing" state="loading" form="lead" :rows="[394]" />

      <CenterRegion :title="word(asked.price === 'offer' ? 'titleOffer' : 'title')" :subtitle="meta ? word('asOf', { day: formatDate(meta.as_of, locale) }) : null" :resource="beside" :rows="6">
        <div v-if="offered.length > 0 && answer.data.rivals.length > 0" class="offers">
          <p v-if="pairs.length === 0" class="note note--read">{{ word('noneCompares') }}</p>
          <section v-for="one in offered.filter(({ cells }) => cells.length > 0 || inFull)" :key="one.key" class="offers__one">
            <header><h3><bdi>{{ one.name }}</bdi><small>{{ one.kind }}</small></h3><OursCell :row="one.row" :to="inFull ? null : showOne(one.key)" :brief="!inFull && paidNowhere !== null" /></header>
            <CompareCell v-for="each in one.cells" :key="each.cell.party_id" :cell="each.cell" :name="each.name" :is-suggested="each.isSuggested" :kind="asked.price" />
            <p v-if="nothingAt(one)" class="note">{{ nothingAt(one) }}</p>
          </section>
          <section v-if="without.length > 0 && !inFull" class="offers__none">
            <h3>{{ word('ownOnly') }}</h3>
            <ul><li v-for="one in without" :key="one.key"><OpenableLink :to="showOne(one.key)"><bdi>{{ one.name }}</bdi></OpenableLink><template v-if="one.row.offer.price"><span class="num">{{ moneyOf(one.row.offer.price.amount, locale) }}</span><small>{{ word('stated', { day: formatDate(one.row.offer.price.on, locale) }) }}</small></template><small v-else>{{ sentenceOf(one.row.why_no_price, locale) }}</small>
              <template v-if="!paidNowhere"><small v-for="(paid, at) in one.row.realized" :key="paid.company_id ?? at">{{ paid.name ? word('paidAt', { name: asWritten(paid.name) }) : word('paid') }} <FigureValue :metric="paid.figure" /><template v-if="one.row.realized_days && paid.figure?.state !== 'unavailable'"> {{ daysOf(one.row.realized_days, locale) }}</template></small></template></li></ul>
          </section>
          <div v-if="(!inFull && paidNowhere) || nothingAnywhere.length > 0" class="offers__rest"><p v-if="!inFull && paidNowhere" class="note offers__paid">{{ word('paid') }} <FigureValue :metric="paidNowhere" /></p>
          <p v-if="nothingAnywhere.length > 0" class="note">{{ word('nothingLike', { names: formatList(nothingAnywhere, locale) }) }}</p></div>
        </div>
        <NothingYet v-else-if="meta?.rivals_to_choose.length === 0" :text="word('noRivals')"><OpenableLink class="way" to="/strategy/competitors">{{ word('toDirectory') }}</OpenableLink></NothingYet>
        <NothingYet v-else-if="meta?.offers_to_choose.length === 0" :text="word('noOffers')"><OpenableLink class="way" to="/strategy/knowledge">{{ t('strategy.rivals.directory.toProfile') }}</OpenableLink></NothingYet>
        <NothingYet v-else :text="word('none')" />
        <template v-if="answer"><SaidLines v-if="pairs.length === 0" class="notes" :said="answer.meta.notes" /><FoldedPart v-if="answer.meta.readiness.gaps.length > 0" :label="t('strategy.rivals.directory.gaps', { n: formatNumber(answer.meta.readiness.gaps.length, { locale }) })"><GapsNote :gaps="answer.meta.readiness.gaps" /></FoldedPart></template>
      </CenterRegion>
      <OfferBeside v-if="inFull && rows.length === 1" :row="rows[0]" :rivals="answer.data.rivals" :kind="asked.price" />
    </template>
  </StrategyPage>
</template>

<style scoped>
.way { display: inline-flex; align-items: center; min-height: 40px; font-size: var(--type-1); font-weight: 500; color: var(--text); }
.tabs { max-width: 100%; }
.back { justify-self: start; width: fit-content; }
.chosen { position: relative; z-index: 2; display: flex; flex-wrap: wrap; align-items: center; gap: var(--space-2) var(--space-3); }
/* One row on a phone: the two pages of it, and one mark for whatever they are narrowed by. */
/* Opened in a hand, what narrows the comparison takes the whole line under the parts of the page. */
@media (max-width: 640px) { .narrow:has(details[open]) { flex: 1 0 100%; } }
@media (max-width: 640px) { .narrow :deep(.filters__word) { position: absolute; inline-size: 1px; block-size: 1px; overflow: hidden; clip-path: inset(50%); } }
.narrow { position: static; }
.offers__rest { display: grid; gap: var(--space-1); }
.note { margin: 0; max-width: 60rem; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-3); }
.note--read { color: var(--text); font-size: var(--type-2); }
.moved { margin-block-start: var(--space-3); }
.offers { display: grid; gap: var(--space-6); }
.offers__one { display: grid; }
.offers__one > header { padding-block-end: var(--space-3); }
.offers__paid { display: flex; flex-wrap: wrap; align-items: baseline; gap: 0 var(--space-2); }
.offers header { display: grid; gap: var(--space-1); }
.offers h3 { display: flex; flex-wrap: wrap; align-items: baseline; gap: 0 var(--space-3); margin: 0; font-size: var(--type-3); font-weight: var(--weight-name); line-height: var(--leading-head); }
.offers h3 small { font-size: var(--type-1); font-weight: var(--weight-text); color: var(--text-3); }
.offers__none { display: grid; gap: var(--space-2); }
.offers__none h3 { font-size: var(--type-2); }
.offers__none ul { display: flex; flex-wrap: wrap; gap: var(--space-2); margin: 0; padding: 0; list-style: none; }
.offers__none li { display: grid; gap: 0; padding: var(--space-2) var(--space-4); border-radius: var(--corner-inner); background: var(--up); font-size: var(--type-1); }
.offers__none a { color: var(--text); font-size: var(--type-2); font-weight: var(--weight-word); text-decoration: none; }
.offers__none a:hover { text-decoration: underline; }
.offers__none small, .offers__none .num { color: var(--text-3); font-size: var(--type-1); }
.notes { margin-block: var(--space-3) var(--space-2); }
</style>
