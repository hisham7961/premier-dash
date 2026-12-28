<script setup>
/* Who was asked in and what they did. Somebody who did not join is "invited", and an employee is there by what it gives and never by sitting in a room. */
import OpenableLink from '../../legal/OpenableLink.vue';
import StateMark from '../shared/StateMark.vue';
import WhoLine from '../shared/WhoLine.vue';
import { isolateFigures } from '../../figureText.js';
import { saidIn } from '../../../lib/bilingual.js';
import { formatTime } from '../../../lib/format.js';
import { useI18n } from '../../../i18n/index.js';

defineProps({ minutes: { type: Object, required: true } });

const { t, locale } = useI18n();
const word = (key, values) => t(`workforce.talk.meeting.${key}`, values);
/** Each stay with its hours: whoever went and came again was not there in between. One that ended in its first minute has one hour. */
const hours = ({ stays }) => stays.map(({ from, to }) => [from, to].map((at) => (at === null ? null : formatTime(at, locale.value))))
    .map(([from, to]) => word(to === null ? 'joinedAt' : to === from ? 'momentAt' : 'fromTo', { from, to }));
</script>

<template>
  <div class="there">
    <template v-if="minutes.people.length > 0">
      <h3>{{ word('people') }}</h3>
      <ul>
        <li v-for="one in minutes.people" :key="one.who.id">
          <WhoLine :who="one.who" :size="32" />
          <p><StateMark of="attendance" :state="one.did" /><span v-for="(stay, i) in hours(one)" :key="i">{{ isolateFigures(stay) }}</span></p>
          <p v-if="one.keeps_words !== null">{{ word(one.keeps_words ? 'agreed' : 'agreedNot') }}</p>
        </li>
      </ul>
    </template>
    <template v-if="minutes.employees.length > 0">
      <h3>{{ word('employees') }}</h3>
      <ul>
        <li v-for="one in minutes.employees" :key="one.who.id">
          <WhoLine :who="one.who" :size="32" />
          <p class="there__asked"><bdi>{{ one.asked_for }}</bdi></p>
          <p><StateMark of="attendance" :state="one.did" :why="saidIn(one.why_not, locale)" /><OpenableLink v-if="one.order?.to" :to="one.order.to">{{ t('workforce.talk.came.openWork') }}</OpenableLink></p>
        </li>
      </ul>
    </template>
  </div>
</template>

<style scoped>
.there { display: grid; gap: var(--space-2); }
.there h3 { margin: 0; font-size: var(--type-1); font-weight: 500; color: var(--text); }
.there ul { margin: 0 0 var(--space-2); padding: var(--space-1) var(--space-4); list-style: none; background: var(--surface); border-radius: var(--radius-lg); }
.there ul:last-child { margin-block-end: 0; }
.there li { display: grid; gap: var(--space-1); padding: var(--space-3) 0; border-block-end: 1px solid var(--border); }
.there li:last-child { border-block-end: 0; }
.there p { display: flex; flex-wrap: wrap; align-items: baseline; gap: var(--space-1) var(--space-3); margin: 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-muted); overflow-wrap: anywhere; }
.there .there__asked { color: var(--text); font-size: var(--type-1); }
.there a { font-weight: 500; color: var(--brand-ink); text-decoration-line: underline; }
</style>
