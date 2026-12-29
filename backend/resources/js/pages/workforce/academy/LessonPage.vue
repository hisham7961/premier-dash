<script setup>
/* One lesson on a page of its own, as it reads beside its list: `LessonRead`. */
import { computed } from 'vue';
import { useRoute } from 'vue-router';
import LegalDialog from '../../../components/legal/LegalDialog.vue';
import LessonRead from '../../../components/workforce/academy/LessonRead.vue';
import RecordState from '../../../components/legal/RecordState.vue';
import WorkforcePage from '../../../components/workforce/WorkforcePage.vue';
import { useAcademyChoices } from '../../../composables/useAcademyChoices.js';
import { useI18n } from '../../../i18n/index.js';
import { useLessonActs } from '../../../composables/useLessonActs.js';
import { useWorkforceResource } from '../../../composables/useWorkforceView.js';

const { t } = useI18n();
const word = (key) => t(`workforce.academy.lessons.${key}`);
const id = Number(useRoute().params.lesson);
const read = useWorkforceResource((ask) => ask(`/academy/lessons/${id}`));
const lesson = computed(() => read.data.value?.data ?? null);
const { dialog, write, act } = useLessonActs(() => read.load());
const { choicesOf } = useAcademyChoices();
const press = (one) => (one === 'change' ? write(lesson.value) : act(one, lesson.value, choicesOf('causes')));
</script>

<template>
  <WorkforcePage :title="lesson?.title ?? t('workforce.academy.pages.lesson')">
    <RecordState :resource="read" :title="word('gone')" :body="word('goneBody')"><LessonRead v-if="lesson" :lesson="lesson" @act="press" /></RecordState>
    <LegalDialog :dialog="dialog" />
  </WorkforcePage>
</template>
