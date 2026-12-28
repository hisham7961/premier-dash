<script setup>
/*
 * One lesson in the order it happened: what was advised and assumed, what was decided, what was expected and what came,
 * how sure it is that the one came of the other, and what is done differently. It holds once a second person agreed.
 */
import { computed } from 'vue';
import { useRoute } from 'vue-router';
import FactList from '../../../components/legal/FactList.vue';
import LegalDialog from '../../../components/legal/LegalDialog.vue';
import LessonTold from '../../../components/workforce/academy/LessonTold.vue';
import OpenableLink from '../../../components/legal/OpenableLink.vue';
import RecordState from '../../../components/legal/RecordState.vue';
import StateMark from '../../../components/workforce/shared/StateMark.vue';
import UiButton from '../../../components/UiButton.vue';
import WhoLine from '../../../components/workforce/shared/WhoLine.vue';
import WorkforcePage from '../../../components/workforce/WorkforcePage.vue';
import WorkforceRegion from '../../../components/workforce/WorkforceRegion.vue';
import { asWritten } from '../../../lib/bilingual.js';
import { formatDateTime } from '../../../lib/format.js';
import { markOf } from '../../../lib/workforce/academy.js';
import { useAcademyChoices } from '../../../composables/useAcademyChoices.js';
import { useI18n } from '../../../i18n/index.js';
import { useLessonActs } from '../../../composables/useLessonActs.js';
import { useWorkforceResource } from '../../../composables/useWorkforceView.js';
import { whoOf } from '../../../lib/workforce/staff.js';

const { t, locale } = useI18n();
const word = (key, values) => t(`workforce.academy.lessons.${key}`, values);
const id = Number(useRoute().params.lesson);
const read = useWorkforceResource((ask) => ask(`/academy/lessons/${id}`));
const lesson = computed(() => read.data.value?.data ?? null);
const { dialog, write, act } = useLessonActs(() => read.load());
const { choicesOf } = useAcademyChoices();

/** What moves it on is the one in colour. */
const NAMES = { review: 'review', propose: 'propose', offer_to_all: 'offer', change: 'change', end: 'end' };
const acts = computed(() => Object.keys(NAMES).filter((one) => lesson.value.may[one]));
const next = computed(() => (acts.value.includes('propose') ? 'propose' : acts.value.includes('review') ? 'review' : null));
const look = (one) => (one === next.value ? 'primary' : one === 'end' ? 'danger-quiet' : 'secondary');
const press = (one) => (one === 'change' ? write(lesson.value) : act(one, lesson.value, choicesOf('causes')));
const by = (who, at) => (who ? `${asWritten(who.name)}${at ? `${t('workforce.academy.list.sep')}${formatDateTime(at, locale.value)}` : ''}` : null);
const facts = computed(() => {
    const it = lesson.value;

    return [
        { key: 'by', label: word('by'), value: by(it.made_by), sentence: true }, { key: 'reviewed', label: word('reviewedBy'), value: by(it.reviewed_by, it.reviewed_at), sentence: true },
        { key: 'settled', label: word('settledBy'), value: by(it.settled_by, it.settled_at), sentence: true, note: it.settled_note },
    ].filter(({ value }) => value);
});
const ways = computed(() => [['work', 'order_id', '/workforce/work'], ['result', 'result_id', '/workforce/results'], ['decision', 'decision_id', '/strategy/decisions'], ['memory', 'knowledge_id', '/workforce/memory']]
    .filter(([, of]) => lesson.value[of]).map(([key, of, to]) => ({ key, to: `${to}/${lesson.value[of]}` })));
</script>

<template>
  <WorkforcePage :title="lesson?.title ?? t('workforce.academy.pages.lesson')">
    <template v-if="lesson && acts.length > 0" #actions><UiButton v-for="one in acts" :key="one" :variant="look(one)" @click="press(one)">{{ word(`act.${NAMES[one]}`) }}</UiButton></template>
    <RecordState :resource="read" :title="word('gone')" :body="word('goneBody')">
      <div v-if="lesson" class="lesson">
        <div class="lesson__main" :lang="lesson.language">
          <div class="lesson__state"><StateMark :told="markOf('lesson', lesson.state)" /><p>{{ word(`next.${lesson.state.key}`) }}</p><OpenableLink v-if="lesson.state.key === 'proposed' && lesson.approval_id" :to="`/workforce/approvals/${lesson.approval_id}`">{{ word('toApproval') }}</OpenableLink></div>
          <LessonTold :lesson="lesson" />
        </div>
        <aside class="lesson__side">
          <WhoLine v-if="lesson.employee" :who="whoOf(lesson.employee)" :size="40" />
          <WorkforceRegion :title="word('about')"><FactList :facts="facts" /><p v-if="ways.length > 0" class="lesson__ways"><OpenableLink v-for="{ key, to } in ways" :key="key" :to="to">{{ word(key) }}</OpenableLink></p></WorkforceRegion>
          <p class="lesson__none">{{ word('stays') }}</p>
        </aside>
      </div>
    </RecordState>
    <LegalDialog :dialog="dialog" />
  </WorkforcePage>
</template>

<style scoped>
.lesson { display: grid; grid-template-columns: minmax(0, 1.8fr) minmax(280px, 1fr); gap: var(--space-5) var(--space-6); align-items: start; }
.lesson__main, .lesson__side { display: grid; grid-template-columns: minmax(0, 1fr); gap: var(--space-5); min-width: 0; align-content: start; }
.lesson p { margin: 0; max-width: 72ch; font-size: var(--type-2); line-height: var(--leading-read); white-space: pre-line; overflow-wrap: anywhere; }
.lesson .lesson__none { font-size: var(--type-1); color: var(--text-muted); }
.lesson__state { display: flex; flex-wrap: wrap; align-items: center; gap: var(--space-1) var(--space-3); }
.lesson__state p { font-size: var(--type-1); }
.lesson .lesson__ways { display: flex; flex-wrap: wrap; gap: 0 var(--space-4); font-size: var(--type-1); }
.lesson__ways a, .lesson__state a { display: inline-flex; align-items: center; min-height: 40px; font-weight: 500; color: var(--brand-ink); text-decoration-line: underline; }
@media (max-width: 1000px) { .lesson { grid-template-columns: minmax(0, 1fr); } }
</style>
