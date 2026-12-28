<script setup>
/*
 * Putting a rule to facts somebody types in, and the way it came to its answer.
 *
 * Nothing is read from a company's records and nothing is kept. A box left empty is something
 * nobody knows, and the rule then says so and does not guess.
 */
import { computed, ref } from 'vue';
import ConditionTree from './ConditionTree.vue';
import FactList from '../FactList.vue';
import PageSection from '../../PageSection.vue';
import PlainForm from '../PlainForm.vue';
import StatusChip from '../../StatusChip.vue';
import { legalRules as api } from '../../../api/endpoints.js';
import { evidenceFields, evidenceOf } from '../../../lib/legalEvidence.js';
import { formatList } from '../../../lib/format.js';
import { said } from '../../../lib/legalDuty.js';
import { ANSWER_TONES } from '../../../lib/legalLaw.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    /** The page's answer for this version. */
    sheet: { type: Object, required: true },
});

const { t, locale } = useI18n();
const answer = ref(null);

const fields = computed(() => evidenceFields(props.sheet.reads, { t, locale: locale.value }));
const send = (body) => api.tryIt(props.sheet.pack.id, props.sheet.rule.id, props.sheet.version.id, evidenceOf(body, props.sheet.reads));
const labelOf = (name) => said(props.sheet.reads.find((input) => input.name === name)?.label ?? { en: name, ar: name }, locale.value);
const gives = computed(() => answer.value.gives.map(({ field, label, value }) => ({ key: field, label: said(label, locale.value), value: said(value, locale.value) })));
</script>

<template>
  <PageSection :title="t('legal.law.tryIt')" :subtitle="t('legal.law.tryItNote')">
    <PlainForm :action="t('legal.law.tryIt')" :fields="fields" :about="sheet.version.id" :send="send" @done="answer = $event.data" />
    <div v-if="answer" class="answer" role="status">
      <p class="answer__head"><StatusChip :tone="ANSWER_TONES[answer.answer] ?? 'neutral'" :label="said(answer.worded, locale)" /></p>
      <p v-if="answer.missing.length > 0" class="answer__lacks">{{ t('legal.law.missing', { what: formatList(answer.missing.map(labelOf), locale) }) }}</p>
      <ConditionTree v-if="answer.trace_in_words" :node="answer.trace_in_words" />
      <FactList v-if="gives.length > 0" :facts="gives" />
    </div>
  </PageSection>
</template>

<style scoped>
.answer { display: grid; gap: var(--space-2); max-width: 46rem; margin-block-start: var(--space-4); padding: var(--space-4) var(--space-4); background: var(--surface); border-radius: var(--radius-lg); }
.answer p { margin: 0; }
.answer__lacks { font-size: var(--type-1); line-height: var(--leading-body); color: var(--warning-text); }
</style>
