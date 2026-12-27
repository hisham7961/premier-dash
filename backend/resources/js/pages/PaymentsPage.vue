<script setup>
/*
 * Payments — money that actually moved.
 *
 * The one thing this screen must not do is quietly disagree with the bank. Transfers
 * between the business's own accounts are not receipts from anybody and are left out by
 * default, so the note under the filters says so and the switch brings them back. Hiding
 * rows without saying which, or why, is how a list stops being trusted.
 *
 * Every amount is in the currency the payment was made in. There is deliberately no
 * converted column beside it: the mirror holds no converted figure for a payment, and the
 * collections total that is converted lives on the Finance screen, computed by the shared
 * engine. The note under the filters says both of those things rather than leaving a reader
 * to add a mixed column up.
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
import { useI18n } from '../i18n/index.js';
import { formatDate } from '../lib/format.js';
import { moneyDecimals } from '../lib/money.js';

const auth = useAuthStore();
const { t, tn, locale } = useI18n();

const { query, params, setPage, setPerPage, setSort, setFilter } = useListQuery({
    defaults: { sort: 'date', direction: 'desc' },
    onChange: () => load(),
});

const { data, state, load, blocked } = useResource((signal) => {
    const sent = params();
    // The server takes repeated `state[]`; the picker holds one at a time.
    if (sent.state) sent.state = [sent.state];
    return records.payments(sent, signal);
});

const rows = computed(() => data.value?.data ?? []);
const meta = computed(() => data.value?.meta ?? null);

/* The server writes these sentences in both languages; show the reader's own. */
const note = (key) => computed(() => (locale.value === 'ar' ? meta.value?.[`${key}_ar`] : meta.value?.[key]));
const scopeNote = note('scope_note');
const amountsNote = note('amounts_note');

/*
 * Payments Odoo never classified either way. The server withholds them from a list headed
 * "payments" unless transfers are asked for, which is the safe direction — an unclassified
 * payment cannot be added into collections — but a list that simply came back shorter would
 * disagree with the bank statement for a reason nothing on screen explained. The count is a
 * number rather than a finished sentence so it reads correctly in Arabic, where "two" is its
 * own form.
 */
const unclassified = computed(() => meta.value?.unclassified_transfers ?? 0);
const unclassifiedNote = computed(() =>
    unclassified.value === 0
        ? null
        : tn(
              switchedOn(query.include_internal_transfers)
                  ? 'payments.unclassifiedShown'
                  : 'payments.unclassifiedWithheld',
              unclassified.value,
          ),
);

/*
 * Note 6's company label. Money received is the figure the owner checks first and the one that
 * most needs an owner: a payment of the same amount from the same counterparty can land in
 * either of two of his companies, and the row carried nothing that said which.
 *
 * Only while the scope covers more than one company — see `composables/companyChips.js`.
 */
const { showCompanyChips } = useCompanyChips();

const columns = computed(() => [
    { key: 'number', label: t('payments.number'), sortable: true, mono: true },
    ...(showCompanyChips.value ? [{ key: 'company', label: t('recordSource.company') }] : []),
    // Pinned: `DataTable` reads the first non-mono, non-numeric column as the heading of its
    // phone card, and the company would otherwise displace the counterparty there.
    { key: 'partner', label: t('payments.partner'), sortable: true, primary: true },
    { key: 'date', label: t('payments.date'), sortable: true, nowrap: true },
    { key: 'kind', label: t('payments.kind'), align: 'center' },
    { key: 'amount', label: t('payments.amount'), sortable: true, align: 'end', numeric: true },
]);

const typeOptions = computed(() => {
    const options = [];
    if (auth.can('finance.view_receivables')) options.push({ value: 'inbound', label: t('payments.inbound') });
    if (auth.can('finance.view_payables')) options.push({ value: 'outbound', label: t('payments.outbound') });

    // "All" only means something when there is more than one kind to choose between.
    return options.length > 1 ? [{ value: '', label: t('payments.allTypes') }, ...options] : options;
});

const stateOptions = computed(() => [
    { value: '', label: t('payments.settledOnly') },
    ...['draft', 'in_process', 'paid', 'reconciled', 'posted', 'cancel', 'rejected'].map((key) => ({
        value: key,
        label: t(`payments.states.${key}`, {}, key),
    })),
]);

const switchedOn = (value) => value === '1' || value === 1 || value === true;

onMounted(load);
</script>

<template>
    <PageBody>
        <PageHeader :title="t('payments.title')" />

        <UiCard padded>
            <div class="filters">
                <UiInput
                    :model-value="query.search ?? ''"
                    :placeholder="t('app.search')"
                    @update:model-value="setFilter('search', $event)"
                />
                <UiSelect
                    v-if="typeOptions.length > 1"
                    :model-value="query.payment_type ?? ''"
                    :options="typeOptions"
                    @update:model-value="setFilter('payment_type', $event)"
                />
                <UiSelect
                    :model-value="query.state ?? ''"
                    :options="stateOptions"
                    @update:model-value="setFilter('state', $event)"
                />
                <UiSwitch
                    :model-value="switchedOn(query.include_internal_transfers)"
                    :label="t('payments.includeTransfers')"
                    @update:model-value="setFilter('include_internal_transfers', $event ? 1 : null)"
                />
            </div>
            <p v-if="scopeNote" class="t-body-sm note">{{ scopeNote }}</p>
            <p v-if="unclassifiedNote" class="t-body-sm note note--attention">{{ unclassifiedNote }}</p>
            <p v-if="amountsNote" class="t-body-sm note">{{ amountsNote }}</p>
        </UiCard>

        <UiCard :padded="false">
            <DataTable
                :columns="columns"
                :rows="rows"
                :sort="meta?.sort"
                :direction="meta?.direction"
                :loading="state === 'loading' && !rows.length"
                :state="state"
                :empty-text="t('payments.empty')"
                :row-to="(row) => `/payments/${row.id}`"
                @sort="setSort"
                @retry="load"
            >
                <template #cell-company="{ row }">
                    <CompanyChip :company-id="row.company_id" size="sm" :labelled="false" />
                </template>
                <template #cell-partner="{ row }"><bdi>{{ row.partner?.name ?? '—' }}</bdi></template>
                <template #cell-date="{ row }">{{ formatDate(row.date, locale) }}</template>
                <template #cell-kind="{ row }">
                    <StatusChip
                        :tone="row.payment_type === 'inbound' ? 'positive' : 'neutral'"
                        :label="t(row.payment_type === 'inbound' ? 'payments.inbound' : 'payments.outbound')"
                    />
                    <StatusChip
                        v-if="row.is_internal_transfer"
                        tone="warning"
                        :label="t('payments.transfer')"
                        class="chip-after"
                    />
                    <StatusChip
                        v-else-if="row.is_internal_transfer === null"
                        tone="neutral"
                        :label="t('payments.transferUnknown')"
                        class="chip-after"
                    />
                </template>
                <template #cell-amount="{ row }">
                    <MoneyText :value="row.amount" :currency="row.currency" :decimals="moneyDecimals(row.currency_decimals)" />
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
.note {
    color: var(--text-muted);
    margin: var(--space-2) 0 0;
    max-width: 92ch;
}
/* Rows the list is not showing is a different kind of sentence from the ones that merely
   describe the scope, so it is not left at the same muted weight as the rest. */
.note--attention {
    color: var(--warning-text);
}
.chip-after { margin-inline-start: var(--space-2); }
</style>
