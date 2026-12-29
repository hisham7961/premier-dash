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
const [ready, empty] = [true, false].map((is) => computed(() => reports.value.filter(({ available }) => Boolean(available) === is)));
/** Why some have nothing to print, each reason once. Several reports are usually short of one thing. */
const reasons = computed(() => eachSentenceOnce(reports.value.filter(({ available }) => !available).map((report) => inLocale(report, 'reason', locale.value))));
</script>

<template>
  <OptionalSection :title="t('legal.tax.reports.title')" :subtitle="t('legal.tax.reports.body')" :resource="catalogue" :count="reports.length">
    <template v-if="books.length > 1" #actions><BookPicker :books="books" :book="book" @choose="choose" /></template>
    <ul v-if="ready.length > 0" class="ready">
      <li v-for="report in ready" :key="report.id"><OpenableName :to="{ name: 'reports', query: { report: report.id } }" @click="readInReports(period)">{{ inLocale(report, 'label', locale) }}</OpenableName></li>
    </ul>
    <div v-if="empty.length > 0" class="empty">
      <b>{{ t('reports.unavailable') }}</b>
      <ul>
        <li v-for="report in empty" :key="report.id"><OpenableName :to="{ name: 'reports', query: { report: report.id } }" @click="readInReports(period)">{{ inLocale(report, 'label', locale) }}</OpenableName></li>
      </ul>
      <p v-for="reason in reasons" :key="reason">{{ isolateFigures(reason) }}</p>
    </div>
  </OptionalSection>
</template>

<style scoped>
.ready { display: flex; flex-wrap: wrap; gap: var(--space-2); margin: 0; padding: 0; list-style: none; }
.ready a { display: inline-flex; align-items: center; min-block-size: 44px; padding-inline: var(--space-4); border-radius: var(--corner-pill); background: linear-gradient(165deg, var(--fill-a), var(--fill-b)); box-shadow: inset 0 0 0 1px var(--lit-b); font-size: var(--type-1); font-weight: var(--weight-name); color: var(--text); text-decoration: none; }
.ready a:hover { background: var(--bone); color: var(--on-bone); }
.empty { margin-block-start: var(--space-4); font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-3); }
.empty b { font-weight: var(--weight-name); color: var(--text-2); }
.empty ul { display: flex; flex-wrap: wrap; gap: 0 var(--space-4); margin: var(--space-1) 0; padding: 0; list-style: none; }
.empty a { color: var(--text-2); }
.empty p { margin: 0; max-width: 46rem; }
</style>
