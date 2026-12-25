<script setup>
/* An exercise this office set: the question, what has to come, how that was worked out, and what may be done with it. */
import { computed } from 'vue';
import FoldedPart from '../../legal/FoldedPart.vue';
import ForWhom from './ForWhom.vue';
import StateMark from '../shared/StateMark.vue';
import UiButton from '../../UiButton.vue';
import WhatStands from './WhatStands.vue';
import { isolateFigures } from '../../figureText.js';
import { markOf } from '../../../lib/workforce/academy.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({ one: { type: Object, required: true } });
defineEmits(['act']);

const { t, locale } = useI18n();
const word = (key) => t(`workforce.academy.exercises.${key}`);
const acts = computed(() => ['approve', 'change', 'replace', 'end'].filter((act) => props.one.may[act]));
const says = computed(() => [props.one.skill?.name[locale.value], props.one.kind[locale.value], props.one.feedback_id ? word('fromRemark') : null].filter(Boolean));
</script>

<template>
  <li class="own">
    <div class="own__head"><strong dir="auto">{{ isolateFigures(one.title) }}</strong><StateMark :told="markOf('state', one.state)" /></div>
    <ForWhom :one="one" :says="says" />
    <p v-if="one.state.key === 'draft'" class="own__note">{{ word('draftWaits') }}</p>
    <FoldedPart :label="word('expects')">
      <dl>
        <div v-for="its in one.asked" :key="its.key"><dt>{{ word('asked') }}: {{ its.name[locale] }}</dt><dd><WhatStands :is="its.is" :said="its.said" /></dd></div>
        <div v-for="point in one.expects" :key="point.at"><dt>{{ point.what[locale] }}</dt><dd><WhatStands :is="point.is" :said="point.said" /></dd></div>
      </dl>
      <p class="own__note"><strong>{{ word('reckoning') }}</strong> <span dir="auto">{{ isolateFigures(one.reckoning) }}</span></p>
    </FoldedPart>
    <div v-if="acts.length > 0" class="own__acts"><UiButton v-for="act in acts" :key="act" size="sm" :variant="act === 'approve' ? 'primary' : act === 'end' ? 'danger-quiet' : 'secondary'" @click="$emit('act', act)">{{ word(`act.${act}`) }}</UiButton></div>
  </li>
</template>

<style scoped>
.own { display: grid; grid-template-columns: minmax(0, 1fr); gap: 4px; padding: 14px 16px; border-block-end: 1px solid var(--border); }
.own:last-child { border-block-end: 0; }
.own__head { display: flex; flex-wrap: wrap; align-items: flex-start; justify-content: space-between; gap: 4px 16px; font-size: 14.5px; line-height: 1.7; }
.own__note { margin: 0; max-width: 72ch; font-size: 13.5px; line-height: 1.7; color: var(--text-muted); }
.own__note strong { color: var(--text); }
.own dl { display: grid; gap: 4px; margin: 0 0 8px; }
.own dl div { display: flex; flex-wrap: wrap; justify-content: space-between; gap: 0 20px; max-width: 36rem; font-size: 13.5px; line-height: 1.7; }
.own dt { color: var(--text-muted); }
.own dd { margin: 0; font-weight: 600; }
.own__acts { display: flex; flex-wrap: wrap; gap: 8px; padding-block-start: 6px; }
@media (max-width: 640px) { .own { padding-inline: 0; } }
</style>
