<script setup>
/*
 * One market: why it is looked at, what is known of it in numbers and in words with who says so, what the
 * compliance center holds of the place, how our offers stand there, and what would have to turn out true.
 */
import { computed, ref } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import CenterRegion from '../../../components/strategy/CenterRegion.vue';
import DecisionBar from '../../../components/strategy/DecisionBar.vue';
import FormerAnswers from '../../../components/strategy/FormerAnswers.vue';
import FactList from '../../../components/legal/FactList.vue';
import LawCard from '../../../components/strategy/LawCard.vue';
import LegalDialog from '../../../components/legal/LegalDialog.vue';
import MarketEntryList from '../../../components/strategy/markets/MarketEntryList.vue';
import MarketNumbers from '../../../components/strategy/markets/MarketNumbers.vue';
import MarketOffers from '../../../components/strategy/markets/MarketOffers.vue';
import MarketSeries from '../../../components/strategy/markets/MarketSeries.vue';
import MarketWords from '../../../components/strategy/markets/MarketWords.vue';
import NothingYet from '../../../components/legal/NothingYet.vue';
import OpenableLink from '../../../components/legal/OpenableLink.vue';
import RecordState from '../../../components/legal/RecordState.vue';
import RowList from '../../../components/legal/RowList.vue';
import SaidLines from '../../../components/strategy/SaidLines.vue';
import StatusChip from '../../../components/StatusChip.vue';
import StrategyPage from '../../../components/strategy/StrategyPage.vue';
import UiButton from '../../../components/UiButton.vue';
import { asWritten, inLocale } from '../../../lib/bilingual.js';
import { formatDateTime, formatFacts, formatList } from '../../../lib/format.js';
import { isolateFigures } from '../../../components/figureText.js';
import { labelOf, STATE_TONES } from '../../../lib/strategy/markets.js';
import { sentenceOf } from '../../../lib/strategy/words.js';
import { useAuthStore } from '../../../stores/auth.js';
import { useDialog } from '../../../composables/useDialog.js';
import { useI18n } from '../../../i18n/index.js';
import { useMarketChoices, useMarketForms } from '../../../composables/useMarketForms.js';
import { useStrategyApi, useStrategyResource } from '../../../composables/useStrategyView.js';

const { t, tn, locale } = useI18n();
const auth = useAuthStore();
const route = useRoute();
const router = useRouter();
const center = useStrategyApi();
const choices = useMarketChoices();
const forms = useMarketForms(choices);
const id = computed((before) => route.params.market ?? before);
const market = useStrategyResource((ask) => ask(`/markets/${id.value}`), { also: () => id.value });
const words = ref(null);
const dialog = useDialog(() => Promise.all([market.load(), words.value?.load()]));

const word = (key, values) => t(`strategy.markets.market.${key}`, values);
const one = computed(() => market.data.value?.data ?? null);
const name = computed(() => (one.value ? inLocale(one.value, 'name', locale.value) : null));
const may = computed(() => ({ follow: auth.can('strategy.manage_watchlists'), judge: auth.can('strategy.evaluate_sources'), prepare: auth.can('strategy.prepare') }));
const areReady = computed(() => choices.resource.data.value !== null);
const labels = (list) => (list.length > 0 ? formatList(list.map((each) => labelOf(each, locale.value)), locale.value) : null);

const facts = computed(() => [
    { key: 'kind', label: t('strategy.markets.form.kind'), value: labelOf(one.value.kind, locale.value), sentence: true },
    { key: 'about', label: t('strategy.markets.form.about'), value: one.value.about },
    { key: 'countries', label: t('strategy.markets.form.countries'), value: one.value.countries.length > 0 ? formatList(one.value.countries.map((place) => inLocale(place, 'name', locale.value)), locale.value) : null, sentence: true },
    { key: 'parent', label: t('strategy.markets.form.parent'), value: one.value.parent ? inLocale(one.value.parent, 'name', locale.value) : null, to: one.value.parent ? `/strategy/markets/${one.value.parent.id}` : null },
    { key: 'region', label: t('strategy.markets.list.region'), value: one.value.place?.region ? inLocale(one.value.place.region, 'name', locale.value) : null, sentence: true },
    { key: 'currency', label: t('strategy.markets.form.currency'), value: one.value.place?.currency },
    { key: 'buyers', label: t('strategy.markets.form.buyers'), value: one.value.buyers ? labelOf(one.value.buyers, locale.value) : null, sentence: true },
    { key: 'models', label: t('strategy.markets.form.models'), value: labels(one.value.models), sentence: true },
    { key: 'offers', label: t('strategy.markets.form.offers'), value: one.value.offer_keys.length > 0 ? formatList(one.value.offer_keys.map((key) => choices.offerName(key)).filter(Boolean).map(asWritten), locale.value) || null : null, sentence: true },
    { key: 'decided', label: t(`strategy.markets.market.${one.value.state.value === 'set_aside' ? 'setAsideBy' : 'followedBy'}`), value: one.value.decided_by ? formatFacts([asWritten(one.value.decided_by), formatDateTime(one.value.decided_at, locale.value)], locale.value) : null, note: one.value.decided_because, sentence: true },
    { key: 'official', label: word('official'), sentence: true, value: one.value.official.state ? formatFacts([labelOf(one.value.official.state, locale.value), one.value.official.at ? formatDateTime(one.value.official.at, locale.value) : null], locale.value) : one.value.kind.value === 'country' ? word('officialNever') : null, note: sentenceOf(one.value.official.reason, locale.value) },
]);
/** What was counted in more than one way is one measure. */
const measures = computed(() => [...new Map(one.value.numbers.map(({ measure }) => [measure.value, measure])).values()]);
const parts = computed(() => one.value.parts.map((part) => ({ key: part.id, name: inLocale(part, 'name', locale.value), to: `/strategy/markets/${part.id}`, about: [labelOf(part.kind, locale.value)] })));

const acts = computed(() => (!may.value.follow ? [] : [
    ...(one.value.state.value !== 'followed' ? [{ key: 'followed', label: word('follow'), main: true, said: word('isFollowed') }] : []),
    ...(one.value.state.value !== 'set_aside' && !(one.value.kind.value === 'country' && one.value.relation.value === 'present') ? [{ key: 'set_aside', label: word('setAside'), title: word('setAsideTitle', { name: name.value }), reason: true, said: word('isSetAside') }] : []),
    ...(one.value.kind.value === 'country' && one.value.state.value !== 'set_aside' ? [{ key: 'reading', label: word('readOfficial'), said: word('isRead') }] : []),
]));
const act = (key, { reason }) => (key === 'reading' ? center.post(`/markets/${id.value}/reading`, {}) : center.post(`/markets/${id.value}/decision`, { decision: key, ...(reason ? { because: reason } : {}) }));

const change = () => dialog.ask(forms.changeMarket(one.value, (body) => center.patch(`/markets/${id.value}`, body)));
const enter = (more = {}) => dialog.ask(forms.enterFact((body) => center.post(`/markets/${id.value}/facts`, body), { currency: one.value.place?.currency, ...more }));
const write = () => dialog.ask(forms.writeEntry((body) => center.post('/market-entries', body), { held: { market_id: one.value.id, currency: one.value.place?.currency }, after: (made) => router.push(`/strategy/expansion/${made.data.id}`) }));
</script>

<template>
  <RecordState page :resource="market" :title="word('missing')" :body="word('missingBody')">
    <StrategyPage v-if="one" :title="name" :subtitle="labelOf(one.relation, locale)">
      <template #actions>
        <OpenableLink class="way" :to="`/strategy/gaps?of=${one.id}`">{{ isolateFigures(tn('strategy.markets.market.gaps', one.gaps)) }}</OpenableLink>
        <UiButton v-if="may.follow" :disabled="!areReady" @click="change">{{ word('change') }}</UiButton>
      </template>
      <section class="stands">
        <StatusChip :tone="STATE_TONES[one.state.value]" :label="labelOf(one.state, locale)" />
        <StatusChip v-if="one.is_left_out_by_the_profile" tone="warning" :label="t('strategy.markets.list.leftOut')" />
        <StatusChip v-else-if="one.left_out.length > 0" tone="warning" :label="t('strategy.markets.list.leftOutIn', { places: formatList(one.left_out.map((place) => inLocale(place, 'name', locale)), locale) })" />
        <DecisionBar :acts="acts" :act="act" @done="market.load()" />
        <SaidLines class="stands__why" :said="one.because" :title="word('because')" />
      </section>

      <CenterRegion :title="t('strategy.markets.numbers.title')" :subtitle="t('strategy.markets.numbers.subtitle')" :withheld="one.withheld">
        <template v-if="may.judge" #actions><UiButton size="sm" :disabled="!areReady" @click="enter()">{{ t('strategy.markets.numbers.enter') }}</UiButton></template>
        <MarketNumbers v-if="one.numbers.length > 0" :numbers="one.numbers" :market="one.id" :offer-name="choices.offerName" :may-replace="may.judge" @replace="enter({ fact: $event })" />
        <NothingYet v-else :text="t('strategy.markets.numbers.none')" />
      </CenterRegion>
      <MarketSeries v-if="one.numbers.length > 0" :market="one.id" :measures="measures" />
      <MarketWords ref="words" :market="one.id" :topics="choices.options('topics')" :may-enter="may.judge && areReady" @enter="enter({ topic: $event ?? 'demand' })" @replace="enter({ fact: $event })" />

      <div class="beside">
        <CenterRegion :title="word('hasToHold')" :subtitle="word('hasToHoldNote')" :is-empty="() => one.has_to_hold.length === 0" :empty="word('nothingToHold')"><SaidLines :said="one.has_to_hold" /></CenterRegion>
        <CenterRegion :title="word('law')"><LawCard :standing="one.law" /></CenterRegion>
      </div>
      <MarketOffers :market="one.id" :currency="one.place?.currency ?? null" :forms="forms" :may-try="may.prepare && areReady" />

      <CenterRegion :title="word('entries')">
        <template v-if="may.prepare" #actions><UiButton size="sm" :disabled="!areReady" @click="write">{{ t('strategy.markets.expansion.write') }}</UiButton></template>
        <MarketEntryList v-if="one.entries.length > 0" :entries="one.entries" />
        <NothingYet v-else :text="word('noEntries')" />
      </CenterRegion>
      <CenterRegion v-if="parts.length > 0" :title="word('parts')"><RowList :rows="parts" /></CenterRegion>
      <CenterRegion :title="word('about')"><FactList :facts="facts" /><FormerAnswers :answers="one.answered_before" /></CenterRegion>
      <LegalDialog :dialog="dialog" />
    </StrategyPage>
  </RecordState>
</template>

<style scoped>
.way { display: inline-flex; align-items: center; min-height: 40px; font-size: var(--type-1); font-weight: 500; color: var(--brand-ink); }
.stands { display: flex; flex-wrap: wrap; align-items: center; gap: var(--space-2) var(--space-3); }
.stands__why { flex-basis: 100%; }
.beside { display: grid; grid-template-columns: minmax(0, 1fr); gap: var(--space-5); }
@media (min-width: 960px) { .beside { grid-template-columns: repeat(2, minmax(0, 1fr)); } }
</style>
