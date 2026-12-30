<script setup>
/*
 * What an experiment waits for now, in words, with the one step that brings it on. On lime for whoever may take it today; where its day has not
 * come, or the step is somebody else's, the same words stand on graphite. Once the board was asked, what came of it.
 */
import { computed } from 'vue';
import OpenableLink from '../../legal/OpenableLink.vue';
import Tile from '../../layout/Tile.vue';
import UiButton from '../../UiButton.vue';
import { formatDate } from '../../../lib/format.js';
import { awaitsOf } from '../../../lib/enterprise/experiments.js';
import { onSignal } from '../../../lib/signal.js';
import { today } from '../../../lib/legalRisk.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({ one: { type: Object, required: true }, may: { type: Boolean, required: true }, /** Where it stands among others, its name and the way to it. */ to: { type: [String, Object], default: null }, title: { type: String, default: null }, grips: { type: Object, default: () => ({}) } });
defineEmits(['act']);
const { t, locale } = useI18n();
const word = (key, values) => t(`enterprise.marketing.${key}`, values);
const next = computed(() => awaitsOf(props.one, today()));
const canAct = computed(() => props.may && next.value?.act != null);
const look = computed(() => (next.value === null ? { hue: 'teal' } : onSignal(canAct.value)));
</script>

<template>
  <Tile v-bind="look" class="next" :title="title ?? word(next === null ? 'follows' : 'todayIs')" :wide="12" :grips="grips">
    <template v-if="next">
      <p v-if="to" class="next__says"><OpenableLink :to="to"><bdi>{{ one.title }}</bdi></OpenableLink></p>
      <p :class="{ next__says: !to }">{{ word(`needs.${next.key}`, { day: one.starts_on ? formatDate(one.starts_on, locale) : '' }) }}</p>
      <div v-if="canAct" class="next__acts"><UiButton variant="primary" @click="$emit('act', next.act)">{{ word(`${next.act}.open`) }}</UiButton></div>
    </template>
    <p v-else-if="one.decision.id === null" class="next__says">{{ word('decisionHidden') }}</p>
    <template v-else>
      <p v-for="lesson in one.decision.lessons" :key="lesson.id" class="next__lesson" :lang="lesson.language" dir="auto">{{ lesson.text }}</p>
      <p v-if="one.decision.lessons.length === 0" class="next__says">{{ word('noLesson') }}</p>
      <p class="next__acts"><OpenableLink :to="one.decision.link">{{ word('openDecision') }}</OpenableLink></p>
    </template>
  </Tile>
</template>

<style scoped>
.next p { margin: var(--space-3) 0 0; font-size: var(--type-1); line-height: var(--leading-body); overflow-wrap: anywhere; }
.next .next__says { font-size: var(--type-3); font-weight: var(--weight-name); line-height: var(--leading-head); }
.next .next__lesson { font-size: var(--type-2); white-space: pre-line; }
.next .next__acts { display: flex; flex-wrap: wrap; align-items: center; gap: var(--space-2) var(--space-3); margin-block-start: auto; padding-block-start: var(--space-4); }
</style>
