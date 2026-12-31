<script setup>
/*
 * How one tax was worked out for one set of books and one period, step by step, and the workings
 * somebody chose to keep. One that is kept stays as it was after the books and the rules move on.
 */
import { computed, ref, watch } from 'vue';
import { useRoute } from 'vue-router';
import BarField from '../../components/frame/BarField.vue';
import BookPicker from '../../components/legal/filings/BookPicker.vue';
import KeptWorkings from '../../components/legal/tax/KeptWorkings.vue';
import LeadArea from '../../components/layout/LeadArea.vue';
import LegalDialog from '../../components/legal/LegalDialog.vue';
import LegalPage from '../../components/legal/LegalPage.vue';
import NothingYet from '../../components/legal/NothingYet.vue';
import ResourceState from '../../components/ResourceState.vue';
import RulesBehind from '../../components/legal/tax/RulesBehind.vue';
import TaxPositionTabs from '../../components/legal/tax/TaxPositionTabs.vue';
import Tile from '../../components/layout/Tile.vue';
import UiButton from '../../components/UiButton.vue';
import UiSelect from '../../components/UiSelect.vue';
import WorkingBody from '../../components/legal/tax/WorkingBody.vue';
import WorkingDrawing from '../../components/legal/tax/WorkingDrawing.vue';
import WorkingHeld from '../../components/legal/tax/WorkingHeld.vue';
import { taxFigures as api } from '../../api/endpoints.js';
import { useDialog } from '../../composables/useDialog.js';
import { useEntityBooks } from '../../composables/useEntityBooks.js';
import { useEntityResource, useFilingPeriod } from '../../composables/useLegalScope.js';
import { asWritten, inLocale, inOneLine } from '../../lib/bilingual.js';
import { filingPeriodLabel } from '../../lib/filingPeriods.js';
import { formatDate } from '../../lib/format.js';
import { isAvailable, unavailableText } from '../../lib/metric.js';
import { choices } from '../../lib/legalRisk.js';
import { KINDS, heldBy, isDrawn, keptTitle, resultOf } from '../../lib/taxWorking.js';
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

const asked = () => ({
    kind: kind.value, company_id: book.value.id, from: period.value.from, to: period.value.to, ...(place.value === HOME ? {} : { place: Number(place.value) }),
});

const worked = useEntityResource(
    async (entity, signal) => (book.value === null ? { data: null } : api.working(entity, asked(), signal)),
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
/** Whose books, and where: what the answer is about, in one line under it. */
const about = computed(() => {
    const who = working.value.place && asWritten(inLocale(working.value.place, 'name', locale.value));

    return t(`legal.taxWork.${who ? 'itsBooks' : 'fromBooks'}`, { who, name: asWritten(book.value.name) });
});
/** What is not known is said in a word as large as the figure would be, and why under it. */
const unknown = (metric) => (isAvailable(metric) ? { finding: about.value } : { statement: t('legal.taxLedger.each.notKnown'), finding: `${unavailableText(metric, t, locale.value)} ${about.value}` });
/** There is a figure, or the words of why there is none. */
const answer = computed(() => {
    const none = working.value.refused ?? working.value.not_applicable;

    return none
        ? { statement: word(working.value.refused ? 'refused' : 'notApplicable'), finding: `${inThisLanguage(none)} ${about.value}` }
        : { metric: resultOf(working.value), ...unknown(resultOf(working.value)) };
});

const dialog = useDialog(() => kept.load());
const keep = () => dialog.ask({
    title: word('keep'),
    about: inOneLine([t(`legal.taxWork.kind.${kind.value}`), filingPeriodLabel(period.value, t)], locale.value),
    note: about.value,
    body: word('keepBody'),
    action: word('keep'),
    said: word('keepSaid'),
    send: () => api.keep(entityId.value, asked()),
});

const rows = computed(() => (kept.data.value?.data ?? []).map((one) => ({
    key: one.id,
    name: keptTitle(one, t, locale.value),
    to: { name: 'legal.taxWorking', params: { working: one.id } },
    note: word('keptOn', { on: formatDate(one.kept_at, locale.value), name: asWritten(one.kept_by ?? '') }),
})));
</script>

<template>
  <LegalPage :title="t('legal.tax.title')" :subtitle="t('legal.tax.subtitle')" entity period>
    <template #choices>
      <BarField :label="word('which')" for-id="which-working"><UiSelect id="which-working" v-model="kind" :options="kinds" /></BarField>
      <BarField v-if="places.length > 1" :label="word('where')" for-id="which-place"><UiSelect id="which-place" v-model="place" :options="places" /></BarField>
      <BookPicker :books="books" :book="book" @choose="choose" />
    </template>
    <TaxPositionTabs />

    <ResourceState :resource="worked" :rows="8">
      <NothingYet v-if="working === null" :text="t(closed ? 'legal.frame.closedBooks' : 'legal.taxWork.noBooks')" />
      <template v-else>
        <LeadArea class="worked" :form="answer.metric ? 'step' : null" :label="t(`legal.taxWork.kind.${kind}`)" :period="filingPeriodLabel(period, t)" v-bind="answer" :nothing="!answer.metric && kept.state.value === 'ready' && rows.length === 0">
          <WorkingDrawing v-if="answer.metric && isDrawn(working)" :working="working" />
          <WorkingHeld v-else-if="answer.metric && heldBy(working).length > 0" :working="working" />
          <template v-if="answer.metric" #beside="{ grips }">
            <Tile rank="signal" :title="word('keep')" :grips="grips">
              <p class="said">{{ word('keepBody') }}</p>
              <UiButton class="keep" variant="primary" @click="keep">{{ word('keep') }}</UiButton>
            </Tile>
          </template>
          <template v-else #beside><KeptWorkings :resource="kept" :rows="rows" /></template>
          <template v-if="answer.metric" #others><KeptWorkings :resource="kept" :rows="rows" /></template>
        </LeadArea>
        <WorkingBody v-if="answer.metric" :working="working"><template v-if="working.rules.length > 0" #margin><RulesBehind :rules="working.rules" /></template></WorkingBody>
      </template>
    </ResourceState>

    <LegalDialog :dialog="dialog" />
  </LegalPage>
</template>

<style scoped>
/* One or two words that take the place of the figure stand as large as it would. */
.worked :deep(.area__figure--words) { font-size: var(--type-5); font-weight: var(--weight-lead); }
.said { margin: 0 0 var(--space-4); font-size: var(--type-1); line-height: var(--leading-body); }
.keep { align-self: flex-start; margin-block-start: auto; }
</style>
