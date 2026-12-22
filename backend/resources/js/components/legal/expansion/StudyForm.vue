<script setup>
/* What a study asks: the places, what the company would do, who owns it, and how large it would be. */
import { computed, watch } from 'vue';
import ActForm from '../ActForm.vue';
import { expansion as api, risks } from '../../../api/endpoints.js';
import { useResource } from '../../../composables/useResource.js';
import { inLanguage } from '../../../lib/legalRisk.js';
import { placeName } from '../../../lib/legalPlaces.js';
import { useAuthStore } from '../../../stores/auth.js';
import { useLegalEntityStore } from '../../../stores/legalEntities.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    open: { type: Boolean, default: false },
    /** The study whose question is being changed. Without one, a new study is written. */
    study: { type: Object, default: null },
});
const emit = defineEmits(['close', 'done']);

const { t, locale } = useI18n();
const directory = useLegalEntityStore();
const places = useResource((signal) => risks.places(signal));
const choices = useResource((signal) => api.choices(signal));

watch(() => props.open, (open) => {
    if (!open) return;
    directory.ensure();
    [places, choices].forEach((resource) => resource.load());
}, { immediate: true });

const NEEDS = ['residence_needed', 'premises_needed', 'warehousing_needed'];
const offered = computed(() => choices.data.value?.data ?? {});
const countries = computed(() => (offered.value.countries ?? []).map((one) => ({ value: one.value, label: inLanguage(locale.value, one.label, one.label_ar) })));
/** The places that can be compared come first, and the rest say that they cannot yet. */
const compared = computed(() => (places.data.value?.data ?? [])
    .map((place) => ({
        value: place.id,
        covered: place.has_coverage,
        label: place.has_coverage ? placeName(place, locale.value) : t('legal.expansion.form.noRules', { place: placeName(place, locale.value) }),
    }))
    .sort((a, b) => Number(b.covered) - Number(a.covered) || a.label.localeCompare(b.label, locale.value)));
const companies = computed(() => directory.rows.map((one) => ({ value: one.id, label: one.display_name || one.name })));

const held = computed(() => {
    const { study } = props;
    if (!study) return {};
    const { profile } = study;

    return {
        title: study.title, title_ar: study.title_ar, jurisdiction_ids: study.jurisdiction_ids, reporting_currency: study.reporting_currency,
        activities: profile.activities, owner_nationalities: profile.owner_nationalities, target_markets: profile.target_markets,
        intended_ownership_percent: profile.intended_ownership_percent, headcount: profile.headcount ?? '',
        turnover_low: profile.turnover_band?.low ?? '', turnover_high: profile.turnover_band?.high ?? '',
        needs: NEEDS.filter((need) => profile[need]),
    };
});

const fields = computed(() => [
    { key: 'title', type: 'both', label: t('legal.expansion.form.title'), required: true },
    { key: 'legal_entity_id', type: 'choice', label: t('legal.expansion.about'), hint: t('legal.expansion.form.aboutHint'), options: companies.value, placeholder: t('legal.expansion.notFormed'), wide: true, when: () => !props.study },
    { key: 'jurisdiction_ids', type: 'several', label: t('legal.expansion.form.places'), hint: t('legal.expansion.form.placesHint'), options: compared.value, required: true },
    { key: 'activities', type: 'words', label: t('legal.expansion.form.activities'), hint: t('legal.expansion.form.activitiesHint'), options: offered.value.activities ?? [], required: true },
    { key: 'owner_nationalities', type: 'several', label: t('legal.expansion.form.nationalities'), options: countries.value, required: true },
    { key: 'intended_ownership_percent', type: 'percent', label: t('legal.expansion.form.share'), hint: t('legal.expansion.form.shareHint'), required: true },
    { key: 'headcount', type: 'number', label: t('legal.expansion.form.headcount') },
    { key: 'target_markets', type: 'several', label: t('legal.expansion.form.markets'), hint: t('legal.expansion.form.marketsHint'), options: countries.value },
    { key: 'reporting_currency', type: 'choice', label: t('legal.expansion.form.currency'), options: (offered.value.currencies ?? []).map((code) => ({ value: code, label: code })), start: useAuthStore().reportingCurrency, required: true },
    { key: 'turnover_low', type: 'number', label: t('legal.expansion.form.turnoverLow') },
    { key: 'turnover_high', type: 'number', label: t('legal.expansion.form.turnoverHigh') },
    { key: 'needs', type: 'several', label: t('legal.expansion.form.needs'), options: NEEDS.map((value) => ({ value, label: t(`legal.expansion.need.${value}`) })) },
]);

function send({ title, title_ar, legal_entity_id: company, jurisdiction_ids, reporting_currency, needs, turnover_low: low, turnover_high: high, ...profile }) {
    return api.save({
        title, title_ar, jurisdiction_ids, reporting_currency,
        ...(props.study ? { revises_id: props.study.id, legal_entity_id: props.study.legal_entity_id } : { legal_entity_id: company ? Number(company) : null }),
        profile: {
            ...profile,
            ...Object.fromEntries(NEEDS.map((need) => [need, (needs ?? []).includes(need)])),
            ...(low || high ? { turnover_band: { low, high } } : {}),
        },
    });
}
</script>

<template>
  <ActForm
    :open="open"
    size="lg"
    :title="t(study ? 'legal.expansion.form.change' : 'legal.expansion.start')"
    :action="t(study ? 'legal.expansion.form.saveVersion' : 'legal.expansion.form.save')"
    :body="t(study ? 'legal.expansion.form.changeNote' : 'legal.expansion.form.intro')"
    :fields="fields"
    :held="held"
    :send="send"
    @close="emit('close')"
    @done="emit('done', $event.data)"
  />
</template>
