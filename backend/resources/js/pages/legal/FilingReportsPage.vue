<script setup>
/*
 * What one entity's books can be printed as for an authority, and the reports put together here for
 * one that asks for its own layout.
 *
 * The first are run in the report centre, over these books and this period: this page is the way
 * there and not a second place that answers.
 */
import { computed } from 'vue';
import BookPicker from '../../components/legal/filings/BookPicker.vue';
import CustomReports from '../../components/legal/filings/CustomReports.vue';
import FilingsTabs from '../../components/legal/filings/FilingsTabs.vue';
import LegalPage from '../../components/legal/LegalPage.vue';
import NothingYet from '../../components/legal/NothingYet.vue';
import PageSection from '../../components/PageSection.vue';
import ResourceState from '../../components/ResourceState.vue';
import RowList from '../../components/legal/RowList.vue';
import { reports as api } from '../../api/endpoints.js';
import { useEntityBooks } from '../../composables/useEntityBooks.js';
import { useEntityResource, useFilingPeriod } from '../../composables/useLegalScope.js';
import { inLocale } from '../../lib/bilingual.js';
import { formatList } from '../../lib/format.js';
import { formatName } from '../../lib/filings.js';
import { useI18n } from '../../i18n/index.js';

/** What a document of each kind is, in the order somebody filing needs them. */
const KINDS = ['draft', 'accounting_statement', 'workpaper'];

const { t, locale } = useI18n();
const { books, book, closed, choose, readInReports } = useEntityBooks();
const { period } = useFilingPeriod();

/** The reports with a layout of their own that a program can read too: what an authority takes. */
const catalogue = useEntityResource(async (entity, signal) => {
    if (book.value === null) return { data: [] };
    const { data } = await api.catalogue({ range: 'custom', start: period.value.from, end: period.value.to, companies: [book.value.id] }, signal);

    return { data: data.flatMap((category) => category.reports).filter(({ formats }) => formats.includes('xml')) };
}, () => `${book.value?.id} ${period.value.key}`);

const reports = computed(() => catalogue.data.value?.data ?? []);
const kinds = computed(() => KINDS.map((kind) => ({
    kind,
    rows: reports.value.filter((report) => report.artifact_class === kind).map((report) => ({
        key: report.id,
        name: inLocale(report, 'label', locale.value),
        to: { name: 'reports', query: { report: report.id } },
        followed: () => readInReports(period.value),
        about: [inLocale(report, 'description', locale.value)],
        state: report.available ? null : t('reports.unavailable'),
        tone: 'neutral',
    })),
})).filter(({ rows }) => rows.length > 0));
const formats = computed(() => formatList([...new Set(reports.value.flatMap((report) => report.formats))].map(formatName), locale.value));
</script>

<template>
  <LegalPage :title="t('legal.filing.tabs.reports')" :subtitle="t('legal.filing.reports.subtitle')" entity period>
    <template #choices><BookPicker :books="books" :book="book" @choose="choose" /></template>
    <FilingsTabs />

    <ResourceState :resource="catalogue" :rows="6">
      <NothingYet v-if="book === null" :text="t(closed ? 'legal.frame.closedBooks' : 'legal.filing.reports.noBooks')" />
      <template v-else>
        <PageSection v-for="{ kind, rows } in kinds" :key="kind" :title="t(`legal.filing.reports.kinds.${kind}.title`)" :subtitle="t(`legal.filing.reports.kinds.${kind}.body`)">
          <RowList :rows="rows" />
        </PageSection>
        <p v-if="kinds.length > 0" class="note">{{ t('legal.filing.reports.centre', { formats }) }}</p>
        <NothingYet v-else :text="t('legal.filing.reports.none')" />
      </template>
    </ResourceState>

    <CustomReports />
  </LegalPage>
</template>

<style scoped>
.note { margin: 0; max-width: 46rem; font-size: 13px; line-height: 1.7; color: var(--text-muted); }
</style>
