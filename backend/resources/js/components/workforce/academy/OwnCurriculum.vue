<script setup>
/* What this office wants to be known: the points, with the papers and exercises that belong to them, what comes first and for whom. */
import { computed } from 'vue';
import ForWhom from './ForWhom.vue';
import OpenableLink from '../../legal/OpenableLink.vue';
import StateMark from '../shared/StateMark.vue';
import UiButton from '../../UiButton.vue';
import { formatList } from '../../../lib/format.js';
import { isolateFigures } from '../../figureText.js';
import { markOf } from '../../../lib/workforce/academy.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({ one: { type: Object, required: true } });
defineEmits(['act']);

const { t, tn, locale } = useI18n();
const word = (key) => t(`workforce.academy.exercises.${key}`);
const acts = computed(() => ['approve', 'change', 'replace', 'end'].filter((act) => props.one.may[act]));
const says = computed(() => [['holds', props.one.holds_days], ['papersClosed', props.one.papers_closed_to_you]].filter(([, n]) => n > 0).map(([key, n]) => tn(`workforce.academy.exercises.${key}`, n)));
</script>

<template>
  <li class="own">
    <div class="own__head"><strong dir="auto">{{ one.title[locale] }}</strong><StateMark :told="markOf('state', one.state)" /></div>
    <ForWhom :one="one" :says="says" />
    <ul v-if="one.knows.length > 0"><li v-for="(point, at) in one.knows" :key="at" dir="auto">{{ isolateFigures(point[locale] || point.en || point.ar) }}</li></ul>
    <p v-if="one.materials.length > 0" class="own__line"><span>{{ word('papers') }}</span><OpenableLink v-for="paper in one.materials" :key="paper.id" :to="`/workforce/academy/materials/${paper.id}`"><bdi>{{ paper.title }}</bdi></OpenableLink></p>
    <p v-if="one.exercises.length > 0" class="own__line"><span>{{ word('itsExercises') }}</span><bdi v-for="its in one.exercises" :key="its.id">{{ its.title }}</bdi></p>
    <p v-if="one.comes_first.length > 0" class="own__line"><span>{{ word('first') }}</span>{{ formatList(one.comes_first.map(({ title }) => title[locale]), locale) }}</p>
    <div v-if="acts.length > 0" class="own__acts"><UiButton v-for="act in acts" :key="act" size="sm" :variant="act === 'approve' ? 'primary' : act === 'end' ? 'danger-quiet' : 'secondary'" @click="$emit('act', act)">{{ word(`act.${act}`) }}</UiButton></div>
  </li>
</template>

<style scoped>
.own { display: grid; grid-template-columns: minmax(0, 1fr); gap: var(--space-1); padding: var(--space-4) var(--space-4); border-block-end: 1px solid var(--border); }
.own:last-child { border-block-end: 0; }
.own__head { display: flex; flex-wrap: wrap; align-items: flex-start; justify-content: space-between; gap: var(--space-1) var(--space-4); font-size: var(--type-2); line-height: var(--leading-body); }
.own ul { margin: var(--space-1) 0; padding-inline-start: var(--space-4); font-size: var(--type-1); line-height: var(--leading-read); }
.own__line { display: flex; flex-wrap: wrap; align-items: center; gap: 0 var(--space-3); margin: 0; min-height: 32px; font-size: var(--type-1); line-height: var(--leading-body); }
.own__line span { color: var(--text-muted); }
.own__line a { display: inline-flex; align-items: center; min-height: 40px; font-weight: 500; color: var(--brand-ink); text-decoration-line: underline; }
.own__acts { display: flex; flex-wrap: wrap; gap: var(--space-2); padding-block-start: var(--space-2); }
@media (max-width: 640px) { .own { padding-inline: 0; } }
</style>
