<script setup>
/*
 * One paper on going into a market: how deep the cash goes before it carries itself, and beside it what has to be settled first with the
 * act that moves it on. Then its cases, the law, its lines, what stops it and what it takes. Other numbers can be tried without keeping
 * them, and an earlier version is read in the same shape. It approves nothing and opens nothing.
 */
import { computed, ref } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import CenterRegion from '../../../components/strategy/CenterRegion.vue';
import DecisionBar from '../../../components/strategy/DecisionBar.vue';
import EntryAsks from '../../../components/strategy/markets/EntryAsks.vue';
import EntryCash from '../../../components/strategy/markets/EntryCash.vue';
import EntryNext from '../../../components/strategy/markets/EntryNext.vue';
import EntryPaper from '../../../components/strategy/markets/EntryPaper.vue';
import EntryStops from '../../../components/strategy/markets/EntryStops.vue';
import FoldedPart from '../../../components/legal/FoldedPart.vue';
import Gripping from '../../../components/layout/Gripping.vue';
import LawCard from '../../../components/strategy/LawCard.vue';
import LegalDialog from '../../../components/legal/LegalDialog.vue';
import PageComing from '../../../components/layout/PageComing.vue';
import ProjectFigures from '../../../components/strategy/ProjectFigures.vue';
import RecordState from '../../../components/legal/RecordState.vue';
import ResourceState from '../../../components/ResourceState.vue';
import RowList from '../../../components/legal/RowList.vue';
import SaidLines from '../../../components/strategy/SaidLines.vue';
import StrategyPage from '../../../components/strategy/StrategyPage.vue';
import Tile from '../../../components/layout/Tile.vue';
import UiButton from '../../../components/UiButton.vue';
import { asWritten, inLocale } from '../../../lib/bilingual.js';
import { formatDateTime, formatFacts, formatNumber } from '../../../lib/format.js';
import { isolateFigures } from '../../../components/figureText.js';
import { useAuthStore } from '../../../stores/auth.js';
import { useDialog } from '../../../composables/useDialog.js';
import { useI18n } from '../../../i18n/index.js';
import { useMarketChoices, useMarketForms } from '../../../composables/useMarketForms.js';
import { useNarrow } from '../../../composables/useNarrow.js';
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

const isHeld = computed(() => one.value.holds_back.some((each) => each.is_in_the_way));
const toWeigh = computed(() => one.value.holds_back.filter((each) => !each.is_in_the_way));
const acts = computed(() => (!mayPrepare.value ? [] : [
    ...(one.value.state.value === 'draft' && !isHeld.value ? [{ key: 'ready', label: word('makeReady'), title: word('makeReadyTitle'), body: word('makeReadyBody'), main: true, said: word('isReady') }] : []),
    ...(one.value.state.value !== 'draft' ? [{ key: 'draft', label: word('makeDraft'), said: word('isDraft') }] : []),
    ...(one.value.state.value !== 'set_aside' ? [{ key: 'set_aside', label: t('strategy.markets.market.setAside'), title: word('setAsideTitle'), reason: true, said: word('isSetAside') }] : []),
]));
/** What moves the paper on stands beside what leads; to set it aside is quiet, at its head. */
const onward = computed(() => acts.value.filter(({ key }) => key !== 'set_aside'));
const narrow = useNarrow('row');
const quiet = computed(() => acts.value.filter(({ key }) => key === 'set_aside'));
const isDraft = computed(() => one.value.state.value === 'draft');
const act = (key, { reason }) => center.post(`/market-entries/${id.value}/decision`, { decision: key, on_version: one.value.version, ...(reason ? { because: reason } : {}) });
const revise = () => dialog.ask(forms.writeEntry((body) => center.post(`/market-entries/${id.value}/versions`, body), { version: one.value.newest }));
const tryOther = () => dialog.ask(forms.tryPlan(one.value.newest, (body) => center.post('/market-entries/trial', body), (answer) => { tried.value = answer.data.figures; }));

const versions = computed(() => one.value.versions.map((each) => ({
    key: each.version, name: word('versionOf', { n: count(each.version) }), about: [formatFacts([each.made_by ? asWritten(each.made_by) : null, formatDateTime(each.made_at, locale.value)], locale.value)],
    state: each.version === one.value.version ? word('isNewest') : null, tone: 'neutral',
})));
/** The newest and who wrote it, before the versions are opened. */
const versionsSay = computed(() => formatFacts([versions.value[0]?.name, versions.value[0]?.about[0]], locale.value));
</script>

<template>
  <RecordState page :resource="entry" :title="word('missing')" :body="word('missingBody')">
    <template #coming="{ state: comes, closed, again }"><PageComing :state="comes" :told="closed" form="step" :wide="8" :rows="[230, 120]" @retry="again" /></template>
    <StrategyPage v-if="one" :title="one.name" :subtitle="isolateFigures(word('about', { market: asWritten(marketName), n: count(earlier ?? one.version) }))">
      <template v-if="mayPrepare" #actions>
        <DecisionBar :acts="quiet" :act="act" :menu="narrow" @done="entry.load()">
          <template v-if="narrow" #more="{ close }"><button type="button" :disabled="!areReady" @click="close(); tryOther()">{{ word('tryOther') }}</button></template>
        </DecisionBar>
        <UiButton v-if="!narrow" size="sm" :disabled="!areReady" @click="tryOther">{{ word('tryOther') }}</UiButton>
        <UiButton v-if="!(isDraft && isHeld && earlier === null)" size="sm" :disabled="!areReady" @click="revise">{{ word('revise') }}</UiButton>
      </template>

      <template v-if="earlier === null">
        <Gripping form="step" stacked :wide="8" :rows="[230, 120]">
          <template #lead="{ grips }">
            <Tile rank="lead" :title="t('strategy.parts.project.figures.lowest_cash')" :wide="12" :grips="grips"><EntryCash :figures="one.newest.figures" /></Tile>
          </template>
          <template #beside="{ grips }">
            <EntryNext :entry="one" :acts="onward" :act="act" :may-prepare="mayPrepare" :is-ready="areReady" :grips="grips" @revise="revise" @done="entry.load()" />
          </template>
          <Tile v-if="toWeigh.length > 0" :title="word('toWeigh')" :wide="12"><SaidLines class="weigh" :said="toWeigh" /></Tile>
        </Gripping>
        <CenterRegion v-if="tried" :title="word('tried')" :subtitle="word('triedNote')">
          <template #actions><UiButton size="sm" variant="ghost" @click="tried = null">{{ word('forget') }}</UiButton></template>
          <ProjectFigures :figures="tried" :name="one.name" />
        </CenterRegion>
        <EntryPaper :version="one.newest" :name="one.name" :offer-name="choices.offerName">
          <template #near><CenterRegion :title="t('strategy.markets.market.law')"><LawCard :standing="one.law" /></CenterRegion></template>
        </EntryPaper>
        <CenterRegion :title="word('asks')" :subtitle="word('asksNote')"><EntryAsks :entry="one" :may-prepare="mayPrepare" @done="entry.load()" /></CenterRegion>
      </template>
      <!-- What other numbers come to, kept nowhere, beside whichever version is read. -->
      <CenterRegion v-if="earlier !== null && tried" :title="word('tried')" :subtitle="word('triedNote')">
        <template #actions><UiButton size="sm" variant="ghost" @click="tried = null">{{ word('forget') }}</UiButton></template>
        <ProjectFigures :figures="tried" :name="one.name" />
      </CenterRegion>
      <!-- A version that does not come leaves the way to the newest one, and how the paper stands. -->
      <p v-if="earlier !== null && past.data.value === null"><UiButton size="sm" @click="open(undefined)">{{ word('toNewest') }}</UiButton></p>
      <EntryNext v-if="earlier !== null && past.data.value === null" brief :entry="one" :acts="onward" :act="act" :may-prepare="mayPrepare" @done="entry.load()" />
      <ResourceState v-if="earlier !== null" :resource="past" :rows="8">
        <div v-if="past.data.value?.data" class="past">
          <Gripping form="step" stacked :wide="8" :rows="[170, 200]">
            <template #lead="{ grips }">
              <Tile rank="lead" :title="t('strategy.parts.project.figures.lowest_cash')" :wide="12" :grips="grips"><EntryCash :figures="past.data.value.data.figures" /></Tile>
            </template>
            <template #beside="{ grips }">
              <Tile hue="graphite" :title="word('versionOf', { n: count(earlier) })" :wide="12" :grips="grips">
                <p class="past__note">{{ word('pastNote') }}</p>
                <UiButton class="past__back" variant="primary" size="sm" @click="open(undefined)">{{ word('toNewest') }}</UiButton>
              </Tile>
            </template>
            <Tile :title="word('stops')" :wide="12"><EntryStops :version="past.data.value.data" :offer-name="choices.offerName" /></Tile>
            <EntryNext brief :entry="one" :acts="onward" :act="act" :may-prepare="mayPrepare" @done="entry.load()" />
          </Gripping>
          <EntryPaper :version="past.data.value.data" :name="one.name" :offer-name="choices.offerName" />
        </div>
      </ResourceState>
      <FoldedPart :label="word('versions')" :says="versionsSay">
        <p class="note">{{ word('versionsNote') }}</p>
        <RowList :rows="versions"><template #acts="{ row }"><UiButton v-if="row.key !== Number(earlier ?? one.version)" size="sm" variant="ghost" :aria-label="`${word('read')}: ${row.name}`" @click="open(row.key === one.version ? undefined : row.key)">{{ word('read') }}</UiButton></template></RowList>
      </FoldedPart>
      <SaidLines class="belongs" :said="one.note_on_sales" />
      <LegalDialog :dialog="dialog" />
    </StrategyPage>
  </RecordState>
</template>

<style scoped>
.weigh { font-size: var(--type-2); }
.past { display: grid; grid-template-columns: minmax(0, 1fr); gap: var(--space-2); }
.past__note, .note { margin: 0; font-size: var(--type-1); line-height: var(--leading-body); }
.note { padding-inline: var(--space-5); color: var(--text-3); }
.past__back { align-self: start; margin-block-start: var(--space-4); }
.belongs { padding-inline: var(--space-5); }
</style>
