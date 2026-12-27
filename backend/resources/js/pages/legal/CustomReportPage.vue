<script setup>
/*
 * One report put together here, worked out again for whoever opens it: the days, what it is made
 * of, the rows, and the file.
 */
import { computed } from 'vue';
import { useRouter } from 'vue-router';
import CustomReportForm from '../../components/legal/filings/CustomReportForm.vue';
import DataTable from '../../components/DataTable.vue';
import EstimateMark from '../../components/EstimateMark.vue';
import FactList from '../../components/legal/FactList.vue';
import FileNeeds from '../../components/FileNeeds.vue';
import LeadFigure from '../../components/LeadFigure.vue';
import LegalDialog from '../../components/legal/LegalDialog.vue';
import LegalPage from '../../components/legal/LegalPage.vue';
import ListNotes from '../../components/legal/ListNotes.vue';
import NothingYet from '../../components/legal/NothingYet.vue';
import PageSection from '../../components/PageSection.vue';
import ResourceState from '../../components/ResourceState.vue';
import StateBlock from '../../components/StateBlock.vue';
import UiButton from '../../components/UiButton.vue';
import { customReports as api, exportsApi } from '../../api/endpoints.js';
import { useCompanyResource, useRecordId } from '../../composables/useLegalScope.js';
import { useDialog } from '../../composables/useDialog.js';
import { useDownload } from '../../composables/useDownload.js';
import { useReportForm } from '../../composables/useReportForm.js';
import { asWritten, inLocale, saidIn } from '../../lib/bilingual.js';
import { isFigure, isForAProgram, madeOf } from '../../lib/customReports.js';
import { tokenOf } from '../../lib/download.js';
import { formatName } from '../../lib/filings.js';
import { formatBucket, formatDateRange, formatList, formatNumber } from '../../lib/format.js';
import { isAvailable } from '../../lib/metric.js';
import { decimalsOf, formatDecimal, formatPercent } from '../../lib/money.js';
import { useAuthStore } from '../../stores/auth.js';
import { useFilterStore } from '../../stores/filters.js';
import { useI18n } from '../../i18n/index.js';

const { t, locale } = useI18n();
const auth = useAuthStore();
const filters = useFilterStore();
const router = useRouter();
const id = useRecordId('report');

const ran = useCompanyResource((signal) => api.run(id.value, signal), () => id.value);
const meta = computed(() => ran.data.value?.meta ?? null);
const one = computed(() => meta.value?.report ?? null);
const missing = computed(() => ran.error.value?.status === 404);

const companies = computed(() => formatList(auth.companies.filter((row) => filters.companies.includes(row.id)).map((row) => asWritten(row.name)), locale.value));
const facts = computed(() => [
    { key: 'made', label: t('legal.filing.reports.what'), value: madeOf(one.value, { t, locale: locale.value }), sentence: true },
    { key: 'companies', label: t('legal.filing.reports.companies'), value: companies.value, sentence: true },
    { key: 'author', label: t('legal.filing.reports.author'), value: one.value.author, note: t(one.value.shared ? 'legal.filing.reports.shared' : 'legal.filing.reports.onlyYou') },
]);

/* ── The rows ──────────────────────────────────────────────────────────────────────────── */

const FIGURES = ['money', 'percent', 'count', 'quantity', 'decimal'];
const columns = computed(() => ran.data.value.data.columns.map((column, index) => ({
    ...column,
    key: String(index),
    label: column.type === 'money' ? t('app.inCurrency', { label: column.label, currency: meta.value.currency }) : column.label,
    numeric: FIGURES.includes(column.type),
    nowrap: column.type === 'date',
    primary: index === 0,
})));
// A cell is what the file says, and the figure behind it says whether it was measured.
const rows = computed(() => ran.data.value.data.rows.map((cells, index) => {
    const figures = ran.data.value.data.figures?.[index] ?? [];

    return { id: index, figures, ...cells.map((cell, at) => (isAvailable(figures[at]) ? String(figures[at].value) : cell)) };
}));

const printed = {
    money: (value) => formatDecimal(value, { decimals: decimalsOf(value), locale: locale.value }),
    quantity: (value) => formatDecimal(value, { decimals: value.includes('.') ? decimalsOf(value) : 0, locale: locale.value }),
    percent: (value) => formatPercent(value, { locale: locale.value }),
    count: (value) => formatNumber(value, { locale: locale.value }),
};
printed.decimal = printed.quantity;

const notes = computed(() => [
    ...(meta.value.notes ?? []),
    meta.value.total > rows.value.length && t('legal.filing.reports.firstRows', { shown: formatNumber(rows.value.length, { locale: locale.value }), all: formatNumber(meta.value.total, { locale: locale.value }) }),
    t('legal.filing.reports.draft'),
].filter(Boolean));

/* ── What may be done with it ──────────────────────────────────────────────────────────── */

const { dialog: form, opening, ask } = useReportForm(() => ran.load());
const dialog = useDialog();
const remove = () => dialog.ask({
    title: t('legal.filing.reports.remove'),
    action: t('legal.filing.reports.remove'),
    body: t('legal.filing.reports.removeBody'),
    danger: true,
    send: () => api.discard(one.value.id),
    said: t('legal.filing.reports.removed'),
    after: () => router.push({ name: 'legal.filing.reports' }),
});

const { fetching, download } = useDownload();
const take = () => download(async () => exportsApi.download(tokenOf((await api.export(one.value.id)).data.download_url)), `${one.value.name}.${one.value.format}`, 'file');
const takeSchema = () => download(() => api.schema(one.value.id, one.value.format), `${one.value.name}.${one.value.format === 'xml' ? 'xsd' : 'schema.json'}`, 'schema');
</script>

<template>
  <LegalPage :title="one?.name ?? t('legal.filing.reports.one')" :subtitle="one?.description">
    <template v-if="one?.mine" #actions>
      <UiButton size="sm" :loading="opening !== null" @click="ask(one)">{{ t('legal.filing.reports.change') }}</UiButton>
      <UiButton size="sm" variant="ghost" @click="remove">{{ t('legal.filing.reports.remove') }}</UiButton>
    </template>

    <StateBlock v-if="missing" state="empty" :title="t('legal.filing.reports.notHere')" :body="t('legal.filing.reports.notHereBody')" :retryable="false" />
    <ResourceState v-else :resource="ran" :rows="6">
      <PageSection v-if="!one.may_be_run" :title="t('legal.filing.reports.stopped')">
        <NothingYet v-for="problem in one.problems" :key="problem.code" :text="inLocale(problem, 'message', locale)" />
      </PageSection>
      <template v-else>
        <LeadFigure :label="t('legal.filing.period')" :statement="formatDateRange(meta.period.from, meta.period.to, locale)">
          <FactList :facts="facts" />
          <div v-if="isForAProgram(one.format)" class="program">
            <p>{{ t('legal.filing.reports.schemaFor') }}</p>
            <UiButton size="sm" variant="ghost" :loading="fetching === 'schema'" @click="takeSchema">{{ t('legal.filing.reports.schema') }}</UiButton>
          </div>
          <template v-if="rows.length > 0" #answer>
            <UiButton v-if="auth.can('reports.export') && !one.file_needs" variant="primary" class="take" :loading="fetching === 'file'" @click="take">{{ t('legal.filing.reports.take', { format: formatName(one.format) }) }}</UiButton>
            <FileNeeds v-else class="take" :needs="one.file_needs" />
          </template>
        </LeadFigure>

        <PageSection :title="t('legal.filing.reports.rows')" framed>
          <DataTable :columns="columns" :rows="rows" :empty-text="saidIn(meta.unanswered, locale) ?? t('legal.filing.reports.noRows')">
            <template v-for="column in columns" :key="column.key" #[`cell-${column.key}`]="{ row, value }">
              <template v-if="value === null || value === ''">—</template>
              <template v-else-if="column.type === 'date'">{{ formatBucket(value, one.grain, locale, { long: true }) }}</template>
              <span v-else-if="column.numeric && isFigure(value)" class="known">{{ printed[column.type](value) }} <EstimateMark :metric="row.figures[column.key]" /></span>
              <span v-else-if="column.numeric" class="why"><bdi>{{ value }}</bdi></span>
              <bdi v-else>{{ value }}</bdi>
            </template>
          </DataTable>
        </PageSection>
        <ListNotes :notes="notes" />
      </template>
    </ResourceState>

    <CustomReportForm :dialog="form" />
    <LegalDialog :dialog="dialog" />
  </LegalPage>
</template>

<style scoped>
.take { margin-block-start: var(--space-3); }
.program { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: var(--space-2) var(--space-3); margin-block-start: var(--space-3); padding-block-start: var(--space-3); border-block-start: 1px solid var(--border); }
.program p { flex: 1 1 18rem; margin: 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-muted); }
.known { display: inline-flex; flex-wrap: wrap; align-items: baseline; justify-content: flex-end; gap: var(--space-1); }
.why { display: inline-block; max-width: 22ch; font-size: var(--type-0); line-height: var(--leading-body); color: var(--text-muted); white-space: normal; }
</style>
