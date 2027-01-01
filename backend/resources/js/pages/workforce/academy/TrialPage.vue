<script setup>
/*
 * One test. Every exercise is a part of the arc, and the whole arc is the goal; a part leads to its answer. Beside it what the test
 * lets the employee do and what is still missing. Then what was not right with what had to come beside what came, what could not
 * be run, and what was right as lines that open. While it runs the page asks again by itself.
 */
import { computed } from 'vue';
import { useRoute } from 'vue-router';
import FigureText from '../../../components/ui/FigureText.vue';
import Gripping from '../../../components/layout/Gripping.vue';
import OpenableLink from '../../../components/legal/OpenableLink.vue';
import PageComing from '../../../components/layout/PageComing.vue';
import RecordState from '../../../components/legal/RecordState.vue';
import SkillNames from '../../../components/workforce/academy/SkillNames.vue';
import TaskArc from '../../../components/marks/TaskArc.vue';
import Tile from '../../../components/layout/Tile.vue';
import TrialAnswer from '../../../components/workforce/academy/TrialAnswer.vue';
import WhoFace from '../../../components/workforce/shared/WhoFace.vue';
import WorkforcePage from '../../../components/workforce/WorkforcePage.vue';
import WorkforceRegion from '../../../components/workforce/WorkforceRegion.vue';
import { asWritten, inLocale } from '../../../lib/bilingual.js';
import { formatDate, formatDateTime } from '../../../lib/format.js';
import { glide } from '../../../lib/motion.js';
import { isUnderWay } from '../../../lib/workforce/academy.js';
import { isolateFigures } from '../../../components/figureText.js';
import { useI18n } from '../../../i18n/index.js';
import { useWhileUnderWay } from '../../../composables/useWhileUnderWay.js';
import { useWorkforceResource } from '../../../composables/useWorkforceView.js';
import { whoOf } from '../../../lib/workforce/staff.js';

const { t, locale } = useI18n();
const word = (key, values) => t(`workforce.academy.trial.${key}`, values);
const id = Number(useRoute().params.trial);
const read = useWorkforceResource((ask) => ask(`/academy/trials/${id}`));
const trial = computed(() => read.data.value?.data ?? null);
const runs = computed(() => Boolean(trial.value) && isUnderWay(trial.value));
useWhileUnderWay(() => runs.value, () => read.again(), 2000);

const title = computed(() => (trial.value ? `${t('workforce.academy.pages.trial')}: ${asWritten(inLocale(trial.value.employee, 'name', locale.value))}` : t('workforce.academy.pages.trial')));
const subtitle = computed(() => (trial.value ? isolateFigures(word('subtitle', {
    n: trial.value.version?.number ?? '', who: asWritten(trial.value.asked_by?.name), when: formatDateTime(trial.value.asked_at, locale.value),
})) : null));
const of = (state) => trial.value.answers.filter((one) => one.state.key === state);
const says = computed(() => {
    const { why, is_whole: isWhole, holds_until: day, ran_out: over, passed, covers } = trial.value;

    return [
        why?.[locale.value], isWhole ? null : word('chosen'), isWhole && passed === false && covers.length > 0 ? word('notPassed') : null,
        day && isWhole ? word(over ? 'ranOut' : 'until', { day: formatDate(day, locale.value) }) : null,
    ].filter(Boolean);
});
const ORDER = ['right', 'wrong', 'not_run'];
/** What was right stands together from the start of the arc, so that how far it came is one stretch. */
const tasks = computed(() => ORDER.flatMap((state) => of(state).map((one) => ({ key: one.exercise, name: one.title[locale.value], state, stateName: one.state[locale.value], group: state }))));
const others = computed(() => [['wrong', trial.value.counts.wrong], ['notRun', trial.value.counts.not_run]].filter(([, count]) => count > 0));
/** Nothing was worked through at all: then no nought leads, for nobody counted one. */
const isUntried = computed(() => trial.value.counts.right + trial.value.counts.wrong === 0 && tasks.value.length > 0);
const isShort = computed(() => trial.value.is_whole && trial.value.skills_not_covered.length > 0);
const open = (key) => {
    const answer = document.getElementById(`an-${key}`);
    if (answer?.tagName === 'DETAILS') answer.setAttribute('open', '');
    answer?.scrollIntoView({ block: 'center', behavior: glide() });
    answer?.focus({ preventScroll: true });
};
</script>

<template>
  <WorkforcePage :title="title" :subtitle="subtitle">
    <RecordState :resource="read" :title="word('gone')" :body="word('goneBody')">
      <template #coming="{ state, closed, again }"><PageComing :state="state" :told="closed" :rows="[220, 180]" @retry="again" /></template>
      <div v-if="trial" class="trial">
        <Gripping :wide="7" :rows="[220, 180]" :form="trial.is_whole && !runs ? 'step' : 'plain'">
          <template #lead="{ grips }">
            <Tile rank="lead" :wide="12" :title="word(runs ? 'runsNow' : 'everyThing')" :grips="grips">
              <div v-if="runs" class="trial__runs" role="status"><WhoFace :who="whoOf(trial.employee)" :size="120" /><div><strong>{{ trial.verdict[locale] }}</strong><p>{{ word('runningBody') }}</p><p class="trial__ways"><OpenableLink :to="`/workforce/academy/employees/${trial.employee.id}`">{{ word('toEmployee') }}</OpenableLink><OpenableLink v-if="trial.advice" :to="trial.advice.to">{{ t('workforce.parts.events.advised', { advice: trial.advice.kind[locale] }) }}</OpenableLink></p></div></div>
              <div v-else class="trial__arc">
                <TaskArc v-if="tasks.length > 0" :label="word('everyThing')" :items="tasks" :size="520" :thick="58" @pick="open">
                  <span class="trial__count big"><FigureText :value="isUntried ? trial.counts.not_run : trial.counts.right" kind="count" /></span>
                  <span class="trial__of">{{ isUntried ? word('notRun') : isolateFigures(word('ofAll', { n: tasks.length })) }}</span>
                </TaskArc>
                <p v-else>{{ word('notRunNote') }}</p>
                <p v-if="others.length > 0 && !isUntried" class="trial__key"><span v-for="[key, count] in others" :key="key" :class="`is-${key}`"><i aria-hidden="true" />{{ word(key) }} <strong>{{ isolateFigures(String(count)) }}</strong></span></p>
              </div>
              <template #foot><p class="trial__note">{{ word('invented') }}</p></template>
            </Tile>
          </template>
          <template v-if="!runs" #beside="{ grips }">
            <Tile :hue="isShort ? 'lime' : trial.is_whole && trial.passed ? 'teal' : null" :wide="12" :title="t('workforce.academy.pages.trial')" :grips="trial.is_whole ? grips : {}">
              <div class="trial__verdict">
                <!-- How it went is the largest word beside the arc. -->
                <strong class="trial__said">{{ trial.verdict[locale] }}</strong>
                <template v-if="isShort"><h3>{{ word('stillOpen') }}</h3><SkillNames :skills="trial.skills_not_covered" open /></template>
                <p v-for="line in says" :key="line">{{ isolateFigures(line) }}</p>
                <p class="trial__ways">
                  <OpenableLink :to="`/workforce/employees/${trial.employee.id}`"><WhoFace :who="whoOf(trial.employee)" :size="28" /><bdi>{{ inLocale(trial.employee, 'name', locale) }}</bdi></OpenableLink>
                  <OpenableLink :to="`/workforce/academy/employees/${trial.employee.id}`">{{ word('toEmployee') }}</OpenableLink>
                  <OpenableLink v-if="trial.advice" :to="trial.advice.to">{{ t('workforce.parts.events.advised', { advice: trial.advice.kind[locale] }) }}</OpenableLink>
                </p>
              </div>
            </Tile>
          </template>
          <Tile v-if="!runs && trial.is_whole" :title="word('lets')"><SkillNames v-if="trial.covers.length > 0" :skills="trial.covers" /><p v-else class="trial__note">{{ t('workforce.academy.employee.nothingYet') }}</p></Tile>
        </Gripping>
        <template v-if="!runs">
          <WorkforceRegion v-if="of('wrong').length > 0" :title="word('wrongOnes')"><div class="trial__wrong"><TrialAnswer v-for="one in of('wrong')" :key="one.exercise" :answer="one" /></div></WorkforceRegion>
          <WorkforceRegion v-if="of('not_run').length > 0" :title="word('notRunOnes')" :subtitle="word('notRunNote')"><div class="trial__lines"><TrialAnswer v-for="one in of('not_run')" :key="one.exercise" :answer="one" /></div></WorkforceRegion>
          <WorkforceRegion v-if="of('right').length > 0" :title="word('rightTitle')"><div class="trial__lines"><TrialAnswer v-for="one in of('right')" :key="one.exercise" :answer="one" /></div></WorkforceRegion>
        </template>
      </div>
    </RecordState>
  </WorkforcePage>
</template>

<style scoped>
.trial { display: grid; grid-template-columns: minmax(0, 1fr); gap: var(--space-2); }
.trial p { margin: 0; line-height: var(--leading-body); }
.trial__arc { display: grid; justify-items: center; gap: var(--space-4); padding-block-start: var(--space-2); }
.trial__count { font-size: var(--type-7); }
.trial__of { padding-block-end: var(--space-2); font-size: var(--type-2); color: var(--text-2); }
.trial__key { display: flex; flex-wrap: wrap; gap: var(--space-1) var(--space-5); font-size: var(--type-1); color: var(--text-2); }
.trial__key span { display: inline-flex; align-items: center; gap: var(--space-2); }
.trial__key i { inline-size: 18px; block-size: 11px; border-radius: var(--corner-mark); background: var(--coral); }
.trial__key .is-notRun i { background: none; box-shadow: inset 0 0 0 1.5px var(--rest-lit); }
.trial__key strong { font-size: var(--type-3); font-weight: var(--weight-name); color: var(--text); }
.trial__runs { display: flex; flex-wrap: wrap; align-items: center; gap: var(--space-5); }
.trial__runs > div { flex: 1 1 16rem; display: grid; gap: var(--space-2); }
.trial__runs strong { font-size: var(--figure-large); font-weight: var(--weight-lead); line-height: var(--leading-head); }
.trial__note { font-size: var(--type-1); color: var(--text-3); }
.trial__verdict { display: grid; align-content: start; gap: var(--space-3); font-size: var(--type-1); }
.trial__said { font-size: var(--figure-large); font-weight: var(--weight-lead); line-height: var(--leading-head); }
.trial__verdict h3 { margin: 0; font-size: var(--type-1); font-weight: var(--weight-word); }
.trial__ways { display: flex; flex-wrap: wrap; gap: 0 var(--space-5); }
.trial__ways a { display: inline-flex; align-items: center; gap: var(--space-2); min-height: 40px; font-weight: var(--weight-name); color: inherit; text-decoration-line: underline; }
.trial__wrong { display: grid; grid-template-columns: repeat(auto-fit, minmax(min(100%, 26rem), 1fr)); gap: var(--space-4) var(--space-7); }
.trial__lines { display: grid; grid-template-columns: repeat(auto-fill, minmax(min(100%, 24rem), 1fr)); align-items: start; gap: 0 var(--space-7); }
</style>
