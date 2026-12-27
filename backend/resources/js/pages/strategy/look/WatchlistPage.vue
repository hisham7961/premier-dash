<script setup>
/* One list: what it is about and what it may take, what is followed on it, what the center suggests for it, and what changed. */
import { computed } from 'vue';
import { useRoute } from 'vue-router';
import CenterRegion from '../../../components/strategy/CenterRegion.vue';
import ChangeRows from '../../../components/strategy/look/ChangeRows.vue';
import DecisionBar from '../../../components/strategy/DecisionBar.vue';
import FactList from '../../../components/legal/FactList.vue';
import FirstFew from '../../../components/FirstFew.vue';
import FoldedPart from '../../../components/legal/FoldedPart.vue';
import LegalDialog from '../../../components/legal/LegalDialog.vue';
import NothingYet from '../../../components/legal/NothingYet.vue';
import RecordState from '../../../components/legal/RecordState.vue';
import RefusalNote from '../../../components/legal/RefusalNote.vue';
import StatusChip from '../../../components/StatusChip.vue';
import StrategyPage from '../../../components/strategy/StrategyPage.vue';
import UiButton from '../../../components/UiButton.vue';
import WatchedRows from '../../../components/strategy/look/WatchedRows.vue';
import { countryName } from '../../../lib/countries.js';
import { formatList, formatNumber } from '../../../lib/format.js';
import { formatPercent } from '../../../lib/money.js';
import { inLocale } from '../../../lib/bilingual.js';
import { LIST_TONES } from '../../../lib/strategy/look.js';
import { said } from '../../../lib/legalDuty.js';
import { useAct } from '../../../composables/useAct.js';
import { useAuthStore } from '../../../stores/auth.js';
import { useDialog } from '../../../composables/useDialog.js';
import { useI18n } from '../../../i18n/index.js';
import { useStrategyApi, useStrategyResource } from '../../../composables/useStrategyView.js';
import { useWatchForms } from '../../../composables/useWatchForms.js';

const { t, locale } = useI18n();
const auth = useAuthStore();
const center = useStrategyApi();
const route = useRoute();
const { busy, refusals, run } = useAct();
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

const facts = computed(() => [
    { key: 'about', label: word('form.about'), value: [said(one.value.about, locale.value), inLocale(one.value, 'about_name', locale.value) ?? one.value.party?.name].filter(Boolean).join(': '), sentence: true },
    { key: 'owner', label: word('form.owner'), value: one.value.owner?.name ?? word('noOwner'), sentence: one.value.owner === null },
    { key: 'priority', label: word('form.priority'), value: said(one.value.priority, locale.value), sentence: true },
    { key: 'tells', label: word('form.tellsFrom'), value: said(one.value.tells_from, locale.value), sentence: true },
    { key: 'threshold', label: word('form.threshold'), value: formatPercent(one.value.threshold, { locale: locale.value, decimals: Number(one.value.threshold) % 1 === 0 ? 0 : 2 }), sentence: true },
    { key: 'pages', label: word('pagesTitle'), sentence: true, value: one.value.pages_a_month === null
        ? word('pagesUsed', { n: count(one.value.pages_this_month), expected: count(one.value.pages_expected) })
        : word('pagesOf', { n: count(one.value.pages_this_month), most: count(one.value.pages_a_month), expected: count(one.value.pages_expected) }) },
    { key: 'languages', label: word('form.languages'), value: one.value.languages?.length ? formatList(one.value.languages.map((code) => t(`strategy.look.languages.${code}`)), locale.value) : null, sentence: true },
    { key: 'countries', label: word('form.countries'), value: names(one.value.countries, word('ofTheProfile')), sentence: true },
    { key: 'left_out', label: word('form.leftOut'), value: one.value.left_out?.length ? one.value.left_out.join('  ') : null },
    { key: 'suggestions', label: word('form.suggestions'), value: t(one.value.follows_suggestions ? 'strategy.fetch.site.yes' : 'strategy.fetch.site.no'), sentence: true },
]);
const of = (...states) => one.value.followed.filter(({ state }) => states.includes(state.code));
const followed = computed(() => of('watched', 'snoozed', 'paused'));
const suggested = computed(() => of('suggested'));
const stopped = computed(() => of('stopped'));
</script>

<template>
  <RecordState page :resource="list" :title="word('missing')" :body="word('missingBody')">
    <StrategyPage v-if="one" :title="inLocale(one, 'name', locale)" :subtitle="one.is_the_centers ? word('suggestedSubtitle') : null">
      <template v-if="mayWatch" #actions>
        <UiButton @click="change">{{ word('changeList') }}</UiButton>
        <UiButton v-if="one.state.code !== 'stopped'" variant="primary" @click="add">{{ word('add') }}</UiButton>
      </template>
      <section class="stands">
        <StatusChip :tone="LIST_TONES[one.state.code]" :label="said(one.state, locale)" />
        <p v-if="one.paused_because">{{ word('pausedBecause', { because: one.paused_because }) }}</p>
        <DecisionBar :acts="acts" :act="act" @done="list.load()" />
      </section>
      <RefusalNote :reasons="refusals" />

      <CenterRegion v-if="suggested.length > 0" :title="word('suggestions')" :subtitle="word('suggestionsSubtitle')">
        <FirstFew v-slot="{ rows }" :rows="suggested" :most="10">
          <WatchedRows :items="rows">
            <template v-if="mayWatch" #acts="{ item }">
              <UiButton size="sm" variant="primary" :disabled="busy" @click="answer(item, 'watched')">{{ word('follow') }}</UiButton>
              <UiButton size="sm" variant="ghost" :disabled="busy" @click="answer(item, 'stopped')">{{ word('leave') }}</UiButton>
            </template>
          </WatchedRows>
        </FirstFew>
      </CenterRegion>

      <CenterRegion :title="word('followed')">
        <FirstFew v-if="followed.length > 0" v-slot="{ rows }" :rows="followed" :most="20"><WatchedRows :items="rows" /></FirstFew>
        <NothingYet v-else :text="word('noItems')"><UiButton v-if="mayWatch && one.state.code !== 'stopped'" size="sm" @click="add">{{ word('add') }}</UiButton></NothingYet>
        <FoldedPart v-if="stopped.length > 0" :label="word('stoppedItems', { n: count(stopped.length) })"><WatchedRows :items="stopped" /></FoldedPart>
      </CenterRegion>

      <CenterRegion :title="word('changes')" :subtitle="word('lastOf30')" :is-empty="() => one.latest_changes.length === 0" :empty="word('noChanges')"><ChangeRows :changes="one.latest_changes" /></CenterRegion>
      <CenterRegion :title="word('rules')"><FactList :facts="facts" /></CenterRegion>
      <LegalDialog :dialog="dialog" />
    </StrategyPage>
  </RecordState>
</template>

<style scoped>
.stands { display: flex; flex-wrap: wrap; align-items: center; gap: var(--space-2) var(--space-3); }
.stands p { margin: 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-muted); }
</style>
