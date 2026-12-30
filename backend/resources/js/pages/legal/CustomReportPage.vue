<script setup>
/*
 * One report put together here, worked out again for whoever opens it: the days, what it is made
 * of, the rows, and the file. Its first amounts are drawn by their size, over the rows themselves.
 */
import { computed } from 'vue';
import { useRouter } from 'vue-router';
import CustomReportForm from '../../components/legal/filings/CustomReportForm.vue';
import DataTable from '../../components/DataTable.vue';
import EstimateMark from '../../components/EstimateMark.vue';
import FileNeeds from '../../components/FileNeeds.vue';
import LeadArea from '../../components/layout/LeadArea.vue';
import LegalDialog from '../../components/legal/LegalDialog.vue';
import LegalPage from '../../components/legal/LegalPage.vue';
import ListNotes from '../../components/legal/ListNotes.vue';
import NothingYet from '../../components/legal/NothingYet.vue';
import ResourceState from '../../components/ResourceState.vue';
import Sheet from '../../components/layout/Sheet.vue';
import SheetPart from '../../components/layout/SheetPart.vue';
import SizeOfEach from '../../components/legal/tax/SizeOfEach.vue';
import StateBlock from '../../components/StateBlock.vue';
import Tile from '../../components/layout/Tile.vue';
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
import { isAvailable, isEstimate } from '../../lib/metric.js';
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
    { key: 'format', label: t('legal.filing.documents.format'), value: formatName(one.value.format) },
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

/**
 * The first column of money by the size of each row, or the amounts of the only row, where every one of them is known and none is below
 * nought. The six largest.
 */
const sizes = computed(() => {
    if (rows.value.length === 0) return null;
    const at = columns.value.findIndex(({ type }) => type === 'money');
    const cell = (row, column, name) => ({ key: `${row.id} ${column}`, name, metric: row.figures[column], open: isEstimate(row.figures[column]) });
    const own = ran.data.value.data.columns;
    const cells = at < 1 ? [] : rows.value.length > 1
        ? rows.value.map((row) => cell(row, at, nameOf(row)))
        : own.flatMap((column, index) => (column.type === 'money' ? [cell(rows.value[0], index, column.label)] : []));
    if (cells.length < 2 || cells.some(({ name, metric }) => !name || !isAvailable(metric) || Number(metric.value) < 0)) return null;

    return { label: rows.value.length > 1 ? own[at].label : nameOf(rows.value[0]), rows: cells.toSorted((a, b) => Number(b.metric.value) - Number(a.metric.value)).slice(0, 6) };
});
const nameOf = (row) => (columns.value[0].type === 'date' ? formatBucket(row[0], one.value.grain, locale.value, { long: true }) : row[0]);

const printed = {
    money: (value) => formatDecimal(value, { decimals: decimalsOf(value), locale: locale.value }),
    quantity: (value) => formatDecimal(value, { decimals: value.includes('.') ? decimalsOf(value) : 0, locale: locale.value }),
    percent: (value) => formatPercent(value, { locale: locale.value }),
    count: (value) => formatNumber(value, { locale: locale.value }),
};
printed.decimal = printed.quantity;

const days = computed(() => formatDateRange(meta.value.period.from, meta.value.period.to, locale.value));
const nothing = computed(() => saidIn(meta.value.unanswered, locale.value) ?? t('legal.filing.reports.noRows'));
const notes = computed(() => [
    ...(meta.value.notes ?? []),
    meta.value.total > rows.value.length && t('legal.filing.reports.firstRows', { shown: formatNumber(rows.value.length, { locale: locale.value }), all: formatNumber(meta.value.total, { locale: locale.value }) }),
    t('legal.filing.reports.draft'),
].filter(Boolean));

/** With no rows there is no file to take: its format is one fact of the report, unless its schema can be had. */
const isBare = computed(() => rows.value.length === 0 && !isForAProgram(one.value.format));

/* ── What may be done with it ──────────────────────────────────────────────────────────── */

const { dialog: form, opening, ask } = useReportForm(() => ran.load());
const dialog = useDialog();
const remove = () => dialog.ask({
    title: t('legal.filing.reports.remove'),
    about: one.value.name,
    action: t('legal.filing.reports.remove'),
    body: t('legal.filing.reports.removeBody'),
    danger: true,
    send: () => api.discard(one.value.id),
    said: t('legal.filing.reports.removed'),
    after: () => router.push({ name: 'legal.filing.reports' }),
});

const { fetching, download } = useDownload();
const mayTake = computed(() => rows.value.length > 0 && auth.can('reports.export') && !one.value.file_needs);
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
      <Sheet v-if="!one.may_be_run" :title="t('legal.filing.reports.stopped')"><SheetPart>
        <NothingYet v-for="problem in one.problems" :key="problem.code" :text="inLocale(problem, 'message', locale)" />
      </SheetPart></Sheet>
      <template v-else>
        <LeadArea form="step" :label="t('legal.filing.period')" :period="rows.length === 0 ? days : null" :statement="rows.length === 0 ? nothing : days" :finding="sizes?.label">
          <SizeOfEach v-if="sizes" :rows="sizes.rows" />
          <template #beside="{ grips }">
            <Tile v-if="isBare" :title="t('legal.filing.reports.one')" hue="sky" :grips="grips"><dl class="facts"><div v-for="fact in facts" :key="fact.key"><dt>{{ fact.label }}</dt> <dd><bdi>{{ fact.value }}</bdi><small v-if="fact.note">{{ ' ' }}{{ fact.note }}</small></dd></div></dl></Tile>
            <Tile v-else :rank="mayTake ? 'signal' : null" :hue="mayTake ? null : 'graphite'" :title="t('legal.filing.documents.format')" :grips="grips">
              <p class="large"><bdi>{{ formatName(one.format) }}</bdi></p>
              <UiButton v-if="mayTake" class="take" variant="primary" size="sm" :loading="fetching === 'file'" @click="take">{{ t('legal.filing.reports.take', { format: formatName(one.format) }) }}</UiButton>
              <FileNeeds v-else-if="rows.length > 0" class="take" :needs="one.file_needs" />
              <template v-if="isForAProgram(one.format)">
                <p class="says">{{ t('legal.filing.reports.schemaFor') }}</p>
                <UiButton class="schema" size="sm" variant="ghost" :loading="fetching === 'schema'" @click="takeSchema">{{ t('legal.filing.reports.schema') }}</UiButton>
              </template>
            </Tile>
          </template>
          <template v-if="!isBare" #others>
            <Tile :title="t('legal.filing.reports.one')" hue="sky">
              <dl class="facts"><div v-for="fact in facts.slice(0, 3)" :key="fact.key"><dt>{{ fact.label }}</dt> <dd><bdi>{{ fact.value }}</bdi><small v-if="fact.note">{{ ' ' }}{{ fact.note }}</small></dd></div></dl>
            </Tile>
          </template>
        </LeadArea>

        <Sheet v-if="rows.length > 0" :title="t('legal.filing.reports.rows')">
          <SheetPart flush>
          <DataTable :columns="columns" :rows="rows">
            <template v-for="column in columns" :key="column.key" #[`cell-${column.key}`]="{ row, value }">
              <template v-if="value === null || value === ''">—</template>
              <template v-else-if="column.type === 'date'">{{ formatBucket(value, one.grain, locale, { long: true }) }}</template>
              <span v-else-if="column.numeric && isFigure(value)" class="known">{{ printed[column.type](value) }} <EstimateMark :metric="row.figures[column.key]" /></span>
              <span v-else-if="column.numeric" class="why"><bdi>{{ value }}</bdi></span>
              <bdi v-else>{{ value }}</bdi>
            </template>
          </DataTable>
          </SheetPart>
        </Sheet>
        <ListNotes :notes="notes" />
      </template>
    </ResourceState>

    <CustomReportForm :dialog="form" />
    <LegalDialog :dialog="dialog" />
  </LegalPage>
</template>

<style scoped>
.large { margin: 0; font-size: var(--figure-large); font-weight: var(--weight-lead); line-height: var(--leading-tight); }
.take { align-self: flex-start; margin-block-start: var(--space-3); }
.says { margin: var(--space-3) 0 var(--space-1); font-size: var(--type-1); line-height: var(--leading-body); }
.schema { align-self: flex-start; }
.facts { display: grid; gap: var(--space-2); margin: 0; font-size: var(--type-1); line-height: var(--leading-body); }
.facts dt { font-weight: var(--weight-text); }
.facts dd { margin: 0; font-weight: var(--weight-name); }
.facts small { display: block; font-size: inherit; font-weight: var(--weight-text); }
.known { display: inline-flex; flex-wrap: wrap; align-items: baseline; justify-content: flex-end; gap: var(--space-1); }
.why { display: inline-block; max-width: 22ch; font-size: var(--type-0); line-height: var(--leading-body); color: var(--text-2); white-space: normal; }
</style>
