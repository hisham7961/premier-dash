<script setup>
/*
 * The tax reports of the report centre, each opened over these books and this period. They are run
 * there and nowhere else: this is the way to them. All of them read the tax lines of Odoo, so there
 * are none for a company that is not there.
 */
import { computed } from 'vue';
import OpenableName from '../../OpenableName.vue';
import BookPicker from '../filings/BookPicker.vue';
import OptionalSection from '../OptionalSection.vue';
import { isolateFigures } from '../../figureText.js';
import { reports as api } from '../../../api/endpoints.js';
import { useEntityBooks } from '../../../composables/useEntityBooks.js';
import { useEntityResource, useFilingPeriod } from '../../../composables/useLegalScope.js';
import { eachSentenceOnce, inLocale } from '../../../lib/bilingual.js';
import { useI18n } from '../../../i18n/index.js';

const { t, locale } = useI18n();
const { books, book, choose, readInReports } = useEntityBooks({ onOdoo: true });
const { period } = useFilingPeriod();

const catalogue = useEntityResource(async (entity, signal) => {
    if (book.value === null) return { data: [] };
    const { data } = await api.catalogue({ range: 'custom', start: period.value.from, end: period.value.to, companies: [book.value.id] }, signal);

    return { data: data.filter(({ id }) => id === 'tax').flatMap(({ reports }) => reports) };
}, () => `${book.value?.id} ${period.value.key}`);

const reports = computed(() => catalogue.data.value?.data ?? []);
/** Why some have nothing to print, each reason once. Several reports are usually short of one thing. */
const reasons = computed(() => eachSentenceOnce(reports.value.filter(({ available }) => !available).map((report) => inLocale(report, 'reason', locale.value))));
</script>

<template>
  <OptionalSection :title="t('legal.tax.reports.title')" :subtitle="t('legal.tax.reports.body')" :resource="catalogue" :count="reports.length">
    <template v-if="books.length > 1" #actions><BookPicker :books="books" :book="book" @choose="choose" /></template>
    <ul class="reports">
      <li v-for="report in reports" :key="report.id">
        <OpenableName :to="{ name: 'reports', query: { report: report.id } }" @click="readInReports(period)">{{ inLocale(report, 'label', locale) }}</OpenableName>
        <span v-if="!report.available" class="reports__none">{{ t('reports.unavailable') }}</span>
      </li>
    </ul>
    <p v-for="reason in reasons" :key="reason" class="reports__why">{{ isolateFigures(reason) }}</p>
  </OptionalSection>
</template>

<style scoped>
.reports {
    display: grid;
    grid-template-columns: repeat(auto-fill, minmax(min(100%, 17rem), 1fr));
    gap: 0 var(--space-6);
    margin: 0;
    padding: var(--space-4) var(--space-4);
    list-style: none;
    font-size: var(--type-1);
    line-height: var(--leading-body);
    background: var(--surface);
    border-radius: var(--radius-lg);
}
.reports li { display: flex; flex-wrap: wrap; align-items: baseline; gap: 0 var(--space-2); min-width: 0; padding-block: var(--space-1); }
.reports a { font-weight: 500; color: var(--brand-ink); text-decoration-line: underline; }
.reports a:hover { text-decoration: underline; }
.reports__none { font-size: var(--type-1); color: var(--text-muted); }
.reports__why { margin: var(--space-2) 0 0; max-width: 46rem; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-muted); }
</style>
