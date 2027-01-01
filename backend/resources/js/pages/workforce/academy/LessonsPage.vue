<script setup>
/*
 * What this office learned from what came of its advice, and what it is still finding out. Each line holds what was expected beside
 * what came; the lesson is read beside the list and moved on there.
 */
import { computed, onMounted, ref } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import LegalDialog from '../../../components/legal/LegalDialog.vue';
import LessonRead from '../../../components/workforce/academy/LessonRead.vue';
import LessonRow from '../../../components/workforce/academy/LessonRow.vue';
import ListAndReading from '../../../components/layout/ListAndReading.vue';
import NarrowBy from '../../../components/workforce/academy/NarrowBy.vue';
import ResourceState from '../../../components/ResourceState.vue';
import TablePager from '../../../components/TablePager.vue';
import UiButton from '../../../components/UiButton.vue';
import WorkforcePage from '../../../components/workforce/WorkforcePage.vue';
import WorkforceRegion from '../../../components/workforce/WorkforceRegion.vue';
import { useAcademyChoices } from '../../../composables/useAcademyChoices.js';
import { useI18n } from '../../../i18n/index.js';
import { useInAddress } from '../../../composables/useInAddress.js';
import { useLessonActs } from '../../../composables/useLessonActs.js';
import { useOpenable } from '../../../composables/useOpenable.js';
import { useMayHere } from '../../../composables/useMayHere.js';
import { useWorkforceList } from '../../../composables/useWorkforceList.js';
import { useWorkforceResource } from '../../../composables/useWorkforceView.js';

const { t } = useI18n();
const word = (key) => t(`workforce.academy.lessons.${key}`);
const { result, of, decision } = useRoute().query;
const router = useRouter();
const opens = useOpenable();
const open = useInAddress('open');
const list = useWorkforceList((ask, params) => ask('/academy/lessons', params), ['state', 'deployment_id']);
const isLeftOut = () => list.isNarrowed.value || list.meta.value?.current_page > 1;
const { may, waits } = useMayHere(list.resource, () => list.meta.value?.may?.write, 'workforce.knowledge');
/** The lesson beside the list is asked for by itself: a line holds only its figures. */
const shown = ref(null);
const read = useWorkforceResource((ask) => (shown.value === null ? Promise.resolve(null) : ask(`/academy/lessons/${shown.value}`)), { also: () => [shown.value] });
const lesson = computed(() => (String(read.data.value?.data.id) === String(shown.value) ? read.data.value.data : null));
const { dialog, write, act } = useLessonActs(({ data }) => {
    list.resource.load();
    if (String(data.id) === String(shown.value)) read.load();
    // A filter or a later page would leave it out of the list: then it opens on its own page.
    else if (isLeftOut() && opens(`/workforce/lessons/${data.id}`)) router.push(`/workforce/lessons/${data.id}`);
    else open.value = data.id;
});
const { choicesOf } = useAcademyChoices();
const press = (one) => (one === 'change' ? write(lesson.value) : act(one, lesson.value, choicesOf('causes')));
const by = computed(() => [{ key: 'state', label: t('workforce.academy.state'), any: t('workforce.academy.anyState'), options: choicesOf('lesson_states') }]);
const numberIn = (value) => Number(value) || undefined;
// A result and a decision lead here with their number: the form is open then, and tied to them.
onMounted(() => { if (numberIn(result) || numberIn(decision)) write(null, { result: numberIn(result), order: numberIn(of), decision: numberIn(decision) }); });
</script>

<template>
  <WorkforcePage :title="t('workforce.academy.pages.lessons')" :subtitle="word('subtitle')">
    <template v-if="may" #actions><UiButton variant="primary" :disabled="waits" @click="write()">{{ word('add') }}</UiButton></template>
    <NarrowBy :by="by" :list="list" />
    <WorkforceRegion :title="t('workforce.academy.pages.lessons')" plain quiet :resource="list.resource" :is-empty="(answer) => answer.data.length === 0" :empty="list.isNarrowed.value ? t('workforce.academy.nothingFits') : word('none')">
      <template v-if="list.isNarrowed.value" #empty><UiButton size="sm" @click="list.clear()">{{ t('workforce.academy.clear') }}</UiButton></template>
      <ListAndReading v-model:chosen="open" :items="list.rows.value" :label="t('workforce.academy.pages.lessons')" :name-of="(one) => one.title" @reading="(id) => { shown = id; }">
        <template #item="{ item }"><LessonRow :one="item" /></template>
        <template #reading><ResourceState :resource="read" :rows="6"><LessonRead v-if="lesson" :key="lesson.id" :lesson="lesson" beside @act="press" /></ResourceState></template>
        <template v-if="list.meta.value?.last_page > 1" #foot><TablePager :meta="list.meta.value" :per-page-options="[25, 50]" @page="(page) => list.set({ page })" @per-page="(size) => list.set({ per_page: size })" /></template>
      </ListAndReading>
    </WorkforceRegion>
    <LegalDialog :dialog="dialog" />
  </WorkforcePage>
</template>
