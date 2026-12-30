<script setup>
/* One guardian: when it looked and looks again, what it asks, how it watches, and what it learned. */
import { computed } from 'vue';
import { useRoute } from 'vue-router';
import AlertBanner from '../../../components/AlertBanner.vue';
import CenterRegion from '../../../components/strategy/CenterRegion.vue';
import DecisionBar from '../../../components/strategy/DecisionBar.vue';
import FactList from '../../../components/legal/FactList.vue';
import GuardianHistory from '../../../components/strategy/guard/GuardianHistory.vue';
import GuardianLearned from '../../../components/strategy/guard/GuardianLearned.vue';
import GuardianQuestions from '../../../components/strategy/guard/GuardianQuestions.vue';
import LegalDialog from '../../../components/legal/LegalDialog.vue';
import OpenableLink from '../../../components/legal/OpenableLink.vue';
import ResourceState from '../../../components/ResourceState.vue';
import SourceTable from '../../../components/strategy/guard/SourceTable.vue';
import StateBlock from '../../../components/StateBlock.vue';
import StrategyPage from '../../../components/strategy/StrategyPage.vue';
import UiButton from '../../../components/UiButton.vue';
import { formatDateTime } from '../../../lib/format.js';
import { costOf, hourOf, plainOf, spanOf } from '../../../lib/strategy/guard.js';
import { lookingBody, lookingFields, lookingHeld, watchingBody, watchingFields } from '../../../lib/strategy/guardForms.js';
import { isolateFigures } from '../../../components/figureText.js';
import { sentenceOf } from '../../../lib/strategy/words.js';
import { useDialog } from '../../../composables/useDialog.js';
import { useGuardAct, usePeople } from '../../../composables/useGuardAct.js';
import { useI18n } from '../../../i18n/index.js';
import { useStrategyResource } from '../../../composables/useStrategyView.js';

const { t, tn, locale } = useI18n();
const { center, mayPrepare, mayAdminister } = useGuardAct();
const route = useRoute();
const key = computed((before) => (route.name === 'strategy.guardian' || !before ? route.params.guardian : before));
const path = computed(() => `/guard/guardians/${key.value}`);
const read = useStrategyResource((ask) => ask(path.value), { also: () => key.value });
const one = computed(() => read.data.value?.data ?? null);
const people = usePeople(() => `${path.value}/people`, () => mayAdminister.value);
const dialog = useDialog(() => read.load());

const word = (name, values) => t(`strategy.guard.guardian.${name}`, values);
const said = (what) => sentenceOf(what, locale.value);
const at = (value) => (value ? formatDateTime(value, locale.value) : null);

const standing = computed(() => {
    const { latest, is_on: isOn } = one.value;

    return [
        { key: 'state', label: word('state'), value: word(isOn ? 'on' : 'off'), sentence: true },
        { key: 'last', label: word('last'), value: latest ? word('lastBy', { day: at(latest.started_at), why: said(latest.because_said) }) : t('strategy.guard.guardians.never'), sentence: true, note: latest && latest.state !== 'done' ? said(latest.state_said) : null },
        { key: 'next', label: word('next'), value: isOn ? (one.value.is_waiting_to_look ? t('strategy.guard.guardians.waiting') : at(one.value.next_look_at)) : null, sentence: true, note: one.value.heard_since && isOn ? t('strategy.guard.guardians.heard') : null },
        { key: 'looked', label: word('looked'), value: latest ? spanOf(latest.days, locale.value) : null, sentence: true },
        { key: 'data', label: word('dataAsOf'), value: at(latest?.data_as_of), sentence: true },
    ];
});

const often = computed(() => {
    const { cadence, hour, weekday, month_day: day } = one.value.settings;
    const values = { hour: hourOf(hour), weekday: t(`strategy.guard.weekdays.${weekday}`), day };

    return word({ daily: 'oftenDaily', weekly: 'oftenWeekly', monthly: 'oftenMonthly', quarterly: 'oftenQuarterly' }[cadence], values);
});
const watches = computed(() => {
    const set = one.value.settings;
    const days = (value) => plainOf(value, locale.value);

    return [
        { key: 'often', label: word('often'), value: often.value },
        { key: 'hears', label: word('hears'), value: set.hears_changes ? word('hearsYes', { hours: days(set.rest_hours) }) : word('hearsNo') },
        { key: 'tells', label: word('tells'), value: t(`strategy.parts.severity.${set.tells_from}`) },
        { key: 'told', label: word('told'), value: one.value.told_to.map(({ name }) => name).join(locale.value === 'ar' ? '، ' : ', ') || word('toldAll') },
        { key: 'tasks', label: word('tasks'), value: word(set.opens_tasks ? 'tasksYes' : 'tasksNo') },
        { key: 'budget', label: word('aDay'), value: budget.value },
        { key: 'quiet', label: word('quiet'), value: tn('strategy.guard.guardian.quietDays', set.quiet_days) },
        { key: 'sensitivity', label: word('sensitivity'), value: t(`strategy.guard.sensitivities.${set.sensitivity}`) },
        { key: 'back', label: word('back'), value: days(set.look_back_days) },
        { key: 'ahead', label: word('ahead'), value: days(set.horizon_days) },
        { key: 'priority', label: word('priority'), value: t(`strategy.guard.priorities.${set.priority}`) },
    ].map((fact) => ({ ...fact, sentence: true }));
});

const budget = computed(() => {
    const { minutes_a_day: minutes, tasks_a_day: tasks, opens_tasks: opens } = one.value.settings;
    const said = [minutes === null ? null : tn('strategy.guard.guardian.minutesADay', minutes), tasks === null || !opens ? null : tn('strategy.guard.guardian.tasksAtMost', tasks)].filter(Boolean);

    return said.length > 0 ? said.join(' ') : word('noBudget');
});
/** What nobody told is left out, as on the phone. */
const cost = computed(() => {
    if (!one.value.costs) return '';
    const told = costOf(one.value.costs, locale.value);

    return [word(told.unit === 'minutes' ? 'costMinutes' : 'costSeconds', told), word(told.isMeasured ? 'costMeasured' : 'costEstimated'), word('costNothingOutside')].join(' ');
});
const looks = computed(() => (mayPrepare.value && one.value.is_on && !one.value.is_waiting_to_look ? [{ key: 'look', label: word('look'), said: word('looks') }] : []));
function setHow() {
    const { settings } = one.value;
    dialog.ask({ title: word('settings'), about: said(one.value.name), body: [word('settingsBody'), cost.value].filter(Boolean).join(' '), held: settings, said: word('saved'), fields: watchingFields({ word, t, people: people.value, settings }), send: (body) => center.put(path.value, watchingBody(body, settings)) }, 'how');
}
function askWhat() {
    const { settings } = one.value;
    dialog.ask({
        title: word('limits'), about: said(one.value.name), body: [word('approvalBody'), word('limitsWithin')].join(' '), size: 'lg', held: lookingHeld(settings), action: word('adopt'), said: word('requested'),
        fields: lookingFields({ word, t, settings, locale: locale.value }), send: (body) => center.post(`${path.value}/proposals`, lookingBody(body, settings)),
    }, 'what');
}
</script>

<template>
  <StateBlock v-if="read.error.value?.status === 404" state="empty" page :title="word('missing')" :body="word('missingBody')" :retryable="false" />
  <ResourceState v-else page :resource="read" :rows="8">
    <StrategyPage v-if="one" :title="said(one.name)" :subtitle="said(one.objective)">
      <template #actions><DecisionBar v-if="looks.length > 0" :acts="looks" :act="() => center.post(`${path}/look`)" @done="read.load()" /></template>
      <AlertBanner v-if="!one.is_on" :body="[word('offBody'), cost].filter(Boolean).join(' ')" />
      <AlertBanner v-else-if="one.is_late" :title="t('strategy.guard.guardians.lateOne')" :body="t('strategy.guard.guardians.lateBody')" />
      <CenterRegion :title="word('standing')">
        <FactList :facts="standing" />
        <OpenableLink class="way" :to="{ path: '/strategy/incidents', query: { guardian: one.key } }">{{ word('incidents') }}</OpenableLink>
      </CenterRegion>
      <GuardianQuestions :questions="one.settings.questions" :latest="one.latest" />
      <GuardianLearned :guardian="one" @done="read.load()" />
      <CenterRegion :title="word('watches')">
        <template v-if="mayAdminister" #actions>
          <UiButton size="sm" @click="setHow">{{ word('settings') }}</UiButton>
          <UiButton size="sm" @click="askWhat">{{ word('limits') }}</UiButton>
        </template>
        <FactList :facts="watches" />
        <p v-if="cost" class="cost">{{ isolateFigures(cost) }}</p>
      </CenterRegion>
      <CenterRegion v-if="one.latest" framed :title="word('sources')"><SourceTable :sources="one.latest.sources" /></CenterRegion>
      <GuardianHistory :guardian="one" @done="read.load()" />
      <LegalDialog :dialog="dialog" />
    </StrategyPage>
  </ResourceState>
</template>

<style scoped>
.cost { margin: var(--space-2) 0 0; max-width: 46rem; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-3); }
.way { display: inline-flex; align-items: center; min-height: 40px; font-size: var(--type-1); font-weight: 500; color: var(--text); }
</style>
