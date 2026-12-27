<script setup>
/*
 * What one line of a report was added up from: every account, dealing taken out and entry of the
 * group, with the rate and the share it was taken at. The parts come to the line exactly.
 */
import { computed, useId, watch } from 'vue';
import AmountCell from '../../components/consolidation/AmountCell.vue';
import AlertBanner from '../../components/AlertBanner.vue';
import DataTable from '../../components/DataTable.vue';
import FigureStrip from '../../components/FigureStrip.vue';
import FilterBar from '../../components/legal/FilterBar.vue';
import GroupPage from '../../components/consolidation/GroupPage.vue';
import GroupRecord from '../../components/consolidation/GroupRecord.vue';
import LeadFigure from '../../components/LeadFigure.vue';
import TablePager from '../../components/TablePager.vue';
import UiField from '../../components/UiField.vue';
import UiSelect from '../../components/UiSelect.vue';
import { figure, isolateFigures } from '../../components/figureText.js';
import { consolidation as api } from '../../api/endpoints.js';
import { asWritten, inLocale } from '../../lib/bilingual.js';
import { ownDays, said, stretchOf } from '../../lib/consolidation.js';
import { formatDate, formatDateRange, formatFacts, formatNumber } from '../../lib/format.js';
import { decimalSign, decimalsOf, formatDecimal, formatPercent } from '../../lib/money.js';
import { isAvailable } from '../../lib/metric.js';
import { useAddressFilters } from '../../composables/useAddressFilters.js';
import { useGroup } from '../../composables/useGroup.js';
import { useRecordId } from '../../composables/useLegalScope.js';
import { useResource } from '../../composables/useResource.js';
import { useI18n } from '../../i18n/index.js';

const { t, tn, locale } = useI18n();
const { id: group, group: whole } = useGroup();
const report = useRecordId('report');
const line = useRecordId('line');
const field = useId();
const { asked, filters, set } = useAddressFilters(['side', 'company_id', 'page']);

const word = (key, params) => t(`consolidation.line.${key}`, params);

const listed = useResource((signal) => api.parts(group.value, report.value, line.value, asked.value, signal));
watch(asked, () => listed.load(), { immediate: true });
const meta = computed(() => listed.data.value.meta);

const SIDES = ['companies', 'eliminations', 'adjustments'];
const used = computed(() => SIDES.filter((side) => !isAvailable(meta.value.line[side]) || decimalSign(meta.value.line[side].value) !== 0));
const strip = computed(() => used.value.map((side) => ({ key: side, label: t(`consolidation.statement.${side}`), metric: meta.value.line[side] })));
const sides = computed(() => ['', ...SIDES].map((value) => ({ value, label: value ? t(`consolidation.statement.${value}`) : word('everySide') })));
const companies = computed(() => [{ value: '', label: word('everyCompany') }, ...whole.value.companies.map((company) => ({ value: company.id, label: company.name }))]);

const amount = (metric) => (isAvailable(metric) ? figure(formatDecimal(metric.value, { decimals: metric.decimals, locale: locale.value }), metric.currency) : t('metric.unavailable'));
const percent = (share) => formatPercent(share, { locale: locale.value, decimals: decimalsOf(share, 0) });

/** One step of how a part was worked out, in a sentence. */
function stepSaid(step) {
    if (step.of) return word('stepOf', { what: said(step.of, locale.value), closing: amount(step.at_closing), taken: amount(step.as_taken), amount: amount(step.amount) });

    return step.rate === null
        ? word('stepPlain', { period: stretchOf(step.period, locale.value), local: amount(step.local), amount: amount(step.amount) })
        : word('step', { period: stretchOf(step.period, locale.value), local: amount(step.local), rate: step.rate, amount: amount(step.amount) });
}

/** Which days a part is of, where they are not the ones the page names over it. */
function daysOf(part) {
    const days = ownDays(part, meta.value.report.period);

    if (days === null) return null;

    return days.from === null ? t('consolidation.part.upTo', { on: formatDate(days.to, locale.value) }) : formatDateRange(days.from, days.to, locale.value);
}

/** What can be opened behind a part: the entries of the account, the two documents, or the entry of the group. */
function behind(part) {
    const params = { group: group.value };

    if (part.has_entries) return { name: 'consolidation.part', params: { ...params, report: report.value, part: part.id } };
    if (part.match_id) return { name: 'consolidation.matches', params, query: { match: part.match_id } };
    if (part.entry_id && whole.value.holds_all) return { name: 'consolidation.entry', params: { ...params, paper: part.entry_id } };

    return null;
}

const rows = computed(() => listed.data.value.data.map((part) => ({
    ...part,
    name: part.account ? formatFacts([part.account.code, part.account.name].map(asWritten), locale.value) : said(part.kind, locale.value),
    whose: formatFacts([part.company ? asWritten(part.company.name) : null, part.side.code === 'companies' ? null : said(part.side, locale.value), part.account && part.kind.code !== 'account' ? said(part.kind, locale.value) : null, daysOf(part)], locale.value),
    to: behind(part),
    said: part.steps.length > 1 || part.steps.some((step) => step.of) ? part.steps.map(stepSaid) : [],
})));

const columns = computed(() => [
    { key: 'name', label: word('what'), primary: true },
    { key: 'local', label: word('local'), numeric: true },
    { key: 'rate', label: word('rate'), numeric: true, sentence: true },
    { key: 'share', label: word('share'), numeric: true },
    { key: 'amount', label: word('amount'), numeric: true },
]);
/** The sum stands under them where every one of them is on the page. */
const isWhole = computed(() => meta.value.last_page === 1 && !filters.value.side && !filters.value.company_id);
const totals = computed(() => (isWhole.value ? { amount: meta.value.line.amount } : null));

const title = computed(() => (listed.data.value ? inLocale(meta.value.line, 'label', locale.value) : word('title')));
const subtitle = computed(() => (listed.data.value
    ? formatFacts([said(meta.value.report.kind, locale.value), formatDateRange(meta.value.report.period.from, meta.value.report.period.to, locale.value)], locale.value)
    : null));
</script>

<template>
  <GroupPage :title="title" :subtitle="subtitle">
    <GroupRecord :resource="listed" :rows="8">
      <LeadFigure :label="said(meta.line.section, locale)" :metric="meta.line.amount">
        <template #answer><p class="note">{{ isolateFigures(tn('consolidation.line.parts', meta.line.part_count, { n: formatNumber(meta.line.part_count, { locale }) })) }}</p></template>
        <template v-if="strip.length > 1" #default><FigureStrip :figures="strip" /></template>
      </LeadFigure>

      <FilterBar>
        <UiField :label="word('company')" :for-id="`${field}-company`"><UiSelect :id="`${field}-company`" :model-value="filters.company_id" :options="companies" @update:model-value="set({ company_id: $event, page: null })" /></UiField>
        <UiField :label="word('side')" :for-id="`${field}-side`"><UiSelect :id="`${field}-side`" :model-value="filters.side" :options="sides" @update:model-value="set({ side: $event, page: null })" /></UiField>
      </FilterBar>

      <div class="framed">
        <DataTable :columns="columns" :rows="rows" :totals="totals" :totals-label="word('total')" :empty-text="word('none')">
          <template #cell-name="{ row }">
            <router-link v-if="row.to" :to="row.to" class="open">{{ row.name }}</router-link>
            <template v-else>{{ row.name }}</template>
            <span v-if="row.whose" class="aside">{{ row.whose }}</span>
            <details v-if="row.said?.length > 0" class="steps">
              <summary>{{ word('how') }}</summary>
              <ul><li v-for="(step, at) in row.said" :key="at">{{ isolateFigures(step) }}</li></ul>
            </details>
          </template>
          <template #cell-local="{ row }"><AmountCell v-if="row.local" :metric="row.local" /></template>
          <template #cell-rate="{ row }">
            <template v-if="row.basis"><span v-if="row.rate" class="num">{{ row.rate }}</span><span class="aside">{{ said(row.basis, locale) }}</span></template>
          </template>
          <template #cell-share="{ row }"><template v-if="row.share">{{ percent(row.share) }}</template></template>
          <template #cell-amount="{ value }"><AmountCell :metric="value" /></template>
        </DataTable>
      </div>
      <AlertBanner v-if="meta.entries_need" tone="info" :title="word('entriesClosed')" :body="said(meta.entries_need, locale)" />
      <TablePager v-if="meta.last_page > 1" :meta="meta" :per-page-options="[meta.per_page]" @page="set({ page: $event })" />
    </GroupRecord>
  </GroupPage>
</template>

<style scoped>
.note { margin: var(--space-2) 0 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-muted); }
.open { font-weight: 500; color: var(--brand-ink); text-decoration-line: underline; }
.open:hover { text-decoration: underline; }
.aside { display: block; font-size: var(--type-0); font-weight: 400; color: var(--text-muted); }
.steps { margin-block-start: var(--space-1); font-size: var(--type-1); font-weight: 400; }
.steps summary { width: fit-content; font-weight: 500; color: var(--text-muted); cursor: pointer; }
.steps ul { display: grid; gap: var(--space-1); margin: var(--space-1) 0 0; padding-inline-start: var(--space-4); line-height: var(--leading-body); color: var(--text-muted); }
@media (min-width: 641px) {
    .framed { overflow: hidden; background: var(--surface); border-radius: var(--radius-lg); }
}
</style>
