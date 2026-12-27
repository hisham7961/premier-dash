<script setup>
/*
 * What changed a tax liability without being a payment: what an authority assessed or charged, and what
 * was reversed, cancelled or settled another way. One that was refused or taken back stays on the list.
 *
 * Nothing else takes a liability away, so each row names its document, who recorded it and who approved it.
 */
import { computed } from 'vue';
import ApprovalStep from '../ApprovalStep.vue';
import MoneyText from '../../MoneyText.vue';
import OpenableName from '../../OpenableName.vue';
import RowList from '../RowList.vue';
import UiButton from '../../UiButton.vue';
import { asWritten, inLocale } from '../../../lib/bilingual.js';
import { formatDate } from '../../../lib/format.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    events: { type: Array, required: true },
    /** This reader may take one back. */
    may: { type: Boolean, default: false },
});
defineEmits(['take-back']);

const { t, locale } = useI18n();
const word = (key, params) => t(`legal.taxLedger.event.${key}`, params);
const day = (on) => formatDate(on, locale.value);
const TONES = { stands: 'positive', waiting: 'warning', refused: 'danger', taken_back: 'neutral' };


/** What somebody else said to a request, once they have. `words` has the word for each answer. */
const answered = (request, words) => words[request?.status]
    && word(words[request.status], { name: asWritten(request.decided_by), on: day(request.decided_at) });

const rows = computed(() => props.events.map((event) => ({
    key: event.id,
    event,
    name: [inLocale(event.kind, 'label', locale.value), inLocale(event, 'label', locale.value), inLocale(event.place, 'name', locale.value)].join(locale.value === 'ar' ? '، ' : ', '),
    about: [
        event.reference ? word('line', { on: day(event.happened_on), reference: asWritten(event.reference) }) : day(event.happened_on),
        event.due_on && word('payBy', { on: day(event.due_on) }),
        event.paper === null ? !event.correspondence && word('noPaper') : event.paper.withheld && word('paperWithheld'),
        event.correspondence && (event.correspondence.withheld ? word('letterWithheld') : word('letter', { subject: asWritten(inLocale(event.correspondence, 'subject', locale.value) ?? event.correspondence.reference) })),
        t('legal.taxLedger.pay.by', { name: asWritten(event.recorded_by), on: day(event.recorded_at) }),
        answered(event.approval, { approved: 'approved', rejected: 'refused' }),
        event.take_back?.status === 'pending' && { text: word('takeBackWaits', { name: asWritten(event.take_back.asked_by) }), tone: 'danger' },
        answered(event.take_back, { rejected: 'takeBackRefused' }),
        event.withdrawn && word('withdrawn', { name: asWritten(event.withdrawn.by), on: day(event.withdrawn.at), reason: asWritten(event.withdrawn.reason) }),
    ],
    quote: event.reason,
    state: inLocale(event.state, 'label', locale.value),
    tone: TONES[event.state.key] ?? 'neutral',
})));
</script>

<template>
  <RowList :rows="rows">
    <template #within="{ row }">
      <p v-if="row.event.paper && !row.event.paper.withheld" class="proof">
        <OpenableName :to="{ name: 'legal.document', params: { document: row.event.paper.id } }"><bdi>{{ inLocale(row.event.paper, 'title', locale) }}</bdi></OpenableName>
      </p>
      <ApprovalStep v-if="row.event.approval?.status === 'pending'" class="proof" :approval="row.event.approval" :action="t('app.save')" />
    </template>
    <template #aside="{ row }"><MoneyText class="amount" :value="row.event.amount" :currency="row.event.currency" /></template>
    <template v-if="may" #acts="{ row }">
      <UiButton v-if="row.event.may_be_taken_back" size="sm" variant="ghost" @click="$emit('take-back', row.event)">{{ word('takeBack') }}</UiButton>
    </template>
  </RowList>
</template>

<style scoped>
.proof { margin: var(--space-1) 0 0; }
.proof a { color: var(--brand-ink); text-decoration-line: underline; font-size: var(--type-1); font-weight: 500; }
.amount { font-size: var(--type-1); font-weight: 500; color: var(--text); }
</style>
