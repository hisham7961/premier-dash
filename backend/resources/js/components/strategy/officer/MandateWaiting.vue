<script setup>
/*
 * A new mandate that waits for an answer: word for word what would hold, and who asks for it. It is approved by the
 * fingerprint of what stands here, so that nobody approves something else than what they read.
 */
import { computed } from 'vue';
import CenterRegion from '../CenterRegion.vue';
import DecisionBar from '../DecisionBar.vue';
import FactList from '../../legal/FactList.vue';
import { asWritten } from '../../../lib/bilingual.js';
import { formatDate, formatDateTime } from '../../../lib/format.js';
import { isolateFigures } from '../../figureText.js';
import { useI18n } from '../../../i18n/index.js';
import { useStrategyApi } from '../../../composables/useStrategyView.js';

const props = defineProps({ mandate: { type: Object, required: true } });
defineEmits(['changed']);

const { t, locale } = useI18n();
const center = useStrategyApi();
const word = (key, values) => t(`strategy.cso.officer.mandate.${key}`, values);

const says = computed(() => (locale.value === 'ar' ? props.mandate.in_words.text_ar : props.mandate.in_words.text));
const facts = computed(() => [
    { key: 'responsible', label: word('responsible'), value: asWritten(props.mandate.responsible.name ?? '') },
    { key: 'until', label: word('until'), value: props.mandate.until ? formatDate(props.mandate.until, locale.value) : word('untilOpen'), sentence: true },
    { key: 'by', label: word('proposedBy'), value: word('decided', { who: asWritten(props.mandate.proposed_by ?? ''), when: formatDateTime(props.mandate.proposed_at, locale.value) }), sentence: true },
    { key: 'because', label: word('because'), value: asWritten(props.mandate.because ?? '') },
    { key: 'expires', label: word('expires'), value: props.mandate.approval?.until ? formatDateTime(props.mandate.approval.until, locale.value) : null, sentence: true },
]);

const note = (key, required) => ({ key: 'note', type: 'long', label: word(key), required, wide: true });
const acts = computed(() => {
    const { may_answer: mayAnswer, may_take_back: mayTakeBack } = props.mandate.approval ?? {};

    return [
        mayAnswer && { key: 'approve', main: true, label: word('approve'), body: word('approveBody'), said: word('isInForce'), fields: [note('note', false)] },
        mayAnswer && { key: 'refuse', danger: true, label: word('refuse'), body: word('refuseBody'), said: word('refused'), fields: [note('why', true)] },
        mayTakeBack && { key: 'withdraw', label: word('withdraw'), body: word('withdrawBody'), said: word('withdrawn') },
    ].filter(Boolean);
});
const act = (key, body) => center.post(`/officer/mandates/${props.mandate.id}/${key}`, key === 'withdraw' ? {} : { ...body, digest: props.mandate.approval.digest });
</script>

<template>
  <CenterRegion :title="word('proposed')" :subtitle="word('proposedBody')">
    <div class="waiting">
      <ul class="waiting__says"><li v-for="line in says" :key="line">{{ isolateFigures(line) }}</li></ul>
      <FactList :facts="facts" />
      <p v-if="!mandate.approval?.may_answer" class="waiting__note">{{ word('notYou') }}</p>
      <DecisionBar :acts="acts" :act="act" @done="$emit('changed')" />
    </div>
  </CenterRegion>
</template>

<style scoped>
.waiting { display: grid; grid-template-columns: minmax(0, 1fr); gap: var(--space-4) var(--space-7); }
.waiting > :not(ul, dl) { grid-column: 1 / -1; }
@media (min-width: 1000px) { .waiting { grid-template-columns: minmax(0, 3fr) minmax(0, 2fr); } }
.waiting__says { display: grid; gap: var(--space-2); max-width: 52rem; margin: 0; padding: 0; list-style: none; font-size: var(--type-2); line-height: var(--leading-read); }
.waiting__note { margin: 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-3); }
</style>
