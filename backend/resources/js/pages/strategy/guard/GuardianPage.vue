<script setup>
/*
 * One guardian. What it asks and what its last look found leads, with its looks so far; beside it when it looks again. How it watches is one
 * sentence with the rest behind it, and what it learned and the data it read stand once.
 */
import { computed } from 'vue';
import { useRoute } from 'vue-router';
import CenterRegion from '../../../components/strategy/CenterRegion.vue';
import FactList from '../../../components/legal/FactList.vue';
import FoldedPart from '../../../components/legal/FoldedPart.vue';
import Gripping from '../../../components/layout/Gripping.vue';
import GuardianHistory from '../../../components/strategy/guard/GuardianHistory.vue';
import GuardianLearned from '../../../components/strategy/guard/GuardianLearned.vue';
import GuardianNext from '../../../components/strategy/guard/GuardianNext.vue';
import GuardianQuestions from '../../../components/strategy/guard/GuardianQuestions.vue';
import LegalDialog from '../../../components/legal/LegalDialog.vue';
import PageBody from '../../../components/PageBody.vue';
import PageComing from '../../../components/layout/PageComing.vue';
import ResourceState from '../../../components/ResourceState.vue';
import SourceTable from '../../../components/strategy/guard/SourceTable.vue';
import StateBlock from '../../../components/StateBlock.vue';
import StrategyPage from '../../../components/strategy/StrategyPage.vue';
import Tile from '../../../components/layout/Tile.vue';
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
const { center, mayAdminister } = useGuardAct();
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

/** What is asked first of how it watches, in one sentence each; the others lie behind a press with their values. */
const FIRST = ['often', 'hears', 'tasks'];
const briefly = computed(() => [...watches.value.filter((fact) => FIRST.includes(fact.key)).map(({ value }) => `${value}.`), word('tellsWhom', { from: t(`strategy.parts.severity.${one.value.settings.tells_from}`), who: one.value.told_to.map(({ name }) => name).join(locale.value === 'ar' ? '، ' : ', ') || word('toldAll') })]);
const behind = computed(() => watches.value.filter((fact) => ![...FIRST, 'tells', 'told'].includes(fact.key)));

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
    <template #coming="{ state: comes, closed, again }"><PageBody><PageComing :state="comes" :told="closed" form="step" :wide="8" :rows="[260, 120]" words @retry="again" /></PageBody></template>
    <StrategyPage v-if="one" :title="said(one.name)" :subtitle="said(one.objective)">
      <Gripping form="step" stacked :wide="8" :rows="[260, 120]">
        <template #lead="{ grips }"><GuardianQuestions :guardian="one" :grips="grips" /></template>
        <template #beside="{ grips }"><GuardianNext :guardian="one" :cost="cost" :grips="grips" @done="read.load()" @settings="setHow" /></template>
        <Tile v-if="one.latest" :title="word('sources')" :period="one.latest.data_as_of ? isolateFigures(`${word('dataAsOf')} ${at(one.latest.data_as_of)}`) : null" :wide="4"><SourceTable :sources="one.latest.sources" /></Tile>
      </Gripping>
      <CenterRegion :title="word('watches')">
        <template v-if="mayAdminister" #actions>
          <UiButton size="sm" @click="setHow">{{ word('settings') }}</UiButton>
          <UiButton size="sm" @click="askWhat">{{ word('limits') }}</UiButton>
        </template>
        <p class="brief">{{ isolateFigures(briefly.join(' ')) }}</p>
        <p v-if="cost" class="cost">{{ isolateFigures(cost) }}</p>
        <FoldedPart :label="word('watchesMore')"><FactList :facts="behind" /></FoldedPart>
      </CenterRegion>
      <GuardianLearned :guardian="one" @done="read.load()" />
      <GuardianHistory :guardian="one" @done="read.load()" />
      <LegalDialog :dialog="dialog" />
    </StrategyPage>
  </ResourceState>
</template>

<style scoped>
.brief { margin: 0; max-width: 60rem; font-size: var(--type-3); line-height: var(--leading-read); text-wrap: pretty; }
.cost { margin: var(--space-2) 0 0; max-width: 46rem; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-3); }
</style>
