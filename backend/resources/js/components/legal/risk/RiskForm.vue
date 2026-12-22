<script setup>
/* Something has gone wrong or may: what, how bad, and who is on it. */
import { computed, watch } from 'vue';
import ActForm from '../ActForm.vue';
import { risks as api } from '../../../api/endpoints.js';
import { useLegalEntity } from '../../../composables/useLegalScope.js';
import { useResource } from '../../../composables/useResource.js';
import { placeOptions } from '../../../lib/legalPlaces.js';
import { choices, today } from '../../../lib/legalRisk.js';
import { useAuthStore } from '../../../stores/auth.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({ open: { type: Boolean, default: false } });
const emit = defineEmits(['close', 'recorded']);

const { t, locale } = useI18n();
const auth = useAuthStore();
const { entityId } = useLegalEntity();

const places = useResource((signal) => api.places(signal));
const people = useResource((signal) => api.people(entityId.value, signal));

watch(() => props.open, (open) => {
    if (!open) return;
    if (!places.isReady.value) places.load();
    people.load();
});

const fields = computed(() => [
    { key: 'title', type: 'both', label: t('legal.risk.form.title'), required: true },
    { key: 'description', type: 'bothLong', label: t('legal.risk.form.description'), required: true },
    { key: 'severity', type: 'choice', label: t('legal.risk.form.severity'), options: choices(['critical', 'high', 'medium', 'low', 'none'], t, 'legal.risk.severity'), required: true },
    { key: 'likelihood', type: 'choice', label: t('legal.risk.form.likelihood'), options: choices(['almost_certain', 'likely', 'possible', 'unlikely', 'rare'], t, 'legal.risk.likelihood'), required: true },
    { key: 'provenance', type: 'choice', label: t('legal.risk.form.source'), options: choices(['observed', 'asserted', 'verified'], t, 'legal.risk.source'), start: 'observed', required: true },
    { key: 'confidence', type: 'share', label: t('legal.risk.confidenceLabel'), hint: t('legal.risk.form.confidenceHint') },
    { key: 'jurisdiction_id', type: 'choice', label: t('legal.risk.place'), options: placeOptions(places.data.value?.data, locale.value) },
    { key: 'responsible_user_id', type: 'choice', label: t('legal.risk.form.responsible'), options: (people.data.value?.data ?? []).map(({ id, name }) => ({ value: id, label: name })), placeholder: t('legal.risk.unassigned') },
    { key: 'detected_on', type: 'date', label: t('legal.risk.form.detectedOn'), start: today(), required: true },
    { key: 'statutory_deadline', type: 'date', label: t('legal.risk.deadline'), hint: t('legal.risk.form.deadlineHint') },
    { key: 'penalty_basis', type: 'choice', label: t('legal.risk.form.amountKnown'), options: choices(['actual', 'confirmed', 'assumed'], t, 'legal.risk.penaltyBasis'), placeholder: t('legal.risk.form.noAmountYet'), hint: t('legal.risk.form.amountHint') },
    { key: 'penalty_amount', type: 'money', label: t('legal.risk.penalty'), currency: 'penalty_currency', startCurrency: auth.reportingCurrency, required: true, when: (values) => values.penalty_basis !== '' },
    { key: 'remediation_plan', type: 'long', label: t('legal.risk.form.plan') },
    { key: 'required_closure_documents', type: 'several', label: t('legal.risk.form.neededToClose'), options: choices(['document', 'transaction', 'filing_receipt', 'correspondence', 'calculation', 'external_reference'], t, 'legal.risk.evidenceKind') },
]);
</script>

<template>
  <ActForm
    :open="open"
    size="lg"
    :title="t('legal.risk.record')"
    :action="t('legal.risk.form.save')"
    :body="t('legal.risk.form.intro')"
    :fields="fields"
    :send="(body) => api.record(entityId, body)"
    :said="t('legal.risk.form.saved')"
    @close="emit('close')"
    @done="emit('recorded', $event.data)"
  />
</template>
