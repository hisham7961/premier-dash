<script setup>
/*
 * Where our own letter stands, and the day the authority is waiting for it.
 *
 * What has happened to it is what somebody recorded and showed. Approval is not sending, and the
 * page says which of the two has been done.
 */
import { computed } from 'vue';
import RecordLead from '../RecordLead.vue';
import OpenableName from '../../OpenableName.vue';
import { answerBy, named, subjectOf } from '../../../lib/legalWords.js';
import { formatDate, formatDateTime } from '../../../lib/format.js';
import { isolateFigures } from '../../figureText.js';
import { useLegalVocabulary } from '../../../stores/legalVocabulary.js';
import { useI18n } from '../../../i18n/index.js';

defineOptions({ inheritAttrs: false });
const props = defineProps({ letter: { type: Object, required: true } });

const { t, tn, locale } = useI18n();
const words = useLegalVocabulary();

const state = computed(() => words.label('letters', 'state_labels', props.letter.state));
const moment = (value) => formatDateTime(value, locale.value);

/** The latest thing that happened to this letter itself. */
const last = computed(() => props.letter.timeline.filter((event) => event.kind === 'moved' && event.correspondence_id === props.letter.id && event.to === props.letter.state).at(-1));

/** Approved once, and changed or run out since: whoever reads only this panel must not send it. */
const held = computed(() => {
    const { approval, state: at } = props.letter;

    return at === 'approved' && Boolean(approval) && (!approval.covers_this_letter || approval.has_lapsed);
});

const lines = computed(() => {
    const { approval, state: at } = props.letter;

    if (at === 'internal_draft') {
        return [approval?.status === 'pending' && approval.covers_this_letter
            ? t('legal.letter.approval.waiting', { who: named(approval.requested_by), when: moment(approval.requested_at) })
            : t('legal.letter.send.needsApproval')];
    }
    if (at === 'approved') return [t(`legal.letter.send.${held.value ? 'hold' : 'body'}`)];

    return [last.value && t('legal.letter.recorded', { who: named(last.value.by), when: moment(last.value.at) })].filter(Boolean);
});

const waiting = computed(() => (props.letter.next_deadline?.correspondence_id === props.letter.id ? null : props.letter.next_deadline));
const theirs = computed(() => props.letter.letters.find((other) => other.id === props.letter.replies_to_id) ?? null);
const due = computed(() => waiting.value && answerBy(waiting.value.deadline, { t, tn }));
</script>

<template>
  <RecordLead :label="t('legal.letter.stands')" :statement="state" v-bind="$attrs">
    <template #answer>
      <p v-for="line in lines" :key="line" class="line" :class="{ 'tone--warning': held }">{{ isolateFigures(line) }}</p>
    </template>
    <template v-if="theirs || due" #facts>
      <template v-if="due">
        <p v-if="waiting.deadline.on" class="due figures">{{ isolateFigures(t('legal.letter.deadline.by', { date: formatDate(waiting.deadline.on, locale) })) }}</p>
        <p class="figures" :class="due.tone ? `tone--${due.tone}` : null">{{ isolateFigures(due.text) }}</p>
      </template>
      <p v-if="theirs">
        {{ t('legal.letter.answers') }}
        <OpenableName :to="{ name: 'legal.letter', params: { letter: theirs.id }, query: { entity: letter.legal_entity_id } }">
          <bdi v-if="subjectOf({ ...theirs, masked: letter.masked }, locale)">{{ subjectOf({ ...theirs, masked: letter.masked }, locale) }}</bdi>
          <template v-else>{{ t('legal.letter.subjectWithheld') }}</template>
        </OpenableName>
      </p>
    </template>
    <template v-if="$slots.standing" #standing><slot name="standing" /></template>
  </RecordLead>
</template>

<style scoped>
.line { margin: var(--space-2) 0 0; max-width: 34rem; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-muted); }
p { margin: 0; font-size: var(--type-1); }
.due { font-size: var(--type-2); font-weight: var(--weight-word); color: var(--text); }
a { font-weight: var(--weight-word); color: var(--brand-ink); text-decoration-line: underline; }
.tone--danger { font-weight: var(--weight-word); color: var(--danger-text); }
.tone--warning { font-weight: var(--weight-word); color: var(--warning-text); }
</style>
