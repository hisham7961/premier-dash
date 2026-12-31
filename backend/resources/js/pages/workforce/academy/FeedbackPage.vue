<script setup>
/*
 * What people say of results: what waits for an answer, and what each remark became. A remark is read beside the list in the words of
 * whoever said it, and answered there. Whoever does not teach sees their own.
 */
import { computed } from 'vue';
import AcademyTabs from '../../../components/workforce/academy/AcademyTabs.vue';
import ExerciseForm from '../../../components/workforce/academy/ExerciseForm.vue';
import LegalDialog from '../../../components/legal/LegalDialog.vue';
import ListAndReading from '../../../components/layout/ListAndReading.vue';
import NarrowBy from '../../../components/workforce/academy/NarrowBy.vue';
import RemarkRead from '../../../components/workforce/academy/RemarkRead.vue';
import RemarkRow from '../../../components/workforce/academy/RemarkRow.vue';
import TablePager from '../../../components/TablePager.vue';
import UiButton from '../../../components/UiButton.vue';
import WorkforcePage from '../../../components/workforce/WorkforcePage.vue';
import WorkforceRegion from '../../../components/workforce/WorkforceRegion.vue';
import { asWritten } from '../../../lib/bilingual.js';
import { useAcademyChoices } from '../../../composables/useAcademyChoices.js';
import { useDialog } from '../../../composables/useDialog.js';
import { useExerciseActs } from '../../../composables/useExerciseActs.js';
import { useI18n } from '../../../i18n/index.js';
import { useInAddress } from '../../../composables/useInAddress.js';
import { useWorkforceApi } from '../../../composables/useWorkforceView.js';
import { useWorkforceList } from '../../../composables/useWorkforceList.js';

const { t, locale } = useI18n();
const word = (key) => t(`workforce.academy.remarks.${key}`);
const office = useWorkforceApi();
const list = useWorkforceList((ask, params) => ask('/academy/feedback', params), ['state', 'order', 'deployment_id']);
const open = useInAddress('open');
const again = () => list.resource.load();
const dialog = useDialog(again);
const { dialog: first, setting, close, forASkill } = useExerciseActs(again);
const { choicesOf } = useAcademyChoices();
const by = computed(() => [{ key: 'state', label: t('workforce.academy.state'), any: t('workforce.academy.anyState'), options: choicesOf('feedback_states') }]);

const review = (one, body) => office.post(`/academy/feedback/${one.id}/review`, { ...body, lock_version: one.lock_version });
const yes = ({ accepts }) => accepts === 'yes';
const becomes = (what) => (values) => yes(values) && values.becomes === what;

/** What teaches comes first, and that nothing further is needed last. */
const BECOMES = ['correction', 'exercise', 'terms', 'nothing'];
/** What the answer can be made into, for this remark: its terms only where it is about an employee. */
const waysOf = (one) => BECOMES.flatMap((key) => choicesOf('became').filter(({ value }) => value === key && (key !== 'terms' || one.employee)));
/** One remark is answered in one form, opened with what was chosen on the page; only an exercise needs the books beside it, and gets a form of its own. */
const answer = (one, chosen = null) => dialog.ask({
    title: word('act.title'), about: asWritten(one.reason ?? one.verdict[locale.value]), body: word('act.body'), action: word('act.send'), said: (done) => (done === 'exercise' ? null : word('act.done')), size: 'lg', held: { text: one.right_answer ?? '', ...(chosen === null ? {} : { accepts: 'yes', becomes: chosen }) },
    fields: [
        { key: 'accepts', type: 'choice', cards: true, label: word('act.accepts'), required: true, options: ['yes', 'no'].map((value) => ({ value, label: t(`app.${value}`), body: word(`act.${value}Means`) })) },
        { key: 'becomes', type: 'choice', cards: true, label: word('act.becomes'), required: true, options: waysOf(one), when: yes },
        { key: 'text', type: 'long', label: word('act.text'), hint: word('act.textHint'), required: true, when: becomes('correction') },
        { key: 'also', type: 'long', label: word('act.also'), hint: word('act.alsoHint'), required: true, when: becomes('terms') },
        { key: 'note', type: 'long', label: word('act.note'), when: (values) => !becomes('exercise')(values) },
    ],
    send: ({ accepts, also, ...body }) => (body.becomes === 'exercise' ? 'exercise' : review(one, { accepts: yes({ accepts }), ...body, ...(also ? { terms: { also } } : {}) })),
    after: (done) => (done === 'exercise' ? setExercise(one) : again()),
});

const setExercise = (one) => forASkill({
    title: t('workforce.academy.exercises.add'), body: word('act.exercise'), action: t('workforce.academy.exercises.add'), said: word('act.done'),
    // Whom it is for is settled on its own page, once it is a draft.
    forWhom: false, send: (exercise) => review(one, { accepts: true, becomes: 'exercise', exercise }),
});
</script>

<template>
  <WorkforcePage :title="t('workforce.academy.pages.academy')" :subtitle="word('subtitle')">
    <AcademyTabs><NarrowBy :by="by" :list="list" /></AcademyTabs>
    <WorkforceRegion :title="t('workforce.academy.pages.feedback')" :subtitle="list.meta.value?.may?.teach === false ? word('mine') : null" plain :quiet="list.meta.value?.may?.teach !== false" :resource="list.resource" :is-empty="(answered) => answered.data.length === 0" :empty="list.isNarrowed.value ? t('workforce.academy.nothingFits') : word('none')" :rows="5">
      <template v-if="list.isNarrowed.value" #empty><UiButton size="sm" @click="list.clear()">{{ t('workforce.academy.clear') }}</UiButton></template>
      <ListAndReading v-model:chosen="open" :items="list.rows.value" :label="t('workforce.academy.pages.feedback')" :name-of="(one) => one.verdict[locale]">
        <template #item="{ item }"><RemarkRow :one="item" /></template>
        <template #reading="{ item }"><RemarkRead :one="item" :becomes="waysOf(item)" @answer="(chosen) => answer(item, chosen)" /></template>
        <template v-if="list.meta.value?.last_page > 1" #foot><TablePager :meta="list.meta.value" :per-page-options="[25, 50]" @page="(page) => list.set({ page })" @per-page="(size) => list.set({ per_page: size })" /></template>
      </ListAndReading>
    </WorkforceRegion>
    <LegalDialog :dialog="dialog" />
    <LegalDialog :dialog="first" />
    <ExerciseForm :setting="setting" @close="close" @done="again" />
  </WorkforcePage>
</template>
