<script setup>
/* What a study asks: the places, what the company would do, who owns it, and how large it would be. */
import { computed, watch } from 'vue';
import ActForm from '../ActForm.vue';
import { expansion as api } from '../../../api/endpoints.js';
import { useResource } from '../../../composables/useResource.js';
import { inLanguage, nameIn } from '../../../lib/legalRisk.js';
import { placesByCoverage } from '../../../lib/legalPlaces.js';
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
const choices = useResource((signal) => api.choices(signal));

watch(() => props.open, (open) => {
    if (!open) return;
    directory.ensure();
    choices.load();
}, { immediate: true });

const NEEDS = ['residence_needed', 'premises_needed', 'warehousing_needed'];
const offered = computed(() => choices.data.value?.data ?? {});
const inWords = (choice) => ({ value: choice.value, label: inLanguage(locale.value, choice.label, choice.label_ar) });
const countries = computed(() => (offered.value.countries ?? []).map(inWords));
// The study's own beside the ones on file: one that was typed is on no list.
const activities = computed(() => {
    const own = (props.study?.named.activities ?? []).map(({ code, name, name_ar: nameAr }) => ({ value: code, label: name, label_ar: nameAr }));
    const known = new Map([...own, ...(offered.value.activities ?? [])].map((one) => [one.value, one]));

    return [...known.values()].map(inWords);
});
const compared = computed(() => placesByCoverage(offered.value.places, locale.value, (place) => t('legal.expansion.form.noRules', { place })));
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

/* The places, the work and the owners decide which rules are read; how large it would be only sharpens the answer, and waits folded. */
const fields = computed(() => [
    { key: 'title', type: 'both', label: t('legal.expansion.form.title'), required: true },
    { key: 'legal_entity_id', type: 'choice', label: t('legal.expansion.about'), hint: t('legal.expansion.form.aboutHint'), options: companies.value, placeholder: t('legal.expansion.notFormed'), wide: true, when: () => !props.study },
    { key: 'jurisdiction_ids', type: 'several', label: t('legal.expansion.form.places'), hint: t('legal.expansion.form.placesHint'), options: compared.value, required: true },
    { key: 'activities', type: 'words', label: t('legal.expansion.form.activities'), hint: t('legal.expansion.form.activitiesHint'), options: activities.value, required: true },
    { key: 'owner_nationalities', type: 'several', label: t('legal.expansion.form.nationalities'), options: countries.value, required: true },
    { key: 'intended_ownership_percent', type: 'percent', label: t('legal.expansion.form.share'), hint: t('legal.expansion.form.shareHint'), required: true },
    { key: 'headcount', type: 'number', rest: true, label: t('legal.expansion.form.headcount') },
    { key: 'target_markets', type: 'several', rest: true, label: t('legal.expansion.form.markets'), hint: t('legal.expansion.form.marketsHint'), options: countries.value },
    { key: 'reporting_currency', type: 'choice', label: t('legal.expansion.form.currency'), options: (offered.value.currencies ?? []).map((code) => ({ value: code, label: code })), start: useAuthStore().reportingCurrency, rest: true, required: true },
    { key: 'turnover_low', type: 'number', rest: true, label: t('legal.expansion.form.turnoverLow') },
    { key: 'turnover_high', type: 'number', rest: true, label: t('legal.expansion.form.turnoverHigh') },
    { key: 'needs', type: 'several', rest: true, label: t('legal.expansion.form.needs'), options: NEEDS.map((value) => ({ value, label: t(`legal.expansion.need.${value}`) })) },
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
    :about="study ? nameIn(inLanguage(locale, study.title, study.title_ar)) : null"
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
