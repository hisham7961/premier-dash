<script setup>
/*
 * The questions the rules ask, one field each: what this scenario took for an answer, which its
 * author may put right, and what nothing supposed answers.
 *
 * What is said here is the reader's own supposition, kept with the question. What was answered
 * before stands in its box, so that it can be changed in the same place.
 */
import { computed, watch } from 'vue';
import ActForm from '../ActForm.vue';
import ListNotes from '../ListNotes.vue';
import { expansion, simulations as api } from '../../../api/endpoints.js';
import { useResource } from '../../../composables/useResource.js';
import { inLanguage } from '../../../lib/legalRisk.js';
import { answerFields, questionInWords, questionsAsked, restated } from '../../../lib/legalScenario.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    open: { type: Boolean, default: false },
    scenario: { type: Object, required: true },
    questions: { type: Array, required: true },
    answered: { type: Array, required: true },
});
const emit = defineEmits(['close', 'done']);

const { t, tn, locale } = useI18n();
const choices = useResource((signal) => expansion.choices(signal));
const asked = computed(() => questionsAsked([...props.answered, ...props.questions]));
const answerable = computed(() => asked.value.filter((one) => one.answerable !== false));

watch(() => props.open, (open) => { if (open && answerable.value.some(({ type }) => type === 'country_code')) choices.load(); });

const countries = computed(() => (choices.data.value?.data.countries ?? []).map((one) => ({ value: one.value, label: inLanguage(locale.value, one.label, one.label_ar) })));
const fields = computed(() => answerFields(answerable.value, { countries: countries.value, t, tn, locale: locale.value }));
const held = computed(() => Object.fromEntries(props.answered.map(({ input, value }) => [input, value])));

const beyond = computed(() => asked.value.filter((one) => one.answerable === false).map((one) => (
    `${questionInWords(one, { t, locale: locale.value })}: ${inLanguage(locale.value, one.why_not, one.why_not_ar)}`
)));

const send = (answers) => api.save(restated(props.scenario, { answers }));
</script>

<template>
  <ActForm
    :open="open"
    size="lg"
    :title="t('legal.scenario.answer.form')"
    :action="t('legal.scenario.form.again')"
    :body="t(scenario.adoption.state === 'not_asked' ? 'legal.scenario.answer.intro' : 'legal.scenario.answer.introAsked')"
    :fields="fields"
    :held="held"
    :send="send"
    @close="emit('close')"
    @done="emit('done')"
  >
    <template #after><ListNotes :notes="beyond" /></template>
  </ActForm>
</template>
