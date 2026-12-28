<script setup>
/* One meeting: whose brief it is over, the answers out of it, asking on beside them, and the reports that lie beside. */
import { computed } from 'vue';
import DecisionBar from '../DecisionBar.vue';
import LegalDialog from '../../legal/LegalDialog.vue';
import MeetingAnswers from './MeetingAnswers.vue';
import MeetingReports from './MeetingReports.vue';
import MeetingTalk from './MeetingTalk.vue';
import NothingYet from '../../legal/NothingYet.vue';
import ResourceState from '../../ResourceState.vue';
import StatusChip from '../../StatusChip.vue';
import UiButton from '../../UiButton.vue';
import { formatDateTime } from '../../../lib/format.js';
import { isolateFigures } from '../../figureText.js';
import { sentenceOf } from '../../../lib/strategy/words.js';
import { useBriefWork } from '../../../composables/useBriefWork.js';
import { useI18n } from '../../../i18n/index.js';
import { useStrategyApi, useStrategyResource } from '../../../composables/useStrategyView.js';

const props = defineProps({ id: { type: Number, required: true } });
/** `ended`: it was closed, and the list has to be read again. `leave`: back to the list. */
const emit = defineEmits(['ended', 'leave']);

const { t, locale } = useI18n();
const center = useStrategyApi();
const word = (key, values) => t(`strategy.office.office.${key}`, values);
const read = useStrategyResource((ask) => ask(`/office/meetings/${props.id}`), { also: () => props.id });
const meeting = computed(() => read.data.value?.data ?? null);
const work = useBriefWork(() => meeting.value.brief);
const when = (value) => formatDateTime(value, locale.value);
const acts = computed(() => (meeting.value.ended_at ? [] : [{ key: 'end', label: word('end'), body: word('endBody'), said: word('endedSaid') }]));
function ended() {
    read.load();
    emit('ended');
}
</script>

<template>
  <NothingYet v-if="read.error.value?.status === 404" :text="`${word('missing')}. ${word('missingBody')}`"><UiButton size="sm" @click="emit('leave')">{{ word('toList') }}</UiButton></NothingYet>
  <ResourceState v-else :resource="read" :rows="8">
    <div v-if="meeting" class="room">
      <div class="room__head">
        <div>
          <h2>{{ sentenceOf(meeting.brief.title, locale) }}</h2>
          <p>{{ isolateFigures(meeting.ended_at ? word('ended', { at: when(meeting.ended_at) }) : word('opened', { at: when(meeting.opened_at) })) }}</p>
        </div>
        <StatusChip v-if="!meeting.ended_at" tone="positive" :label="word('running')" />
        <DecisionBar :acts="acts" :act="() => center.post(`/office/meetings/${meeting.id}/end`, {})" @done="ended" />
      </div>
      <div class="room__sides">
        <MeetingAnswers :meeting="meeting" :work="work" />
        <div class="room__beside">
          <p v-if="meeting.conversation_gone_at" class="room__gone">{{ isolateFigures(word('conversationGone', { at: when(meeting.conversation_gone_at) })) }}</p>
          <MeetingTalk :meeting="meeting" />
          <MeetingReports :meeting="meeting" :work="work" @done="read.load()" />
        </div>
      </div>
      <LegalDialog :dialog="work.dialog" />
    </div>
  </ResourceState>
</template>

<style scoped>
.room__gone { margin: 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-muted); }
.room, .room__beside { display: grid; grid-template-columns: minmax(0, 1fr); gap: var(--space-5); align-content: start; }
.room__head { display: flex; flex-wrap: wrap; align-items: center; gap: var(--space-2) var(--space-4); }
.room__head > :first-child { flex: 1 1 16rem; }
.room h2 { margin: 0; font-size: var(--type-3); line-height: var(--leading-body); font-weight: 500; color: var(--text); }
.room__head p { margin: 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-muted); }
.room__sides { display: grid; grid-template-columns: minmax(0, 1fr); gap: var(--space-5); }
@media (min-width: 1100px) { .room__sides { grid-template-columns: minmax(0, 7fr) minmax(0, 5fr); align-items: start; } }
</style>
