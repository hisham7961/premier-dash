<script setup>
/*
 * One paper on going into a market: what holds it back first, then what it comes to, what it takes and what
 * the law asks for. Other numbers can be tried without keeping them. It approves nothing and opens nothing.
 */
import { computed, ref } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import CenterRegion from '../../../components/strategy/CenterRegion.vue';
import DecisionBar from '../../../components/strategy/DecisionBar.vue';
import FormerAnswers from '../../../components/strategy/FormerAnswers.vue';
import EntryAsks from '../../../components/strategy/markets/EntryAsks.vue';
import EntryPaper from '../../../components/strategy/markets/EntryPaper.vue';
import LawCard from '../../../components/strategy/LawCard.vue';
import LegalDialog from '../../../components/legal/LegalDialog.vue';
import ProjectFigures from '../../../components/strategy/ProjectFigures.vue';
import RecordState from '../../../components/legal/RecordState.vue';
import RowList from '../../../components/legal/RowList.vue';
import SaidLines from '../../../components/strategy/SaidLines.vue';
import StatusChip from '../../../components/StatusChip.vue';
import StrategyPage from '../../../components/strategy/StrategyPage.vue';
import UiButton from '../../../components/UiButton.vue';
import { asWritten, inLocale } from '../../../lib/bilingual.js';
import { formatDateTime, formatFacts, formatNumber } from '../../../lib/format.js';
import { isolateFigures } from '../../../components/figureText.js';
import { labelOf, STATE_TONES } from '../../../lib/strategy/markets.js';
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
const id = computed((before) => route.params.entry ?? before);
const entry = useStrategyResource((ask) => ask(`/market-entries/${id.value}`), { also: () => id.value });
const dialog = useDialog(() => entry.load());
/** What came of other numbers, kept nowhere but here. */
const tried = ref(null);

const word = (key, values) => t(`strategy.markets.entry.${key}`, values);
const count = (value) => formatNumber(value, { locale: locale.value });
const one = computed(() => entry.data.value?.data ?? null);
const marketName = computed(() => inLocale(one.value.market, 'name', locale.value));
const mayPrepare = computed(() => auth.can('strategy.prepare'));
const areReady = computed(() => choices.resource.data.value !== null);

/** An earlier version somebody opened, as it was worked out then. */
const earlier = computed(() => (route.query.version && /^\d+$/.test(route.query.version) && Number(route.query.version) !== one.value?.version ? route.query.version : null));
const past = useStrategyResource((ask) => ask(`/market-entries/${id.value}/versions/${earlier.value}`), { ready: () => earlier.value !== null, also: () => [id.value, earlier.value] });
const open = (version) => router.replace({ query: { ...route.query, version } });

const inTheWay = computed(() => one.value.holds_back.filter((each) => each.is_in_the_way));
const toWeigh = computed(() => one.value.holds_back.filter((each) => !each.is_in_the_way));
const acts = computed(() => (!mayPrepare.value ? [] : [
    ...(one.value.state.value === 'draft' && inTheWay.value.length === 0 ? [{ key: 'ready', label: word('makeReady'), title: word('makeReadyTitle'), body: word('makeReadyBody'), main: true, said: word('isReady') }] : []),
    ...(one.value.state.value !== 'draft' ? [{ key: 'draft', label: word('makeDraft'), said: word('isDraft') }] : []),
    ...(one.value.state.value !== 'set_aside' ? [{ key: 'set_aside', label: t('strategy.markets.market.setAside'), title: word('setAsideTitle'), reason: true, said: word('isSetAside') }] : []),
]));
const act = (key, { reason }) => center.post(`/market-entries/${id.value}/decision`, { decision: key, on_version: one.value.version, ...(reason ? { because: reason } : {}) });
const revise = () => dialog.ask(forms.writeEntry((body) => center.post(`/market-entries/${id.value}/versions`, body), { version: one.value.newest }));
const tryOther = () => dialog.ask(forms.tryPlan(one.value.newest, (body) => center.post('/market-entries/trial', body), (answer) => { tried.value = answer.data.figures; }));

const versions = computed(() => one.value.versions.map((each) => ({
    key: each.version, name: word('versionOf', { n: count(each.version) }), about: [formatFacts([each.made_by ? asWritten(each.made_by) : null, formatDateTime(each.made_at, locale.value)], locale.value)],
    state: each.version === one.value.version ? word('isNewest') : null, tone: 'neutral',
})));
</script>

<template>
  <RecordState page :resource="entry" :title="word('missing')" :body="word('missingBody')">
    <StrategyPage v-if="one" :title="one.name" :subtitle="isolateFigures(word('about', { market: asWritten(marketName), n: count(one.version) }))">
      <template v-if="mayPrepare" #actions>
        <UiButton :disabled="!areReady" @click="tryOther">{{ word('tryOther') }}</UiButton>
        <UiButton variant="primary" :disabled="!areReady" @click="revise">{{ word('revise') }}</UiButton>
      </template>
      <section class="stands">
        <StatusChip :tone="STATE_TONES[one.state.value]" :label="labelOf(one.state, locale)" />
        <p v-if="one.decided_by">{{ isolateFigures(formatFacts([asWritten(one.decided_by), formatDateTime(one.decided_at, locale)], locale)) }}</p>
        <p v-if="one.decided_because"><bdi>{{ one.decided_because }}</bdi></p>
        <DecisionBar :acts="acts" :act="act" @done="entry.load()" />
        <FormerAnswers :answers="one.answered_before" />
        <SaidLines class="stands__note" :said="one.note_on_approval" />
      </section>

      <div v-if="earlier === null" class="beside">
        <CenterRegion :title="word('holdsBack')" :is-empty="() => one.holds_back.length === 0" :empty="word('nothingHolds')">
          <SaidLines :said="inTheWay" :title="inTheWay.length > 0 ? word('inTheWay') : null" tone="danger" />
          <SaidLines class="weigh" :said="toWeigh" :title="toWeigh.length > 0 ? word('toWeigh') : null" />
        </CenterRegion>
        <CenterRegion :title="t('strategy.markets.market.law')"><LawCard :standing="one.law" /></CenterRegion>
      </div>
      <CenterRegion v-if="tried" :title="word('tried')" :subtitle="word('triedNote')">
        <template #actions><UiButton size="sm" variant="ghost" @click="tried = null">{{ word('forget') }}</UiButton></template>
        <ProjectFigures :figures="tried" :name="one.name" />
      </CenterRegion>

      <template v-if="earlier !== null">
        <CenterRegion :title="word('versionOf', { n: count(earlier) })" :subtitle="word('pastNote')" :resource="past">
          <template #actions><UiButton size="sm" @click="open(undefined)">{{ word('toNewest') }}</UiButton></template>
        </CenterRegion>
        <EntryPaper v-if="past.data.value?.data" :version="past.data.value.data" :name="one.name" :offer-name="choices.offerName" />
      </template>
      <template v-else>
        <EntryPaper :version="one.newest" :name="one.name" :offer-name="choices.offerName" />
        <CenterRegion :title="word('asks')" :subtitle="word('asksNote')"><EntryAsks :entry="one" :may-prepare="mayPrepare" @done="entry.load()" /></CenterRegion>
      </template>
      <CenterRegion :title="word('versions')" :subtitle="word('versionsNote')">
        <RowList :rows="versions"><template #acts="{ row }"><UiButton v-if="row.key !== Number(earlier ?? one.version)" size="sm" variant="ghost" :aria-label="`${word('read')}: ${row.name}`" @click="open(row.key === one.version ? undefined : row.key)">{{ word('read') }}</UiButton></template></RowList>
      </CenterRegion>
      <SaidLines :said="one.note_on_sales" />
      <LegalDialog :dialog="dialog" />
    </StrategyPage>
  </RecordState>
</template>

<style scoped>
.stands { display: flex; flex-wrap: wrap; align-items: center; gap: var(--space-2) var(--space-3); }
.stands p { margin: 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-muted); }
.stands__note { flex-basis: 100%; }
.weigh { margin-block-start: var(--space-3); }
.beside { display: grid; grid-template-columns: minmax(0, 1fr); gap: var(--space-5); }
@media (min-width: 960px) { .beside { grid-template-columns: repeat(2, minmax(0, 1fr)); } }
</style>
