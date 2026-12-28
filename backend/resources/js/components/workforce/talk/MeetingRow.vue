<script setup>
/* One meeting in a line: what it is about, where it stands, when, who called or asked for it, and how many are asked in. */
import { computed } from 'vue';
import OpenableName from '../../OpenableName.vue';
import StateMark from '../shared/StateMark.vue';
import { asWritten, inLocale } from '../../../lib/bilingual.js';
import { formatDateTime, formatList } from '../../../lib/format.js';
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
  <li class="meeting">
    <p class="meeting__name"><OpenableName :to="meeting.to ?? null"><bdi>{{ meeting.subject }}</bdi></OpenableName></p>
    <p class="meeting__about">
      <StateMark of="meeting" :state="meeting.state" />
      <span>{{ t(`workforce.talk.meetingKinds.${meeting.kind}`) }}</span>
      <span v-for="one in [when, who, many].filter(Boolean)" :key="one">{{ isolateFigures(one) }}</span>
    </p>
    <slot />
  </li>
</template>

<style scoped>
.meeting { display: grid; gap: var(--space-1); padding: var(--space-4) 0; border-block-end: 1px solid var(--border); }
.meeting:last-child { border-block-end: 0; }
.meeting p { margin: 0; }
.meeting__name { font-size: var(--type-2); font-weight: 500; line-height: var(--leading-body); color: var(--text); overflow-wrap: anywhere; }
.meeting__about { display: flex; flex-wrap: wrap; align-items: baseline; gap: var(--space-1) var(--space-4); font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-muted); }
</style>
