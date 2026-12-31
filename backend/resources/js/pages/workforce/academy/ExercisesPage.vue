<script setup>
/*
 * The exercises an office sets itself, each a question with its one right answer, and beside them what it wants to be known. Both come
 * beside what each role brings, once somebody approved them: the first that waits for that lies on the signal.
 */
import { computed, ref } from 'vue';
import AcademyTabs from '../../../components/workforce/academy/AcademyTabs.vue';
import ExerciseForm from '../../../components/workforce/academy/ExerciseForm.vue';
import LegalDialog from '../../../components/legal/LegalDialog.vue';
import NothingYet from '../../../components/legal/NothingYet.vue';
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
import { useNarrow } from '../../../composables/useNarrow.js';
import { useWorkforceList } from '../../../composables/useWorkforceList.js';

const { t } = useI18n();
const word = (key) => t(`workforce.academy.exercises.${key}`);
const exercises = useWorkforceList((ask, params) => ask('/academy/exercises', params), [], { under: 'exercises' });
const curricula = useWorkforceList((ask, params) => ask('/academy/curricula', params), [], { under: 'curricula' });
const again = () => { exercises.resource.load(); curricula.resource.load(); };
const { dialog, setting, close, add, change, replace, settle, curriculum } = useExerciseActs(again);
const { busy, refusals, run } = useAct();
/** The form of an exercise asks for its books first: the button that opens it says so, on the exercise it belongs to. */
const opens = ref(null);
const begin = (act, one, open) => { if (!busy.value) opens.value = { act, id: one.id }; return run(open); };
const isFirst = computed(() => exercises.isFirst.value && curricula.isFirst.value);
const mayAdd = computed(() => exercises.meta.value?.may?.teach === true && !isFirst.value);
/** In a hand what waits is read before the row of what could be added, which then stands at the end of the list. */
const narrow = useNarrow();
const leads = computed(() => exercises.rows.value.find(({ may }) => may.approve)?.id ?? null);
/** Where no exercise waits for a yes, the first set that does. */
const leadsSet = computed(() => (leads.value ? null : curricula.rows.value.find(({ may }) => may.approve)?.id ?? null));

const onExercise = (act, one) => (act === 'change' ? begin(act, one, () => change(one)) : act === 'replace' ? begin(act, one, () => replace(one)) : settle('exercises', act, one));
const onCurriculum = (act, one) => (act === 'change' ? curriculum(one) : act === 'replace' ? curriculum(one, true) : settle('curricula', act, one));
</script>

<template>
  <WorkforcePage :title="t('workforce.academy.pages.academy')" :subtitle="word('subtitle')">
    <template v-if="mayAdd && !(narrow && leads)" #actions><UiButton :variant="leads || leadsSet ? 'secondary' : 'primary'" :loading="dialog.opening.value === 'exercise'" @click="add">{{ word('add') }}</UiButton></template>
    <AcademyTabs />
    <RefusalNote :reasons="refusals" />
    <NothingYet v-if="isFirst" shape="paper" :text="word('none')">
      <UiButton v-if="exercises.meta.value?.may?.teach" :loading="dialog.opening.value === 'exercise'" @click="add">{{ word('add') }}</UiButton>
      <UiButton v-if="curricula.meta.value?.may?.teach" :loading="dialog.opening.value === 'curriculum'" @click="curriculum()">{{ word('addCurriculum') }}</UiButton>
    </NothingYet>
    <div v-else class="sets">
      <WorkforceRegion plain quiet :title="t('workforce.academy.pages.exercises')" :resource="exercises.resource" :is-empty="(answer) => answer.data.length === 0" :empty="word('none')">
        <ul class="rows"><OwnExercise v-for="one in exercises.rows.value" :key="one.id" :one="one" :leads="one.id === leads" :opens="busy && opens?.id === one.id ? opens.act : null" @act="(act) => onExercise(act, one)" /></ul>
        <div class="foot"><p>{{ word('ownNote') }}</p><UiButton v-if="mayAdd && narrow && leads" :loading="dialog.opening.value === 'exercise'" @click="add">{{ word('add') }}</UiButton></div>
        <TablePager v-if="exercises.meta.value?.last_page > 1" :meta="exercises.meta.value" :per-page-options="[25, 50]" @page="(page) => exercises.set({ page })" @per-page="(size) => exercises.set({ per_page: size })" />
      </WorkforceRegion>
      <WorkforceRegion :title="word('curricula')" :subtitle="word('curriculaNote')" :resource="curricula.resource" :is-empty="(answer) => answer.data.length === 0" :empty="word('curriculaNone')">
        <template v-if="curricula.meta.value?.may?.teach" #actions><UiButton :loading="dialog.opening.value === 'curriculum'" @click="curriculum()">{{ word('addCurriculum') }}</UiButton></template>
        <ul class="books"><OwnCurriculum v-for="one in curricula.rows.value" :key="one.id" :one="one" :leads="one.id === leadsSet" @act="(act) => onCurriculum(act, one)" /></ul>
        <TablePager v-if="curricula.meta.value?.last_page > 1" :meta="curricula.meta.value" :per-page-options="[25, 50]" @page="(page) => curricula.set({ page })" @per-page="(size) => curricula.set({ per_page: size })" />
      </WorkforceRegion>
    </div>
    <LegalDialog :dialog="dialog" />
    <ExerciseForm :setting="setting" @close="close" @done="again" />
  </WorkforcePage>
</template>

<style scoped>
.sets { display: grid; grid-template-columns: minmax(0, 1fr); align-items: start; gap: var(--space-5) var(--space-4); }
.rows { display: grid; grid-template-columns: minmax(0, 1fr); gap: var(--frame-gap); margin: 0; padding: 0; list-style: none; }
.books { display: grid; grid-template-columns: minmax(0, 1fr); margin: 0; padding: 0; list-style: none; }
.foot { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: var(--space-2) var(--space-4); }
.foot p { margin: 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-3); }
@media (min-width: 1100px) { .sets { grid-template-columns: minmax(0, 8fr) minmax(0, 5fr); } }
</style>
