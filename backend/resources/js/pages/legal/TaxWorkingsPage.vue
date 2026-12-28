<script setup>
/*
 * How one tax was worked out for one set of books and one period, step by step, and the workings
 * somebody chose to keep. One that is kept stays as it was after the books and the rules move on.
 */
import { computed, ref, watch } from 'vue';
import { useRoute } from 'vue-router';
import BookPicker from '../../components/legal/filings/BookPicker.vue';
import FactList from '../../components/legal/FactList.vue';
import LeadFigure from '../../components/LeadFigure.vue';
import LegalDialog from '../../components/legal/LegalDialog.vue';
import LegalPage from '../../components/legal/LegalPage.vue';
import NothingYet from '../../components/legal/NothingYet.vue';
import OptionalSection from '../../components/legal/OptionalSection.vue';
import ResourceState from '../../components/ResourceState.vue';
import RowList from '../../components/legal/RowList.vue';
import StandingLead from '../../components/legal/StandingLead.vue';
import TaxPositionTabs from '../../components/legal/tax/TaxPositionTabs.vue';
import UiButton from '../../components/UiButton.vue';
import UiField from '../../components/UiField.vue';
import UiSelect from '../../components/UiSelect.vue';
import WorkingBody from '../../components/legal/tax/WorkingBody.vue';
import { taxFigures as api } from '../../api/endpoints.js';
import { useDialog } from '../../composables/useDialog.js';
import { useEntityBooks } from '../../composables/useEntityBooks.js';
import { useEntityResource, useFilingPeriod } from '../../composables/useLegalScope.js';
import { asWritten, inLocale } from '../../lib/bilingual.js';
import { filingPeriodLabel } from '../../lib/filingPeriods.js';
import { formatDate } from '../../lib/format.js';
import { choices } from '../../lib/legalRisk.js';
import { KINDS, keptTitle, resultOf } from '../../lib/taxWorking.js';
import { useI18n } from '../../i18n/index.js';

const { t, locale } = useI18n();
const { entityId, books, book, closed, choose } = useEntityBooks();
const { period } = useFilingPeriod();
const word = (key, params) => t(`legal.taxWork.working.${key}`, params);

// The tax position leads here with a tax and a place abroad already chosen.
const { query } = useRoute();
const kind = ref(KINDS.includes(query.kind) ? query.kind : KINDS[0]);
const kinds = computed(() => choices(KINDS, t, 'legal.taxWork.kind'));

/** A registration abroad, by the number of its place, or nothing for the entity's own country. */
const HOME = '';
const place = ref(/^\d+$/.test(query.place ?? '') ? String(query.place) : HOME);
// Which places there are depends on the tax, the days and whose they are, so another of these begins at home.
const goHome = () => { place.value = HOME; };
watch([kind, () => period.value.key], goHome, { flush: 'sync' });
watch(entityId, (now, before) => { if (before !== null) goHome(); }, { flush: 'sync' });

const about = () => ({
    kind: kind.value, company_id: book.value.id, from: period.value.from, to: period.value.to, ...(place.value === HOME ? {} : { place: Number(place.value) }),
});

const worked = useEntityResource(
    async (entity, signal) => (book.value === null ? { data: null } : api.working(entity, about(), signal)),
    () => `${kind.value} ${place.value} ${book.value?.id} ${period.value.key}`,
);
// An address may name a place of another company than the one that is open.
watch(() => worked.error.value, (fault) => { if (fault?.status === 404 && place.value !== HOME) goHome(); });
const abroad = ref([]);
watch(() => worked.data.value, (answer) => { if (answer) abroad.value = answer.data?.places ?? []; });
const places = computed(() => [
    { value: HOME, label: word('home') },
    ...abroad.value.map((one) => ({ value: String(one.id), label: asWritten(inLocale(one, 'name', locale.value)) })),
]);
const kept = useEntityResource((entity, signal) => api.kept(entity, {}, signal));
const working = computed(() => worked.data.value.data);

const inThisLanguage = (said) => (locale.value === 'ar' ? said.ar : said.en);
const facts = computed(() => [
    { key: 'place', label: word('where'), value: working.value.place && asWritten(inLocale(working.value.place, 'name', locale.value)) },
    { key: 'period', label: t('legal.filing.period'), value: filingPeriodLabel(period.value, t) },
    { key: 'books', label: t('legal.filing.books'), value: book.value.name },
]);

const dialog = useDialog(() => kept.load());
const keep = () => dialog.ask({
    title: word('keep'),
    body: word('keepBody'),
    action: word('keep'),
    said: word('keepSaid'),
    send: () => api.keep(entityId.value, about()),
});

const rows = computed(() => (kept.data.value?.data ?? []).map((one) => ({
    key: one.id,
    name: keptTitle(one, t, locale.value),
    to: { name: 'legal.taxWorking', params: { working: one.id } },
    about: [word('keptOn', { on: formatDate(one.kept_at, locale.value), name: asWritten(one.kept_by ?? '') })],
})));
</script>

<template>
  <LegalPage :title="t('legal.tax.title')" :subtitle="t('legal.tax.subtitle')" entity period>
    <template #choices>
      <UiField :label="word('which')" for-id="which-working"><UiSelect id="which-working" v-model="kind" :options="kinds" /></UiField>
      <UiField v-if="places.length > 1" :label="word('where')" for-id="which-place"><UiSelect id="which-place" v-model="place" :options="places" /></UiField>
      <BookPicker :books="books" :book="book" @choose="choose" />
    </template>
    <TaxPositionTabs />

    <ResourceState :resource="worked" :rows="8">
      <NothingYet v-if="working === null" :text="t(closed ? 'legal.frame.closedBooks' : 'legal.taxWork.noBooks')" />
      <StandingLead v-else-if="working.refused" :label="t(`legal.taxWork.kind.${kind}`)" :standing="word('refused')" :why="inThisLanguage(working.refused)" tone="warning"><FactList :facts="facts" /></StandingLead>
      <StandingLead v-else-if="working.not_applicable" :label="t(`legal.taxWork.kind.${kind}`)" :standing="word('notApplicable')" :why="inThisLanguage(working.not_applicable)"><FactList :facts="facts" /></StandingLead>
      <template v-else>
        <LeadFigure :label="word('lead')" :metric="resultOf(working)">
          <FactList :facts="facts" />
          <UiButton class="keep" size="sm" @click="keep">{{ word('keep') }}</UiButton>
        </LeadFigure>
        <WorkingBody :working="working" :company="inLocale(working.company, 'name', locale)" :rules="working.rules" />
      </template>
    </ResourceState>

    <OptionalSection :title="word('kept')" :resource="kept" :count="rows.length">
      <RowList :rows="rows" />
    </OptionalSection>

    <LegalDialog :dialog="dialog" />
  </LegalPage>
</template>

<style scoped>
.keep { margin-block-start: var(--space-3); }
</style>
