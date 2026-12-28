<script setup>
/*
 * The forms a company may take in a place, by the rules in force there on a day.
 *
 * Nothing is drawn where no rule describes one. The subject itself is then listed among those with
 * nothing on record.
 */
import { computed } from 'vue';
import FormsTable from './FormsTable.vue';
import PageSection from '../../PageSection.vue';
import { legalPlaces as api } from '../../../api/endpoints.js';
import { formatList } from '../../../lib/format.js';
import { inLocale } from '../../../lib/bilingual.js';
import { useCompanyResource } from '../../../composables/useLegalScope.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    placeId: { type: [String, Number], required: true },
    /** The day they are read on, or today. */
    on: { type: String, default: null },
});

const { t, locale } = useI18n();
const found = useCompanyResource((signal) => api.forms(props.placeId, props.on ? { on: props.on } : {}, signal), () => `${props.placeId}|${props.on}`);
const forms = computed(() => found.data.value?.data.forms ?? []);
const unsettled = computed(() => (found.data.value?.data.unsettled ?? []).map((rule) => inLocale(rule, 'title', locale.value)));
</script>

<template>
  <PageSection v-if="forms.length > 0 || unsettled.length > 0" :title="t('legal.place.form.title')" :subtitle="t('legal.place.form.subtitle')" framed>
    <FormsTable v-if="forms.length > 0" :forms="forms" :place-id="Number(placeId)" />
    <p v-if="unsettled.length > 0" class="open">{{ t('legal.expansion.notSettled', { rules: formatList(unsettled, locale) }) }}</p>
  </PageSection>
</template>

<style scoped>
.open { margin: 0; padding: var(--space-3) var(--space-4); font-size: var(--type-1); line-height: var(--leading-body); color: var(--text); }
</style>
