<script setup>
/*
 * One market: is it worth going into? What is known of it in numbers leads, and beside it stands what nobody has shown yet, or whether to
 * follow it at all. Then the papers on going in, how our offers stand there, what the law asks for and what was written of it in words.
 */
import { computed, ref } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import CenterRegion from '../../../components/strategy/CenterRegion.vue';
import DecisionBar from '../../../components/strategy/DecisionBar.vue';
import FoldedPart from '../../../components/legal/FoldedPart.vue';
import FormerAnswers from '../../../components/strategy/FormerAnswers.vue';
import FactList from '../../../components/legal/FactList.vue';
import Gripping from '../../../components/layout/Gripping.vue';
import LawCard from '../../../components/strategy/LawCard.vue';
import LegalDialog from '../../../components/legal/LegalDialog.vue';
import MarketEntryList from '../../../components/strategy/markets/MarketEntryList.vue';
import MarketHolds from '../../../components/strategy/markets/MarketHolds.vue';
import MarketNext from '../../../components/strategy/markets/MarketNext.vue';
import MarketNumbers from '../../../components/strategy/markets/MarketNumbers.vue';
import MarketOffers from '../../../components/strategy/markets/MarketOffers.vue';
import MarketWords from '../../../components/strategy/markets/MarketWords.vue';
import PageComing from '../../../components/layout/PageComing.vue';
import RecordState from '../../../components/legal/RecordState.vue';
import RowList from '../../../components/legal/RowList.vue';
import StrategyPage from '../../../components/strategy/StrategyPage.vue';
import Tile from '../../../components/layout/Tile.vue';
import UiButton from '../../../components/UiButton.vue';
import { asWritten, inLocale } from '../../../lib/bilingual.js';
import { formatDateTime, formatFacts, formatList } from '../../../lib/format.js';
import { labelOf, timeOf } from '../../../lib/strategy/markets.js';
import { sentenceOf, sentencesOf } from '../../../lib/strategy/words.js';
import { useAuthStore } from '../../../stores/auth.js';
import { useDialog } from '../../../composables/useDialog.js';
import { useI18n } from '../../../i18n/index.js';
import { useMarketChoices, useMarketForms } from '../../../composables/useMarketForms.js';
import { useStrategyApi, useStrategyResource } from '../../../composables/useStrategyView.js';

const { t, locale } = useI18n();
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
/** What the law asks for stands under what the market waits for where the piece beside both has as much to say; a long one begins the column under them. */
const lawIsNear = computed(() => numbersLead.value && one.value.numbers.length > 3 || [one.value.law.conditions, one.value.law.costs, one.value.law.blockers].every((list) => !list?.length));
const labels = (list) => (list.length > 0 ? formatList(list.map((each) => labelOf(each, locale.value)), locale.value) : null);

const facts = computed(() => [
    { key: 'because', label: word('because'), value: isFollowed.value || one.value.decided_because ? sentencesOf(one.value.because, locale.value).join(' ') || null : null, sentence: true },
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
const isFollowed = computed(() => one.value.state.value === 'followed');
const hasNumbers = computed(() => one.value.numbers.length > 0);
/** Three numbers, or one there is something to draw of, lead the page. One or two stand on the piece that asks for more, and what has to hold leads. */
const numbersLead = computed(() => one.value.numbers.length > 2 || one.value.numbers.some(({ facts: of }) => of.length > 1 || of.some((fact) => fact.value_to || /^\d{4}$/.test(timeOf(fact, locale.value) ?? ''))));
const parts = computed(() => one.value.parts.map((part) => ({ key: part.id, name: inLocale(part, 'name', locale.value), to: `/strategy/markets/${part.id}`, about: [labelOf(part.kind, locale.value)] })));

const acts = computed(() => (!may.value.follow ? [] : [
    ...(one.value.state.value !== 'followed' ? [{ key: 'followed', label: word('follow'), main: true, said: word('isFollowed') }] : []),
    ...(one.value.state.value !== 'set_aside' && !(one.value.kind.value === 'country' && one.value.relation.value === 'present') ? [{ key: 'set_aside', label: word('setAside'), title: word('setAsideTitle', { name: name.value }), reason: true, said: word('isSetAside') }] : []),
    ...(one.value.kind.value === 'country' && one.value.state.value !== 'set_aside' ? [{ key: 'reading', label: word('readOfficial'), said: word('isRead') }] : []),
]));
/** While it is only suggested, or was left, to follow it or leave it stands beside what leads. Of one that is followed those acts are quiet. */
const stateActs = computed(() => (isFollowed.value ? [] : acts.value.filter(({ key }) => key !== 'reading')));
const quietActs = computed(() => (isFollowed.value ? acts.value : acts.value.filter(({ key }) => key === 'reading')));
const act = (key, { reason }) => (key === 'reading' ? center.post(`/markets/${id.value}/reading`, {}) : center.post(`/markets/${id.value}/decision`, { decision: key, ...(reason ? { because: reason } : {}) }));

const change = () => dialog.ask(forms.changeMarket(one.value, (body) => center.patch(`/markets/${id.value}`, body)));
const enter = (more = {}) => dialog.ask(forms.enterFact((body) => center.post(`/markets/${id.value}/facts`, body), { currency: one.value.place?.currency, ...more }));
const write = () => dialog.ask(forms.writeEntry((body) => center.post('/market-entries', body), { held: { market_id: one.value.id, currency: one.value.place?.currency }, after: (made) => router.push(`/strategy/expansion/${made.data.id}`) }));
</script>

<template>
  <RecordState page :resource="market" :title="word('missing')" :body="word('missingBody')">
    <template #coming="{ state: comes, closed, again }"><PageComing :state="comes" :told="closed" form="step" :wide="8" :rows="[250, 150]" @retry="again" /></template>
    <StrategyPage v-if="one" :title="name" :subtitle="isFollowed ? [labelOf(one.relation, locale), labelOf(one.state, locale)] : labelOf(one.relation, locale)">
      <template #actions>
        <DecisionBar :acts="quietActs" :act="act" @done="market.load()" />
        <UiButton v-if="may.follow" size="sm" :disabled="!areReady" @click="change">{{ word('change') }}</UiButton>
      </template>

      <Gripping form="step" stacked :wide="8" :rows="[250, 150]">
        <template #lead="{ grips }">
          <Tile v-if="numbersLead" rank="lead" :title="t('strategy.markets.numbers.title')" :wide="12" :grips="grips">
            <MarketNumbers :numbers="one.numbers" :market="one.id" :offer-name="choices.offerName" :may-replace="may.judge" @replace="enter({ fact: $event })" />
            <template v-if="one.withheld || (!isFollowed && may.judge)" #foot>
              <p v-if="one.withheld" class="quiet">{{ t('strategy.parts.region.withheld') }}</p>
              <UiButton v-if="!isFollowed && may.judge" size="sm" :disabled="!areReady" @click="enter()">{{ t('strategy.markets.numbers.enter') }}</UiButton>
            </template>
          </Tile>
          <Tile v-else rank="lead" :title="word('hasToHold')" :wide="12" :grips="grips">
            <MarketHolds large :said="one.has_to_hold" />
            <template v-if="one.withheld || !isFollowed" #foot>
              <p class="quiet">{{ [isFollowed || hasNumbers ? null : t('strategy.markets.numbers.none'), one.withheld ? t('strategy.parts.region.withheld') : null].filter(Boolean).join(' ') }}</p>
              <UiButton v-if="!isFollowed && may.judge" class="add" size="sm" :disabled="!areReady" @click="enter()">{{ t('strategy.markets.numbers.enter') }}</UiButton>
            </template>
          </Tile>
        </template>
        <template #beside="{ grips }">
          <MarketNext :market="one" :acts="stateActs" :act="act" :may-enter="may.judge" :is-ready="areReady" :begins="!numbersLead" :grips="grips" @enter="enter()" @done="market.load()">
            <MarketNumbers v-if="hasNumbers" :numbers="one.numbers" :market="one.id" :offer-name="choices.offerName" :may-replace="may.judge" @replace="enter({ fact: $event })" />
          </MarketNext>
        </template>
        <Tile v-if="numbersLead && !isFollowed" :title="word('hasToHold')" :wide="12"><MarketHolds :said="one.has_to_hold" /></Tile>
        <Tile v-else-if="hasNumbers && !numbersLead && !isFollowed" :title="t('strategy.markets.numbers.title')" :wide="12"><MarketNumbers :numbers="one.numbers" :market="one.id" :offer-name="choices.offerName" :may-replace="may.judge" @replace="enter({ fact: $event })" /></Tile>
        <Tile v-if="lawIsNear" :title="word('law')" :wide="12"><LawCard class="near" brief :standing="one.law" /></Tile>
      </Gripping>

      <CenterRegion v-if="one.entries.length > 0" :title="word('entries')">
        <template v-if="may.prepare" #actions><UiButton size="sm" :disabled="!areReady" @click="write">{{ t('strategy.markets.expansion.write') }}</UiButton></template>
        <MarketEntryList :entries="one.entries" within />
      </CenterRegion>

      <div class="two">
        <MarketOffers :market="one.id" :currency="one.place?.currency ?? null" :forms="forms" :may-try="may.prepare && areReady" />
        <div class="two__part">
          <CenterRegion v-if="!lawIsNear" :title="word('law')"><LawCard :standing="one.law" /></CenterRegion>
          <MarketWords ref="words" :market="one.id" :topics="choices.options('topics')" :may-enter="may.judge && areReady" @enter="enter({ topic: $event ?? 'demand' })" @replace="enter({ fact: $event })" />
          <CenterRegion v-if="one.entries.length === 0" :title="word('entries')">
            <template v-if="may.prepare" #actions><UiButton size="sm" :disabled="!areReady" @click="write">{{ t('strategy.markets.expansion.write') }}</UiButton></template>
            <p class="quiet">{{ word('noEntries') }}</p>
          </CenterRegion>
          <CenterRegion v-if="parts.length > 0" :title="word('parts')"><RowList :rows="parts" /></CenterRegion>
        </div>
      </div>
      <FoldedPart :label="word('about')" :says="labelOf(one.kind, locale)"><FactList :facts="facts" /><FormerAnswers :answers="one.answered_before" /></FoldedPart>
      <LegalDialog :dialog="dialog" />
    </StrategyPage>
  </RecordState>
</template>

<style scoped>
.quiet { margin: 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-3); }
.add { margin-block-start: var(--space-3); }
.near { --box-inset: 0px; --box-ground: transparent; }
.two, .two__part { display: grid; grid-template-columns: minmax(0, 1fr); align-content: start; gap: var(--space-2); }
@media (min-width: 1100px) { .two { grid-template-columns: minmax(0, 2fr) minmax(0, 1fr); } }
</style>
