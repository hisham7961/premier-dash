<script setup>
/*
 * One lesson in the order it happened: what was advised and assumed, what was decided, what was expected and what came,
 * how sure it is that the one came of the other, and what is done differently. It holds once a second person agreed.
 */
import { computed } from 'vue';
import { useRoute } from 'vue-router';
import FactList from '../../../components/legal/FactList.vue';
import LegalDialog from '../../../components/legal/LegalDialog.vue';
import OpenableLink from '../../../components/legal/OpenableLink.vue';
import RecordState from '../../../components/legal/RecordState.vue';
import StateMark from '../../../components/workforce/shared/StateMark.vue';
import UiButton from '../../../components/UiButton.vue';
import WhatCame from '../../../components/workforce/academy/WhatCame.vue';
import WhoLine from '../../../components/workforce/shared/WhoLine.vue';
import WorkforcePage from '../../../components/workforce/WorkforcePage.vue';
import WorkforceRegion from '../../../components/workforce/WorkforceRegion.vue';
import { asWritten } from '../../../lib/bilingual.js';
import { formatDate, formatDateTime } from '../../../lib/format.js';
import { isolateFigures } from '../../../components/figureText.js';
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
const day = (value) => formatDate(value, locale.value);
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
    <RecordState page :resource="read" :title="word('gone')" :body="word('goneBody')">
      <div v-if="lesson" class="lesson">
        <div class="lesson__main" :lang="lesson.language">
          <div class="lesson__state"><StateMark :told="markOf('lesson', lesson.state)" /><p>{{ word(`next.${lesson.state.key}`) }}</p><OpenableLink v-if="lesson.state.key === 'proposed' && lesson.approval_id" :to="`/workforce/approvals/${lesson.approval_id}`">{{ word('toApproval') }}</OpenableLink></div>
          <WorkforceRegion :title="word('advised')">
            <p dir="auto">{{ lesson.recommended }}</p>
            <h4>{{ word('assumed') }}</h4>
            <ul v-if="lesson.assumed.length > 0"><li v-for="line in lesson.assumed" :key="line" dir="auto">{{ line }}</li></ul><p v-else class="lesson__none">{{ word('assumedNone') }}</p>
          </WorkforceRegion>
          <WorkforceRegion :title="word('decided')"><p v-if="lesson.decided" dir="auto">{{ lesson.decided }}</p><p v-else class="lesson__none">{{ word('decidedNone') }}</p><p v-if="lesson.decided_on" class="lesson__none">{{ isolateFigures(word('decidedOn', { day: day(lesson.decided_on) })) }}</p></WorkforceRegion>
          <WorkforceRegion :title="word('figures')" :subtitle="lesson.measure">
            <WhatCame v-if="lesson.measure" :lesson="lesson" /><p v-else class="lesson__none">{{ word('noFigures') }}</p>
            <p v-if="lesson.observed_on" class="lesson__none">{{ isolateFigures(word('observedOn', { day: day(lesson.observed_on) })) }}</p>
            <p v-if="lesson.measured_by_the_board" class="lesson__none">{{ word('board') }}</p>
            <template v-if="lesson.came_of_it"><h4>{{ word('cameOfIt') }}</h4><p dir="auto">{{ lesson.came_of_it }}</p></template>
          </WorkforceRegion>
          <WorkforceRegion :title="word('cause')"><p v-if="lesson.cause"><strong>{{ lesson.cause[locale] }}</strong></p><p v-else class="lesson__none">{{ word('causeNone') }}</p><p v-if="lesson.cause_note" dir="auto">{{ lesson.cause_note }}</p></WorkforceRegion>
          <WorkforceRegion :title="word('better')"><p v-if="lesson.better" dir="auto" class="lesson__better">{{ lesson.better }}</p><p v-else class="lesson__none">{{ word('betterNone') }}</p></WorkforceRegion>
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
.lesson { display: grid; grid-template-columns: minmax(0, 1.8fr) minmax(280px, 1fr); gap: 28px 32px; align-items: start; }
.lesson__main, .lesson__side { display: grid; grid-template-columns: minmax(0, 1fr); gap: 24px; min-width: 0; align-content: start; }
.lesson p { margin: 0; max-width: 72ch; font-size: 15px; line-height: 1.8; white-space: pre-line; overflow-wrap: anywhere; }
.lesson h4 { margin: 10px 0 2px; font-size: 13.5px; font-weight: 600; color: var(--text-muted); }
.lesson ul { margin: 0; padding-inline-start: 18px; font-size: 14.5px; line-height: 1.8; }
.lesson .lesson__none { font-size: 13.5px; color: var(--text-muted); }
.lesson__state { display: flex; flex-wrap: wrap; align-items: center; gap: 4px 14px; }
.lesson__state p { font-size: 14px; }
.lesson .lesson__ways { display: flex; flex-wrap: wrap; gap: 0 20px; font-size: 14px; }
.lesson__ways a, .lesson__state a { display: inline-flex; align-items: center; min-height: 40px; font-weight: 600; color: var(--brand-ink); }
.lesson .lesson__better { padding-inline-start: 14px; border-inline-start: 3px solid var(--border-strong); }
@media (max-width: 1000px) { .lesson { grid-template-columns: minmax(0, 1fr); } }
</style>
