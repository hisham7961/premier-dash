<script setup>
/* What somebody said of a result, what they say is right, and what was made of it. The result it is about stays as it was. */
import { computed } from 'vue';
import OpenableLink from '../../legal/OpenableLink.vue';
import StateMark from '../shared/StateMark.vue';
import UiButton from '../../UiButton.vue';
import WhoLine from '../shared/WhoLine.vue';
import { asWritten } from '../../../lib/bilingual.js';
import { formatDateTime } from '../../../lib/format.js';
import { isolateFigures } from '../../figureText.js';
import { markOf } from '../../../lib/workforce/academy.js';
import { useI18n } from '../../../i18n/index.js';
import { whoOf } from '../../../lib/workforce/staff.js';

const props = defineProps({ one: { type: Object, required: true } });
defineEmits(['answer']);

const { t, locale } = useI18n();
const word = (key, values) => t(`workforce.academy.remarks.${key}`, values);
const told = (key, who, at) => isolateFigures(word(key, { who: asWritten(who?.name), when: formatDateTime(at, locale.value) }));
const ways = computed(() => [
    ['result', props.one.result_id && !props.one.is_kept ? `/workforce/results/${props.one.result_id}` : null],
    ['toMemory', props.one.knowledge_id ? `/workforce/memory/${props.one.knowledge_id}` : null],
    ['toExercise', props.one.exercise_id ? '/workforce/academy/exercises' : null],
    ['toVersion', props.one.new_version_id ? `/workforce/studio/versions/${props.one.new_version_id}` : null],
].filter(([, to]) => to));
</script>

<template>
  <li class="remark">
    <div class="remark__what">
      <p class="remark__marks"><StateMark :told="markOf('said', one.verdict)" /><bdi v-if="one.order.title">{{ one.order.title }}</bdi></p>
      <p v-if="one.is_kept">{{ word('closed') }}</p>
      <p v-if="one.reason" class="remark__said" dir="auto">{{ one.reason }}</p>
      <p v-if="one.right_answer"><span>{{ word('right') }}</span><br><bdi dir="auto" class="remark__said">{{ one.right_answer }}</bdi></p>
      <p v-if="one.step"><span>{{ word('step') }}</span></p>
      <p><span>{{ told('saidBy', one.said_by, one.said_at) }}</span></p>
    </div>
    <div class="remark__came">
      <WhoLine v-if="one.employee" :who="whoOf(one.employee)" :size="28" />
      <StateMark :told="markOf('feedback', one.state)" />
      <p v-if="one.became"><span>{{ word('became') }}</span> {{ one.became[locale] }}</p>
      <p v-if="one.review_note" dir="auto">{{ one.review_note }}</p>
      <p v-if="one.reviewed_at"><span>{{ told('answeredBy', one.reviewed_by, one.reviewed_at) }}</span></p>
      <p v-if="ways.length > 0" class="remark__ways"><OpenableLink v-for="[key, to] in ways" :key="key" :to="to">{{ word(key) }}</OpenableLink></p>
      <UiButton v-if="one.may.review" size="sm" variant="primary" @click="$emit('answer')">{{ word('answer') }}</UiButton>
    </div>
  </li>
</template>

<style scoped>
.remark { display: grid; grid-template-columns: minmax(0, 1.7fr) minmax(0, 1fr); gap: var(--space-2) var(--space-5); padding: var(--space-4); border-block-end: 1px solid var(--border); }
.remark:last-child { border-block-end: 0; }
.remark > div { display: grid; align-content: start; justify-items: start; gap: var(--space-2); min-width: 0; }
.remark p { margin: 0; font-size: var(--type-1); line-height: var(--leading-body); overflow-wrap: anywhere; }
.remark p > span { font-size: var(--type-1); color: var(--text-muted); }
.remark__marks { display: flex; flex-wrap: wrap; align-items: center; gap: var(--space-1) var(--space-3); font-weight: 500; }
.remark__said { white-space: pre-line; }
.remark__ways { display: flex; flex-wrap: wrap; gap: 0 var(--space-4); }
.remark__ways a { display: inline-flex; align-items: center; min-height: 40px; font-weight: 500; color: var(--brand-ink); text-decoration-line: underline; }
@media (max-width: 760px) { .remark { grid-template-columns: minmax(0, 1fr); } }
@media (max-width: 640px) { .remark { padding-inline: 0; } }
</style>
