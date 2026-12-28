<script setup>
/*
 * The words and figures of one lesson in the order they came. Whoever answers a request to adopt it reads the same as
 * whoever opens it. It is one panel: what was advised beside what was decided, what came of it as wide as both, and
 * under it why and what is better.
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
  <div class="told" :lang="lesson.language"><div class="told__in">
    <WorkforceRegion plain :title="word('advised')">
      <p dir="auto">{{ lesson.recommended }}</p>
      <h4>{{ word('assumed') }}</h4>
      <ul v-if="lesson.assumed.length > 0"><li v-for="line in lesson.assumed" :key="line" dir="auto">{{ line }}</li></ul><p v-else class="told__none">{{ word('assumedNone') }}</p>
    </WorkforceRegion>
    <WorkforceRegion plain :title="word('decided')"><p v-if="lesson.decided" dir="auto">{{ lesson.decided }}</p><p v-else class="told__none">{{ word('decidedNone') }}</p><p v-if="lesson.decided_on" class="told__none">{{ isolateFigures(word('decidedOn', { day: day(lesson.decided_on) })) }}</p></WorkforceRegion>
    <WorkforceRegion class="told__wide" plain :title="word('figures')" :subtitle="lesson.measure">
      <WhatCame v-if="lesson.measure" :lesson="lesson" /><p v-else class="told__none">{{ word('noFigures') }}</p>
      <p v-if="lesson.observed_on" class="told__none">{{ isolateFigures(word('observedOn', { day: day(lesson.observed_on) })) }}</p>
      <p v-if="lesson.measured_by_the_board" class="told__none">{{ word('board') }}</p>
      <template v-if="lesson.came_of_it"><h4>{{ word('cameOfIt') }}</h4><p dir="auto">{{ lesson.came_of_it }}</p></template>
    </WorkforceRegion>
    <WorkforceRegion plain :title="word('cause')"><p v-if="lesson.cause"><strong>{{ lesson.cause[locale] }}</strong></p><p v-else class="told__none">{{ word('causeNone') }}</p><p v-if="lesson.cause_note" dir="auto">{{ lesson.cause_note }}</p></WorkforceRegion>
    <WorkforceRegion plain :title="word('better')"><p v-if="lesson.better" dir="auto">{{ lesson.better }}</p><p v-else class="told__none">{{ word('betterNone') }}</p></WorkforceRegion>
  </div></div>
</template>

<style scoped>
.told { container: told / inline-size; min-width: 0; padding: var(--space-5); border-radius: var(--corner-tile); background: var(--tile); }
.told__in { display: grid; grid-template-columns: minmax(0, 1fr); gap: var(--space-5); align-items: start; }
.told p { margin: 0; max-width: 72ch; font-size: var(--type-2); line-height: var(--leading-read); text-align: match-parent; white-space: pre-line; overflow-wrap: anywhere; }
.told h4 { margin: var(--space-2) 0 var(--space-1); font-size: var(--type-1); font-weight: 500; color: var(--text-muted); }
.told ul { margin: 0; padding-inline-start: var(--space-4); font-size: var(--type-2); line-height: var(--leading-read); }
.told .told__none { font-size: var(--type-1); color: var(--text-muted); }
@container told (min-width: 40rem) { .told__in { grid-template-columns: repeat(2, minmax(0, 1fr)); } .told__wide { grid-column: 1 / -1; } }
</style>
