<script setup>
/* One research: how far it is, what it took of what it was given, what it found, and each step with its words. */
import { computed } from 'vue';
import { useRoute } from 'vue-router';
import WhoWorksOn from '../../../components/workforce/shared/WhoWorksOn.vue';
import CenterRegion from '../../../components/strategy/CenterRegion.vue';
import DecisionBar from '../../../components/strategy/DecisionBar.vue';
import FactList from '../../../components/legal/FactList.vue';
import FirstFew from '../../../components/FirstFew.vue';
import GapsNote from '../../../components/strategy/GapsNote.vue';
import OpenableLink from '../../../components/legal/OpenableLink.vue';
import RecordState from '../../../components/legal/RecordState.vue';
import RowList from '../../../components/legal/RowList.vue';
import StatusChip from '../../../components/StatusChip.vue';
import StrategyPage from '../../../components/strategy/StrategyPage.vue';
import { formatDate, formatDateTime, formatList, formatNumber } from '../../../lib/format.js';
import { countryName } from '../../../lib/countries.js';
import { paidOf, RUN_TONES, STEP_TONES, whereOf } from '../../../lib/strategy/look.js';
import { said } from '../../../lib/legalDuty.js';
import { useAuthStore } from '../../../stores/auth.js';
import { useI18n } from '../../../i18n/index.js';
import { useStrategyApi, useStrategyResource } from '../../../composables/useStrategyView.js';
import { useWhileUnderWay } from '../../../composables/useWhileUnderWay.js';

const { t, tn, locale } = useI18n();
const auth = useAuthStore();
const center = useStrategyApi();
const route = useRoute();
const id = computed((before) => route.params.run ?? before);
const run = useStrategyResource((ask) => ask(`/research/runs/${id.value}`), { also: () => id.value });
const one = computed(() => run.data.value?.data ?? null);
useWhileUnderWay(() => ['waiting', 'running'].includes(one.value?.state.code), () => run.load());

const word = (key, values) => t(`strategy.look.run.${key}`, values);
const count = (value) => formatNumber(value, { locale: locale.value });
const at = (value) => (value ? formatDateTime(value, locale.value) : null);

const acts = computed(() => {
    if (!auth.can('strategy.manage_watchlists')) return [];
    const { code } = one.value.state;

    return [
        ...(['paused', 'failed', 'stopped'].includes(code) ? [{ key: 'again', label: word('again'), main: true, said: word('goesOn') }] : []),
        ...(['waiting', 'running', 'paused'].includes(code) ? [{ key: 'stop', label: word('stop'), danger: true, body: word('stopNote'), said: word('stopped') }] : []),
    ];
});
const act = (key) => center.post(`/research/runs/${id.value}/${key}`, {});

const units = computed(() => Object.keys(one.value.limits).filter((unit) => ['searches', 'pages', 'sites', 'renders'].includes(unit)).map((unit) => ({
    key: unit, label: t(`strategy.look.units.${unit}`), sentence: true, value: one.value.taken[unit] === undefined && unit === 'sites'
        ? word('upTo', { most: count(one.value.limits[unit]) }) : word('of', { n: count(one.value.taken[unit] ?? 0), most: count(one.value.limits[unit]) }),
})));
const facts = computed(() => [
    { key: 'by', label: word('by'), value: one.value.asked_by?.name ?? t('strategy.look.research.askedByItself'), sentence: one.value.asked_by === null },
    { key: 'started', label: word('started'), value: at(one.value.started_at), sentence: true },
    { key: 'ended', label: word('ended'), value: at(one.value.ended_at), sentence: true },
    { key: 'stopped_by', label: word('stoppedBy'), value: one.value.stopped_by?.name },
    { key: 'words', label: word('words'), value: one.value.aim.words?.length ? one.value.aim.words.join(locale.value === 'ar' ? '، ' : ', ') : null },
    { key: 'countries', label: word('countries'), value: one.value.aim.countries?.length ? formatList(one.value.aim.countries.map((code) => countryName(code, locale.value)), locale.value) : null, sentence: true },
    ...units.value,
    { key: 'cost', label: word('cost'), value: paidOf(one.value.cost, locale.value) ?? word('nothing'), sentence: true },
    { key: 'profile', label: word('profile'), value: one.value.profile_version === null ? null : word('version', { n: count(one.value.profile_version) }), sentence: true },
]);
const found = computed(() => one.value.found.filter(({ count: n }) => n > 0).map(({ strength, count: n }) => ({ key: strength.code, label: word('each', { what: said(strength, locale.value), n: count(n) }) })));

const steps = computed(() => one.value.steps_in_order.map((step) => ({
    key: step.position, name: step.search?.words ?? step.address ?? said(step.kind, locale.value), state: said(step.state, locale.value), tone: STEP_TONES[step.state.code],
    about: [
        [said(step.kind, locale.value), step.search ? whereOf(step.search, locale.value) : null, said(step.came_to, locale.value), step.search?.state.code === 'answered' ? tn('strategy.look.run.hits', step.search.hits.length, { n: count(step.search.hits.length) }) : null].filter(Boolean).join('. '),
        step.search ? step.search.origin.map((part) => t('strategy.look.plan.from', { text: part.text, from: said(part.from, locale.value) })).join('. ') : null,
        said(step.reason, locale.value),
        step.search?.cost ? word('paid', { sum: paidOf({ [step.search.currency]: step.search.cost }, locale.value) }) : null,
    ],
})));
const title = computed(() => t('strategy.look.research.one', { kind: said(one.value.kind, locale.value), day: formatDate(one.value.asked_on, locale.value) }));
</script>

<template>
  <RecordState page :resource="run" :title="word('missing')" :body="word('missingBody')">
    <StrategyPage v-if="one" :title="title">
      <section class="stands">
        <StatusChip :tone="RUN_TONES[one.state.code]" :label="said(one.state, locale)" />
        <p>{{ word('steps', { over: count(one.steps_over), all: count(one.steps) }) }}</p>
        <p v-if="one.reason">{{ said(one.reason, locale) }}</p>
        <p v-if="one.again_at">{{ word('againAt', { when: at(one.again_at) }) }}</p>
      </section>
      <WhoWorksOn kind="study" :which="one.id" />
      <DecisionBar :acts="acts" :act="act" @done="run.load()" />
      <p v-if="one.is_exploratory" class="note">{{ t('strategy.look.exploratory') }}</p>
      <GapsNote v-if="one.is_exploratory && one.gaps.length > 0" :gaps="one.gaps" />

      <CenterRegion :title="word('found')" :is-empty="() => found.length === 0" :empty="word(['waiting', 'running', 'paused'].includes(one.state.code) ? 'nothingYet' : 'nothingFound')">
        <p class="found">{{ formatList(found.map(({ label }) => label), locale) }}</p>
        <OpenableLink class="way" :to="{ path: '/strategy/finds', query: { run_id: String(one.id) } }">{{ word('toFinds') }}</OpenableLink>
      </CenterRegion>

      <CenterRegion :title="word('about')"><FactList :facts="facts" /></CenterRegion>

      <CenterRegion :title="word('stepsTitle')" :subtitle="word('stepsSubtitle')" :is-empty="() => steps.length === 0">
        <FirstFew v-slot="{ rows }" :rows="steps" :most="15"><RowList :rows="rows" /></FirstFew>
      </CenterRegion>
    </StrategyPage>
  </RecordState>
</template>

<style scoped>
.stands { display: flex; flex-wrap: wrap; align-items: center; gap: var(--space-2) var(--space-3); }
.stands p { margin: 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-muted); }
.note { margin: 0; max-width: 46rem; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-muted); }
.found { margin: 0; font-size: var(--type-2); font-weight: 500; line-height: var(--leading-body); color: var(--text); }
.way { display: inline-flex; align-items: center; min-height: 40px; font-size: var(--type-1); font-weight: 500; color: var(--brand-ink); }
</style>
