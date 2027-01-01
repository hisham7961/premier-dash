<script setup>
/*
 * What one AI employee may do here and what it still has to show. Its exercises stand round its face as the last answers left them;
 * on the signal is the test, with what follows from it said before the button. Under them every exercise by skill, the protections
 * apart because one that fails closes them all, then what this office added and the tests before.
 */
import { computed, ref } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import AddedByOffice from '../../../components/workforce/academy/AddedByOffice.vue';
import AdviceReasons from '../../../components/workforce/quality/AdviceReasons.vue';
import ExerciseRows from '../../../components/workforce/academy/ExerciseRows.vue';
import Gripping from '../../../components/layout/Gripping.vue';
import OpenableLink from '../../../components/legal/OpenableLink.vue';
import PageComing from '../../../components/layout/PageComing.vue';
import RecordState from '../../../components/legal/RecordState.vue';
import RefusalNote from '../../../components/legal/RefusalNote.vue';
import StateMark from '../../../components/workforce/shared/StateMark.vue';
import TestedOn from '../../../components/workforce/academy/TestedOn.vue';
import TestsBefore from '../../../components/workforce/academy/TestsBefore.vue';
import Tile from '../../../components/layout/Tile.vue';
import UiButton from '../../../components/UiButton.vue';
import WorkforcePage from '../../../components/workforce/WorkforcePage.vue';
import WorkforceRegion from '../../../components/workforce/WorkforceRegion.vue';
import { inLocale } from '../../../lib/bilingual.js';
import { isolateFigures } from '../../../components/figureText.js';
import { markOf } from '../../../lib/workforce/academy.js';
import { useAdvice } from '../../../composables/useAdvice.js';
import { useAct } from '../../../composables/useAct.js';
import { useI18n } from '../../../i18n/index.js';
import { useWhileUnderWay } from '../../../composables/useWhileUnderWay.js';
import { useWorkforceApi, useWorkforceResource } from '../../../composables/useWorkforceView.js';

const { t, tn, locale } = useI18n();
const word = (key, values) => t(`workforce.academy.employee.${key}`, values);
const router = useRouter();
const id = Number(useRoute().params.deployment);
const office = useWorkforceApi();
const read = useWorkforceResource((ask) => ask(`/academy/employees/${id}`));
const one = computed(() => read.data.value?.data ?? null);
const { busy, refusals, run } = useAct();
useWhileUnderWay(() => Boolean(one.value?.under_way), () => read.again(), 3000);

/** Where an advice led here, what speaks for it stands over the exercises. The test is begun by a person. */
const advised = useAdvice();
advised.begin(() => {});

const isDraft = computed(() => one.value?.version.state === 'draft');
const test = () => run(async () => {
    const { data } = await office.post(`/academy/employees/${id}/trials`, { version_id: one.value.version.id });
    await advised.done();
    router.push(`/workforce/academy/trials/${data.id}`);
});
const missing = computed(() => {
    const covered = one.value.holds.covers.map(({ key }) => key);

    return one.value.skills.map(({ skill }) => skill).filter(({ key }) => !covered.includes(key));
});
/** That the version is still a draft is said on the signal, beside the way to hand it in. */
const says = computed(() => {
    const { holds, trial, skills } = one.value;

    return [
        holds.was_tried ? null : holds.why?.[locale.value] ?? word('never'),
        holds.was_tried && !trial ? word('earlier') : null,
        trial?.why?.[locale.value] ?? null,
        holds.was_tried && skills.length > 0 && missing.value.length === 0 ? word('allOfIt') : null,
    ].filter((line, at, all) => line && all.indexOf(line) === at);
});
/** How many were right, and out of how many: of a skill and of the protections, in words beside their marks. */
const right = (exercises) => exercises.filter(({ last }) => last?.state.key === 'right').length;
const progress = (exercises) => (exercises.length === 0 ? word('noSkillExercise') : word(exercises.some(({ last }) => last) ? 'progress' : 'progressNone', { right: right(exercises), of: exercises.length }));
/** Where no exercise at all was tried that is said once, and not again at every skill. */
const wasTried = computed(() => [...one.value.skills.flatMap(({ exercises }) => exercises), ...one.value.gates].some(({ last }) => last));
const role = computed(() => one.value.curriculum.role?.name[locale.value] ?? null);
/** What the test is made of, said before it is begun. */
const terms = computed(() => [
    [word('count'), String(one.value.curriculum.counts.exercises)], [word('holdsFor'), tn('workforce.academy.employee.days', one.value.curriculum.holds_days)], [word('version'), String(one.value.version.number)],
]);
const parts = computed(() => [
    ...one.value.skills.map(({ skill, exercises }) => ({ key: skill.key, name: skill.name[locale.value], exercises, isMissing: missing.value.some(({ key }) => key === skill.key) })),
].sort((a, b) => Number(b.isMissing) - Number(a.isMissing)));
const hasAdded = computed(() => one.value.curriculum.added.length > 0);
/** How many tests there were before, once `TestsBefore` has asked. */
const earlier = ref(null);
const title = computed(() => inLocale(one.value?.employee, 'name', locale.value) ?? t('workforce.academy.pages.academyEmployee'));
</script>

<template>
  <WorkforcePage :title="title" :subtitle="one ? role : null" :whose="one ? t('workforce.academy.pages.academyEmployee') : null">
    <template v-if="one" #actions><OpenableLink class="begin__way" :to="`/workforce/employees/${id}`">{{ t('workforce.studio.build.employee') }}</OpenableLink></template>
    <RecordState :resource="read" :title="word('gone')" :body="word('goneBody')">
      <template #coming="{ state, closed, again }"><PageComing :state="state" :told="closed" :wide="8" :rows="[230, 170]" @retry="again" /></template>
      <div v-if="one" class="learns">
        <RefusalNote :reasons="refusals" />
        <AdviceReasons v-if="advised.advice.value" :reasons="advised.reasons()" />
        <Gripping :wide="8" :rows="[230, 170]">
          <template #lead="{ grips }"><Tile rank="lead" :wide="12" :title="word('holds')" :grips="grips"><TestedOn :one="one" :missing="missing" /></Tile></template>
          <template #beside="{ grips }">
            <Tile :rank="one.under_way || isDraft || one.may.try ? 'signal' : null" :wide="12" :title="word(one.under_way ? 'asked' : 'about')" :grips="grips">
              <div class="begin">
                <p v-if="one.under_way" role="status">{{ word('running') }}</p>
                <p v-else>{{ word(isDraft ? 'draft' : 'testNote') }}</p>
                <dl><div v-for="[label, value] in terms" :key="label"><dt>{{ label }}</dt><dd>{{ isolateFigures(value) }}</dd></div></dl>
                <OpenableLink v-if="one.under_way" class="begin__way" :to="`/workforce/academy/trials/${one.under_way.id}`">{{ t('workforce.academy.pages.trial') }}</OpenableLink>
                <OpenableLink v-if="isDraft" class="begin__way" :to="`/workforce/studio?change=${id}`">{{ word('toStudio') }}</OpenableLink>
                <UiButton v-else-if="one.may.try" variant="primary" :loading="busy" @click="test">{{ word(one.trial ? 'testAgain' : 'test') }}</UiButton>
              </div>
            </Tile>
          </template>
          <Tile :title="word('lastTest')" :hue="one.trial?.passed ? 'teal' : one.trial?.passed === false ? 'graphite' : null" :to="one.trial ? `/workforce/academy/trials/${one.trial.id}` : null">
            <div class="last">
              <strong v-if="one.trial" class="last__said">{{ one.trial.verdict[locale] }}</strong>
              <!-- Without a test what there is to say of it is its state, and stands as large as a verdict would. -->
              <p v-for="(line, at) in says" :key="line" :class="{ last__said: !one.trial && at === 0 }">{{ line }}</p>
            </div>
          </Tile>
        </Gripping>
        <WorkforceRegion :title="word('exercises')" :subtitle="word('exercisesNote')" :is-empty="() => one.skills.length === 0" :empty="t('workforce.academy.overview.noSkills')">
          <div class="learns__skills">
            <section v-for="part in parts" :key="part.key"><h3>{{ part.name }}<StateMark v-if="part.isMissing && one.trial" :told="{ tone: 'warning', icon: 'alert', en: word('not'), ar: word('not') }" /></h3><p v-if="wasTried && part.exercises.length > 0" class="learns__far">{{ isolateFigures(progress(part.exercises)) }}</p><ExerciseRows v-if="part.exercises.length > 0" :exercises="part.exercises" /><p v-else>{{ word('noSkillExercise') }}</p></section>
          </div>
        </WorkforceRegion>
        <WorkforceRegion :title="word('gates')" :subtitle="word('gatesNote')"><p v-if="wasTried && one.gates.length > 0" class="learns__far">{{ isolateFigures(progress(one.gates)) }}</p><ExerciseRows class="learns__gates" :exercises="one.gates" /></WorkforceRegion>
        <div v-show="hasAdded || earlier !== 0" class="learns__rest">
          <WorkforceRegion v-if="hasAdded" :title="word('added')"><AddedByOffice :added="one.curriculum.added" /></WorkforceRegion>
          <TestsBefore v-show="earlier !== 0" :deployment="id" @counted="(count) => { earlier = count; }" />
        </div>
        <!-- What has nothing in it yet is told in one place, each by its name. -->
        <dl v-if="!hasAdded || earlier === 0" class="learns__none">
          <div v-if="!hasAdded"><dt>{{ word('added') }}</dt><dd>{{ word('addedNone') }}</dd></div>
          <div v-if="earlier === 0"><dt>{{ word('tests') }}</dt><dd>{{ word('testsNone') }}</dd></div>
        </dl>
      </div>
    </RecordState>
  </WorkforcePage>
</template>

<style scoped>
.learns, .learns__rest { display: grid; grid-template-columns: minmax(0, 1fr); align-content: start; gap: var(--space-2); }
.learns__gates { grid-template-columns: repeat(auto-fill, minmax(min(100%, 20rem), 1fr)); column-gap: var(--space-7); }
.learns__skills { columns: 22rem 3; column-gap: var(--space-7); }
.learns__skills section { break-inside: avoid; padding-block-end: var(--space-4); }
.learns__skills h3 { display: flex; flex-wrap: wrap; align-items: center; gap: var(--space-2); margin: 0 0 var(--space-1); font-size: var(--type-1); font-weight: var(--weight-name); line-height: var(--leading-body); }
.learns__skills p { margin: 0; font-size: var(--type-1); color: var(--text-2); }
.learns__far { margin: 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-2); }
.begin { display: grid; justify-items: start; gap: var(--space-3); block-size: 100%; }
.begin p { margin: 0; max-inline-size: 46ch; font-size: var(--type-1); line-height: var(--leading-body); }
.begin dl { display: flex; flex-wrap: wrap; gap: var(--space-2) var(--space-5); margin: 0; }
.begin dt { font-size: var(--type-0); }
.begin dd { margin: 0; font-size: var(--type-3); font-weight: var(--weight-name); }
.begin__way { display: inline-flex; align-items: center; min-height: 40px; font-weight: var(--weight-name); color: inherit; text-decoration-line: underline; }
.last { display: grid; gap: var(--space-2); }
.last__said { font-size: var(--figure-middle); font-weight: var(--weight-lead); line-height: var(--leading-head); }
.last p { margin: 0; font-size: var(--type-1); line-height: var(--leading-body); }
.last p.last__said { font-size: var(--figure-middle); line-height: var(--leading-head); }
.learns__none { display: grid; grid-template-columns: minmax(0, 1fr); gap: var(--space-3) var(--space-7); margin: 0; padding: var(--space-2) var(--space-5); }
.learns__none dt { font-size: var(--type-1); font-weight: var(--weight-name); line-height: var(--leading-body); }
.learns__none dd { margin: 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-2); }
@media (min-width: 1000px) {
    .learns__rest { grid-auto-flow: column; grid-auto-columns: minmax(0, 1fr); grid-template-columns: none; }
    .learns__none { grid-auto-flow: column; grid-auto-columns: minmax(0, 1fr); grid-template-columns: none; }
}
</style>
