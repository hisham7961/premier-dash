<script setup>
/*
 * The posted entries behind one part of a line, as Odoo has them: in the currency of the company they
 * are in, and of the days that part is of.
 */
import { computed, watch } from 'vue';
import OpenableName from '../../components/OpenableName.vue';
import DataTable from '../../components/DataTable.vue';
import FactList from '../../components/legal/FactList.vue';
import GroupPage from '../../components/consolidation/GroupPage.vue';
import GroupRecord from '../../components/consolidation/GroupRecord.vue';
import LeadFigure from '../../components/LeadFigure.vue';
import MoneyText from '../../components/MoneyText.vue';
import StateBlock from '../../components/StateBlock.vue';
import TablePager from '../../components/TablePager.vue';
import { figure, isolateFigures } from '../../components/figureText.js';
import { consolidation as api } from '../../api/endpoints.js';
import { asWritten } from '../../lib/bilingual.js';
import { said } from '../../lib/consolidation.js';
import { formatDate, formatDateRange, formatFacts } from '../../lib/format.js';
import { decimalSign, decimalsOf, formatDecimal, formatPercent } from '../../lib/money.js';
import { isAvailable } from '../../lib/metric.js';
import { refusalsOf } from '../../lib/refusals.js';
import { useAddressFilters } from '../../composables/useAddressFilters.js';
import { useGroup } from '../../composables/useGroup.js';
import { useRecordId } from '../../composables/useLegalScope.js';
import { useResource } from '../../composables/useResource.js';
import { useI18n } from '../../i18n/index.js';

const { t, locale } = useI18n();
const { id: group } = useGroup();
const report = useRecordId('report');
const part = useRecordId('part');
const { asked, set } = useAddressFilters(['page']);

const word = (key, params) => t(`consolidation.part.${key}`, params);

const listed = useResource((signal) => api.entries(group.value, report.value, part.value, asked.value, signal));
watch(asked, () => listed.load(), { immediate: true });
const meta = computed(() => listed.data.value.meta);
const of = computed(() => meta.value.part);
/** An amount the report worked out by itself has nothing behind it, which is an answer and no fault. */
const hasNone = computed(() => listed.error.value?.status === 422);

const span = computed(() => (meta.value.from === null
    ? word('upTo', { on: formatDate(meta.value.to, locale.value) })
    : formatDateRange(meta.value.from, meta.value.to, locale.value)));
const amount = (metric) => (isAvailable(metric) ? figure(formatDecimal(metric.value, { decimals: metric.decimals, locale: locale.value }), metric.currency) : null);
const facts = computed(() => [
    { key: 'company', label: word('company'), value: of.value.company?.name },
    { key: 'span', label: word('span'), value: span.value, sentence: true },
    { key: 'rate', label: word('rate'), value: of.value.rate, note: said(of.value.basis, locale.value) },
    { key: 'share', label: word('share'), value: of.value.share ? formatPercent(of.value.share, { locale: locale.value, decimals: decimalsOf(of.value.share, 0) }) : null },
    { key: 'amount', label: word('amount'), value: amount(of.value.amount) ?? t('metric.unavailable') },
]);

const columns = computed(() => [
    { key: 'on', label: word('on'), nowrap: true },
    { key: 'entry', label: word('entry'), primary: true },
    { key: 'partner', label: word('partner') },
    { key: 'debit', label: word('debit'), numeric: true },
    { key: 'credit', label: word('credit'), numeric: true },
]);

const title = computed(() => (listed.data.value && of.value.account ? formatFacts([of.value.account.code, of.value.account.name].map(asWritten), locale.value) : word('title')));
const subtitle = computed(() => (listed.data.value ? formatFacts([said(meta.value.report.kind, locale.value), formatDateRange(meta.value.report.period.from, meta.value.report.period.to, locale.value)], locale.value) : null));
</script>

<template>
  <GroupPage :title="title" :subtitle="subtitle">
    <StateBlock v-if="hasNone" state="empty" :title="word('none')" :body="refusalsOf(listed.error.value, t, locale)[0]" />
    <GroupRecord v-else :resource="listed" :rows="8">
      <LeadFigure :label="word('lead')" :metric="meta.net">
        <template #answer><p v-if="!meta.agrees && isAvailable(of.local)" class="moved">{{ isolateFigures(word('moved', { amount: amount(of.local) })) }}</p></template>
        <FactList :facts="facts" />
      </LeadFigure>

      <div class="framed">
        <DataTable :columns="columns" :rows="listed.data.value.data" :empty-text="word('noEntries')">
          <template #cell-on="{ value }"><span class="figures">{{ formatDate(value, locale) }}</span></template>
          <template #cell-entry="{ row }">
            <OpenableName v-if="row.invoice_id" :to="{ name: 'invoice', params: { id: row.invoice_id } }" class="open"><bdi>{{ row.entry }}</bdi></OpenableName>
            <bdi v-else>{{ row.entry }}</bdi>
            <span v-if="row.label" class="aside"><bdi>{{ row.label }}</bdi></span>
          </template>
          <template v-for="side in ['debit', 'credit']" :key="side" #[`cell-${side}`]="{ value }">
            <MoneyText v-if="decimalSign(value.amount) !== 0" :value="value.amount" :currency="value.currency" :decimals="value.decimals" />
            <!-- Something has to stand here: a cell given nothing at all is filled by the table itself, with the answer as it came. -->
            <span v-else />
          </template>
        </DataTable>
      </div>
      <TablePager v-if="meta.last_page > 1" :meta="meta" :per-page-options="[meta.per_page]" @page="set({ page: $event })" />
    </GroupRecord>
  </GroupPage>
</template>

<style scoped>
.moved { margin: var(--space-2) 0 0; max-width: 34rem; font-size: var(--type-1); line-height: var(--leading-body); color: var(--warning-text); }
.open { font-weight: 500; color: var(--brand-ink); text-decoration: none; }
.open:hover { text-decoration: underline; }
.aside { display: block; font-size: var(--type-0); font-weight: 400; color: var(--text-muted); }
@media (min-width: 641px) {
    .framed { overflow: hidden; background: var(--surface); border-radius: var(--radius-lg); }
}
</style>
