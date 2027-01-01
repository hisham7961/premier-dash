<script setup>
/*
 * A remark read in full: what somebody said, with the result it was said of beside it, and what they say is right. Then what comes of it:
 * while it waits, everything it can become stands on the signal and opens the answer with that chosen; afterwards what it became, by
 * whom, and the way there. The result it is about stays as it was.
 */
import { computed } from 'vue';
import OpenableLink from '../../legal/OpenableLink.vue';
import Piece from '../../layout/Piece.vue';
import StateMark from '../shared/StateMark.vue';
import UiIcon from '../../UiIcon.vue';
import UiButton from '../../UiButton.vue';
import WhoLine from '../shared/WhoLine.vue';
import { asWritten } from '../../../lib/bilingual.js';
import { formatDateTime } from '../../../lib/format.js';
import { isolateFigures } from '../../figureText.js';
import { markOf } from '../../../lib/workforce/academy.js';
import { useI18n } from '../../../i18n/index.js';
import { whoOf } from '../../../lib/workforce/staff.js';

const props = defineProps({ one: { type: Object, required: true }, /** `[{ value, label }]`: what a remark that is right can become. */ becomes: { type: Array, default: () => [] } });
defineEmits(['answer']);

const { t, locale } = useI18n();
const word = (key, values) => t(`workforce.academy.remarks.${key}`, values);
const told = (key, who, at) => isolateFigures(word(key, { who: asWritten(who?.name), when: formatDateTime(at, locale.value) }));
const ways = computed(() => [
    ['toMemory', props.one.knowledge_id ? `/workforce/memory/${props.one.knowledge_id}` : null],
    ['toExercise', props.one.exercise_id ? '/workforce/academy/exercises' : null],
    ['toVersion', props.one.new_version_id ? `/workforce/studio/versions/${props.one.new_version_id}` : null],
].filter(([, to]) => to));
const isAnswered = computed(() => props.one.state.key !== 'open');
</script>

<template>
  <div class="remark">
    <Piece class="remark__said" hue="orchid">
      <div class="remark__words">
        <h2>{{ one.verdict[locale] }}</h2>
        <blockquote v-if="one.reason" dir="auto">{{ one.reason }}</blockquote>
        <p>{{ told('saidBy', one.said_by, one.said_at) }}</p>
      </div>
      <div class="remark__of">
        <h3>{{ word('about') }}</h3>
        <p v-if="one.is_kept">{{ word('closed') }}</p>
        <WhoLine v-if="one.employee" :who="whoOf(one.employee)" :size="44" />
        <p v-if="one.order.title"><bdi>{{ one.order.title }}</bdi></p>
        <p v-if="one.step">{{ word('step') }}</p>
        <p v-if="one.result_id && !one.is_kept" class="remark__ways"><OpenableLink :to="`/workforce/results/${one.result_id}`">{{ word('result') }}</OpenableLink></p>
      </div>
    </Piece>
    <Piece v-if="one.right_answer" class="remark__part" :class="{ 'remark__wide': one.may.review }"><h3>{{ word('right') }}</h3><p class="remark__right" dir="auto">{{ one.right_answer }}</p></Piece>
    <Piece v-if="one.may.review" class="remark__part remark__wide on-signal" hue="lime">
      <h3>{{ word('next') }}</h3>
      <ul v-if="becomes.length > 0" class="remark__becomes"><li v-for="way in becomes" :key="way.value"><button type="button" @click="$emit('answer', way.value)">{{ way.label }}<UiIcon name="chevron" :size="16" /></button></li></ul>
      <div class="remark__foot"><UiButton variant="primary" @click="$emit('answer', null)">{{ word('answer') }}</UiButton><p>{{ word('nextNote') }}</p></div>
    </Piece>
    <Piece v-else class="remark__part">
      <h3>{{ word('became') }}</h3>
      <StateMark :told="markOf('feedback', one.state)" />
      <p v-if="!isAnswered">{{ t('workforce.academy.say.doneNext') }}</p>
      <p v-if="one.became" class="remark__right">{{ one.became[locale] }}</p>
      <p v-if="one.review_note" dir="auto">{{ one.review_note }}</p>
      <p v-if="ways.length > 0" class="remark__ways"><OpenableLink v-for="[key, to] in ways" :key="key" :to="to">{{ word(key) }}</OpenableLink></p>
      <p v-if="one.reviewed_at" class="remark__quiet">{{ told('answeredBy', one.reviewed_by, one.reviewed_at) }}</p>
    </Piece>
  </div>
</template>

<style scoped>
/* What was said takes the width with its result beside it, and so does what it can become; what is right and what came of it share a row. */
.remark { display: grid; grid-template-columns: repeat(auto-fit, minmax(min(100%, 300px), 1fr)); gap: var(--frame-gap); }
.remark :is(p, h2, h3, blockquote) { margin: 0; line-height: var(--leading-body); overflow-wrap: anywhere; }
.remark__said, .remark__wide { grid-column: 1 / -1; }
.remark__said { display: grid; grid-template-columns: repeat(auto-fit, minmax(min(100%, 280px), 1fr)); gap: var(--space-5); padding: var(--space-5); font-size: var(--type-1); }
.remark__words { display: grid; align-content: start; gap: var(--space-3); }
.remark__of { display: grid; align-content: start; justify-items: start; gap: var(--space-2); }
.remark__of h3 { font-size: var(--type-1); font-weight: var(--weight-text); }
.remark__said h2 { font-size: var(--type-2); font-weight: var(--weight-name); }
.remark__said blockquote { font-size: var(--figure-middle); font-weight: var(--weight-lead); line-height: var(--leading-head); white-space: pre-line; }
.remark__part { display: grid; justify-items: start; align-content: start; gap: var(--space-2); padding: var(--space-4) var(--space-5) var(--space-5); font-size: var(--type-1); }
.remark__part h3 { font-size: var(--type-2); font-weight: var(--weight-name); }
.remark__right { font-size: var(--type-3); white-space: pre-line; }
/* Words in the other language keep their own direction and stand where the reading begins, not across the panel from their name. */
.remark [dir='auto'] { inline-size: fit-content; max-inline-size: 100%; }
.remark__quiet { color: var(--text-3); }
.remark__ways { display: flex; flex-wrap: wrap; gap: 0 var(--space-4); }
.remark__ways a { display: inline-flex; align-items: center; min-height: 40px; font-weight: var(--weight-name); color: var(--text); text-decoration-line: underline; }
.remark__becomes { display: grid; grid-template-columns: repeat(auto-fit, minmax(min(100%, 150px), 1fr)); gap: var(--space-2); inline-size: 100%; margin: 0; padding: 0; list-style: none; }
.remark__becomes button { display: flex; align-items: center; justify-content: space-between; gap: var(--space-2); inline-size: 100%; block-size: 100%; min-block-size: 64px; padding: var(--space-3) var(--space-4); border: 0; border-radius: var(--corner-small); background: color-mix(in srgb, var(--on) 10%, transparent); color: inherit; font: inherit; font-size: var(--type-2); font-weight: var(--weight-name); line-height: var(--leading-head); text-align: start; cursor: pointer; }
.remark__becomes button:hover { background: color-mix(in srgb, var(--on) 18%, transparent); }
.remark__foot { display: flex; flex-wrap: wrap; align-items: center; gap: var(--space-2) var(--space-4); margin-block-start: var(--space-2); }
.remark__foot p { flex: 1 1 240px; }
</style>
