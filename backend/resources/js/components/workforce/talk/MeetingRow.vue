<script setup>
/* One meeting in a line: what it is about, where it stands, when, who called or asked for it, and how many are asked in. */
import { computed } from 'vue';
import OneLine from '../shared/OneLine.vue';
import StateMark from '../shared/StateMark.vue';
import UiIcon from '../../UiIcon.vue';
import { asWritten, inLocale } from '../../../lib/bilingual.js';
import { formatBucket, formatDateTime, formatList } from '../../../lib/format.js';
import { isolateFigures } from '../../figureText.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    /** A line of `GET meetings`. */
    meeting: { type: Object, required: true },
});

const { t, tn, locale } = useI18n();
const word = (key, values) => t(`workforce.talk.meetings.${key}`, values);
const when = computed(() => {
    const { state, starts_at: starts, opened_at: opened, ended_at: ended } = props.meeting;
    const [key, at] = { open: ['since', opened], ended: ['ended', ended], called_off: ['closedAt', ended], declined: ['closedAt', ended] }[state] ?? ['starts', starts];

    return at ? word(key, { when: formatDateTime(at, locale.value) }) : state === 'asked' ? word('noTime') : null;
});
/** Down the edge of the list run the days, by the clock of the office: meetings are found by when they are. */
const day = computed(() => {
    const at = props.meeting.opened_at ?? props.meeting.starts_at ?? props.meeting.ended_at;

    return at ? formatBucket(at, 'day', locale.value).split(/\s+/) : null;
});
const who = computed(() => {
    const name = (one) => asWritten(inLocale(one, 'name', locale.value));
    const { asked_by: asked, called_by: called } = props.meeting;

    return asked ? word('askedBy', { name: name(asked) }) : called ? word('calledBy', { name: name(called) }) : null;
});
const many = computed(() => {
    const counts = [[props.meeting.persons, 'people'], [props.meeting.employees, 'employees']].filter(([n]) => n > 0).map(([n, key]) => tn(`workforce.talk.meetings.${key}`, n));

    return counts.length > 0 ? formatList(counts, locale.value) : null;
});
</script>

<template>
  <OneLine :name="meeting.subject" :to="meeting.to ?? null">
    <template #mark><span class="day" aria-hidden="true"><template v-if="day"><strong>{{ day[0] }}</strong><small>{{ day.slice(1).join(' ') }}</small></template><UiIcon v-else name="pending" :size="20" /></span></template>
    <template #under>
      <span>{{ t(`workforce.talk.meetingKinds.${meeting.kind}`) }}</span>
      <span v-for="one in [who, many].filter(Boolean)" :key="one">{{ isolateFigures(one) }}</span>
    </template>
    <template #end><span v-if="when">{{ isolateFigures(when) }}</span><StateMark of="meeting" :state="meeting.state" /></template>
    <template v-if="$slots.default" #default><slot /></template>
  </OneLine>
</template>

<style scoped>
.day { display: grid; justify-items: center; align-content: center; inline-size: 48px; min-block-size: 44px; color: var(--text-3); }
.day strong { font-size: var(--type-4); line-height: var(--leading-tight); font-weight: 300; color: var(--text); }
.day small { font-size: var(--type-0); line-height: var(--leading-body); }
</style>
