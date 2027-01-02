<script setup>
/* One meeting: its six questions with the answer of the open one leading, what waits beside them; then asking on, with the reports that lie beside it, the earlier ones and its end next to that. */
import { computed } from 'vue';
import DecisionBar from '../DecisionBar.vue';
import Gripping from '../../layout/Gripping.vue';
import LegalDialog from '../../legal/LegalDialog.vue';
import MeetingAnswers from './MeetingAnswers.vue';
import MeetingReports from './MeetingReports.vue';
import MeetingTalk from './MeetingTalk.vue';
import NothingYet from '../../legal/NothingYet.vue';
import ResourceState from '../../ResourceState.vue';
import StatusChip from '../../StatusChip.vue';
import Tile from '../../layout/Tile.vue';
import TileGrid from '../../layout/TileGrid.vue';
import UiButton from '../../UiButton.vue';
import WaitingList from './WaitingList.vue';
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
/** What waits for this reader comes with the question of today, and stands beside all six. */
const waiting = computed(() => {
    const today = meeting.value.answers.find(({ key }) => key === 'today');

    return today && (today.waiting_count > 0 || today.parts_that_could_not_say > 0) ? { first: today.waiting, count: today.waiting_count, has_more: today.waiting_has_more, parts_that_could_not_say: today.parts_that_could_not_say } : null;
});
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
      <Gripping form="step" :rows="[300, 260]">
        <template #lead="{ grips }">
          <Tile rank="lead" :title="sentenceOf(meeting.brief.title, locale)" :wide="7" :grips="waiting ? grips : {}">
            <p class="room__when"><StatusChip v-if="!meeting.ended_at" tone="positive" :label="word('running')" /><span>{{ isolateFigures(meeting.ended_at ? word('ended', { at: when(meeting.ended_at) }) : word('opened', { at: when(meeting.opened_at) })) }}</span></p>
            <MeetingAnswers :key="meeting.id" :meeting="meeting" :work="work" />
          </Tile>
        </template>
        <template v-if="waiting" #beside="{ grips }"><WaitingList :waiting="waiting" :grips="grips" /></template>
      </Gripping>
      <p v-if="meeting.conversation_gone_at" class="room__gone">{{ isolateFigures(word('conversationGone', { at: when(meeting.conversation_gone_at) })) }}</p>
      <TileGrid>
        <MeetingTalk :meeting="meeting" />
        <MeetingReports :meeting="meeting" :work="work" @done="read.load()" />
        <slot />
        <Tile v-if="acts.length > 0" :title="word('end')" :wide="5">
          <p class="room__end">{{ word('endBody') }}</p>
          <DecisionBar :acts="acts" :about="sentenceOf(meeting.brief.title, locale)" :act="() => center.post(`/office/meetings/${meeting.id}/end`, {})" @done="ended" />
        </Tile>
      </TileGrid>
      <LegalDialog :dialog="work.dialog" />
    </div>
  </ResourceState>
  <!-- A meeting that does not come takes the earlier ones with it no more than the list of them would. -->
  <slot v-if="!meeting && read.error.value" />
</template>

<style scoped>
.room { display: grid; grid-template-columns: minmax(0, 1fr); gap: var(--space-2); align-content: start; }
.room > :nth-child(n) { grid-column: 1 / -1; }
.room p { margin: 0; font-size: var(--type-1); line-height: var(--leading-body); }
.room__when { display: flex; flex-wrap: wrap; align-items: center; gap: var(--space-2) var(--space-3); margin-block-end: var(--space-3) !important; color: var(--text-3); }
.room__gone { padding-inline: var(--space-5); color: var(--text-3); }
.room__end { margin-block-end: var(--space-3) !important; color: var(--text-2); }
</style>
