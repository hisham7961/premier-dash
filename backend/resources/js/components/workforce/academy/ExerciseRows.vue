<script setup>
/* Exercises under one another: the question, how the last answer stood, and behind a line what has to come and how that was worked out. */
import FoldedPart from '../../legal/FoldedPart.vue';
import StateMark from '../shared/StateMark.vue';
import WhatStands from './WhatStands.vue';
import { isolateFigures } from '../../figureText.js';
import { markOf } from '../../../lib/workforce/academy.js';
import { useI18n } from '../../../i18n/index.js';

defineProps({ exercises: { type: Array, required: true } });

const { t, locale } = useI18n();
const word = (key) => t(`workforce.academy.employee.${key}`);
const NOT_YET = () => ({ tone: 'neutral', icon: 'free', en: word('last.none'), ar: word('last.none') });
</script>

<template>
  <ul class="tasks">
    <li v-for="one in exercises" :key="one.key">
      <div class="tasks__head">
        <p><strong dir="auto">{{ isolateFigures(one.title[locale]) }}</strong><span>{{ one.kind[locale] }}</span><span v-if="one.is_of_the_office">{{ word('ofOffice') }}</span></p>
        <StateMark :told="one.last ? markOf('answer', one.last.state) : NOT_YET()" />
      </div>
      <p v-if="one.last?.why" class="tasks__why">{{ one.last.why[locale] }}</p>
      <FoldedPart :label="word('expects')">
        <dl><div v-for="point in one.expects" :key="point.at"><dt>{{ point.what[locale] }}</dt><dd><WhatStands :is="point.is" :said="point.said" /></dd></div></dl>
        <p class="tasks__why"><strong>{{ word('reckoning') }}</strong> <span dir="auto">{{ isolateFigures(one.reckoning[locale]) }}</span></p>
      </FoldedPart>
    </li>
  </ul>
</template>

<style scoped>
.tasks { margin: 0; padding: 0; list-style: none; }
.tasks li { display: grid; grid-template-columns: minmax(0, 1fr); gap: var(--space-1); padding: var(--space-3) 0; border-block-start: 1px solid var(--border); }
.tasks li:first-child { border-block-start: 0; }
.tasks p { margin: 0; line-height: var(--leading-body); }
.tasks__head { display: flex; flex-wrap: wrap; align-items: flex-start; justify-content: space-between; gap: var(--space-1) var(--space-4); }
.tasks__head p { display: flex; flex-wrap: wrap; align-items: baseline; gap: 0 var(--space-3); font-size: var(--type-2); }
.tasks__head p span { font-size: var(--type-1); color: var(--text-muted); }
.tasks__why { max-width: 72ch; font-size: var(--type-1); color: var(--text-muted); }
.tasks__why strong { color: var(--text); font-weight: 500; }
.tasks dl { display: grid; gap: var(--space-1); margin: 0 0 var(--space-2); }
.tasks dl div { display: flex; flex-wrap: wrap; justify-content: space-between; gap: 0 var(--space-4); max-width: 34rem; font-size: var(--type-1); line-height: var(--leading-body); }
.tasks dt { color: var(--text-muted); }
.tasks dd { margin: 0; font-weight: 500; }
</style>
