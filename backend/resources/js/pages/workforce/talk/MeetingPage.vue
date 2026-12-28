<script setup>
/*
 * One meeting. Its page is its minutes, drawn from what was recorded and nothing else: who said what with which
 * source, what is open, where they disagree, what was decided, and who does what by when. While it runs, the
 * same page is where people write, and what the AI employees find appears as their work is done.
 */
import { computed } from 'vue';
import { useRoute } from 'vue-router';
import InShort from '../../../components/workforce/talk/InShort.vue';
import InviteMore from '../../../components/workforce/talk/InviteMore.vue';
import LegalDialog from '../../../components/legal/LegalDialog.vue';
import MeetingStands from '../../../components/workforce/talk/MeetingStands.vue';
import MessagesAbout from '../../../components/workforce/shared/MessagesAbout.vue';
import PointList from '../../../components/workforce/talk/PointList.vue';
import RecordPart from '../../../components/workforce/talk/RecordPart.vue';
import RecordState from '../../../components/legal/RecordState.vue';
import RefList from '../../../components/workforce/talk/RefList.vue';
import UiButton from '../../../components/UiButton.vue';
import WhoWasThere from '../../../components/workforce/talk/WhoWasThere.vue';
import LineRows from '../../../components/workforce/shared/LineRows.vue';
import OneLine from '../../../components/workforce/shared/OneLine.vue';
import WorkforcePage from '../../../components/workforce/WorkforcePage.vue';
import WorkforceRegion from '../../../components/workforce/WorkforceRegion.vue';
import WritePoint from '../../../components/workforce/talk/WritePoint.vue';
import { isolateFigures } from '../../../components/figureText.js';
import { onTheirOwn, papersOf } from '../../../lib/workforce/talk.js';
import { useI18n } from '../../../i18n/index.js';
import { useMeetingActs } from '../../../composables/useMeetingActs.js';
import { useWhileUnderWay } from '../../../composables/useWhileUnderWay.js';
import { useWorkforceResource } from '../../../composables/useWorkforceView.js';

const { t, tn } = useI18n();
const word = (key, values) => t(`workforce.talk.meeting.${key}`, values);
const id = Number(useRoute().params.meeting);

const record = useWorkforceResource((ask) => ask(`/meetings/${id}`));
const meeting = computed(() => record.data.value?.data ?? null);
const minutes = computed(() => meeting.value?.minutes ?? null);
const isOpen = computed(() => meeting.value?.state === 'open');
/** It was held or runs, so that a part with nothing in it says something. */
const hasBegun = computed(() => ['open', 'ended'].includes(meeting.value?.state));
const may = (act) => meeting.value.may.includes(act);
const acts = useMeetingActs(meeting, () => record.load());
const { dialog, isInviting } = acts;
const papers = computed(() => papersOf(minutes.value));
const points = (name) => onTheirOwn(minutes.value, name);
/** What is still open stands first. */
const questions = computed(() => [...points('questions')].sort((one, other) => (one.state !== 'open') - (other.state !== 'open')));
const there = computed(() => [...minutes.value.people, ...minutes.value.employees].map(({ who }) => who.id));
// Employees give their part at their own pace, also after it ended; others write while it runs.
useWhileUnderWay(() => isOpen.value || (minutes.value?.employees.some(({ did }) => ['works_on_it', 'waits_for_somebody'].includes(did)) ?? false), () => record.again(), 8000);
/** The parts of the minutes in the order they are read: what is asked, where they differ, what may be done, what was decided and who does it. */
const laid = computed(() => [
    { kind: 'question', points: questions.value, empty: word('none.questions') }, { kind: 'disagreement', points: points('disagreements'), empty: word('none.disagreements') },
    ...(minutes.value.options.length > 0 ? [{ kind: 'option', points: points('options'), empty: word('none.options') }] : []),
    { kind: 'decision', points: points('decisions'), empty: word('none.decisions'), note: word('decisionsNote') }, { kind: 'action', points: points('actions'), empty: word('none.actions') },
]);
</script>

<template>
  <WorkforcePage :title="meeting?.subject ?? t('workforce.talk.pages.meeting')">
    <RecordState :resource="record" :title="word('notThere')" :body="word('notThereBody')">
      <div class="minutes">
        <div class="minutes__main">
          <MeetingStands :meeting="meeting" :acts="acts" />
          <InShort v-if="meeting.in_short" :short="meeting.in_short" />
          <WorkforceRegion v-if="may('write')" :title="word('parts.write')" :subtitle="word(meeting.keeps_words ? 'writeKept' : 'writeGone')"><WritePoint :send="acts.lay" :may-give="may('give')" /></WorkforceRegion>
          <p v-else-if="isOpen && may('join')" class="minutes__note">{{ word('joinToWrite') }}</p>

          <template v-if="hasBegun">
            <RecordPart :minutes="minutes" :empty="word(isOpen ? 'none.recordYet' : 'none.record')" @act="acts.withPoint" />
            <PointList v-for="part in laid.filter(({ points: some }) => some.length > 0)" :key="part.kind" :kind="part.kind" :points="part.points" :minutes="minutes" :empty="part.empty" :subtitle="part.note" @act="acts.withPoint" />
            <!-- What has nothing in it yet is told in one place, each by its name. -->
            <WorkforceRegion v-if="laid.some(({ points: some }) => some.length === 0)" :title="word('parts.empty')">
              <LineRows :label="word('parts.empty')" two><OneLine v-for="part in laid.filter(({ points: some }) => some.length === 0)" :key="part.kind" :name="word(`parts.${part.kind}`)"><template #under><span>{{ part.empty }}</span></template></OneLine></LineRows>
            </WorkforceRegion>
            <p v-if="minutes.withheld > 0" class="minutes__note">{{ isolateFigures(tn('workforce.talk.meeting.withheld', minutes.withheld)) }}</p>
          </template>
          <MessagesAbout v-if="hasBegun" :about="{ kind: 'meeting', id: meeting.id, name: meeting.subject }" />
        </div>
        <div class="minutes__side">
          <WorkforceRegion v-if="meeting.agenda.length > 0" :title="word('parts.agenda')"><ol class="minutes__agenda"><li v-for="(line, i) in meeting.agenda" :key="i"><bdi>{{ line }}</bdi></li></ol></WorkforceRegion>
          <WorkforceRegion :title="word('parts.who')" :subtitle="word('whoNote')">
            <template v-if="may('ask_an_employee')" #actions><UiButton size="sm" @click="isInviting = true">{{ word('acts.ask_an_employee') }}</UiButton></template>
            <WhoWasThere :minutes="minutes" />
          </WorkforceRegion>
          <WorkforceRegion v-if="papers.length > 0" :title="word('parts.papers')"><RefList :refs="papers" /></WorkforceRegion>
          <WorkforceRegion :title="word('parts.privacy')"><p class="minutes__note">{{ word(meeting.keeps_words ? 'keeps' : 'keepsNot') }} {{ word('noRecording') }}</p></WorkforceRegion>
        </div>
      </div>
      <InviteMore v-if="isInviting" :there="there" :employees="!isOpen || may('ask_an_employee')" :send="acts.invite" @close="isInviting = false" />
    </RecordState>
    <LegalDialog :dialog="dialog" />
  </WorkforcePage>
</template>

<style scoped>
.minutes, .minutes__main, .minutes__side { display: grid; grid-template-columns: minmax(0, 1fr); gap: var(--space-4); align-content: start; }
.minutes__note { max-width: 68ch; margin: 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-muted); }
.minutes__agenda { display: grid; gap: var(--space-2); margin: 0; padding-inline-start: var(--space-5); font-size: var(--type-2); line-height: var(--leading-body); color: var(--text); }
@media (min-width: 1100px) { .minutes { grid-template-columns: minmax(0, 1fr) minmax(280px, 340px); gap: var(--space-4); } }
</style>
