<script setup>
/*
 * The passages of a contract worth reading, quoted from their place, for somebody to agree with.
 *
 * What was looked for and not found is said in one line. An absent clause is a gap in a search and
 * not a finding about the contract, so it asks nothing of anybody.
 */
import { computed, ref } from 'vue';
import DayDialog from './DayDialog.vue';
import PageSection from '../../PageSection.vue';
import ReadList from '../ReadList.vue';
import ReadRow from '../ReadRow.vue';
import RefusalNote from '../RefusalNote.vue';
import StatusChip from '../../StatusChip.vue';
import UiButton from '../../UiButton.vue';
import { formatDate, formatList } from '../../../lib/format.js';
import { isolateFigures } from '../../figureText.js';
import { useDocumentActs } from './useDocumentActs.js';
import { useLegalVocabulary } from '../../../stores/legalVocabulary.js';
import { named } from '../../../lib/legalWords.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({ document: { type: Object, required: true } });
const emit = defineEmits(['changed']);

const { t, tn, locale } = useI18n();
const words = useLegalVocabulary();
const { busy, refusals, act, forget, mayFile, mayOblige } = useDocumentActs(props, emit);

const found = computed(() => props.document.clauses.filter((clause) => clause.found));
const absent = computed(() => props.document.clauses.filter((clause) => !clause.found).map((clause) => kindOf(clause)));
const kindOf = (clause) => words.label('documents', 'clause_labels', clause.clause);
const TONES = { proposed: 'warning', confirmed: 'positive', rejected: 'neutral' };

/** Whether the words can still be read. Nobody settles a passage that went with its file. */
const quotable = computed(() => props.document.bytes_discarded_at === null);
const mayReview = computed(() => mayFile.value && quotable.value);

const subtitle = computed(() => (found.value.length === 0 || !quotable.value ? null : [
    t('legal.document.clauses.subtitle'),
    found.value.some((clause) => clause.quote_withheld) && t('legal.document.quoteWithheld'),
].filter(Boolean).join(' ')));

/** What the clause states in figures, and what somebody decided about it. */
const lines = (clause) => [
    clause.stated_on && t('legal.document.clauses.statedOn', { date: formatDate(clause.stated_on, locale.value) }),
    clause.stated_days && tn('legal.document.clauses.statedDays', clause.stated_days),
    clause.quote_withheld ? null : clause.review_note,
    clause.reviewed_at && t('legal.document.decided', { who: named(clause.reviewed_by), when: formatDate(clause.reviewed_at, locale.value) }),
    clause.legal_obligation_id && t('legal.document.clauses.dutyDone', { date: formatDate(clause.obligation_due_on, locale.value) }),
].filter(Boolean);

const acting = ref(null);
const promising = ref(null);

function review(clause, confirmed) {
    acting.value = clause.id;

    return act(`clauses/${clause.id}/review`, { confirmed });
}
function promise(clause) {
    forget();
    acting.value = null;
    promising.value = clause;
}
async function oblige(on) {
    if (await act(`clauses/${promising.value.id}/obligation`, { due_on: on })) promising.value = null;
}
</script>

<template>
  <PageSection v-if="document.clauses.length > 0" :title="t('legal.document.clauses.title')" :subtitle="subtitle">
    <ReadList v-if="found.length > 0">
      <ReadRow v-for="clause in found" :key="clause.id" :name="kindOf(clause)" :passage="clause">
        <template #marks>
          <StatusChip v-if="clause.risky" tone="warning" :label="t('legal.document.clauses.risky')" />
          <StatusChip v-if="clause.review_state !== 'proposed' || !mayFile" :tone="TONES[clause.review_state]" :label="t(`legal.document.clauses.${clause.review_state}`)" />
        </template>
        <p v-for="line in lines(clause)" :key="line" class="line">{{ isolateFigures(line) }}</p>
        <RefusalNote v-if="acting === clause.id" class="refused" :reasons="refusals" />
        <template v-if="!clause.legal_obligation_id" #acts>
          <UiButton v-if="mayReview && clause.review_state !== 'confirmed'" size="sm" variant="secondary" :loading="busy && acting === clause.id" @click="review(clause, true)">
            {{ t('legal.document.clauses.agree') }}
          </UiButton>
          <UiButton v-if="mayOblige && clause.review_state === 'confirmed'" size="sm" variant="secondary" @click="promise(clause)">
            {{ t('legal.document.clauses.duty') }}
          </UiButton>
          <UiButton v-if="mayReview && clause.review_state !== 'rejected'" size="sm" variant="ghost" @click="review(clause, false)">
            {{ t('legal.document.clauses.disagree') }}
          </UiButton>
        </template>
      </ReadRow>
    </ReadList>
    <p v-if="absent.length > 0" class="line line--after">{{ t('legal.document.clauses.absent', { list: formatList(absent, locale) }) }}</p>
  </PageSection>

  <DayDialog
    :open="promising !== null"
    :title="t('legal.document.clauses.duty')"
    :action="t('app.save')"
    :label="t('legal.document.dueOn')"
    :body="t('legal.document.clauses.dutyBody')"
    :day="promising?.stated_on"
    :busy="busy"
    :refusals="refusals"
    @close="promising = null"
    @chosen="oblige"
  />
</template>

<style scoped>
.line { margin: var(--space-1) 0 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-muted); }
.line--after { margin: var(--space-2) var(--space-1) 0; max-width: 46rem; }
.refused { margin-block-start: var(--space-2); }
</style>
