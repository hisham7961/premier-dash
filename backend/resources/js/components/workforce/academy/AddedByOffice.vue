<script setup>
/* What this office wants an employee to know besides what its role brings: the points, the papers, what comes first, and how far it is with its exercises. */
import OpenableLink from '../../legal/OpenableLink.vue';
import StateMark from '../shared/StateMark.vue';
import { formatList } from '../../../lib/format.js';
import { inLocale } from '../../../lib/bilingual.js';
import { isolateFigures } from '../../figureText.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({ added: { type: Array, required: true } });

const { t, locale } = useI18n();
const word = (key, values) => t(`workforce.academy.employee.${key}`, values);
const told = (one) => ({ tone: one.is_through ? 'positive' : 'neutral', icon: one.is_through ? 'check' : 'pending', en: word('progress', one), ar: word('progress', one) });
const nameOf = (id) => { const one = props.added.find((its) => its.id === id); return one ? one.title[locale.value] : null; };
const first = (one) => one.waits_for.map(nameOf).filter(Boolean);
</script>

<template>
  <ul class="added">
    <li v-for="one in added" :key="one.id">
      <div class="added__head"><strong dir="auto">{{ one.title[locale] }}</strong><StateMark v-if="one.is_through !== null" :told="told(one)" /></div>
      <p v-if="one.is_through === null">{{ word('noExercises') }}</p>
      <p v-if="first(one).length > 0">{{ word('first', { names: formatList(first(one), locale) }) }}</p>
      <ul v-if="one.knows.length > 0" :aria-label="word('knows')"><li v-for="(point, at) in one.knows" :key="at" dir="auto">{{ isolateFigures(point[locale] || point.en || point.ar) }}</li></ul>
      <p v-if="one.papers.length > 0" class="added__papers"><OpenableLink v-for="paper in one.papers" :key="paper.id" :to="`/workforce/academy/materials/${paper.id}`"><bdi>{{ paper.title }}</bdi></OpenableLink></p>
    </li>
  </ul>
</template>

<style scoped>
.added { margin: 0; padding: 0; list-style: none; }
.added > li { display: grid; gap: var(--space-1); padding: var(--space-3) 0; border-block-start: 1px solid var(--border); }
.added > li:first-child { border-block-start: 0; }
.added p { margin: 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-muted); }
.added__head { display: flex; flex-wrap: wrap; justify-content: space-between; gap: var(--space-1) var(--space-4); font-size: var(--type-2); line-height: var(--leading-body); }
.added ul { margin: 0; padding-inline-start: var(--space-4); font-size: var(--type-1); line-height: var(--leading-read); }
.added__papers { display: flex; flex-wrap: wrap; gap: 0 var(--space-4); }
.added__papers a { display: inline-flex; align-items: center; min-height: 40px; font-weight: 500; color: var(--brand-ink); text-decoration-line: underline; }
</style>
