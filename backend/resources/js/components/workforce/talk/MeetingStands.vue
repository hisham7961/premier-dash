<script setup>
/* Where a meeting stands and since when, what it is for, and what its reader may do now: those acts and no others. */
import { computed } from 'vue';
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
  <section class="stands">
    <p class="stands__state">
      <StateMark of="meeting" :state="meeting.state" />
      <span>{{ t(`workforce.talk.meetingKinds.${meeting.kind}`) }}</span>
      <span v-for="one in times" :key="one">{{ isolateFigures(one) }}</span>
    </p>
    <p v-if="meeting.outcome === 'went_quiet'" class="stands__note">{{ word('wentQuiet') }}</p>
    <p v-if="confirmed" class="stands__note">{{ isolateFigures(confirmed) }}</p>
    <p v-else-if="meeting.state === 'ended'" class="stands__note">{{ word('notConfirmed') }}</p>
    <p v-if="meeting.why" class="stands__note"><span>{{ word('because') }}</span>{{ ' ' }}<bdi>{{ meeting.why }}</bdi></p>
    <p class="stands__aim"><bdi>{{ meeting.aim }}</bdi></p>
    <p v-if="about" class="stands__about">
      <span>{{ word('isAbout') }}</span>{{ ' ' }}<OpenableName :to="about.to ?? null"><bdi>{{ inLocale(about, 'title', locale) ?? t(`workforce.talk.refs.${about.kind}`) }}</bdi></OpenableName>
    </p>
    <div class="stands__who">
      <div><p>{{ word(meeting.asked_by ? 'askedBy' : 'calledBy') }}</p><WhoLine :who="meeting.asked_by ?? meeting.called_by" :size="32" /></div>
      <div v-if="meeting.asked_by && meeting.called_by"><p>{{ word('answersFor') }}</p><WhoLine :who="meeting.called_by" :size="32" /></div>
    </div>
    <div v-if="buttons.length > 0" class="stands__acts"><UiButton v-for="act in buttons" :key="act" :variant="LOOKS[act]" :loading="acts.doing.value === act" @click="acts.does(act)">{{ word(`acts.${act}`) }}</UiButton></div>
  </section>
</template>

<style scoped>
.stands { display: grid; grid-template-columns: minmax(0, 1fr); gap: var(--space-2); }
.stands p { margin: 0; }
.stands__state, .stands__about { display: flex; flex-wrap: wrap; align-items: baseline; gap: var(--space-1) var(--space-4); font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-muted); }
.stands__about { gap: var(--space-1) var(--space-2); overflow-wrap: anywhere; }
.stands__note { font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-muted); overflow-wrap: anywhere; }
.stands__aim { max-width: 68ch; font-size: var(--type-2); line-height: var(--leading-read); color: var(--text); white-space: pre-line; overflow-wrap: anywhere; }
.stands__who { display: flex; flex-wrap: wrap; gap: var(--space-3) var(--space-6); }
.stands__who p { margin-block-end: var(--space-1); font-size: var(--type-1); color: var(--text-muted); }
.stands__acts { display: flex; flex-wrap: wrap; gap: var(--space-2); margin-block-start: var(--space-2); }
</style>
