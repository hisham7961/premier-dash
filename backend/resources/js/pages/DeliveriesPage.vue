<script setup>
/*
 * Deliveries, receipts and internal transfers.
 *
 * A picking has two dates and they answer different questions: the date it was meant to
 * happen, which is the only one a pending delivery has, and the date it actually did, which
 * is null until then. The page therefore shows both columns and lets the reader say which
 * one the period filter and the sort apply to — and repeats the server's sentence about the
 * choice, because "this month's deliveries" means two different lists depending on it.
 *
 * Lateness is a word and an arrow, not a red row: a printed export has no colour.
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
import { records } from '../api/endpoints.js';
import { useResource } from '../composables/useResource.js';
import { useListQuery } from '../composables/useListQuery.js';
import { useCompanyChips } from '../composables/companyChips.js';
import { useAuthStore } from '../stores/auth.js';
import { useI18n } from '../i18n/index.js';
import { formatDate } from '../lib/format.js';

const auth = useAuthStore();
const { t, tn, locale } = useI18n();

const { query, params, setPage, setPerPage, setSort, setFilter } = useListQuery({
    defaults: { sort: 'scheduled', direction: 'desc' },
    onChange: () => load(),
});

const { data, state, load, blocked } = useResource((signal) => {
    const sent = params();
    // The server takes repeated `state[]`; the picker holds one at a time.
    if (sent.state) sent.state = [sent.state];
    return records.deliveries(sent, signal);
});

const rows = computed(() => data.value?.data ?? []);
const meta = computed(() => data.value?.meta ?? null);

const basisNote = computed(() => (locale.value === 'ar'
    ? meta.value?.date_basis_note_ar
    : meta.value?.date_basis_note));

/*
 * Note 6's company label. A shipment list mixes deliveries out and receipts in, and a
 * warehouse belongs to a company: "where is this going from" has no answer on a row that does
 * not name the company whose stock is moving.
 *
 * Only while the scope covers more than one company — see `composables/companyChips.js`.
 */
const { showCompanyChips } = useCompanyChips();

const columns = computed(() => [
    { key: 'number', label: t('deliveries.number'), sortable: true, mono: true },
    ...(showCompanyChips.value ? [{ key: 'company', label: t('recordSource.company') }] : []),
    // Pinned: without it `DataTable` would make the company the heading of the card it draws
    // on a phone, in place of the counterparty.
    { key: 'partner', label: t('deliveries.partner'), sortable: true, primary: true },
    { key: 'kind', label: t('deliveries.kind'), align: 'center' },
    { key: 'scheduled', label: t('deliveries.scheduled'), sortable: true, nowrap: true },
    { key: 'completed', label: t('deliveries.completed'), sortable: true, nowrap: true },
    { key: 'state', label: t('deliveries.state'), sortable: true, align: 'center' },
]);

/* A kind nobody may read is not offered — the server would refuse it anyway. */
const kindOptions = computed(() => {
    const options = [];
    if (auth.can('sales.view')) options.push({ value: 'outgoing', label: t('deliveries.kinds.outgoing') });
    if (auth.can('purchases.view')) options.push({ value: 'incoming', label: t('deliveries.kinds.incoming') });
    if (auth.can('inventory.view')) options.push({ value: 'internal', label: t('deliveries.kinds.internal') });

    return options.length > 1 ? [{ value: '', label: t('deliveries.allKinds') }, ...options] : options;
});

const stateOptions = computed(() => [
    { value: '', label: t('deliveries.allStates') },
    ...['draft', 'waiting', 'confirmed', 'assigned', 'done', 'cancel'].map((key) => ({
        value: key,
        label: t(`deliveries.states.${key}`, {}, key),
    })),
]);

const basisOptions = computed(() => [
    { value: 'scheduled', label: t('deliveries.bySchedule') },
    { value: 'completed', label: t('deliveries.byCompletion') },
]);

const STATE_TONES = {
    done: 'positive',
    assigned: 'info',
    confirmed: 'info',
    waiting: 'warning',
    draft: 'neutral',
    cancel: 'neutral',
};

const switchedOn = (value) => value === '1' || value === 1 || value === true;

onMounted(load);
</script>

<template>
    <PageBody>
        <PageHeader :title="t('deliveries.title')" />

        <UiCard padded>
            <div class="filters">
                <UiInput
                    :model-value="query.search ?? ''"
                    :placeholder="t('app.search')"
                    @update:model-value="setFilter('search', $event)"
                />
                <UiSelect
                    v-if="kindOptions.length > 1"
                    :model-value="query.kind ?? ''"
                    :options="kindOptions"
                    @update:model-value="setFilter('kind', $event)"
                />
                <UiSelect
                    :model-value="query.state ?? ''"
                    :options="stateOptions"
                    @update:model-value="setFilter('state', $event)"
                />
                <UiSelect
                    :model-value="query.date_basis ?? 'scheduled'"
                    :options="basisOptions"
                    :aria-label="t('orders.date')"
                    @update:model-value="setFilter('date_basis', $event)"
                />
                <UiSwitch
                    :model-value="switchedOn(query.late)"
                    :label="t('deliveries.lateOnly')"
                    @update:model-value="setFilter('late', $event ? 1 : null)"
                />
            </div>
            <p v-if="basisNote" class="t-body-sm note">{{ basisNote }}</p>
        </UiCard>

        <UiCard :padded="false">
            <DataTable
                :columns="columns"
                :rows="rows"
                :sort="meta?.sort"
                :direction="meta?.direction"
                :loading="state === 'loading' && !rows.length"
                :state="state"
                :empty-text="t('deliveries.empty')"
                :row-to="(row) => `/deliveries/${row.id}`"
                @sort="setSort"
                @retry="load"
            >
                <template #cell-company="{ row }">
                    <CompanyChip :company-id="row.company_id" size="sm" :labelled="false" />
                </template>
                <template #cell-partner="{ row }"><bdi>{{ row.partner?.name ?? '—' }}</bdi></template>
                <template #cell-kind="{ row }">
                    <StatusChip tone="neutral" :label="t(`deliveries.kinds.${row.kind}`, {}, row.kind ?? '—')" />
                </template>
                <template #cell-scheduled="{ row }">
                    <span>{{ formatDate(row.scheduled_at, locale) }}</span>
                    <StatusChip
                        v-if="row.is_late"
                        tone="danger"
                        :label="tn('deliveries.daysLate', row.days_late ?? 0)"
                        class="chip-after"
                    />
                </template>
                <template #cell-completed="{ row }">{{ formatDate(row.completed_at, locale) }}</template>
                <template #cell-state="{ row }">
                    <StatusChip
                        :tone="STATE_TONES[row.state] ?? 'neutral'"
                        :label="t(`deliveries.states.${row.state}`, {}, row.state ?? '—')"
                    />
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
@media (min-width: 1100px) {
    .filters { grid-template-columns: 2fr 1fr 1fr 1fr auto; }
}
.note {
    color: var(--text-muted);
    margin: var(--space-2) 0 0;
}
.chip-after { margin-inline-start: var(--space-2); }
</style>
