<script setup>
/*
 * One meeting. Its page is its minutes, drawn from what was recorded and nothing else: who said what with which
 * source, what is open, where they disagree, what was decided, and who does what by when. While it runs, the
 * same page is where people write, and what the AI employees find appears as their work is done.
 */
import { computed } from 'vue';
import { useRoute } from 'vue-router';
import CameOfIt from '../../../components/workforce/talk/CameOfIt.vue';
import Gripping from '../../../components/layout/Gripping.vue';
import InviteMore from '../../../components/workforce/talk/InviteMore.vue';
import LegalDialog from '../../../components/legal/LegalDialog.vue';
import MeetingStands from '../../../components/workforce/talk/MeetingStands.vue';
import MessagesAbout from '../../../components/workforce/shared/MessagesAbout.vue';
import PointList from '../../../components/workforce/talk/PointList.vue';
import RecordPart from '../../../components/workforce/talk/RecordPart.vue';
import RecordState from '../../../components/legal/RecordState.vue';
import RefList from '../../../components/workforce/talk/RefList.vue';
import Story from '../../../components/layout/Story.vue';
import StoryPart from '../../../components/layout/StoryPart.vue';
import Tile from '../../../components/layout/Tile.vue';
import UiButton from '../../../components/UiButton.vue';
import WhoWasThere from '../../../components/workforce/talk/WhoWasThere.vue';
import LineRows from '../../../components/workforce/shared/LineRows.vue';
import OneLine from '../../../components/workforce/shared/OneLine.vue';
import WorkforcePage from '../../../components/workforce/WorkforcePage.vue';
import WorkforceRegion from '../../../components/workforce/WorkforceRegion.vue';
import WritePoint from '../../../components/workforce/talk/WritePoint.vue';
import { isolateFigures } from '../../../components/figureText.js';
import { onTheirOwn, papersOf, recordOf } from '../../../lib/workforce/talk.js';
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
/** It has its short telling, so what is kept of it stands by itself. */
const isOver = computed(() => meeting.value?.state === 'ended');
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
/** The parts of the minutes in the order they are read: what was decided and who does it, what is still asked, where they differ, what may be done. */
const laid = computed(() => [
    { kind: 'decision', points: points('decisions'), empty: word('none.decisions'), note: word('decisionsNote') }, { kind: 'action', points: points('actions'), empty: word('none.actions') },
    { kind: 'question', points: questions.value, empty: word('none.questions') }, { kind: 'disagreement', points: points('disagreements'), empty: word('none.disagreements') },
    ...(minutes.value.options.length > 0 ? [{ kind: 'option', points: points('options'), empty: word('none.options') }] : []),
]);
/** What was said last leads while it runs. */
const soFar = computed(() => [{ kind: 'record', points: recordOf(minutes.value).map(({ point, found }) => point ?? { by: found.who }) }, ...laid.value]);
const missing = computed(() => laid.value.filter(({ points: some }) => some.length === 0));
/** What grips into the table says something: a meeting to come may have no agenda. */
const tells = computed(() => hasBegun.value || meeting.value.agenda.length > 0);
</script>

<template>
  <WorkforcePage :title="meeting?.subject ?? t('workforce.talk.pages.meeting')">
    <RecordState :resource="record" :title="word('notThere')" :body="word('notThereBody')">
      <Gripping form="step" stacked>
        <template #lead="{ grips }"><MeetingStands :meeting="meeting" :acts="acts" :grips="grips" /></template>
        <template v-if="tells" #beside="{ grips }"><CameOfIt :meeting="meeting" :parts="soFar" :grips="grips"><template v-if="!isOver" #default><h3>{{ word('parts.privacy') }}</h3><p>{{ word(meeting.keeps_words ? 'keeps' : 'keepsNot') }} {{ word('noRecording') }}</p></template></CameOfIt></template>
        <Tile v-if="hasBegun && meeting.agenda.length > 0" :title="word('parts.agenda')"><ol class="minutes__agenda"><li v-for="(line, i) in meeting.agenda" :key="i"><bdi>{{ line }}</bdi></li></ol></Tile>
        <Tile v-if="tells && isOver" :title="word('parts.privacy')"><p class="minutes__note">{{ word(meeting.keeps_words ? 'keeps' : 'keepsNot') }} {{ word('noRecording') }}</p></Tile>
      </Gripping>
      <WorkforceRegion v-if="may('write')" :title="word('parts.write')" :subtitle="word(meeting.keeps_words ? 'writeKept' : 'writeGone')"><WritePoint :send="acts.lay" :may-give="may('give')" /></WorkforceRegion>
      <p v-else-if="isOpen && may('join')" class="minutes__note">{{ word('joinToWrite') }}</p>
      <Story :label="word('parts.minutes')">
        <template v-if="hasBegun">
          <PointList v-for="part in laid.filter(({ points: some }) => some.length > 0)" :key="part.kind" :kind="part.kind" :points="part.points" :minutes="minutes" :note="part.note" @act="acts.withPoint" />
          <RecordPart :minutes="minutes" :empty="word(isOpen ? 'none.recordYet' : 'none.record')" @act="acts.withPoint" />
          <!-- What has nothing in it yet is told in one place, each by its name. -->
          <StoryPart v-if="missing.length > 0" :title="word('parts.empty')" open>
            <LineRows :label="word('parts.empty')" two><OneLine v-for="part in missing" :key="part.kind" :name="word(`parts.${part.kind}`)"><template #under><span>{{ part.empty }}</span></template></OneLine></LineRows>
          </StoryPart>
        </template>
        <StoryPart :title="word('parts.who')" :note="word('whoNote')" hue="orchid">
          <WhoWasThere :minutes="minutes" />
          <UiButton v-if="may('ask_an_employee')" size="sm" @click="isInviting = true">{{ word('acts.ask_an_employee') }}</UiButton>
        </StoryPart>
        <StoryPart v-if="papers.length > 0" :title="word('parts.papers')"><RefList :refs="papers" /></StoryPart>
        <p v-if="minutes.withheld > 0" class="minutes__note">{{ isolateFigures(tn('workforce.talk.meeting.withheld', minutes.withheld)) }}</p>
        <p v-if="!tells" class="minutes__note">{{ word(meeting.keeps_words ? 'keeps' : 'keepsNot') }} {{ word('noRecording') }}</p>
      </Story>
      <MessagesAbout v-if="hasBegun" :about="{ kind: 'meeting', id: meeting.id, name: meeting.subject }" />
      <InviteMore v-if="isInviting" :about="meeting.subject" :there="there" :employees="!isOpen || may('ask_an_employee')" :send="acts.invite" @close="isInviting = false" />
    </RecordState>
    <LegalDialog :dialog="dialog" />
  </WorkforcePage>
</template>

<style scoped>
.minutes__note { max-width: 68ch; margin: 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-muted); }
.minutes__agenda { display: grid; gap: var(--space-2); margin: 0; padding-inline-start: var(--space-5); font-size: var(--type-2); line-height: var(--leading-body); color: var(--text); }
</style>
