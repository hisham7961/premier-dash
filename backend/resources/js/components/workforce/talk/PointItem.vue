<script setup>
/*
 * One point of the minutes: who laid it before the meeting and when, in their words, with the records it points
 * to, how it stands, what was answered, and what its reader may do with it. The acts are the server's.
 */
import { computed } from 'vue';
import CameOut from './CameOut.vue';
import OpenableLink from '../../legal/OpenableLink.vue';
import RefList from './RefList.vue';
import StateMark from '../shared/StateMark.vue';
import UiButton from '../../UiButton.vue';
import WhoLine from '../shared/WhoLine.vue';
import { isolateFigures } from '../../figureText.js';
import { asWritten, saidIn } from '../../../lib/bilingual.js';
import { answersTo } from '../../../lib/workforce/talk.js';
import { formatDate, formatTime } from '../../../lib/format.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    /** A point as `minutes` has it. A disagreement between two results has `found` and nobody who wrote it. */
    point: { type: Object, required: true },
    kind: { type: String, required: true },
    minutes: { type: Object, required: true },
    /** It stands beneath the point it answers. */
    beneath: { type: Boolean, default: false },
    /** Who said it and when stands beside it already. */
    named: { type: Boolean, default: false },
});
defineEmits(['act']);

const { t, locale } = useI18n();
const word = (key, values) => t(`workforce.talk.meeting.${key}`, values);
const answers = computed(() => (props.point.id === null ? [] : answersTo(props.minutes, props.point.id)));
const isStanding = computed(() => ['question', 'decision', 'action'].includes(props.kind) || ['withdrawn'].includes(props.point.state));
const isTakenBack = computed(() => props.point.state === 'withdrawn');
const decided = computed(() => (props.point.decided_by ? word(props.point.state === 'approved' ? 'approvedBy' : 'refusedBy', { name: asWritten(props.point.decided_by), day: formatDate(props.point.decided_at, locale.value) }) : null));
const elsewhere = computed(() => (props.kind === 'decision' && props.point.belongs_to !== 'here' ? props.point.belongs_to : null));
const ACTS = { decide: [['approve', 'secondary'], ['refuse', 'ghost']], give: [['give', 'secondary']], answer: [['answer', 'secondary']], take_back: [['take_back', 'ghost']] };
const acts = computed(() => (props.point.may ?? []).flatMap((act) => ACTS[act] ?? []));
</script>

<template>
  <li class="point" :class="{ 'point--beneath': beneath, 'point--gone': isTakenBack }">
    <template v-if="point.found">
      <p class="point__words">{{ isolateFigures(saidIn(point.found, locale)) }}</p>
      <p class="point__about"><span>{{ word('foundDisagreement') }}</span><OpenableLink v-if="point.to" :to="point.to">{{ t('workforce.talk.came.open') }}</OpenableLink></p>
    </template>
    <template v-else>
      <p v-if="point.words" class="point__words"><bdi>{{ point.words }}</bdi></p>
      <p v-else class="point__words point__words--gone">{{ word('wordsGone') }}</p>
      <div v-if="kind === 'action'" class="point__who"><WhoLine :who="point.to" :size="28" /><span>{{ isolateFigures(point.due_on ? word('dueOn', { day: formatDate(point.due_on, locale) }) : word('noDay')) }}</span></div>
      <p v-if="isStanding || (point.by && !named)" class="point__about">
        <StateMark v-if="isStanding" of="point" :state="point.state" />
        <span v-if="point.by && !named">{{ isolateFigures(word(kind === 'action' || kind === 'decision' ? 'proposedBy' : 'saidBy', { name: asWritten((locale === 'ar' ? point.by.name_ar : null) ?? point.by.name), time: formatTime(point.at, locale) })) }}</span>
      </p>
      <p v-if="decided" class="point__about">{{ isolateFigures(decided) }}</p>
      <p v-if="point.note" class="point__note"><bdi>{{ point.note }}</bdi></p>
      <p v-if="elsewhere" class="point__about"><span>{{ word(`belongs.${elsewhere}`) }}</span><OpenableLink v-if="point.decided_at_page" :to="point.decided_at_page">{{ word(`belongsWay.${elsewhere}`) }}</OpenableLink></p>
      <RefList :refs="point.refs ?? []" />
      <CameOut v-if="kind === 'action' && (point.order || point.came_out)" :came="point.came_out ?? null" :order="point.order" />
      <div v-if="acts.length > 0" class="point__acts"><UiButton v-for="[act, variant] in acts" :key="act" size="sm" :variant="variant" @click="$emit('act', act, point)">{{ word(`acts.${act}`) }}</UiButton></div>
    </template>
    <ul v-if="answers.length > 0" class="point__answers"><PointItem v-for="one in answers" :key="one.id" :point="one" kind="said" :minutes="minutes" beneath @act="(act, about) => $emit('act', act, about)" /></ul>
  </li>
</template>

<style scoped>
.point { display: grid; grid-template-columns: minmax(0, 1fr); gap: var(--space-2); padding: var(--space-4) 0; border-block-end: 1px solid var(--border); }
.point:last-child { border-block-end: 0; }
.point p { margin: 0; }
.point__words { max-width: 68ch; font-size: var(--type-2); line-height: var(--leading-read); color: var(--text); white-space: pre-line; overflow-wrap: anywhere; }
.point__words--gone, .point--gone > .point__words { color: var(--text-muted); }
.point--gone > .point__words { text-decoration: line-through; }
.point__about { display: flex; flex-wrap: wrap; align-items: baseline; gap: var(--space-1) var(--space-3); font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-muted); }
.point__about a { font-weight: 500; color: var(--brand-ink); text-decoration-line: underline; }
.point__who { display: flex; flex-wrap: wrap; align-items: center; gap: var(--space-2) var(--space-4); font-size: var(--type-1); color: var(--text); }
.point__note { padding-inline-start: var(--space-3); border-inline-start: 2px solid var(--border-strong); font-size: var(--type-1); line-height: var(--leading-body); color: var(--text); overflow-wrap: anywhere; }
.point__acts { display: flex; flex-wrap: wrap; gap: var(--space-2); margin-block-start: var(--space-1); }
.point__answers { margin: var(--space-1) 0 0; padding-inline-start: var(--space-4); border-inline-start: 2px solid var(--border); list-style: none; }
.point--beneath { padding: var(--space-2) 0; }
</style>
