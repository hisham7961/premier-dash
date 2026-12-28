<script setup>
/*
 * The words and figures of one lesson in the order they came. Whoever answers a request to adopt it reads the same as
 * whoever opens it.
 */
import WhatCame from './WhatCame.vue';
import WorkforceRegion from '../WorkforceRegion.vue';
import { formatDate } from '../../../lib/format.js';
import { isolateFigures } from '../../figureText.js';
import { useI18n } from '../../../i18n/index.js';

defineProps({ lesson: { type: Object, required: true } });

const { t, locale } = useI18n();
const word = (key, values) => t(`workforce.academy.lessons.${key}`, values);
const day = (value) => formatDate(value, locale.value);
</script>

<template>
  <div class="told" :lang="lesson.language">
    <WorkforceRegion :title="word('advised')">
      <p dir="auto">{{ lesson.recommended }}</p>
      <h4>{{ word('assumed') }}</h4>
      <ul v-if="lesson.assumed.length > 0"><li v-for="line in lesson.assumed" :key="line" dir="auto">{{ line }}</li></ul><p v-else class="told__none">{{ word('assumedNone') }}</p>
    </WorkforceRegion>
    <WorkforceRegion :title="word('decided')"><p v-if="lesson.decided" dir="auto">{{ lesson.decided }}</p><p v-else class="told__none">{{ word('decidedNone') }}</p><p v-if="lesson.decided_on" class="told__none">{{ isolateFigures(word('decidedOn', { day: day(lesson.decided_on) })) }}</p></WorkforceRegion>
    <WorkforceRegion :title="word('figures')" :subtitle="lesson.measure">
      <WhatCame v-if="lesson.measure" :lesson="lesson" /><p v-else class="told__none">{{ word('noFigures') }}</p>
      <p v-if="lesson.observed_on" class="told__none">{{ isolateFigures(word('observedOn', { day: day(lesson.observed_on) })) }}</p>
      <p v-if="lesson.measured_by_the_board" class="told__none">{{ word('board') }}</p>
      <template v-if="lesson.came_of_it"><h4>{{ word('cameOfIt') }}</h4><p dir="auto">{{ lesson.came_of_it }}</p></template>
    </WorkforceRegion>
    <WorkforceRegion :title="word('cause')"><p v-if="lesson.cause"><strong>{{ lesson.cause[locale] }}</strong></p><p v-else class="told__none">{{ word('causeNone') }}</p><p v-if="lesson.cause_note" dir="auto">{{ lesson.cause_note }}</p></WorkforceRegion>
    <WorkforceRegion :title="word('better')"><p v-if="lesson.better" dir="auto" class="told__better">{{ lesson.better }}</p><p v-else class="told__none">{{ word('betterNone') }}</p></WorkforceRegion>
  </div>
</template>

<style scoped>
.told { display: grid; grid-template-columns: minmax(0, 1fr); gap: var(--space-4); min-width: 0; }
.told p { margin: 0; max-width: 72ch; font-size: var(--type-2); line-height: var(--leading-read); text-align: match-parent; white-space: pre-line; overflow-wrap: anywhere; }
.told h4 { margin: var(--space-2) 0 var(--space-1); font-size: var(--type-1); font-weight: 500; color: var(--text-muted); }
.told ul { margin: 0; padding-inline-start: var(--space-4); font-size: var(--type-2); line-height: var(--leading-read); }
.told .told__none { font-size: var(--type-1); color: var(--text-muted); }
.told .told__better { padding-inline-start: var(--space-4); border-inline-start: 3px solid var(--border-strong); }
</style>
