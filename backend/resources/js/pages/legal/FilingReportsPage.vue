<script setup>
/*
 * What one entity's books can be printed as for an authority, and the reports put together here for
 * one that asks for its own layout.
 *
 * The papers of the first kind lead, each as a sheet to open; the other kinds stand beside them by name.
 *
 * The first are run in the report centre, over these books and this period: this page is the way
 * there and not a second place that answers. A company that is not on Odoo has those that are
 * answered from the legal record, and the statements out of its own entries on its own page.
 */
import { computed } from 'vue';
import BookPicker from '../../components/legal/filings/BookPicker.vue';
import CustomReports from '../../components/legal/filings/CustomReports.vue';
import FilingsTabs from '../../components/legal/filings/FilingsTabs.vue';
import LeadArea from '../../components/layout/LeadArea.vue';
import LegalPage from '../../components/legal/LegalPage.vue';
import NothingYet from '../../components/legal/NothingYet.vue';
import OpenableLink from '../../components/legal/OpenableLink.vue';
import PaperShelf from '../../components/legal/filings/PaperShelf.vue';
import ReportNames from '../../components/legal/filings/ReportNames.vue';
import ResourceState from '../../components/ResourceState.vue';
import Tile from '../../components/layout/Tile.vue';
import { reports as api } from '../../api/endpoints.js';
import { useEntityBooks } from '../../composables/useEntityBooks.js';
import { useEntityResource, useFilingPeriod } from '../../composables/useLegalScope.js';
import { inLocale } from '../../lib/bilingual.js';
import { formatList } from '../../lib/format.js';
import { filingPeriodLabel } from '../../lib/filingPeriods.js';
import { formatName } from '../../lib/filings.js';
import { useI18n } from '../../i18n/index.js';

/** What a document of each kind is, in the order somebody filing needs them. */
const KINDS = ['draft', 'accounting_statement', 'workpaper'];

const { t, locale } = useI18n();
const { entityId, books, book, closed, choose, readInReports } = useEntityBooks();
const { period } = useFilingPeriod();

/** The reports with a layout of their own that a program can read too: what an authority takes. */
const catalogue = useEntityResource(async (entity, signal) => {
    if (book.value === null) return { data: [] };
    const ofItsOwn = book.value.id === null;
    const { data } = await api.catalogue({ range: 'custom', start: period.value.from, end: period.value.to, companies: ofItsOwn ? undefined : [book.value.id] }, signal);

    return {
        data: data.flatMap((category) => category.reports)
            .filter(({ formats, about_legal_entities: ofEntities }) => formats.includes('xml') && (ofEntities || !ofItsOwn)),
    };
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
        <template v-if="kinds.length > 0">
          <LeadArea class="papers" form="step" :label="t(`legal.filing.reports.kinds.${kinds[0].kind}.title`)" :statement="filingPeriodLabel(period, t)" :finding="t(`legal.filing.reports.kinds.${kinds[0].kind}.body`)">
            <PaperShelf :papers="kinds[0].rows" :draft="kinds[0].kind === 'draft'" />
            <template v-if="kinds.length > 1" #beside="{ grips }"><Tile :title="t(`legal.filing.reports.kinds.${kinds[1].kind}.title`)" hue="sky" :grips="grips"><ReportNames :kind="kinds[1]" /></Tile></template>
            <template v-if="kinds.length > 2" #others><Tile :title="t(`legal.filing.reports.kinds.${kinds[2].kind}.title`)" hue="graphite"><ReportNames :kind="kinds[2]" /></Tile></template>
          </LeadArea>
          <p class="note">{{ t('legal.filing.reports.centre', { formats }) }}</p>
        </template>
        <NothingYet v-else :text="t('legal.filing.reports.none')" />
        <p v-if="book.id === null" class="note">
          {{ t('legal.filing.reports.ownStatements') }}
          <OpenableLink class="go" :to="{ name: 'legal.entity', params: { entity: entityId, part: 'money' } }">{{ t('legal.books.statements.title') }}</OpenableLink>
        </p>
      </template>
    </ResourceState>

    <CustomReports />
  </LegalPage>
</template>

<style scoped>
/* The papers are as tall as the two blocks beside them leave room for. */
.papers :deep(.area__drawing) { display: grid; flex: 1 1 auto; margin-block-start: 0; }
.note { margin: 0; max-width: 46rem; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-2); }
.go { font-weight: var(--weight-name); color: inherit; }
</style>
