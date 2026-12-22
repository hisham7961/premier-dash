<script setup>
/*
 * One check: what it found in a company's books, what to do about it, how it looks, and the same
 * question asked about other days.
 */
import { computed } from 'vue';
import CheckAgain from '../../components/legal/audit/CheckAgain.vue';
import DataTable from '../../components/DataTable.vue';
import ExplainNotes from '../../components/ExplainNotes.vue';
import LegalPage from '../../components/legal/LegalPage.vue';
import NothingFound from '../../components/legal/audit/NothingFound.vue';
import MoneyText from '../../components/MoneyText.vue';
import PageSection from '../../components/PageSection.vue';
import RecordState from '../../components/legal/RecordState.vue';
import SegmentedTabs from '../../components/SegmentedTabs.vue';
import StatusChip from '../../components/StatusChip.vue';
import TablePager from '../../components/TablePager.vue';
import WhoseRecord from '../../components/legal/WhoseRecord.vue';
import { audit as api } from '../../api/endpoints.js';
import { isolateFigures } from '../../components/figureText.js';
import { useBooksOf } from '../../composables/useBooks.js';
import { useLegalList } from '../../composables/useLegalList.js';
import { useRecordId } from '../../composables/useLegalScope.js';
import { useI18n } from '../../i18n/index.js';
import { formatDate } from '../../lib/format.js';
import { booksQuery, inLanguage, recordName, SEVERITY_TONES } from '../../lib/legalAudit.js';

const STATES = ['open', 'explained', 'gone'];

const { t, locale } = useI18n();
const check = useRecordId('check');
const { companyId } = useBooksOf();

const { resource, meta, filters, rows, set } = useLegalList((entity, { state, year, page, per_page: perPage }, signal) => api.findings(entity, {
    company_id: companyId.value,
    check: check.value,
    state: STATES.includes(state) ? state : 'open',
    ...(year ? { from: `${year}-01-01`, to: `${year}-12-31` } : {}),
    page,
    per_page: perPage,
}, signal), ['state', 'year']);

const about = computed(() => meta.value?.check ?? null);
const company = computed(() => meta.value?.company ?? null);
const state = computed(() => (STATES.includes(filters.value.state) ? filters.value.state : 'open'));
const options = computed(() => STATES.map((value) => ({ value, label: t(`legal.audit.state.${value}`) })));
const words = (of, key) => inLanguage(locale.value, of?.[key], of?.[`${key}_ar`]);

/** What was found, in the check's own words, or the record's own name where it has none. */
const called = (row) => recordName(row, locale.value);
const said = (row) => words(row, 'note') ?? called(row);

const columns = computed(() => [
    { key: 'note', label: t('legal.audit.col.note'), primary: true, prose: true },
    ...(rows.value.some((row) => row.date !== null) ? [{ key: 'date', label: t('legal.audit.col.date'), nowrap: true }] : []),
    ...(rows.value.some((row) => row.amount !== null) ? [{ key: 'amount', label: t('legal.audit.col.amount'), numeric: true }] : []),
    { key: 'first', label: t('legal.audit.col.firstFound'), nowrap: true },
]);

const findingPage = (row) => ({ name: 'legal.audit.finding', params: { finding: row.id } });
</script>

<template>
  <LegalPage :title="words(about, 'title') ?? t('legal.audit.title')">
    <WhoseRecord list="legal.audit" :label="t('legal.audit.title')" :query="booksQuery(companyId)" />

    <RecordState :resource="resource" :title="t('legal.audit.check.notHere')" :body="t('legal.audit.check.notHereBody')">
      <section v-if="about" class="about">
        <p class="about__whose">
          <bdi>{{ company?.name }}</bdi>
          <StatusChip :tone="SEVERITY_TONES[about.severity]" :label="t(`legal.audit.severity.${about.severity}`)" />
          <StatusChip tone="neutral" :label="t(`legal.audit.confidence.${about.confidence}`)" />
        </p>
        <h2>{{ t('legal.audit.check.toDo') }}</h2>
        <p>{{ isolateFigures(words(about, 'remediation')) }}</p>
      </section>
      <p class="standing">{{ t('legal.audit.notAnOpinion') }}</p>

      <PageSection :title="t('legal.audit.found')" framed>
        <template #actions>
          <SegmentedTabs :model-value="state" :options="options" :aria-label="t('legal.audit.col.state')" @update:model-value="set({ state: $event === 'open' ? null : $event })" />
        </template>
        <p v-if="filters.year" class="narrowed">
          {{ isolateFigures(t('legal.audit.check.year', { year: filters.year })) }}
          <button type="button" class="link" @click="set({ year: null })">{{ t('legal.audit.check.everyYear') }}</button>
        </p>
        <NothingFound v-if="rows.length === 0" :text="t(`legal.audit.check.empty.${state}`)" />
        <DataTable v-else :columns="columns" :rows="rows" :row-to="findingPage">
          <template #cell-note="{ row }">
            <router-link :to="findingPage(row)" class="note" @click.stop>{{ isolateFigures(said(row)) }}</router-link>
            <span class="note__more">
              <bdi v-if="called(row) !== null && said(row) !== called(row)" :class="{ mono: row.kind !== 'month' }">{{ called(row) }}</bdi>
              <StatusChip v-if="row.new" tone="info" :label="t('legal.audit.state.new')" />
            </span>
          </template>
          <template #cell-date="{ row }">{{ row.date === null ? '—' : formatDate(row.date, locale) }}</template>
          <template #cell-amount="{ row }"><MoneyText v-if="row.amount !== null" :value="row.amount" :currency="row.currency" :decimals="row.currency_decimals" /><template v-else>—</template></template>
          <template #cell-first="{ row }">{{ formatDate(row.first_seen_at, locale) }}</template>
        </DataTable>
        <TablePager v-if="meta && meta.total > 0" class="pager" :meta="meta" @page="set({ page: $event })" @per-page="set({ per_page: $event })" />
      </PageSection>

      <CheckAgain v-if="company" :check="check" :company-id="company.id" />

      <ExplainNotes :title="t('legal.audit.check.how')" :notes="[words(about, 'method'), words(meta, 'not_an_audit_opinion'), words(meta, 'source_is_read_only')]" />
    </RecordState>
  </LegalPage>
</template>

<style scoped>
.about { max-width: 76ch; }
.about p { margin: 0; line-height: 1.75; }
.about .about__whose { display: flex; flex-wrap: wrap; align-items: center; gap: 6px 10px; margin-block-end: 16px; font-weight: 600; color: var(--text); }
.about h2 { margin: 0; font-size: 13px; font-weight: 600; color: var(--text-muted); }
.standing { margin: 0; font-size: 13.5px; line-height: 1.7; color: var(--text-muted); }
.narrowed { margin: 0; padding: 10px 14px; font-size: 13.5px; color: var(--text-muted); background: var(--surface-sunken); }
.link { padding: 0; font: inherit; font-weight: 600; color: var(--brand-ink); background: none; border: 0; cursor: pointer; }
.note { display: block; font-weight: 500; color: var(--text); }
.note:hover { color: var(--brand-ink); }
.note__more { display: flex; flex-wrap: wrap; align-items: center; gap: 4px 8px; font-size: 13px; color: var(--text-muted); }
.note__more .mono { font-size: 12px; }
.pager { padding-inline: 14px; padding-block-end: 12px; }
</style>
