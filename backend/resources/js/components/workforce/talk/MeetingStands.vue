<script setup>
/* Where a meeting stands and since when, what it is for, and what its reader may do now: those acts and no others. */
import { computed } from 'vue';
import LeadTile from '../shared/LeadTile.vue';
import OpenableName from '../../OpenableName.vue';
import StateMark from '../shared/StateMark.vue';
import UiButton from '../../UiButton.vue';
import WhoLine from '../shared/WhoLine.vue';
import { asWritten, inLocale } from '../../../lib/bilingual.js';
import { formatDateTime } from '../../../lib/format.js';
import { isolateFigures } from '../../figureText.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    meeting: { type: Object, required: true },
    /** What `useMeetingActs` gave. */
    acts: { type: Object, required: true },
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
  <LeadTile :over="t(`workforce.talk.meetingKinds.${meeting.kind}`)">
    <template #state><StateMark of="meeting" :state="meeting.state" /></template>
    <p v-for="one in times" :key="one">{{ isolateFigures(one) }}</p>
    <p class="stands__aim"><bdi>{{ meeting.aim }}</bdi></p>
    <p v-if="meeting.outcome === 'went_quiet'">{{ word('wentQuiet') }}</p>
    <p v-if="confirmed">{{ isolateFigures(confirmed) }}</p>
    <p v-else-if="meeting.state === 'ended'">{{ word('notConfirmed') }}</p>
    <p v-if="meeting.why"><span>{{ word('because') }}</span>{{ ' ' }}<bdi>{{ meeting.why }}</bdi></p>
    <p v-if="about"><span>{{ word('isAbout') }}</span>{{ ' ' }}<OpenableName :to="about.to ?? null"><bdi>{{ inLocale(about, 'title', locale) ?? t(`workforce.talk.refs.${about.kind}`) }}</bdi></OpenableName></p>
    <template v-if="buttons.length > 0" #acts><UiButton v-for="act in buttons" :key="act" :variant="LOOKS[act]" :loading="acts.doing.value === act" @click="acts.does(act)">{{ word(`acts.${act}`) }}</UiButton></template>
    <template #figure>
      <div class="stands__who"><p>{{ word(meeting.asked_by ? 'askedBy' : 'calledBy') }}</p><WhoLine :who="meeting.asked_by ?? meeting.called_by" :size="40" /></div>
      <div v-if="meeting.asked_by && meeting.called_by" class="stands__who"><p>{{ word('answersFor') }}</p><WhoLine :who="meeting.called_by" :size="40" /></div>
    </template>
  </LeadTile>
</template>

<style scoped>
.stands__aim { font-size: var(--type-3); line-height: var(--leading-read); color: var(--text); white-space: pre-line; }
.stands__who { display: grid; gap: var(--space-2); justify-items: start; }
.stands__who + .stands__who { margin-block-start: var(--space-4); }
.stands__who p { margin: 0; font-size: var(--type-1); color: var(--text-3); }
</style>
