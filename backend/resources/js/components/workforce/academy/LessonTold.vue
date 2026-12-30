<script setup>
/*
 * The words and figures of one lesson. What was expected beside what came leads, because the lesson is about that; under it runs the
 * thread of how it came to it: what was advised, what was decided, whether the advice caused it, and the better way. A part nobody
 * has answered yet hangs on a broken thread. Whoever answers a request to adopt it reads the same as whoever opens it.
 */
import Piece from '../../layout/Piece.vue';
import Story from '../../layout/Story.vue';
import StoryPart from '../../layout/StoryPart.vue';
import WhatCame from './WhatCame.vue';
import { formatDate } from '../../../lib/format.js';
import { isolateFigures } from '../../figureText.js';
import { useI18n } from '../../../i18n/index.js';

defineProps({ lesson: { type: Object, required: true } });

const { t, locale } = useI18n();
const word = (key, values) => t(`workforce.academy.lessons.${key}`, values);
const day = (value) => formatDate(value, locale.value);
</script>

<template>
  <div class="told">
    <!-- It leads in black where something was measured or came of it; that nothing was written down is a plain line. -->
    <Piece class="told__came" :hue="lesson.measure || lesson.came_of_it ? 'ink' : null">
      <h2>{{ word('figures') }}</h2>
      <p v-if="lesson.measure" class="told__measure" dir="auto">{{ lesson.measure }}</p>
      <WhatCame v-if="lesson.measure" :lesson="lesson" /><p v-else class="told__none">{{ word('noFigures') }}</p>
      <p v-if="lesson.observed_on" class="told__none">{{ isolateFigures(word('observedOn', { day: day(lesson.observed_on) })) }}</p>
      <p v-if="lesson.measured_by_the_board" class="told__none">{{ word('board') }}</p>
      <template v-if="lesson.came_of_it"><h3>{{ word('cameOfIt') }}</h3><p dir="auto">{{ lesson.came_of_it }}</p></template>
    </Piece>
    <Story>
      <StoryPart :title="word('advised')" hue="sky">
        <p dir="auto">{{ lesson.recommended }}</p>
        <h3>{{ word('assumed') }}</h3>
        <ul v-if="lesson.assumed.length > 0"><li v-for="line in lesson.assumed" :key="line" dir="auto">{{ line }}</li></ul><p v-else class="told__none">{{ word('assumedNone') }}</p>
      </StoryPart>
      <StoryPart :title="word('decided')" :note="lesson.decided_on ? word('decidedOn', { day: day(lesson.decided_on) }) : null" hue="violet" :open="!lesson.decided"><p v-if="lesson.decided" dir="auto">{{ lesson.decided }}</p><p v-else class="told__none">{{ word('decidedNone') }}</p></StoryPart>
      <StoryPart :title="word('cause')" hue="amber" :open="!lesson.cause"><p v-if="lesson.cause"><strong>{{ lesson.cause[locale] }}</strong></p><p v-else class="told__none">{{ word('causeNone') }}</p><p v-if="lesson.cause_note" dir="auto">{{ lesson.cause_note }}</p></StoryPart>
      <StoryPart :title="word('better')" hue="teal" :open="!lesson.better"><p v-if="lesson.better" class="told__better" dir="auto">{{ lesson.better }}</p><p v-else class="told__none">{{ word('betterNone') }}</p></StoryPart>
    </Story>
  </div>
</template>

<style scoped>
.told { display: grid; grid-template-columns: minmax(0, 1fr); gap: var(--frame-gap); min-width: 0; }
.told__came { display: grid; gap: var(--space-3); padding: var(--space-5); }
.told h2 { margin: 0; font-size: var(--type-2); font-weight: var(--weight-name); line-height: var(--leading-head); }
.told p { margin: 0; max-width: 68ch; font-size: var(--type-2); line-height: var(--leading-read); text-align: -webkit-match-parent; text-align: match-parent; white-space: pre-line; overflow-wrap: anywhere; }
.told .told__measure { font-size: var(--figure-middle); font-weight: var(--weight-lead); line-height: var(--leading-head); }
.told h3 { margin: var(--space-3) 0 var(--space-1); font-size: var(--type-1); font-weight: var(--weight-text); color: var(--text-3); }
.told ul { margin: 0; padding-inline-start: var(--space-4); font-size: var(--type-2); line-height: var(--leading-read); }
.told .told__none { font-size: var(--type-1); color: var(--text-3); }
.told .told__better { font-size: var(--type-3); }
/* Words in the other language keep their own direction and stand where the reading begins, not across the panel from their name. */
.told :is(p, li)[dir='auto'] { inline-size: fit-content; }
</style>
