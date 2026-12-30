<script setup>
/* A meeting as its table: how it stands and since when on it, whoever was asked in round it, what it is for, and what its reader may do now: those acts and no others. */
import { computed } from 'vue';
import MeetingTable from './MeetingTable.vue';
import OpenableName from '../../OpenableName.vue';
import StateMark from '../shared/StateMark.vue';
import Tile from '../../layout/Tile.vue';
import UiButton from '../../UiButton.vue';
import { asWritten, inLocale } from '../../../lib/bilingual.js';
import { formatDateTime } from '../../../lib/format.js';
import { isolateFigures } from '../../figureText.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    meeting: { type: Object, required: true },
    /** What `useMeetingActs` gave. */
    acts: { type: Object, required: true },
    grips: { type: Object, default: () => ({}) },
});

const { t, locale } = useI18n();
const word = (key, values) => t(`workforce.talk.meeting.${key}`, values);
/** The act that goes on is the one that stands out. */
const LOOKS = { agree: 'primary', open: 'primary', join: 'primary', confirm: 'primary', call_off: 'ghost', decline: 'ghost', leave: 'secondary', end: 'secondary', move: 'secondary', invite: 'secondary' };
const buttons = computed(() => Object.keys(LOOKS).filter((act) => props.meeting.may.includes(act)));
const times = computed(() => {
    const { starts_at: starts, opened_at: opened, ended_at: ended, state } = props.meeting;
    const at = (key, value) => (value ? [word(key, { when: formatDateTime(value, locale.value) })] : []);

    return [...(opened ? [] : at(state === 'asked' ? 'wishedFor' : 'plannedFor', starts)), ...at('begunAt', opened), ...at(state === 'ended' ? 'endedAt' : 'closedAt', ended)];
});
const about = computed(() => props.meeting.about);
const minutes = computed(() => props.meeting.minutes);
const confirmed = computed(() => (minutes.value.confirmed === null ? null : word(minutes.value.confirmed.still ? 'confirmed' : 'confirmedBefore', { name: asWritten(minutes.value.confirmed.by), when: formatDateTime(minutes.value.confirmed.at, locale.value) })));
</script>

<template>
  <Tile rank="lead" class="stands" :title="t(`workforce.talk.meetingKinds.${meeting.kind}`)" :grips="grips">
    <p class="stands__aim"><bdi>{{ meeting.aim }}</bdi></p>
    <MeetingTable :people="[...minutes.people, ...minutes.employees]" :is-on="meeting.state === 'open'">
      <div class="stands__state"><StateMark of="meeting" :state="meeting.state" /></div>
      <p v-for="one in times" :key="one" class="stands__when">{{ isolateFigures(one) }}</p>
    </MeetingTable>
    <div class="stands__says">
      <p>{{ word(meeting.asked_by ? 'askedBy' : 'calledBy') }} <OpenableName :to="(meeting.asked_by ?? meeting.called_by)?.to ?? null"><bdi>{{ inLocale(meeting.asked_by ?? meeting.called_by, 'name', locale) }}</bdi></OpenableName></p>
      <p v-if="meeting.asked_by && meeting.called_by">{{ word('answersFor') }} <OpenableName :to="meeting.called_by.to ?? null"><bdi>{{ inLocale(meeting.called_by, 'name', locale) }}</bdi></OpenableName></p>
      <p v-if="about"><span>{{ word('isAbout') }}</span>{{ ' ' }}<OpenableName :to="about.to ?? null"><bdi>{{ inLocale(about, 'title', locale) ?? t(`workforce.talk.refs.${about.kind}`) }}</bdi></OpenableName></p>
      <p v-if="meeting.outcome === 'went_quiet'">{{ word('wentQuiet') }}</p>
      <p v-if="confirmed">{{ isolateFigures(confirmed) }}</p>
      <p v-else-if="meeting.state === 'ended'">{{ word('notConfirmed') }}</p>
      <p v-if="meeting.why"><span>{{ word('because') }}</span>{{ ' ' }}<bdi>{{ meeting.why }}</bdi></p>
    </div>
    <div v-if="buttons.length > 0" class="stands__acts"><UiButton v-for="act in buttons" :key="act" :variant="LOOKS[act]" :loading="acts.doing.value === act" @click="acts.does(act)">{{ word(`acts.${act}`) }}</UiButton></div>
  </Tile>
</template>

<style scoped>
.stands :deep(.tile__body) { gap: var(--space-5); }
.stands__aim { max-width: 34ch; margin: 0; font-size: var(--type-4); line-height: var(--leading-head); font-weight: var(--weight-name); white-space: pre-line; overflow-wrap: anywhere; }
.stands__state { font-size: var(--type-5); line-height: var(--leading-head); font-weight: var(--weight-lead); }
.stands__state :deep(.chip) { padding: 0; min-height: 0; border: 0; background: none; color: inherit; font: inherit; }
.stands__when { font-size: var(--type-1); line-height: var(--leading-body); }
.stands__says { display: flex; flex-wrap: wrap; gap: var(--space-1) var(--space-5); font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-2); }
.stands__says p { margin: 0; }
.stands__says a { color: var(--text); font-weight: var(--weight-name); }
.stands__acts { display: flex; flex-wrap: wrap; gap: var(--space-2); }
</style>
