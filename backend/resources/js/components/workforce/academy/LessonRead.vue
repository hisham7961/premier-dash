<script setup>
/*
 * One lesson read in full: how it stands and what moves it on, with the button beside it, then what came against what was expected
 * and the thread of it (`LessonTold`), and at the end who wrote, reviewed and settled it and where it came from. It holds once a
 * second person agreed. It stands beside the list of lessons and on a page of its own.
 */
import { computed } from 'vue';
import FactList from '../../legal/FactList.vue';
import LessonTold from './LessonTold.vue';
import OpenableLink from '../../legal/OpenableLink.vue';
import Piece from '../../layout/Piece.vue';
import RoundWay from '../../layout/RoundWay.vue';
import StateMark from '../shared/StateMark.vue';
import UiButton from '../../UiButton.vue';
import WhoLine from '../shared/WhoLine.vue';
import { asWritten } from '../../../lib/bilingual.js';
import { formatDateTime } from '../../../lib/format.js';
import { markOf } from '../../../lib/workforce/academy.js';
import { useI18n } from '../../../i18n/index.js';
import { useOpenable } from '../../../composables/useOpenable.js';
import { whoOf } from '../../../lib/workforce/staff.js';

const props = defineProps({ lesson: { type: Object, required: true }, beside: { type: Boolean, default: false } });
defineEmits(['act']);

const { t, locale } = useI18n();
const word = (key, values) => t(`workforce.academy.lessons.${key}`, values);
const openable = useOpenable();
const own = computed(() => openable(`/workforce/lessons/${props.lesson.id}`));
/** What moves it on is the one in colour. */
const NAMES = { review: 'review', propose: 'propose', offer_to_all: 'offer', change: 'change', end: 'end' };
const next = computed(() => ['propose', 'review'].find((one) => props.lesson.may[one]) ?? null);
const acts = computed(() => Object.keys(NAMES).filter((one) => props.lesson.may[one]).sort((a, b) => Number(b === next.value) - Number(a === next.value)));
const look = (one) => (one === next.value ? 'primary' : next.value ? 'ghost' : one === 'end' ? 'danger-quiet' : 'secondary');
const by = (who, at) => (who ? `${asWritten(who.name)}${at ? `${t('workforce.academy.list.sep')}${formatDateTime(at, locale.value)}` : ''}` : null);
const facts = computed(() => {
    const it = props.lesson;

    return [
        { key: 'by', label: word('by'), value: by(it.made_by), sentence: true }, { key: 'reviewed', label: word('reviewedBy'), value: by(it.reviewed_by, it.reviewed_at), sentence: true },
        { key: 'settled', label: word('settledBy'), value: by(it.settled_by, it.settled_at), sentence: true, note: it.settled_note },
    ].filter(({ value }) => value);
});
const ways = computed(() => [['work', 'order_id', '/workforce/work'], ['result', 'result_id', '/workforce/results'], ['decision', 'decision_id', '/strategy/decisions'], ['memory', 'knowledge_id', '/workforce/memory']]
    .filter(([, of]) => props.lesson[of]).map(([key, of, to]) => ({ key, to: `${to}/${props.lesson[of]}` })));
</script>

<template>
  <div class="lesson">
    <div class="lesson__in">
      <Piece class="lesson__head" :hue="next ? 'lime' : null" :cuts="beside && own ? { te: [60, 60] } : {}" :class="{ 'on-signal': next }">
        <h2 v-if="beside" dir="auto">{{ lesson.title }}</h2>
        <p class="lesson__state"><StateMark :told="markOf('lesson', lesson.state)" /><span>{{ word(`next.${lesson.state.key}`) }}</span></p>
        <OpenableLink v-if="lesson.state.key === 'proposed' && lesson.approval_id" :to="`/workforce/approvals/${lesson.approval_id}`">{{ word('toApproval') }}</OpenableLink>
        <div v-if="acts.length > 0" class="lesson__acts"><UiButton v-for="one in acts" :key="one" :variant="look(one)" @click="$emit('act', one)">{{ word(`act.${NAMES[one]}`) }}</UiButton></div>
        <template v-if="beside && own" #cut><RoundWay :to="own" :label="t('record.openAlone')" /></template>
      </Piece>
      <LessonTold class="lesson__told" :lang="lesson.language" :lesson="lesson" />
      <Piece class="lesson__about">
        <h3>{{ word('about') }}</h3>
        <WhoLine v-if="lesson.employee" :who="whoOf(lesson.employee)" :size="44" />
        <FactList :facts="facts" />
        <p v-if="ways.length > 0" class="lesson__ways"><OpenableLink v-for="{ key, to } in ways" :key="key" :to="to">{{ word(key) }}</OpenableLink></p>
        <p class="lesson__note">{{ word('stays') }}</p>
      </Piece>
    </div>
  </div>
</template>

<style scoped>
.lesson { container-type: inline-size; }
.lesson__in { display: grid; grid-template-columns: minmax(0, 1fr); gap: var(--frame-gap); }
.lesson :is(h2, h3, p) { margin: 0; line-height: var(--leading-body); }
/* Words in the other language keep their own direction and stand where the reading begins, not across the panel from their name. */
.lesson h2[dir='auto'] { inline-size: fit-content; max-inline-size: 100%; }
.lesson__head { display: grid; justify-items: start; gap: var(--space-3); padding: var(--space-5); }
.lesson .lesson__head h2 { max-inline-size: calc(100% - var(--space-7)); font-size: var(--figure-middle); font-weight: var(--weight-lead); line-height: var(--leading-head); overflow-wrap: anywhere; }
.lesson__state { display: flex; flex-wrap: wrap; align-items: center; gap: var(--space-1) var(--space-3); font-size: var(--type-2); }
.lesson__acts { display: flex; flex-wrap: wrap; gap: var(--space-2); }
.lesson__about { display: grid; align-content: start; gap: var(--space-3); padding: var(--space-5); }
.lesson__about h3 { font-size: var(--type-2); font-weight: var(--weight-name); }
.lesson__note { font-size: var(--type-1); color: var(--text-3); }
.lesson__ways { display: flex; flex-wrap: wrap; gap: 0 var(--space-4); }
.lesson__ways a, .lesson__head > a { display: inline-flex; align-items: center; min-height: 40px; font-size: var(--type-1); font-weight: var(--weight-name); color: var(--text); text-decoration-line: underline; }
/* On a page of its own what is known of it stands beside its thread. */
@container (min-width: 60rem) { .lesson__in { grid-template-columns: minmax(0, 1fr) 20rem; grid-template-rows: auto 1fr; } .lesson__about { grid-column: 2; grid-row: 1 / 3; align-self: start; } }
</style>
