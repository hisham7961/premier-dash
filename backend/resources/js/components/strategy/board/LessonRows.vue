<script setup>
/* What was learned. A lesson is told to the next question of its kind only once somebody approved it, and in this company alone. */
import { computed } from 'vue';
import LegalDialog from '../../legal/LegalDialog.vue';
import NothingYet from '../../legal/NothingYet.vue';
import RowList from '../../legal/RowList.vue';
import UiButton from '../../UiButton.vue';
import { asWritten } from '../../../lib/bilingual.js';
import { decisionAt, LESSON_TONES } from '../../../lib/strategy/board.js';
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
    ],
})));
const review = (one, state) => dialog.ask({
    title: word(state), body: word(`${state}Note`), action: word(state), said: word(`is_${state}`), fields: [{ key: 'note', type: 'long', label: t('strategy.board.form.note') }],
    send: (body) => center.put(`/lessons/${one.id}`, { ...body, state }),
});
/** A page that shows one of them elsewhere asks about it here. */
defineExpose({ review });
</script>

<template>
  <RowList v-if="rows.length > 0" :rows="rows">
    <template v-if="auth.can('strategy.approve')" #acts="{ row }">
      <UiButton v-if="row.one.state === 'proposed'" size="sm" variant="primary" @click="review(row.one, 'approved')">{{ word('approved') }}</UiButton>
      <UiButton v-if="row.one.state !== 'retired'" size="sm" variant="ghost" @click="review(row.one, 'retired')">{{ word('retired') }}</UiButton>
    </template>
  </RowList>
  <NothingYet v-else-if="empty" :text="empty" />
  <LegalDialog :dialog="dialog" />
</template>
