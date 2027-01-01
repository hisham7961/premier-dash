<script setup>
/* What this office wants to be known under one name: the points, the papers and exercises that belong to them, what comes first and for whom.
 * The one that waits for a yes, where no exercise does, lies on the signal (`leads`). */
import { computed } from 'vue';
import ForWhom from './ForWhom.vue';
import OpenableLink from '../../legal/OpenableLink.vue';
import Piece from '../../layout/Piece.vue';
import StateMark from '../shared/StateMark.vue';
import UiButton from '../../UiButton.vue';
import { formatList } from '../../../lib/format.js';
import { isolateFigures } from '../../figureText.js';
import { markOf } from '../../../lib/workforce/academy.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({ one: { type: Object, required: true }, leads: Boolean });
defineEmits(['act']);

const { t, tn, locale } = useI18n();
const word = (key) => t(`workforce.academy.exercises.${key}`);
const acts = computed(() => ['approve', 'change', 'replace', 'end'].filter((act) => props.one.may[act]));
const says = computed(() => [['holds', props.one.holds_days], ['papersClosed', props.one.papers_closed_to_you]].filter(([, n]) => n > 0).map(([key, n]) => tn(`workforce.academy.exercises.${key}`, n)));
</script>

<template>
  <component :is="leads ? Piece : 'li'" :as="leads ? 'li' : null" class="known" :hue="leads ? 'lime' : null" :class="{ 'known--leads on-signal': leads }">
    <div class="known__head"><h3 dir="auto">{{ one.title[locale] }}</h3><StateMark :told="markOf('state', one.state)" /></div>
    <ul v-if="one.knows.length > 0" class="known__points"><li v-for="(point, at) in one.knows" :key="at" dir="auto">{{ isolateFigures(point[locale] || point.en || point.ar) }}</li></ul>
    <p v-if="one.materials.length > 0" class="known__line"><span>{{ word('papers') }}</span><OpenableLink v-for="paper in one.materials" :key="paper.id" :to="`/workforce/academy/materials/${paper.id}`"><bdi>{{ paper.title }}</bdi></OpenableLink></p>
    <p v-if="one.exercises.length > 0" class="known__line"><span>{{ word('itsExercises') }}</span><span v-for="its in one.exercises" :key="its.id" class="known__one"><bdi>{{ its.title }}</bdi></span></p>
    <p v-if="one.comes_first.length > 0" class="known__line"><span>{{ word('first') }}</span>{{ formatList(one.comes_first.map(({ title }) => title[locale]), locale) }}</p>
    <ForWhom :one="one" :says="says" />
    <div v-if="acts.length > 0" class="known__acts"><UiButton v-for="act in acts" :key="act" size="sm" :variant="act === 'approve' ? 'primary' : leads ? 'ghost' : act === 'end' ? 'danger-quiet' : 'secondary'" @click="$emit('act', act)">{{ word(`act.${act}`) }}</UiButton></div>
  </component>
</template>

<style scoped>
.known { display: grid; grid-template-columns: minmax(0, 1fr); gap: var(--space-3); padding-block: var(--space-4); }
.known:first-child { padding-block-start: 0; }
.known:last-child { padding-block-end: 0; }
.known + .known { border-block-start: 1px solid var(--line); }
.known.known--leads { padding: var(--space-5); border: 0; }
.known--leads .known__points li::before { background: currentColor; }
.known__head { display: grid; justify-items: start; gap: var(--space-1); }
.known h3 { margin: 0; font-size: var(--type-3); font-weight: var(--weight-name); line-height: var(--leading-head); }
.known__points { display: grid; gap: var(--space-2); margin: 0; padding: 0; list-style: none; font-size: var(--type-2); line-height: var(--leading-body); }
.known__points li { position: relative; padding-inline-start: var(--space-5); }
.known__points li::before { content: ''; position: absolute; inset-inline-start: 0; inset-block-start: 7px; inline-size: 12px; block-size: 8px; border-radius: var(--corner-mark); background: var(--sky); }
.known__line { display: flex; flex-wrap: wrap; align-items: center; gap: 0 var(--space-3); margin: 0; min-height: 28px; font-size: var(--type-1); line-height: var(--leading-body); }
.known__line span { color: var(--text-3); }
.known__line a { display: inline-flex; align-items: center; min-height: 40px; font-weight: var(--weight-name); color: var(--text); text-decoration-line: underline; }
.known__one:not(:last-child)::after { content: ','; }
.known__one:lang(ar):not(:last-child)::after { content: '،'; }
.known__acts { display: flex; flex-wrap: wrap; gap: var(--space-2); }
</style>
