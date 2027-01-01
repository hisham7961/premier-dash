<script setup>
/*
 * One list. What moved on it leads where something did, and otherwise when each thing on it was last seen; what is suggested for it is answered
 * on the signal, or what cannot be opened is said there. Then everything on it by name, its changes and its rules.
 */
import { computed } from 'vue';
import CenterRegion from '../../../components/strategy/CenterRegion.vue';
import ChangeRows from '../../../components/strategy/look/ChangeRows.vue';
import DecisionBar from '../../../components/strategy/DecisionBar.vue';
import FactGrid from '../../../components/legal/FactGrid.vue';
import FactList from '../../../components/legal/FactList.vue';
import FirstFew from '../../../components/FirstFew.vue';
import FoldedPart from '../../../components/legal/FoldedPart.vue';
import Gripping from '../../../components/layout/Gripping.vue';
import LegalDialog from '../../../components/legal/LegalDialog.vue';
import MovedField from '../../../components/strategy/look/MovedField.vue';
import NeedsYou from '../../../components/layout/NeedsYou.vue';
import PageComing from '../../../components/layout/PageComing.vue';
import RecordState from '../../../components/legal/RecordState.vue';
import RefusalNote from '../../../components/legal/RefusalNote.vue';
import SeenLanes from '../../../components/strategy/look/SeenLanes.vue';
import StatusChip from '../../../components/StatusChip.vue';
import StrategyPage from '../../../components/strategy/StrategyPage.vue';
import Tile from '../../../components/layout/Tile.vue';
import UiIcon from '../../../components/UiIcon.vue';
import UiButton from '../../../components/UiButton.vue';
import UseScales from '../../../components/strategy/look/UseScales.vue';
import WatchedRows from '../../../components/strategy/look/WatchedRows.vue';
import { countryName } from '../../../lib/countries.js';
import { formatList, formatNumber } from '../../../lib/format.js';
import { formatPercent } from '../../../lib/money.js';
import { inLocale } from '../../../lib/bilingual.js';
import { isolateFigures } from '../../../components/figureText.js';
import { LIST_TONES, moveOf, standOrder } from '../../../lib/strategy/look.js';
import { said } from '../../../lib/legalDuty.js';
import { sentencesOf } from '../../../lib/strategy/words.js';
import { useAct } from '../../../composables/useAct.js';
import { useAuthStore } from '../../../stores/auth.js';
import { useDialog } from '../../../composables/useDialog.js';
import { useI18n } from '../../../i18n/index.js';
import { useRoute } from 'vue-router';
import { useStrategyApi, useStrategyResource } from '../../../composables/useStrategyView.js';
import { useWatchedWords } from '../../../composables/useWatchedWords.js';
import { useWatchForms } from '../../../composables/useWatchForms.js';

const { t, locale } = useI18n();
const auth = useAuthStore();
const center = useStrategyApi();
const route = useRoute();
const { busy, refusals, run } = useAct();
const words = useWatchedWords();
const id = computed((before) => route.params.watchlist ?? before);
const list = useStrategyResource((ask) => ask(`/watchlists/${id.value}`), { also: () => id.value });
const one = computed(() => list.data.value?.data ?? null);
const meta = computed(() => list.data.value?.meta ?? null);
const mayWatch = computed(() => auth.can('strategy.manage_watchlists'));
const { listFields, heldBy, listBody, itemFields, itemBody } = useWatchForms(() => (mayWatch.value ? meta.value : null));
const dialog = useDialog(() => list.load());

const word = (key, values) => t(`strategy.look.watch.${key}`, values);
const count = (value) => formatNumber(value, { locale: locale.value });
const names = (codes, all) => (codes?.length ? formatList(codes.map((code) => countryName(code, locale.value)), locale.value) : all);

const change = () => dialog.ask(() => ({
    title: word('changeList'), size: 'lg', action: t('app.save'), said: word('savedList'), held: heldBy(one.value),
    // What the center keeps for itself has no name and no subject to choose.
    fields: listFields.value.filter(({ key }) => !one.value.is_the_centers || !(['name', 'about', 'party_id'].includes(key) || key.startsWith('of_'))),
    send: (body) => center.put(`/watchlists/${id.value}`, { ...(one.value.is_the_centers ? { name: one.value.name, about: 'company' } : {}), ...listBody(body), version: one.value.version }),
}));
const add = () => dialog.ask(() => ({ title: word('add'), size: 'lg', action: word('follow'), said: word('isFollowed'), fields: itemFields.value, send: (body) => center.post(`/watchlists/${id.value}/items`, itemBody(body)) }));

const TO = { pause: 'paused', resume: 'watched', stop: 'stopped' };
const acts = computed(() => (!mayWatch.value ? [] : [
    ...(one.value.state.code !== 'watched' ? [{ key: 'resume', label: word('resume'), main: true }] : []),
    ...(one.value.state.code === 'watched' ? [{ key: 'pause', label: word('pause'), title: word('pauseTitle', { name: inLocale(one.value, 'name', locale.value) }), body: word('pauseNote'), reason: true }] : []),
    ...(one.value.state.code !== 'stopped' ? [{ key: 'stop', label: word('stop'), title: word('stopTitle', { name: inLocale(one.value, 'name', locale.value) }), body: word('stopNote'), danger: true }] : []),
]));
const act = (key, { reason }) => center.post(`/watchlists/${id.value}/state`, { state: TO[key], ...(reason ? { because: reason } : {}) });

/** A suggestion is taken up or let go of where it stands. */
async function answer(item, state) {
    if (await run(() => center.post(`/watched/${item.id}/state`, { state }))) await list.load();
}

const its = (key) => t(`strategy.fetch.site.${key ? 'yes' : 'no'}`);
const percent = (value) => formatPercent(value, { locale: locale.value, decimals: Number(value) % 1 === 0 ? 0 : 2 });
const facts = computed(() => [
    { key: 'about', label: word('form.about'), value: [said(one.value.about, locale.value), inLocale(one.value, 'about_name', locale.value) ?? one.value.party?.name].filter(Boolean).join(': '), sentence: true },
    { key: 'owner', label: word('form.owner'), value: one.value.owner?.name ?? word('noOwner'), sentence: one.value.owner === null },
    { key: 'priority', label: word('form.priority'), value: said(one.value.priority, locale.value), sentence: true },
    { key: 'tells', label: word('form.tellsFrom'), value: said(one.value.tells_from, locale.value), sentence: true },
    { key: 'threshold', label: word('form.threshold'), value: percent(one.value.threshold), sentence: true },
    { key: 'languages', label: word('form.languages'), value: one.value.languages?.length ? formatList(one.value.languages.map((code) => t(`strategy.look.languages.${code}`)), locale.value) : null, sentence: true },
    { key: 'countries', label: word('form.countries'), value: names(one.value.countries, word('ofTheProfile')), sentence: true },
    { key: 'left_out', label: word('form.leftOut'), value: one.value.left_out?.length ? one.value.left_out.join('  ') : null },
    { key: 'suggestions', label: word('form.suggestions'), value: its(one.value.follows_suggestions), sentence: true },
]);
const use = computed(() => [{
    key: 'pages', name: word('usedNow'), used: one.value.pages_this_month, expected: one.value.pages_expected, most: one.value.pages_a_month,
    says: one.value.pages_a_month === null && one.value.pages_expected === 0 ? null : one.value.pages_a_month === null ? word('expectedOnly', { expected: count(one.value.pages_expected) }) : word('expectedOf', { expected: count(one.value.pages_expected), most: count(one.value.pages_a_month) }),
}]);
const of = (...states) => one.value.followed.filter(({ state }) => states.includes(state.code));
const followed = computed(() => of('watched', 'snoozed', 'paused').sort((some, other) => standOrder(some.stands.code) - standOrder(other.stands.code)));
const suggested = computed(() => of('suggested'));
const lanes = computed(() => followed.value.map((item) => words.lane(item, { tries: true })));
/** Few enough to stand in the drawing that leads, with nothing that moved to stand there before them. */
const isDrawn = computed(() => one.value.latest_changes.length === 0 && lanes.value.length > 0 && lanes.value.length <= 6);
const moves = computed(() => one.value.latest_changes.slice(0, 4).map((change) => moveOf(change, locale.value)));
/** What is asked of the reader here: to answer a suggestion where he may, and otherwise to know what cannot be seen. */
const asks = computed(() => (mayWatch.value && suggested.value.length > 0
    ? suggested.value.slice(0, 1).map((item) => ({ key: item.id, kind: word('suggestions'), title: item.name, note: [said(item.kind, locale.value), ...sentencesOf(item.because, locale.value)].map((line) => line.replace(/\.$/, '')).join('. '), to: `/strategy/watched/${item.id}`, item }))
    : followed.value.filter(({ stands }) => ['cannot', 'held'].includes(stands.code)).slice(0, 1).map((item) => ({ key: item.id, kind: said(item.stands, locale.value), title: item.name, note: isolateFigures(words.trouble(item) ?? words.seen(item)), to: `/strategy/watched/${item.id}`, item: null }))));
/** The other suggestions: the next few stand in the piece that leads where nothing is followed yet. */
const waiting = computed(() => suggested.value.filter(({ id }) => id !== asks.value[0]?.item?.id));
const further = computed(() => (lanes.value.length > 0 || moves.value.length > 0 ? waiting.value : waiting.value.slice(3)));
const stopped = computed(() => of('stopped'));
/** Whether what is followed has a piece of its own: then the rules stand beside it, and otherwise they have the whole width. */
const hasFollowed = computed(() => (!isDrawn.value && lanes.value.length > 0) || stopped.value.length > 0 || moves.value.length > 0);
</script>

<template>
  <RecordState page :resource="list" :title="word('missing')" :body="word('missingBody')">
    <template #coming="{ state: comes, closed, again }"><PageComing :state="comes" :told="closed" form="step" :wide="8" :rows="[176, 150]" @retry="again" /></template>
    <StrategyPage v-if="one" :title="inLocale(one, 'name', locale)" :subtitle="one.is_the_centers ? word('suggestedSubtitle') : null">
      <template v-if="mayWatch" #actions>
        <DecisionBar :acts="acts" :act="act" @done="list.load()" />
        <UiButton @click="change">{{ word('changeList') }}</UiButton>
        <UiButton v-if="one.state.code !== 'stopped'" variant="primary" @click="add">{{ word('add') }}</UiButton>
      </template>
      <section v-if="one.state.code !== 'watched'" class="stands">
        <StatusChip :tone="LIST_TONES[one.state.code]" :label="said(one.state, locale)" />
        <p v-if="one.paused_because">{{ word('pausedBecause', { because: one.paused_because }) }}</p>
      </section>

      <Gripping form="step" :rows="[176, 150]" :wide="8" :beside-first="suggested.length > 0">
        <template #lead="{ grips }">
          <Tile v-if="moves.length > 0" rank="lead" :title="word('moved')" :period="word('lastOf30')" :wide="12" :grips="grips"><MovedField :moves="moves" :label="word('moved')" /></Tile>
          <Tile v-else-if="lanes.length > 0" rank="lead" :title="word('followed')" :wide="12" :grips="grips"><SeenLanes :items="lanes.slice(0, 6)" :label="word('followed')" /></Tile>
          <Tile v-else rank="lead" :title="word('howLists')" :wide="12" :grips="grips">
            <div class="calm"><p>{{ word('noItems') }}</p><UiButton v-if="mayWatch && one.state.code !== 'stopped' && suggested.length === 0" @click="add">{{ word('add') }}</UiButton></div>
            <WatchedRows v-if="waiting.length > 0" :items="waiting.slice(0, 3)"><template v-if="mayWatch" #acts="{ item }"><UiButton size="sm" :disabled="busy" @click="answer(item, 'watched')">{{ word('follow') }}</UiButton><UiButton size="sm" variant="ghost" :disabled="busy" @click="answer(item, 'stopped')">{{ word('leave') }}</UiButton></template></WatchedRows>
          </Tile>
        </template>
        <template v-if="asks.length > 0" #beside="{ grips }">
          <NeedsYou :title="word('suggestions')" :items="asks" :nothing="word('allSeen')" :grips="grips">
            <template #acts="{ item }"><template v-if="item.item"><UiButton variant="primary" :disabled="busy" @click="answer(item.item, 'watched')">{{ word('follow') }}</UiButton><UiButton variant="ghost" :disabled="busy" @click="answer(item.item, 'stopped')">{{ word('leave') }}</UiButton></template></template>
          </NeedsYou>
        </template>
        <Tile :title="word('use')" hue="sky" :wide="12"><UseScales :scales="use" /></Tile>
      </Gripping>
      <p v-if="asks.length === 0 && suggested.length === 0 && lanes.length > 0" class="seen"><UiIcon name="done" :size="16" />{{ word('allSeen') }}</p>
      <RefusalNote :reasons="refusals" />

      <CenterRegion v-if="further.length > 0" :title="word('suggestions')" :subtitle="word('suggestionsSubtitle')">
        <FirstFew v-slot="{ rows }" :rows="further" :most="10">
          <WatchedRows :items="rows">
            <template v-if="mayWatch" #acts="{ item }">
              <UiButton size="sm" :disabled="busy" @click="answer(item, 'watched')">{{ word('follow') }}</UiButton>
              <UiButton size="sm" variant="ghost" :disabled="busy" @click="answer(item, 'stopped')">{{ word('leave') }}</UiButton>
            </template>
          </WatchedRows>
        </FirstFew>
      </CenterRegion>

      <div class="beside">
        <CenterRegion v-if="hasFollowed" :title="word('followed')">
          <FirstFew v-if="!isDrawn" v-slot="{ rows }" :rows="lanes" :most="20"><SeenLanes :items="rows" :label="word('followed')" :now="t('strategy.look.coverage.now')" /></FirstFew>
          <p v-if="lanes.length === 0" class="none">{{ word('noItems') }}</p>
          <!-- What moved leads the page as a drawing: the sentence of each, and what it rests on, is one press away. -->
          <FoldedPart v-if="moves.length > 0" :label="word('changes')" :open="one.latest_changes.length > moves.length"><ChangeRows :changes="one.latest_changes" /></FoldedPart>
          <FoldedPart v-if="stopped.length > 0" :label="word('stoppedItems', { n: count(stopped.length) })"><WatchedRows :items="stopped" /></FoldedPart>
        </CenterRegion>
        <CenterRegion :title="word('rules')"><component :is="hasFollowed ? FactList : FactGrid" :facts="facts" /></CenterRegion>
      </div>
      <LegalDialog :dialog="dialog" />
    </StrategyPage>
  </RecordState>
</template>

<style scoped>
.stands { display: flex; flex-wrap: wrap; align-items: center; gap: var(--space-2) var(--space-3); }
.stands p { margin: 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-3); }
.beside { display: grid; grid-template-columns: minmax(0, 1fr); gap: var(--space-3); }
.beside > :deep(*) { min-inline-size: 0; margin: 0; }
@media (min-width: 1240px) { .beside:has(> :nth-child(2)) { grid-template-columns: minmax(0, 8fr) minmax(0, 4fr); } }
.seen { display: flex; align-items: center; gap: var(--space-2); margin: 0; padding-inline: var(--space-2); font-size: var(--type-1); color: var(--text-2); }
.calm { display: grid; justify-items: start; gap: var(--space-3); margin-block: auto; font-size: var(--type-4); font-weight: var(--weight-figure); line-height: var(--leading-head); }
.calm p { margin: 0; }
.none { margin: 0; font-size: var(--type-1); color: var(--text-2); }
</style>
