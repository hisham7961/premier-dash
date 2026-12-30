<script setup>
/* Kinds of recommendation that were often marked as wrong, and whether they are told as less sure. A person decides that, with the password. */
import { computed } from 'vue';
import LegalDialog from '../../legal/LegalDialog.vue';
import RowList from '../../legal/RowList.vue';
import UiButton from '../../UiButton.vue';
import { asWritten } from '../../../lib/bilingual.js';
import { CALIBRATION_TONES } from '../../../lib/strategy/board.js';
import { formatDate, formatList, formatNumber } from '../../../lib/format.js';
import { sentenceOf } from '../../../lib/strategy/words.js';
import { useAuthStore } from '../../../stores/auth.js';
import { useDialog } from '../../../composables/useDialog.js';
import { useI18n } from '../../../i18n/index.js';
import { useStrategyApi } from '../../../composables/useStrategyView.js';

const props = defineProps({ calibrations: { type: Array, required: true } });
const emit = defineEmits(['done']);
const { t, locale } = useI18n();
const auth = useAuthStore();
const center = useStrategyApi();
const dialog = useDialog(() => emit('done'));
const word = (key, values) => t(`strategy.board.calibration.${key}`, values);
const rows = computed(() => props.calibrations.map((one) => ({
    key: one.id, one, name: sentenceOf(one.kind_name, locale.value), state: sentenceOf(one.state_name, locale.value), tone: CALIBRATION_TONES[one.state], quote: one.review_note,
    about: [
        formatList(Object.entries(one.counts).filter(([, count]) => count > 0).map(([mark, count]) => `${t(`strategy.board.marks.of.${mark}`)}: ${formatNumber(count, { locale: locale.value })}`), locale.value), sentenceOf(one.does, locale.value),
        one.reviewed_by ? word('by', { who: asWritten(one.reviewed_by.name), day: formatDate(one.reviewed_at, locale.value) }) : null,
    ],
})));
const decide = (one, isTaken) => dialog.ask({
    title: word(isTaken ? 'take' : 'leave'), about: sentenceOf(one.kind_name, locale.value), body: sentenceOf(one.does, locale.value), action: word(isTaken ? 'take' : 'leave'), said: word(isTaken ? 'taken' : 'left'), fields: [{ key: 'note', type: 'long', label: t('strategy.board.form.note'), required: true }],
    send: (body) => center.put(`/calibrations/${one.id}`, { ...body, is_taken: isTaken }),
});
/** A page that shows one of them elsewhere asks about it here. */
defineExpose({ decide });
</script>

<template>
  <div>
    <RowList v-if="rows.length > 0" :rows="rows">
      <template v-if="auth.can('strategy.administer')" #acts="{ row }">
        <UiButton v-if="row.one.state === 'suggested'" size="sm" variant="primary" @click="decide(row.one, true)">{{ word('take') }}</UiButton>
        <UiButton v-if="['suggested', 'in_force'].includes(row.one.state)" size="sm" variant="ghost" @click="decide(row.one, false)">{{ word(row.one.state === 'in_force' ? 'end' : 'leave') }}</UiButton>
      </template>
    </RowList>
    <LegalDialog :dialog="dialog" />
  </div>
</template>
