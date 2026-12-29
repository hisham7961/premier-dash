<script setup>
/*
 * What one line of a report was added up from: what it comes to and the way there from the companies, less what is taken out and with the
 * entries of the group; then every account, dealing and entry with the rate and the share it was taken at, each with a bar for its size
 * among those in view. The parts come to the line exactly.
 */
import { computed, useId, watch } from 'vue';
import AmountCell from '../../components/consolidation/AmountCell.vue';
import DataTable from '../../components/DataTable.vue';
import FilterBar from '../../components/legal/FilterBar.vue';
import GroupPage from '../../components/consolidation/GroupPage.vue';
import GroupRecord from '../../components/consolidation/GroupRecord.vue';
import LeadArea from '../../components/layout/LeadArea.vue';
import NoteLine from '../../components/ui/NoteLine.vue';
import PartsBand from '../../components/records/PartsBand.vue';
import Sheet from '../../components/layout/Sheet.vue';
import SheetPart from '../../components/layout/SheetPart.vue';
import TablePager from '../../components/TablePager.vue';
import UiField from '../../components/UiField.vue';
import UiSelect from '../../components/UiSelect.vue';
import Waterfall from '../../components/charts/Waterfall.vue';
import { figure, isolateFigures } from '../../components/figureText.js';
import { consolidation as api } from '../../api/endpoints.js';
import { asWritten, inLocale } from '../../lib/bilingual.js';
import { ownDays, said, stretchOf } from '../../lib/consolidation.js';
import { formatDate, formatDateRange, formatFacts, formatNumber } from '../../lib/format.js';
import { decimalSign, decimalsOf, formatDecimal, formatPercent } from '../../lib/money.js';
import { inView } from '../../lib/share.js';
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
/** From the companies to the line. Where they are all there is to it, the figure alone says it. */
const steps = computed(() => (used.value.length < 2 || !isAvailable(meta.value.line.amount) || used.value.some((side) => !isAvailable(meta.value.line[side])) ? null : [
    ...used.value.map((side, n) => { const { value } = meta.value.line[side]; return { key: side, name: t(`consolidation.statement.${side}`), value: value.replace('-', ''), sign: decimalSign(value) < 0 ? -1 : n === 0 ? 0 : 1 }; }),
    { key: 'amount', name: word('amount'), value: meta.value.line.amount.value },
]));
const facts = computed(() => (steps.value === null ? used.value.filter(() => used.value.length > 1) : used.value).map((side) => ({ key: side, label: t(`consolidation.statement.${side}`), metric: meta.value.line[side] })));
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

/** An amount that was in the currency of the group from the start was not turned: its own amount is the one at the end of the row. */
const wasTurned = ({ local, amount }) => Boolean(local) && !(isAvailable(local) && isAvailable(amount) && local.currency === amount.currency && local.value === amount.value);
const rows = computed(() => listed.data.value.data.map((part) => ({
    ...part,
    local: wasTurned(part) ? part.local : null,
    rate: wasTurned(part) || part.basis ? part.rate : null,
    name: part.account ? formatFacts([part.account.code, part.account.name].map(asWritten), locale.value) : said(part.kind, locale.value),
    whose: formatFacts([part.company ? asWritten(part.company.name) : null, part.side.code === 'companies' ? null : said(part.side, locale.value), part.account && part.kind.code !== 'account' ? said(part.kind, locale.value) : null, daysOf(part)], locale.value),
    to: behind(part),
    said: part.steps.length > 1 || part.steps.some((step) => step.of) ? part.steps.map(stepSaid) : [],
})));

const size = computed(() => inView(rows.value, ({ amount }) => (isAvailable(amount) ? amount.value : null)));
const columns = computed(() => [
    { key: 'name', label: word('what'), primary: true },
    ...(rows.value.some(({ local, rate }) => local || rate) ? [
        { key: 'local', label: word('local'), numeric: true },
        { key: 'rate', label: word('rate'), numeric: true, sentence: true },
    ] : []),
    // Where every company is taken whole, the column would say the same on every row.
    ...(rows.value.some(({ share }) => share && Number(share) !== 100) ? [{ key: 'share', label: word('share'), numeric: true }] : []),
    { key: 'amount', label: word('amount'), numeric: true, figure: true, share: (row) => size.value(row), hue: 'violet' },
]);
/**
 * Where the companies are all there is to the line and its parts are few and all on the page, the line in its parts on one band: each as wide
 * as what it holds and in the colour of its company, with how much of the line it is under it. The amounts stand in the list under it.
 */
const HUES = ['azure', 'violet', 'aqua', 'orchid'];
const band = computed(() => {
    const all = rows.value;
    const sum = isAvailable(meta.value.line.amount) ? Number(meta.value.line.amount.value) : 0;
    if (steps.value !== null || !isWhole.value || all.length < 2 || all.length > 6 || !(sum > 0) || !all.every(({ amount }) => isAvailable(amount) && Number(amount.value) > 0)) return [];
    const whose = [...new Set(all.map(({ company }) => company?.id ?? null))];
    if (whose.length > HUES.length) return [];

    return all.map((part) => ({
        key: part.id,
        name: formatFacts([part.account ? asWritten(part.account.code) : said(part.kind, locale.value), part.company ? asWritten(part.company.name) : null], locale.value),
        value: part.amount.value,
        hue: HUES[whose.indexOf(part.company?.id ?? null)],
    }));
});
const ofLine = (value) => formatPercent(String(Math.round((Number(value) / Number(meta.value.line.amount.value)) * 100)), { locale: locale.value, decimals: 0 });
const isAllWhole = computed(() => rows.value.some(({ share }) => share) && rows.value.every(({ share }) => !share || Number(share) === 100));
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
    <GroupRecord :resource="listed">
      <LeadArea :class="{ 'is-drawn': steps }" :label="said(meta.line.section, locale)" :metric="meta.line.amount" :facts="facts" :finding="tn('consolidation.line.parts', meta.line.part_count, { n: formatNumber(meta.line.part_count, { locale }) })">
        <Waterfall v-if="steps" bare :label="title" :steps="steps" :currency="meta.line.amount.currency" :decimals="meta.line.amount.decimals" :height="220" />
        <PartsBand v-else-if="band.length > 0" :label="word('madeOf')" :items="band" :say="ofLine" />
      </LeadArea>

      <FilterBar>
        <UiField :label="word('company')" :for-id="`${field}-company`"><UiSelect :id="`${field}-company`" :model-value="filters.company_id" :options="companies" @update:model-value="set({ company_id: $event, page: null })" /></UiField>
        <UiField :label="word('side')" :for-id="`${field}-side`"><UiSelect :id="`${field}-side`" :model-value="filters.side" :options="sides" @update:model-value="set({ side: $event, page: null })" /></UiField>
      </FilterBar>

      <Sheet :title="word('madeOf')" :notes="isAllWhole ? [word('whole')] : []"><SheetPart flush>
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
      </SheetPart></Sheet>
      <NoteLine v-if="meta.entries_need" :notes="[`${word('entriesClosed')}. ${said(meta.entries_need, locale)}`]" />
      <TablePager v-if="meta.last_page > 1" :meta="meta" :per-page-options="[meta.per_page]" @page="set({ page: $event })" />
    </GroupRecord>
  </GroupPage>
</template>

<style scoped>
/* On a phone the way to the line is a list with every figure whole: the same figures do not stand over it once more. */
@media (max-width: 640px) { .is-drawn :deep(.area__facts) { display: none; } }
.open { color: inherit; font-weight: var(--weight-name); text-decoration: underline; text-decoration-color: var(--edge); text-underline-offset: 4px; }
.open:hover { text-decoration-color: currentcolor; }
.aside { display: block; font-size: var(--type-1); font-weight: var(--weight-text); color: var(--text-3); }
.steps { margin-block-start: var(--space-1); font-size: var(--type-1); font-weight: var(--weight-text); }
.steps summary { inline-size: fit-content; min-block-size: 32px; color: var(--text-2); font-weight: var(--weight-word); cursor: pointer; }
.steps ul { display: grid; gap: var(--space-1); margin: var(--space-1) 0 0; padding-inline-start: var(--space-4); line-height: var(--leading-body); color: var(--text-2); }
</style>
