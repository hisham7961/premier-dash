<script setup>
/* The exercises an office sets itself and what it wants to be known. Both come beside what each role brings, once somebody approved them. */
import AcademyTabs from '../../../components/workforce/academy/AcademyTabs.vue';
import ExerciseForm from '../../../components/workforce/academy/ExerciseForm.vue';
import LegalDialog from '../../../components/legal/LegalDialog.vue';
import OwnCurriculum from '../../../components/workforce/academy/OwnCurriculum.vue';
import OwnExercise from '../../../components/workforce/academy/OwnExercise.vue';
import RefusalNote from '../../../components/legal/RefusalNote.vue';
import TablePager from '../../../components/TablePager.vue';
import UiButton from '../../../components/UiButton.vue';
import WorkforcePage from '../../../components/workforce/WorkforcePage.vue';
import WorkforceRegion from '../../../components/workforce/WorkforceRegion.vue';
import { useAct } from '../../../composables/useAct.js';
import { useExerciseActs } from '../../../composables/useExerciseActs.js';
import { useI18n } from '../../../i18n/index.js';
import { useWorkforceList } from '../../../composables/useWorkforceList.js';

const { t } = useI18n();
const word = (key) => t(`workforce.academy.exercises.${key}`);
const exercises = useWorkforceList((ask, params) => ask('/academy/exercises', params), [], { under: 'exercises' });
const curricula = useWorkforceList((ask, params) => ask('/academy/curricula', params), [], { under: 'curricula' });
const again = () => { exercises.resource.load(); curricula.resource.load(); };
const { dialog, setting, close, add, change, replace, settle, curriculum } = useExerciseActs(again);
const { refusals, run } = useAct();

const onExercise = (act, one) => (act === 'change' ? run(() => change(one)) : act === 'replace' ? run(() => replace(one)) : settle('exercises', act, one));
const onCurriculum = (act, one) => (act === 'change' ? curriculum(one) : act === 'replace' ? curriculum(one, true) : settle('curricula', act, one));
</script>

<template>
  <WorkforcePage :title="t('workforce.academy.pages.academy')" :subtitle="word('subtitle')">
    <AcademyTabs />
    <RefusalNote :reasons="refusals" />
    <WorkforceRegion :title="t('workforce.academy.pages.exercises')" :subtitle="word('ownNote')" framed :resource="exercises.resource" :is-empty="(answer) => answer.data.length === 0" :empty="word('none')">
      <template v-if="exercises.meta.value?.may?.teach" #actions><UiButton size="sm" variant="primary" :loading="dialog.opening.value === 'exercise'" @click="add">{{ word('add') }}</UiButton></template>
      <ul class="rows"><OwnExercise v-for="one in exercises.rows.value" :key="one.id" :one="one" @act="(act) => onExercise(act, one)" /></ul>
      <TablePager :meta="exercises.meta.value" :per-page-options="[25, 50]" @page="(page) => exercises.set({ page })" @per-page="(size) => exercises.set({ per_page: size })" />
    </WorkforceRegion>
    <WorkforceRegion :title="word('curricula')" :subtitle="word('curriculaNote')" framed :resource="curricula.resource" :is-empty="(answer) => answer.data.length === 0" :empty="word('curriculaNone')">
      <template v-if="curricula.meta.value?.may?.teach" #actions><UiButton size="sm" :loading="dialog.opening.value === 'curriculum'" @click="curriculum()">{{ word('addCurriculum') }}</UiButton></template>
      <ul class="rows"><OwnCurriculum v-for="one in curricula.rows.value" :key="one.id" :one="one" @act="(act) => onCurriculum(act, one)" /></ul>
      <TablePager :meta="curricula.meta.value" :per-page-options="[25, 50]" @page="(page) => curricula.set({ page })" @per-page="(size) => curricula.set({ per_page: size })" />
    </WorkforceRegion>
    <LegalDialog :dialog="dialog" />
    <ExerciseForm :setting="setting" @close="close" @done="again" />
  </WorkforcePage>
</template>

<style scoped>
.rows { list-style: none; margin: 0; padding: 0; }
</style>
