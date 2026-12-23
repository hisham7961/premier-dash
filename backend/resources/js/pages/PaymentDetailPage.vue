<script setup>
/*
 * One payment, and what it settled.
 *
 * The allocation list is walked out of Odoo's reconciliation records, so it has three
 * possible answers and they are not interchangeable: it settled these invoices, it settled
 * nothing because it is sitting on account, or the records needed to tell cannot be read.
 * The third is said in words rather than rendered as an empty table, because an empty table
 * is read as the second.
 */
import { computed, onMounted } from 'vue';
import { useRoute } from 'vue-router';
import PageBody from '../components/PageBody.vue';
import PageHeader from '../components/PageHeader.vue';
import UiCard from '../components/UiCard.vue';
import StatusChip from '../components/StatusChip.vue';
import MoneyText from '../components/MoneyText.vue';
import StateBlock from '../components/StateBlock.vue';
import DataTable from '../components/DataTable.vue';
import AlertBanner from '../components/AlertBanner.vue';
import { moneyDecimals } from '../lib/money.js';
import { records } from '../api/endpoints.js';
import { useResource } from '../composables/useResource.js';
import { useI18n } from '../i18n/index.js';
import { formatDate, formatList } from '../lib/format.js';

const route = useRoute();
const { t, locale } = useI18n();

const { data, state, error, load, blocked } = useResource(() => records.payment(route.params.id));
const payment = computed(() => data.value?.data ?? null);

/*
 * How many decimals this document's currency has, as the server states it. Every money figure
 * on this page used to pass a hard-coded three, which is right for the dinar and wrong for a
 * dirham, a euro or a dollar document — the amount printed a fils the currency has not got,
 * with nothing on screen saying the place was invented.
 */
const places = computed(() => moneyDecimals(payment.value?.currency_decimals));

// The company-currency figure beside it is in a DIFFERENT currency, so it has its own answer:
// a dinar-booked company reading a dirham document needs both on one screen.
const companyPlaces = computed(() => moneyDecimals(payment.value?.company_currency_decimals));

// V3 §21–§25's source company and source connection, as a quiet line in the facts block.
// The rationale, and why the two names are compared on the server, is on OrderDetailPage.
const sourceFacts = computed(() => {
    const source = payment.value?.source;
    if (!source) return [];

    const names = (source.companies ?? []).map((company) => company.name);
    const rows = names.length
        ? [{
            key: 'company',
            label: t(names.length > 1 ? 'recordSource.companies' : 'recordSource.company'),
            value: formatList(names, locale.value),
        }]
        : [];

    if (source.connection && !source.connection_matches_company) {
        rows.push({ key: 'connection', label: t('recordSource.connection'), value: source.connection.name });
    }

    return rows;
});
const settles = computed(() => payment.value?.settles ?? []);
const unreadable = computed(() => payment.value?.settles_state === 'unavailable');

const reason = computed(() => (locale.value === 'ar'
    ? payment.value?.settles_reason_ar
    : payment.value?.settles_reason));

const columns = computed(() => [
    { key: 'number', label: t('payments.settledInvoice'), mono: true, primary: true },
    { key: 'invoice_date', label: t('invoices.date'), nowrap: true },
    { key: 'due_date', label: t('invoices.dueDate'), nowrap: true },
    { key: 'allocated_company', label: t('payments.allocated'), align: 'end', numeric: true },
]);

onMounted(load);
</script>

<template>
    <PageBody>
        <StateBlock v-if="blocked" :state="error?.status === 404 ? 'missing' : state" page @retry="load" />
        <StateBlock v-else-if="!payment" state="loading" page :rows="4" />

        <template v-else>
            <PageHeader :title="payment.number" :subtitle="payment.partner?.name">
                <template #actions>
                    <StatusChip
                        :tone="payment.payment_type === 'inbound' ? 'positive' : 'neutral'"
                        :label="t(payment.payment_type === 'inbound' ? 'payments.inbound' : 'payments.outbound')"
                    />
                    <StatusChip
                        v-if="payment.is_internal_transfer"
                        tone="warning"
                        :label="t('payments.transfer')"
                    />
                    <StatusChip
                        v-else-if="payment.is_internal_transfer === null"
                        tone="neutral"
                        :label="t('payments.transferUnknown')"
                    />
                    <StatusChip
                        :tone="payment.is_settled ? 'positive' : 'warning'"
                        :label="t(`payments.states.${payment.state}`, {}, payment.state ?? '—')"
                    />
                </template>
            </PageHeader>

            <AlertBanner
                v-if="payment.is_internal_transfer"
                tone="warning"
                icon="!"
                :title="t('payments.transfer')"
                :body="t('payments.transferNote')"
            />
            <!-- Three states, not two. A payment Odoo never classified is kept out of
                 collections, and the reader of this page is the one person who needs to know
                 that the omission is a missing answer rather than a measured "no". -->
            <AlertBanner
                v-else-if="payment.is_internal_transfer === null"
                tone="info"
                icon="?"
                :title="t('payments.transferUnknown')"
                :body="t('payments.transferUnknownNote')"
            />

            <UiCard>
                <dl class="facts">
                    <div v-for="fact in sourceFacts" :key="fact.key"><dt>{{ fact.label }}</dt><dd><bdi>{{ fact.value }}</bdi></dd></div>
                    <div><dt>{{ t('payments.date') }}</dt><dd>{{ formatDate(payment.date, locale) }}</dd></div>
                    <div>
                        <dt>{{ t('payments.amount') }}</dt>
                        <dd class="facts__strong">
                            <MoneyText :value="payment.amount" :currency="payment.currency" :decimals="places" />
                        </dd>
                    </div>
                    <div><dt>{{ t('payments.journal') }}</dt><dd>{{ payment.journal_type ? t(`payments.journals.${payment.journal_type}`, {}, payment.journal_type) : '—' }}</dd></div>
                    <div>
                        <dt>{{ t('payments.reconciled') }}</dt>
                        <dd>{{ payment.is_reconciled ? t('app.yes') : t('app.no') }}</dd>
                    </div>
                    <div v-if="payment.memo"><dt>{{ t('payments.memo') }}</dt><dd><bdi>{{ payment.memo }}</bdi></dd></div>
                </dl>
            </UiCard>

            <UiCard :title="t('payments.settles')" :padded="false">
                <StateBlock
                    v-if="unreadable"
                    state="unavailable"
                    :title="t('payments.settlesUnknown')"
                    :body="reason"
                    :retryable="false"
                />
                <DataTable
                    v-else-if="settles.length"
                    :columns="columns"
                    :rows="settles"
                    :empty-text="t('table.noResults')"
                    :row-to="(row) => (row.invoice_id ? `/invoices/${row.invoice_id}` : null)"
                >
                    <template #cell-number="{ row }">
                        <span>{{ row.number ?? '—' }}</span>
                        <StatusChip
                            v-if="row.state === 'ledger_only'"
                            tone="neutral"
                            :label="t('payments.ledgerOnly')"
                            class="chip-after"
                        />
                    </template>
                    <template #cell-invoice_date="{ row }">{{ formatDate(row.invoice_date, locale) }}</template>
                    <template #cell-due_date="{ row }">{{ formatDate(row.due_date, locale) }}</template>
                    <template #cell-allocated_company="{ row }">
                        <MoneyText :value="row.allocated_company" :currency="row.company_currency" :decimals="moneyDecimals(row.company_currency_decimals, companyPlaces)" />
                    </template>
                </DataTable>
                <StateBlock
                    v-else
                    state="empty"
                    :title="t('payments.onAccount')"
                    :body="t('payments.onAccountNote')"
                    :retryable="false"
                />
            </UiCard>
        </template>
    </PageBody>
</template>

<style scoped>
.facts {
    display: grid;
    gap: 14px;
    grid-template-columns: repeat(auto-fit, minmax(160px, 1fr));
    margin: 0;
}
.facts dt {
    font-size: 12.5px;
    font-weight: 600;
    color: var(--text-muted);
    margin-bottom: 3px;
}
.facts dd { margin: 0; font-size: 15px; }
.facts__strong { font-weight: 700; }
.chip-after { margin-inline-start: 6px; }
</style>
