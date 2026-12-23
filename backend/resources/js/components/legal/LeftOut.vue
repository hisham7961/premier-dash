<script setup>
/*
 * What a country or an activity left out of a list only because nobody wrote one on it. Nobody can
 * say whether it belongs there, and a list that kept quiet about it would look complete.
 */
import { computed } from 'vue';
import ListNotes from './ListNotes.vue';
import { asWritten } from '../../lib/bilingual.js';
import { companyOf } from '../../lib/everyCompany.js';
import { formatList } from '../../lib/format.js';
import { useI18n } from '../../i18n/index.js';

const props = defineProps({
    /** What came with the list: `names_no_place` and `names_no_activity`, for it or for each of its companies. */
    meta: { type: Object, default: null },
});

const { t, tn, locale } = useI18n();

const KINDS = { names_no_place: 'namesNoPlace', names_no_activity: 'namesNoActivity' };

const notes = computed(() => Object.entries(KINDS).map(([key, words]) => {
    if (props.meta?.companies === undefined) return props.meta?.[key] > 0 ? tn(`legal.view.${words}`, props.meta[key]) : null;

    const names = props.meta.companies.filter(({ counts }) => counts[key] > 0).map((company) => asWritten(companyOf(company, locale.value)));

    return names.length > 0 ? t(`legal.view.${words}Of`, { companies: formatList(names, locale.value) }) : null;
}).filter(Boolean));
</script>

<template><ListNotes :notes="notes" /></template>
