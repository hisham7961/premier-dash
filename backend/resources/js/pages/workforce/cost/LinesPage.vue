<script setup>
/* The lines of the one ledger for this office and one month, narrowed as the address says, and the bill of a call nobody had priced. */
import { computed } from 'vue';
import CostTabs from '../../../components/workforce/cost/CostTabs.vue';
import DataTable from '../../../components/DataTable.vue';
import LegalDialog from '../../../components/legal/LegalDialog.vue';
import MonthPicker from '../../../components/workforce/cost/MonthPicker.vue';
import MoneyText from '../../../components/MoneyText.vue';
import OpenableName from '../../../components/OpenableName.vue';
import StatusChip from '../../../components/StatusChip.vue';
import TablePager from '../../../components/TablePager.vue';
import UiButton from '../../../components/UiButton.vue';
import UiField from '../../../components/UiField.vue';
import UiSelect from '../../../components/UiSelect.vue';
import WorkforcePage from '../../../components/workforce/WorkforcePage.vue';
import WorkforceRegion from '../../../components/workforce/WorkforceRegion.vue';
import { WAYS, calledIn, digitsFor, pageOfEmployee, pageOfOrder, written } from '../../../lib/workforce/cost.js';
import { formatDate, formatDateTime, formatNumber } from '../../../lib/format.js';
import { inLocale } from '../../../lib/bilingual.js';
import { isolateFigures } from '../../../components/figureText.js';
import { useDialog } from '../../../composables/useDialog.js';
import { useI18n } from '../../../i18n/index.js';
import { useWorkforceApi } from '../../../composables/useWorkforceView.js';
import { useComing } from '../../../composables/useComing.js';
import { useWorkforceList } from '../../../composables/useWorkforceList.js';

const { t, tn, locale } = useI18n();
const api = useWorkforceApi();
const say = (key, words) => t(`workforce.cost.lines.${key}`, words);

/** The department, the kind of work and the others stand under a name of the page: the first two are words of the frame. */
const NARROWS = WAYS.map((what) => `of_${what}`);
const list = useWorkforceList((ask, params) => ask('/costs/entries', Object.fromEntries(Object.entries(params).map(([name, value]) => [name.replace(/^of_/, ''), value]))), ['month', 'state', ...NARROWS]);
const isComing = useComing(list.resource);
const mayBill = computed(() => list.meta.value?.may.includes('bill') ?? false);
const mayBillLess = computed(() => list.meta.value?.may.includes('bill_less') ?? false);

const narrowed = computed(() => (list.meta.value?.narrowed ?? []).map(({ what, of, ...names }) => say('only', { what: t(`workforce.cost.ways.${what}`), name: calledIn({ of, ...names }, what, t, locale.value) })));
const states = computed(() => [{ value: '', label: say('anyState') }, ...['charged', 'estimated', 'held'].map((value) => ({ value, label: t(`workforce.cost.lines.states.${value}`) }))]);
const tones = { charged: 'positive', estimated: 'warning', held: 'info' };

const digits = computed(() => digitsFor(list.rows.value.map(({ amount }) => amount)));
const columns = computed(() => ['at', 'what', 'who', 'paidTo', 'took', 'state', 'amount', 'act'].map((key) => ({
    key, label: { state: say('state'), amount: `${say('amount')} (USD)`, act: '' }[key] ?? say(key), nowrap: key === 'at', numeric: key === 'amount', align: key === 'amount' ? 'end' : 'start',
    ...(key === 'act' ? { nothing: (row) => !mayBill.value || !row.takes_a_bill } : {}),
})));
const nameOf = (it, what) => (it === null ? null : calledIn({ of: it.id, name: it.name, name_ar: it.name_ar }, what, t, locale.value));
const count = (value) => formatNumber(value, { locale: locale.value });
const took = (row) => [tn('workforce.cost.lines.calls', row.calls, { n: count(row.calls) }), row.tokens === null ? say('tokensUnknown') : tn('workforce.cost.lines.tokens', row.tokens, { n: count(row.tokens) })];
const proof = (row) => [
    row.state === 'charged' && Number(row.expected) !== Number(row.amount) ? say('expected', { amount: written(row.expected, 'USD', locale.value, digits.value) }) : null,
    row.billed_at ? say('billedAt', { day: formatDate(row.billed_at, locale.value) }) : null,
    row.receipt ? say('receipt', { receipt: `\u2066${row.receipt}\u2069` }) : null,
].filter(Boolean);

const dialog = useDialog(() => list.resource.load());
const bill = (row) => dialog.ask({
    title: say('billTitle'), body: [say(row.billed_at ? 'mendBody' : 'billBody'), mayBillLess.value ? null : say('less')].filter(Boolean).join(' '), action: say('billAct'), said: say('billed'),
    fields: [{ key: 'amount', type: 'number', label: say('billAmount'), required: true }, { key: 'receipt', type: 'text', label: say('billReceipt'), required: true }],
    send: (body) => api.put(`/costs/entries/${row.id}/bill`, body),
});
</script>

<template>
  <WorkforcePage :title="t('workforce.cost.pages.lines')" :subtitle="say('subtitle')">
    <CostTabs />
    <div class="narrow">
      <MonthPicker v-if="list.meta.value || isComing" :period="list.meta.value?.period ?? null" @choose="(month) => list.set({ month })" />
      <UiField class="narrow__state" :label="say('state')" for-id="line-state">
        <UiSelect id="line-state" :model-value="list.filters.value.state" :options="states" @update:model-value="(state) => list.set({ state })" />
      </UiField>
    </div>
    <p v-if="narrowed.length > 0" class="only">
      <span v-for="line in narrowed" :key="line">{{ line }}</span>
      <UiButton size="sm" @click="list.set(Object.fromEntries(NARROWS.map((name) => [name, ''])))">{{ say('all') }}</UiButton>
    </p>

    <WorkforceRegion :title="t('workforce.cost.pages.lines')" quiet :resource="list.resource" :is-empty="(answer) => answer.data.length === 0" :empty="say('none')" :rows="8" framed>
      <DataTable :columns="columns" :rows="list.rows.value">
        <template #cell-at="{ row }">{{ formatDateTime(row.at, locale) }}</template>
        <template #cell-what="{ row }"><div class="cell">
          <OpenableName :to="row.order && pageOfOrder(row.order.id)"><bdi>{{ nameOf(row.order, 'order') ?? t('workforce.cost.none.order') }}</bdi></OpenableName>
          <small v-for="line in [nameOf(row.skill, 'skill'), nameOf(row.source, 'source')].filter(Boolean)" :key="line" class="less">{{ line }}</small>
        </div></template>
        <template #cell-who="{ row }"><OpenableName :to="row.deployment && pageOfEmployee(row.deployment.id)"><bdi>{{ nameOf(row.deployment, 'deployment') ?? t('workforce.cost.none.deployment') }}</bdi></OpenableName></template>
        <template #cell-paidTo="{ row }"><div class="cell">
          <bdi>{{ nameOf(row.provider, 'provider') ?? t('workforce.cost.none.provider') }}</bdi>
          <small v-if="row.model" class="less"><bdi>{{ nameOf(row.model, 'model') }}</bdi></small>
        </div></template>
        <template #cell-took="{ row }"><div class="cell"><span class="nowrap">{{ took(row)[0] }}</span><small class="less">{{ took(row)[1] }}</small></div></template>
        <template #cell-state="{ row }"><div class="cell">
          <StatusChip :tone="tones[row.state] ?? 'neutral'" :label="say(`states.${row.state}`)" />
          <small v-for="line in proof(row)" :key="line" class="less">{{ isolateFigures(line) }}</small>
        </div></template>
        <template #cell-amount="{ row }"><MoneyText :value="row.amount" currency="USD" :decimals="digits" :show-currency="false" /></template>
        <template #cell-act="{ row }"><UiButton v-if="mayBill && row.takes_a_bill" size="sm" @click="bill(row)">{{ say(row.billed_at ? 'mend' : 'bill') }}</UiButton><span v-else /></template>
      </DataTable>
      <TablePager :meta="list.meta.value" @page="(page) => list.set({ page })" @per-page="(size) => list.set({ per_page: size })" />
    </WorkforceRegion>
    <LegalDialog :dialog="dialog" />
  </WorkforcePage>
</template>

<style scoped>
.narrow { display: flex; flex-wrap: wrap; gap: var(--space-3) var(--space-4); }
.narrow__state { width: 100%; max-width: 240px; }
.only { display: flex; flex-wrap: wrap; align-items: center; gap: var(--space-2) var(--space-3); margin: 0; font-size: var(--type-1); line-height: var(--leading-body); }
.less { display: block; font-size: var(--type-0); line-height: var(--leading-body); color: var(--text-muted); overflow-wrap: anywhere; }
.nowrap { white-space: nowrap; }
/* On a phone what stands under one another in a cell stays so, beside the name of its column. */
@media (max-width: 640px) { .cell { min-width: 0; text-align: end; } }
</style>
