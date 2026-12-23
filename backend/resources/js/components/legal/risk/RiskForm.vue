<script setup>
/*
 * Something has gone wrong or may: what, how bad, and who is on it. With a `risk` it corrects or completes
 * the one on record, and says why.
 */
import { computed, watch } from 'vue';
import ActForm from '../ActForm.vue';
import { legalWork, risks as api } from '../../../api/endpoints.js';
import { useChoices } from '../../../composables/useChoices.js';
import { useLegalEntity } from '../../../composables/useLegalScope.js';
import { useResource } from '../../../composables/useResource.js';
import { calledApart } from '../../../lib/bilingual.js';
import { whatChanged } from '../../../lib/formFields.js';
import { placeOptions } from '../../../lib/legalPlaces.js';
import { plainDecimal } from '../../../lib/legalProducts.js';
import { choices, EVIDENCE_KINDS, inLanguage, LIKELIHOODS, SEVERITIES, SOURCES, today } from '../../../lib/legalRisk.js';
import { useAuthStore } from '../../../stores/auth.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    open: { type: Boolean, default: false },
    /** The risk being corrected. Without one, a new risk is recorded. */
    risk: { type: Object, default: null },
});
const emit = defineEmits(['close', 'done']);

const { t, locale } = useI18n();
const auth = useAuthStore();
const { entityId } = useLegalEntity();
const { duty } = useChoices();
const whose = computed(() => props.risk?.legal_entity_id ?? entityId.value);

const places = useResource((signal) => api.places(signal));
const people = useResource((signal) => legalWork.holders({ kind: 'risk_corrective_action', entity: whose.value }, signal));

watch(() => props.open, (open) => {
    if (!open) return;
    if (!places.isReady.value) places.load();
    people.load();
});

/** What is withheld from this reader is not theirs to correct, and is left out of the form. */
const readsWords = computed(() => !props.risk?.masked);
const readsMoney = computed(() => !props.risk?.exposure_withheld);
/** An amount an authority set moves by its next decision, which has a form and a paper of its own. */
const isImposed = computed(() => props.risk?.penalty?.is_imposed === true);

const held = computed(() => {
    const one = props.risk;
    if (one === null) return {};
    // One worked out from a rule is worked out again, and stays unless somebody gives another amount.
    const penalty = ['confirmed', 'assumed'].includes(one.penalty?.basis) ? one.penalty : {};

    return {
        ...Object.fromEntries([
            'title', 'title_ar', 'description', 'description_ar', 'remediation_plan', 'severity', 'likelihood', 'confidence',
            'statutory_deadline', 'responsible_user_id', 'legal_obligation_id', 'required_closure_documents',
        ].map((key) => [key, one[key]])),
        financial_impact: plainDecimal(one.financial_impact?.amount),
        financial_impact_currency: one.financial_impact?.currency,
        penalty_basis: penalty.basis,
        penalty_as: penalty.is_band ? 'between' : 'one',
        penalty_amount: plainDecimal(penalty.amount),
        penalty_low: penalty.is_band ? plainDecimal(penalty.low) : null,
        penalty_high: penalty.is_band ? plainDecimal(penalty.high) : null,
        penalty_currency: penalty.currency,
    };
});

const isBetween = (said) => said.penalty_basis === 'assumed' && said.penalty_as === 'between';
const word = (key) => t(`legal.risk.form.${key}`);

const fields = computed(() => {
    const isNew = props.risk === null;
    const known = props.risk?.obligation;

    return [
        readsWords.value && { key: 'title', type: 'both', label: word('title'), required: true },
        readsWords.value && { key: 'description', type: 'bothLong', label: word('description'), required: true },
        { key: 'severity', type: 'choice', label: word('severity'), options: choices(SEVERITIES, t, 'legal.risk.severity'), required: true },
        { key: 'likelihood', type: 'choice', label: word('likelihood'), options: choices(LIKELIHOODS, t, 'legal.risk.likelihood'), required: true },
        isNew && { key: 'provenance', type: 'choice', label: word('source'), options: choices(SOURCES, t, 'legal.risk.source'), start: 'observed', required: true },
        { key: 'confidence', type: 'share', label: t('legal.risk.confidenceLabel'), hint: word('confidenceHint') },
        isNew && { key: 'jurisdiction_id', type: 'choice', label: t('legal.risk.place'), options: placeOptions(places.data.value?.data, locale.value) },
        duty(whose.value, { label: word('duty'), hint: word('dutyHint'), options: known ? [{ value: known.id, label: inLanguage(locale.value, known.title, known.title_ar) }] : [] }),
        { key: 'responsible_user_id', type: 'choice', label: word('responsible'), options: (people.data.value?.data ?? []).map((person) => ({ value: person.id, label: calledApart(person) })), placeholder: t('legal.risk.unassigned') },
        isNew && { key: 'detected_on', type: 'date', label: word('detectedOn'), start: today(), required: true },
        { key: 'statutory_deadline', type: 'date', label: t('legal.risk.deadline'), hint: word('deadlineHint') },
        ...(readsMoney.value && !isImposed.value ? [
            { key: 'penalty_basis', type: 'choice', label: word('amountKnown'), options: choices(['confirmed', 'assumed'], t, 'legal.risk.penaltyBasis'), placeholder: word('noAmountYet'), hint: word('amountHint') },
            { key: 'penalty_as', type: 'choice', label: word('amountAs'), options: choices(['one', 'between'], t, 'legal.risk.form.amountIs'), start: 'one', required: true, when: (said) => said.penalty_basis === 'assumed' },
            { key: 'penalty_amount', type: 'money', label: t('legal.risk.penalty'), currency: 'penalty_currency', startCurrency: auth.reportingCurrency, required: true, when: (said) => said.penalty_basis !== '' && !isBetween(said) },
            { key: 'penalty_low', type: 'money', label: word('lowest'), currency: 'penalty_currency', startCurrency: auth.reportingCurrency, required: true, when: isBetween },
            { key: 'penalty_high', type: 'number', label: word('highest'), hint: word('highestHint'), required: true, when: isBetween },
        ] : []),
        readsMoney.value && { key: 'financial_impact', type: 'money', label: t('legal.risk.otherCost'), hint: word('otherCostHint'), currency: 'financial_impact_currency', startCurrency: auth.reportingCurrency },
        readsWords.value && { key: 'remediation_plan', type: 'long', label: word('plan') },
        { key: 'required_closure_documents', type: 'several', label: word('neededToClose'), options: choices(EVIDENCE_KINDS, t, 'legal.risk.evidenceKind') },
        !isNew && { key: 'reason', type: 'long', label: word('why'), hint: word('whyHint'), required: true },
    ].filter(Boolean);
});

function send({ penalty_as: as, ...body }) {
    if (props.risk === null) return api.record(whose.value, body);

    const { reason, ...rest } = body;
    const changed = whatChanged(rest, held.value);
    // Nothing is known of a penalty any more, so its amount goes with what it rested on.
    if (changed.penalty_basis === null) Object.assign(changed, { penalty_amount: null, penalty_low: null, penalty_high: null });

    return api.correct(whose.value, props.risk.id, { ...changed, reason });
}
</script>

<template>
  <ActForm
    :open="open"
    size="lg"
    :title="t(risk ? 'legal.risk.correct' : 'legal.risk.record')"
    :action="risk ? t('app.save') : word('save')"
    :body="word(risk ? (isImposed ? 'correctImposed' : 'correctIntro') : 'intro')"
    :fields="fields"
    :held="held"
    :send="send"
    :said="word(risk ? 'corrected' : 'saved')"
    @close="emit('close')"
    @done="emit('done', $event.data)"
  />
</template>
