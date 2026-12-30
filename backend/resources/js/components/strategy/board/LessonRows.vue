<script setup>
/* What was learned, each lesson large in its own words, and under it of which decision it came, who wrote it and who read it over. A lesson is told to the next question of its kind only once somebody approved it, and in this company alone. */
import { computed } from 'vue';
import LegalDialog from '../../legal/LegalDialog.vue';
import NothingYet from '../../legal/NothingYet.vue';
import OpenableName from '../../OpenableName.vue';
import StatusChip from '../../StatusChip.vue';
import UiButton from '../../UiButton.vue';
import { asWritten } from '../../../lib/bilingual.js';
import { decisionAt, LESSON_TONES } from '../../../lib/strategy/board.js';
import { isolateFigures } from '../../figureText.js';
import { formatDate } from '../../../lib/format.js';
import { sentenceOf } from '../../../lib/strategy/words.js';
import { useAuthStore } from '../../../stores/auth.js';
import { useDialog } from '../../../composables/useDialog.js';
import { useI18n } from '../../../i18n/index.js';
import { useStrategyApi } from '../../../composables/useStrategyView.js';

const props = defineProps({ lessons: { type: Array, required: true }, empty: { type: String, default: null }, /** With the way to the decision each came of. */ leads: { type: Boolean, default: false } });
const emit = defineEmits(['done']);
const { t, locale } = useI18n();
const auth = useAuthStore();
const center = useStrategyApi();
const dialog = useDialog(() => emit('done'));
const word = (key, values) => t(`strategy.board.lessons.${key}`, values);

const rows = computed(() => props.lessons.map((one) => ({
    key: one.id, one, quote: one.text, state: sentenceOf(one.state_name, locale.value), tone: LESSON_TONES[one.state], to: props.leads ? decisionAt(one.decision_id) : null, name: props.leads ? t(`strategy.board.kinds.${one.kind}`) : null,
    about: [
        word('writtenBy', { who: asWritten(one.written_by?.name ?? word('somebody')), day: formatDate(one.written_at, locale.value) }),
        one.reviewed_by ? word('reviewedBy', { who: asWritten(one.reviewed_by.name), day: formatDate(one.reviewed_at, locale.value) }) : null, one.review_note ? asWritten(one.review_note) : null,
    ].filter(Boolean),
})));
const review = (one, state) => dialog.ask({
    title: word(state), body: word(`${state}Note`), action: word(state), said: word(`is_${state}`), fields: [{ key: 'note', type: 'long', label: t('strategy.board.form.note') }],
    send: (body) => center.put(`/lessons/${one.id}`, { ...body, state }),
});
/** A page that shows one of them elsewhere asks about it here. */
defineExpose({ review });
</script>

<template>
  <ul v-if="rows.length > 0" class="lessons">
    <li v-for="row in rows" :key="row.key" :class="{ 'is-waiting': row.one.state === 'proposed' }">
      <q><bdi dir="auto">{{ row.quote }}</bdi></q>
      <p class="lessons__of"><OpenableName v-if="row.to" :to="row.to">{{ row.name }}</OpenableName><StatusChip :tone="row.tone" :label="row.state" /></p>
      <p class="lessons__about"><span v-for="line in row.about" :key="line">{{ isolateFigures(line) }}</span></p>
      <div v-if="auth.can('strategy.approve') && row.one.state !== 'retired'" class="lessons__acts">
        <UiButton v-if="row.one.state === 'proposed'" size="sm" variant="primary" @click="review(row.one, 'approved')">{{ word('approved') }}</UiButton>
        <UiButton size="sm" variant="ghost" @click="review(row.one, 'retired')">{{ word('retired') }}</UiButton>
      </div>
    </li>
  </ul>
  <NothingYet v-else-if="empty" :text="empty" />
  <LegalDialog :dialog="dialog" />
</template>

<style scoped>
.lessons { display: grid; gap: var(--space-5); margin: 0; padding: 0; list-style: none; }
.lessons li { display: grid; justify-items: start; gap: var(--space-1); padding-inline-start: var(--space-4); border-inline-start: 4px solid var(--teal-hue); }
.lessons .is-waiting { border-inline-start-color: var(--lime-hue); }
.lessons q { quotes: none; margin-block-end: var(--space-1); font-size: var(--type-3); font-weight: var(--weight-name); line-height: var(--leading-body); overflow-wrap: anywhere; }
.lessons p { margin: 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-3); }
.lessons .lessons__of { display: flex; flex-wrap: wrap; align-items: center; gap: var(--space-1) var(--space-3); font-size: var(--type-2); color: var(--text); }
.lessons .lessons__about { display: flex; flex-wrap: wrap; gap: var(--space-1) var(--space-4); }
.lessons__acts { display: flex; flex-wrap: wrap; gap: var(--space-2); margin-block-start: var(--space-1); }
/* A quiet act has no ground, so its words and not its edge stand under the lines over it. */
.lessons__acts > :first-child:last-child { margin-inline-start: calc(-1 * var(--space-4)); }
</style>
