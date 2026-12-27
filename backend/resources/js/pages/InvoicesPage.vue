<script setup>
/*
 * Invoices.
 *
 * Two currencies are in play and the table names both. The document total is what the
 * invoice itself shows; the signed total is Odoo's own conversion into the company's
 * currency and carries the sign that makes credit notes subtract. They are never put in
 * one column — an OMR invoice of 4,748 has a signed total of 45,310 AED, and a reader
 * totalling a mixed column would be adding two different currencies.
 */
import { computed, onMounted } from 'vue';
import PageBody from '../components/PageBody.vue';
import PageHeader from '../components/PageHeader.vue';
import UiCard from '../components/UiCard.vue';
import UiInput from '../components/UiInput.vue';
import UiSelect from '../components/UiSelect.vue';
import UiSwitch from '../components/UiSwitch.vue';
import DataTable from '../components/DataTable.vue';
import TablePager from '../components/TablePager.vue';
import StatusChip from '../components/StatusChip.vue';
import CompanyChip from '../components/CompanyChip.vue';
import MoneyText from '../components/MoneyText.vue';
import { records } from '../api/endpoints.js';
import { useResource } from '../composables/useResource.js';
import { useListQuery } from '../composables/useListQuery.js';
import { useCompanyChips } from '../composables/companyChips.js';
import { useAuthStore } from '../stores/auth.js';
import { useTerminologyStore } from '../stores/terminology.js';
import { useI18n } from '../i18n/index.js';
import { formatDate } from '../lib/format.js';
import { documentAmount, moneyDecimals } from '../lib/money.js';

const auth = useAuthStore();
const { t, tn, locale } = useI18n();

/*
 * What this business calls the person it invoices — V3 §15. The same word the orders list
 * heads its own column with: a retail install reads Shopper on both, a SaaS install Subscriber
 * on both, and an unclassified one Customer on both. Renaming one list and not the other is
 * the half-translated screen §15 is not worth having.
 */
const terminology = useTerminologyStore();
terminology.load();

const { query, params, setPage, setPerPage, setSort, setFilter } = useListQuery({
    defaults: { sort: 'date', direction: 'desc' },
    onChange: () => load(),
});

const { data, state, load, blocked } = useResource((signal) => {
    const sent = params();
    if (sent.payment_state) sent.payment_state = [sent.payment_state];
    return records.invoices(sent, signal);
});

const rows = computed(() => data.value?.data ?? []);
const meta = computed(() => data.value?.meta ?? null);

/*
 * Note 6's company label, on a list that genuinely spans companies: an invoice number is
 * unique inside one Odoo account and nothing more, so two of the owner's companies can both
 * hold a document numbered INV/2026/0041 and the reader cannot tell the rows apart.
 *
 * The column is the second one, beside the number it qualifies, rather than at the far end
 * past the money — the reader's eye is on the identifier when it asks whose row this is. It
 * appears only when the scope covers more than one company; `composables/companyChips.js`
 * holds that rule for every list in the client.
 */
const { showCompanyChips } = useCompanyChips();

const columns = computed(() => [
    { key: 'number', label: t('invoices.number'), sortable: true, mono: true },
    ...(showCompanyChips.value ? [{ key: 'company', label: t('recordSource.company') }] : []),
    // Pinned, because the column above is neither mono nor numeric and `DataTable` otherwise
    // takes the first such column as the heading of the card it draws on a phone: the company
    // would become the card's title and the customer a line in its body.
    { key: 'customer', label: terminology.term('customer', t('invoices.customer')), sortable: true, primary: true },
    { key: 'date', label: t('invoices.date'), sortable: true, nowrap: true },
    { key: 'due_date', label: t('invoices.dueDate'), sortable: true, nowrap: true },
    { key: 'payment_state', label: t('invoices.paymentState'), align: 'center' },
    { key: 'amount', label: t('invoices.total'), sortable: true, align: 'end', numeric: true },
    { key: 'outstanding', label: t('invoices.outstanding'), sortable: true, align: 'end', numeric: true },
]);

const directionOptions = computed(() => {
    const options = [
        { value: '', label: t('app.all') },
        { value: 'customer', label: terminology.term('customer', t('invoices.customer')) },
    ];
    if (auth.can('finance.view_payables')) options.push({ value: 'vendor', label: t('invoices.vendor') });
    return options;
});

const paymentOptions = computed(() => [
    { value: '', label: t('app.all') },
    ...['not_paid', 'partial', 'in_payment', 'paid', 'reversed', 'blocked'].map((key) => ({
        value: key,
        label: t(`invoices.paymentStates.${key}`),
    })),
]);

const PAYMENT_TONES = {
    paid: 'positive',
    partial: 'warning',
    in_payment: 'info',
    not_paid: 'danger',
    blocked: 'danger',
    reversed: 'neutral',
    invoicing_legacy: 'neutral',
};

onMounted(load);
</script>

<template>
    <PageBody>
        <PageHeader :title="t('invoices.title')" />

        <UiCard padded>
            <div class="filters">
                <UiInput
                    :model-value="query.search ?? ''"
                    :placeholder="t('app.search')"
                    @update:model-value="setFilter('search', $event)"
                />
                <UiSelect
                    :model-value="query.direction_type ?? ''"
                    :options="directionOptions"
                    @update:model-value="setFilter('direction_type', $event)"
                />
                <UiSelect
                    :model-value="query.payment_state ?? ''"
                    :options="paymentOptions"
                    @update:model-value="setFilter('payment_state', $event)"
                />
                <UiSwitch
                    :model-value="query.overdue === '1' || query.overdue === 1 || query.overdue === true"
                    :label="t('invoices.overdueOnly')"
                    @update:model-value="setFilter('overdue', $event ? 1 : null)"
                />
            </div>
        </UiCard>

        <UiCard :padded="false">
            <DataTable
                :columns="columns"
                :rows="rows"
                :sort="meta?.sort"
                :direction="meta?.direction"
                :loading="state === 'loading' && !rows.length"
                :state="state"
                :empty-text="t('invoices.empty')"
                :row-to="(row) => `/invoices/${row.id}`"
                @sort="setSort"
                @retry="load"
            >
                <template #cell-company="{ row }">
                    <CompanyChip :company-id="row.company_id" size="sm" :labelled="false" />
                </template>
                <template #cell-customer="{ row }"><bdi>{{ row.customer?.name ?? '—' }}</bdi></template>
                <template #cell-date="{ row }">{{ formatDate(row.invoice_date, locale) }}</template>
                <template #cell-due_date="{ row }">
                    <span>{{ formatDate(row.due_date, locale) }}</span>
                    <!-- A credit note is never overdue, whatever its residual says — the same
                         rule the handset's register already keeps. This is money the business
                         owes, and the owner reads this list to chase late payers. The server
                         answers `days_overdue: null` for one now, and the chip says which kind
                         of document it is instead. -->
                    <StatusChip
                        v-if="row.is_credit_note"
                        tone="info"
                        :label="t('invoices.creditNote')"
                        class="overdue"
                    />
                    <StatusChip
                        v-else-if="row.days_overdue"
                        tone="danger"
                        :label="tn('invoices.daysOverdue', row.days_overdue)"
                        class="overdue"
                    />
                </template>
                <template #cell-payment_state="{ row }">
                    <StatusChip
                        :tone="PAYMENT_TONES[row.payment_state] ?? 'neutral'"
                        :label="t(`invoices.paymentStates.${row.payment_state}`, {}, row.payment_state ?? '—')"
                    />
                </template>
                <template #cell-amount="{ row }">
                    <MoneyText :value="documentAmount(row.amount_total, row.is_credit_note)" :currency="row.currency" :decimals="moneyDecimals(row.currency_decimals)" />
                </template>
                <template #cell-outstanding="{ row }">
                    <MoneyText :value="documentAmount(row.amount_outstanding, row.is_credit_note)" :currency="row.currency" :decimals="moneyDecimals(row.currency_decimals)" :show-currency="false" />
                </template>
            </DataTable>

            <template #footer>
                <TablePager :meta="meta" @page="setPage" @per-page="setPerPage" />
            </template>
        </UiCard>
    </PageBody>
</template>

<style scoped>
.filters {
    display: grid;
    gap: var(--space-2);
    grid-template-columns: 1fr;
    align-items: center;
}
@media (min-width: 900px) {
    .filters { grid-template-columns: 2fr 1fr 1fr auto; }
}
.overdue { margin-inline-start: var(--space-2); }
</style>
