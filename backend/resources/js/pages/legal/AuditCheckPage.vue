<script setup>
/*
 * One check: what it found in a company's books, what to do about it, how it looks, and the same
 * question asked about other days.
 */
import { computed } from 'vue';
import CheckAgain from '../../components/legal/audit/CheckAgain.vue';
import DataTable from '../../components/DataTable.vue';
import ExplainNotes from '../../components/ExplainNotes.vue';
import LastRun from '../../components/legal/audit/LastRun.vue';
import LegalPage from '../../components/legal/LegalPage.vue';
import NothingFound from '../../components/legal/audit/NothingFound.vue';
import MoneyText from '../../components/MoneyText.vue';
import PageSection from '../../components/PageSection.vue';
import RecordState from '../../components/legal/RecordState.vue';
import SegmentedTabs from '../../components/SegmentedTabs.vue';
import StatusChip from '../../components/StatusChip.vue';
import TablePager from '../../components/TablePager.vue';
import { audit as api } from '../../api/endpoints.js';
import { isolateFigures } from '../../components/figureText.js';
import { useBooksOf } from '../../composables/useBooks.js';
import { useLegalList } from '../../composables/useLegalList.js';
import { useRecordId } from '../../composables/useLegalScope.js';
import { useI18n } from '../../i18n/index.js';
import { formatDate } from '../../lib/format.js';
import { inLanguage, knownByNumber, recordName, saidByAll, SEVERITY_TONES } from '../../lib/legalAudit.js';

const STATES = ['open', 'explained', 'gone'];

const { t, locale } = useI18n();
const check = useRecordId('check');
const { companyId, address } = useBooksOf();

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

const called = (row) => recordName(row, locale.value);
const said = (row) => words(row, 'note');

/* A row is told from the others by the record it names, and what was found stands under it, or once
   over all of them where it is the same. A finding about no record is told by what was found. */
const named = computed(() => rows.value.every((row) => called(row) !== null));
const months = computed(() => rows.value.every((row) => row.kind === 'month'));
const saidOnce = computed(() => (named.value ? saidByAll(rows.value, said) : null));

const naming = computed(() => {
    if (months.value) return 'legal.audit.col.month';

    return named.value ? 'legal.audit.finding.record' : 'legal.audit.finding.one';
});

const columns = computed(() => [
    { key: 'record', label: t(naming.value), primary: true, prose: true },
    ...(!months.value && rows.value.some((row) => row.date !== null) ? [{ key: 'date', label: t('legal.audit.col.date'), nowrap: true }] : []),
    ...(rows.value.some((row) => row.amount !== null) ? [{ key: 'amount', label: t('legal.audit.col.amount'), numeric: true }] : []),
    { key: 'first', label: t('legal.audit.col.firstFound'), nowrap: true },
]);

/* An account stands under every year it was found in, and its amount is that of the latest. */
const foundLater = computed(() => Boolean(filters.value.year) && rows.value.some((row) => (row.affected_periods.at(-1) ?? '') > `${filters.value.year}-12`));

const findingPage = (row) => ({ name: 'legal.audit.finding', params: { finding: row.id }, query: { ...address.value, company: company.value.id } });
</script>

<template>
  <LegalPage :title="words(about, 'title') ?? t('legal.audit.title')" whose :within="{ query: address }">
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

      <PageSection :title="t('legal.audit.found')" :subtitle="saidOnce && isolateFigures(t('legal.audit.each', { said: saidOnce }))" framed>
        <template #actions>
          <SegmentedTabs :model-value="state" :options="options" :aria-label="t('legal.audit.col.state')" @update:model-value="set({ state: $event === 'open' ? null : $event })" />
        </template>
        <p v-if="filters.year" class="narrowed">
          {{ isolateFigures(t('legal.audit.check.year', { year: filters.year })) }}
          <button type="button" class="link" @click="set({ year: null })">{{ t('legal.audit.check.everyYear') }}</button>
          <span v-if="foundLater" class="narrowed__later">{{ t('legal.audit.check.foundLater') }}</span>
        </p>
        <NothingFound v-if="rows.length === 0" :text="t(`legal.audit.check.empty.${state}`)" />
        <DataTable v-else :columns="columns" :rows="rows" :row-to="findingPage">
          <template #cell-record="{ row }">
            <span class="one">
              <router-link :to="findingPage(row)" class="one__name" :class="{ mono: knownByNumber(row) }" @click.stop>
                <bdi>{{ called(row) ?? isolateFigures(said(row) ?? '—') }}</bdi>
              </router-link>
              <StatusChip v-if="row.new" tone="info" :label="t('legal.audit.state.new')" />
            </span>
            <span v-if="called(row) !== null && saidOnce === null && said(row)" class="one__said">{{ isolateFigures(said(row)) }}</span>
          </template>
          <template #cell-date="{ row }">{{ row.date === null ? '—' : formatDate(row.date, locale) }}</template>
          <template #cell-amount="{ row }"><MoneyText v-if="row.amount !== null" :value="row.amount" :currency="row.currency" :decimals="row.currency_decimals" /><template v-else>—</template></template>
          <template #cell-first="{ row }">{{ formatDate(row.first_seen_at, locale) }}</template>
        </DataTable>
        <TablePager v-if="meta && meta.total > 0" class="pager" :meta="meta" @page="set({ page: $event })" @per-page="set({ per_page: $event })" />
      </PageSection>

      <LastRun v-if="meta?.looked_at || !filters.year" :said="meta?.looked_at ?? null" />
      <CheckAgain v-if="company" :check="check" :company-id="company.id" />

      <ExplainNotes :title="t('legal.audit.check.how')" :notes="[words(about, 'method'), words(meta, 'not_an_audit_opinion'), words(meta, 'source_is_read_only')]" />
    </RecordState>
  </LegalPage>
</template>

<style scoped>
.about { max-width: 76ch; }
.about p { margin: 0; line-height: var(--leading-read); }
.about .about__whose { display: flex; flex-wrap: wrap; align-items: center; gap: var(--space-2) var(--space-2); margin-block-end: var(--space-4); font-weight: 500; color: var(--text); }
.about h2 { margin: 0; font-size: var(--type-1); font-weight: 500; color: var(--text-muted); }
.standing { margin: 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-muted); }
.narrowed { margin: 0; padding: var(--space-3) var(--space-4); font-size: var(--type-1); color: var(--text-muted); background: var(--surface-sunken); }
.narrowed__later { display: block; margin-block-start: var(--space-1); }
.link { padding: 0; font: inherit; font-weight: 500; color: var(--brand-ink); background: none; border: 0; cursor: pointer; }
.one { display: flex; flex-wrap: wrap; align-items: center; gap: var(--space-1) var(--space-2); }
.one__name { font-weight: 500; color: var(--text); }
.one__name.mono { font-size: var(--type-1); }
.one__name:hover { color: var(--brand-ink); }
.one__said { display: block; font-size: var(--type-1); font-weight: 400; color: var(--text-muted); }
.pager { padding-inline: var(--space-4); padding-block-end: var(--space-3); }
</style>
