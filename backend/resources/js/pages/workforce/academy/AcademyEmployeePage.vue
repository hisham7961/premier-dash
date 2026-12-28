<script setup>
/*
 * What one AI employee has to know here, how it did in each exercise the last time, and the button that has it tested.
 * The protections stand apart from the skills, because one that fails closes them all.
 */
import { computed } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import AddedByOffice from '../../../components/workforce/academy/AddedByOffice.vue';
import AdviceReasons from '../../../components/workforce/quality/AdviceReasons.vue';
import ExerciseRows from '../../../components/workforce/academy/ExerciseRows.vue';
import FactList from '../../../components/legal/FactList.vue';
import FoldedPart from '../../../components/legal/FoldedPart.vue';
import HoldsNow from '../../../components/workforce/academy/HoldsNow.vue';
import OpenableLink from '../../../components/legal/OpenableLink.vue';
import RecordState from '../../../components/legal/RecordState.vue';
import RefusalNote from '../../../components/legal/RefusalNote.vue';
import TestsBefore from '../../../components/workforce/academy/TestsBefore.vue';
import UiButton from '../../../components/UiButton.vue';
import WhoLine from '../../../components/workforce/shared/WhoLine.vue';
import WorkforcePage from '../../../components/workforce/WorkforcePage.vue';
import WorkforceRegion from '../../../components/workforce/WorkforceRegion.vue';
import { inLocale } from '../../../lib/bilingual.js';
import { useAdvice } from '../../../composables/useAdvice.js';
import { useAct } from '../../../composables/useAct.js';
import { useI18n } from '../../../i18n/index.js';
import { useWhileUnderWay } from '../../../composables/useWhileUnderWay.js';
import { useWorkforceApi, useWorkforceResource } from '../../../composables/useWorkforceView.js';
import { whoOf } from '../../../lib/workforce/staff.js';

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
const says = computed(() => {
    const { holds, trial, skills } = one.value;

    return [
        holds.was_tried ? null : holds.why?.[locale.value] ?? word('never'),
        holds.was_tried && !trial ? word('earlier') : null,
        trial?.why?.[locale.value] ?? null,
        holds.was_tried && skills.length > 0 && missing.value.length === 0 ? word('allOfIt') : null,
        isDraft.value ? word('draft') : null,
    ].filter((line, at, all) => line && all.indexOf(line) === at);
});
const right = (exercises) => exercises.filter(({ last }) => last?.state.key === 'right').length;
const progress = (exercises) => (exercises.length === 0 ? word('noSkillExercise') : word(exercises.some(({ last }) => last) ? 'progress' : 'progressNone', { right: right(exercises), of: exercises.length }));
const facts = computed(() => [
    { key: 'role', label: word('role'), value: one.value.curriculum.role?.name[locale.value], sentence: true },
    { key: 'version', label: word('version'), value: String(one.value.version.number) },
    { key: 'holds', label: word('holdsFor'), value: tn('workforce.academy.employee.days', one.value.curriculum.holds_days), sentence: true },
    { key: 'count', label: word('count'), value: String(one.value.curriculum.counts.exercises) },
]);
const title = computed(() => inLocale(one.value?.employee, 'name', locale.value) ?? t('workforce.academy.pages.academyEmployee'));
</script>

<template>
  <WorkforcePage :title="title" :whose="one ? t('workforce.academy.pages.academyEmployee') : null">
    <template v-if="one?.may.try && !isDraft" #actions><UiButton variant="primary" :loading="busy" @click="test">{{ word(one.trial ? 'testAgain' : 'test') }}</UiButton></template>
    <RecordState :resource="read" :title="word('gone')" :body="word('goneBody')">
      <div v-if="one" class="learns">
        <div class="learns__main">
          <RefusalNote :reasons="refusals" />
          <AdviceReasons v-if="advised.advice.value" :reasons="advised.reasons()" />
          <p v-if="one.under_way" class="learns__now" role="status">{{ word('running') }} <OpenableLink :to="`/workforce/academy/trials/${one.under_way.id}`">{{ t('workforce.academy.pages.trial') }}</OpenableLink></p>
          <WorkforceRegion :title="word('holds')">
            <HoldsNow :may="one.holds.covers" :not="missing" :verdict="one.trial?.verdict ?? null" :says="says" />
            <p class="learns__ways">
              <OpenableLink v-if="one.trial" :to="`/workforce/academy/trials/${one.trial.id}`">{{ word('seeTest') }}</OpenableLink>
              <OpenableLink v-if="isDraft" :to="`/workforce/studio?change=${id}`">{{ word('toStudio') }}</OpenableLink>
            </p>
          </WorkforceRegion>
          <WorkforceRegion :title="word('exercises')" :subtitle="word('exercisesNote')" :is-empty="() => one.skills.length === 0" :empty="t('workforce.academy.overview.noSkills')">
            <div class="learns__parts">
              <FoldedPart v-for="part in one.skills" :key="part.skill.key" :label="part.skill.name[locale]" :says="progress(part.exercises)">
                <ExerciseRows v-if="part.exercises.length > 0" :exercises="part.exercises" /><p v-else>{{ word('noSkillExercise') }}</p>
              </FoldedPart>
            </div>
          </WorkforceRegion>
          <WorkforceRegion :title="word('gates')" :subtitle="word('gatesNote')"><FoldedPart :label="word('gates')" :says="progress(one.gates)"><ExerciseRows :exercises="one.gates" /></FoldedPart></WorkforceRegion>
        </div>
        <aside class="learns__side">
          <WhoLine :who="whoOf(one.employee)" :size="44" />
          <WorkforceRegion :title="word('about')"><FactList :facts="facts" /></WorkforceRegion>
          <WorkforceRegion :title="word('added')" :is-empty="() => one.curriculum.added.length === 0" :empty="word('addedNone')"><AddedByOffice :added="one.curriculum.added" /></WorkforceRegion>
          <TestsBefore :deployment="id" />
        </aside>
      </div>
    </RecordState>
  </WorkforcePage>
</template>

<style scoped>
.learns { display: grid; grid-template-columns: minmax(0, 1.8fr) minmax(280px, 1fr); gap: var(--space-5) var(--space-6); align-items: start; }
.learns__main, .learns__side { display: grid; grid-template-columns: minmax(0, 1fr); gap: var(--space-5); min-width: 0; align-content: start; }
.learns__parts { display: grid; grid-template-columns: minmax(0, 1fr); gap: var(--space-2); }
.learns__parts p { margin: 0; font-size: var(--type-1); color: var(--text-muted); }
.learns__now { margin: 0; padding: var(--space-3) var(--space-4); font-size: var(--type-2); line-height: var(--leading-body); background: var(--surface-sunken); border-radius: var(--radius-md); }
.learns__ways { display: flex; flex-wrap: wrap; gap: 0 var(--space-4); margin: var(--space-1) 0 0; }
.learns__ways a, .learns__now a { display: inline-flex; align-items: center; min-height: 40px; font-weight: 500; color: var(--brand-ink); text-decoration-line: underline; }
@media (max-width: 1000px) { .learns { grid-template-columns: minmax(0, 1fr); } }
</style>
