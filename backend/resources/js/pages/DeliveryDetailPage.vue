<script setup>
/*
 * One picking, and what was on it.
 *
 * The two quantity columns are the point of the page. `quantity_demanded` is what the
 * document asked for and `quantity_done` is what actually moved; they differ on a partial
 * delivery, and a page showing only one of them hides the shortfall that someone has to
 * chase. Where they differ the row says so in words.
 */
import { computed, onMounted } from 'vue';
import { useRoute } from 'vue-router';
import PageBody from '../components/PageBody.vue';
import PageHeader from '../components/PageHeader.vue';
import UiCard from '../components/UiCard.vue';
import StatusChip from '../components/StatusChip.vue';
import CompanyChip from '../components/CompanyChip.vue';
import StateBlock from '../components/StateBlock.vue';
import DataTable from '../components/DataTable.vue';
import AlertBanner from '../components/AlertBanner.vue';
import { records } from '../api/endpoints.js';
import { useResource } from '../composables/useResource.js';
import { useCompanyChips } from '../composables/companyChips.js';
import { useTerminologyStore } from '../stores/terminology.js';
import { useOpenable } from '../composables/useOpenable.js';
import { useI18n } from '../i18n/index.js';
import { formatDateTime, formatList, formatNumber } from '../lib/format.js';

const route = useRoute();
const { t, tn, locale } = useI18n();

/*
 * What this business calls what a line moves — V3 §15. A services company sells Services, and
 * reads that word on its products list, its order lines and here alike.
 */
const terminology = useTerminologyStore();
terminology.load();

const { data, state, error, load, blocked } = useResource(() => records.delivery(route.params.id));
const shipment = computed(() => data.value?.data ?? null);
const lines = computed(() => shipment.value?.lines ?? []);
/*
 * Note 6's company label, in the header rather than only in the facts block below it.
 *
 * The facts block below already names the company in words, and it stays: it is the record's
 * own statement of where the document is filed, and it names the Odoo account beside it. This
 * is the other half of the owner's request — the mark he can recognise at a glance, in the
 * colour he chose himself — and a header is where a glance lands.
 *
 * Empty unless the reader's scope covers more than one company, so a reader reading one
 * company's records is not told the same thing on every page: `composables/companyChips.js`.
 */
const { showCompanyChips } = useCompanyChips();
const headerCompanies = computed(() => (showCompanyChips.value ? shipment.value?.source?.companies ?? [] : []));

/*
 * V3 §22's "source company" and "source connection", read off the one `source` block the server
 * builds for every record detail. Where the account and the only company read as the same words
 * the server says so with `connection_matches_company` and the line is dropped: a document does
 * not state its own filing twice. The comparison is the server's because it is the only side
 * holding both names.
 */
const sourceFacts = computed(() => {
    const source = shipment.value?.source;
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


const STATE_TONES = {
    done: 'positive',
    assigned: 'info',
    confirmed: 'info',
    waiting: 'warning',
    draft: 'neutral',
    cancel: 'neutral',
};

const opens = useOpenable();
const orderTo = computed(() => {
    const order = shipment.value?.order;
    if (!order) return null;
    return opens(order.kind === 'purchase' ? `/purchase-orders/${order.id}` : `/orders/${order.id}`);
});

const columns = computed(() => [
    { key: 'product', label: terminology.term('product', t('orders.product')) },
    { key: 'quantity_demanded', label: t('deliveries.demanded'), align: 'end', numeric: true },
    { key: 'quantity_done', label: t('deliveries.moved'), align: 'end', numeric: true },
]);

/** Nothing is said to have moved before it has, nor where Odoo does not say how much did. */
const moved = (row) => row.quantity_done !== null && row.quantity_done !== undefined;

/*
 * Both directions are worth a word. A short delivery is something to chase; an over-delivery
 * is a receipt of more than was ordered, which is equally something a reader should notice
 * rather than have to compare two columns to find.
 */
const short = (row) => moved(row) && Number(row.quantity_done) < Number(row.quantity_demanded);
const over = (row) => moved(row) && Number(row.quantity_done) > Number(row.quantity_demanded);

onMounted(load);
</script>

<template>
    <PageBody>
        <StateBlock v-if="blocked" :state="error?.status === 404 ? 'missing' : state" page @retry="load" />
        <StateBlock v-else-if="!shipment" state="loading" page :rows="4" />

        <template v-else>
            <PageHeader :title="shipment.number" :subtitle="shipment.partner?.name">
                <template #actions>
                    <CompanyChip
                        v-for="company in headerCompanies"
                        :key="company.id"
                        :company="company"
                    />
                    <StatusChip tone="neutral" :label="t(`deliveries.kinds.${shipment.kind}`, {}, shipment.kind ?? '—')" />
                    <StatusChip
                        :tone="STATE_TONES[shipment.state] ?? 'neutral'"
                        :label="t(`deliveries.states.${shipment.state}`, {}, shipment.state ?? '—')"
                    />
                </template>
            </PageHeader>

            <AlertBanner
                v-if="shipment.is_late"
                tone="warning"
                :title="tn('deliveries.daysLate', shipment.days_late ?? 0)"
                :body="t('deliveries.lateNote')"
            />

            <UiCard>
                <dl class="facts">
                    <div v-for="fact in sourceFacts" :key="fact.key"><dt>{{ fact.label }}</dt><dd><bdi>{{ fact.value }}</bdi></dd></div>
                    <div>
                        <dt>{{ t('deliveries.scheduled') }}</dt>
                        <dd>{{ formatDateTime(shipment.scheduled_at, locale) }}</dd>
                    </div>
                    <div>
                        <dt>{{ t('deliveries.completed') }}</dt>
                        <dd>{{ shipment.completed_at ? formatDateTime(shipment.completed_at, locale) : t('deliveries.notYet') }}</dd>
                    </div>
                    <div v-if="shipment.source_document">
                        <dt>{{ t('deliveries.source') }}</dt>
                        <dd><bdi>{{ shipment.source_document }}</bdi></dd>
                    </div>
                    <div v-if="shipment.order">
                        <dt>{{ t(shipment.order.kind === 'purchase' ? 'deliveries.purchaseOrder' : 'deliveries.salesOrder') }}</dt>
                        <dd>
                            <RouterLink v-if="orderTo" :to="orderTo" class="facts__link">{{ shipment.order.number }}</RouterLink>
                            <span v-else>{{ shipment.order.number }}</span>
                        </dd>
                    </div>
                </dl>
            </UiCard>

            <UiCard :title="t('deliveries.lines')" :padded="false">
                <DataTable v-if="lines.length" :columns="columns" :rows="lines" :empty-text="t('table.noResults')">
                    <template #cell-product="{ row }">
                        <bdi>{{ row.product ?? '—' }}</bdi>
                        <span v-if="row.sku" class="t-body-sm sku">{{ row.sku }}</span>
                        <StatusChip
                            v-if="row.is_return"
                            tone="warning"
                            :label="t('deliveries.return')"
                            class="chip-after"
                        />
                    </template>
                    <template #cell-quantity_demanded="{ row }">
                        {{ formatNumber(row.quantity_demanded, { locale, decimals: 2 }) }}
                    </template>
                    <template #cell-quantity_done="{ row }">
                        <span v-if="moved(row)">{{ formatNumber(row.quantity_done, { locale, decimals: 2 }) }}</span>
                        <span v-else>{{ row.state === 'done' ? t('deliveries.movedUnknown') : '—' }}</span>
                        <StatusChip
                            v-if="short(row)"
                            tone="warning"
                            :label="t('deliveries.short')"
                            class="chip-after"
                        />
                        <StatusChip
                            v-else-if="over(row)"
                            tone="warning"
                            :label="t('deliveries.over')"
                            class="chip-after"
                        />
                    </template>
                </DataTable>
                <StateBlock v-else state="empty" :body="t('deliveries.noLines')" :retryable="false" />
            </UiCard>
        </template>
    </PageBody>
</template>

<style scoped>
.facts {
    display: grid;
    gap: var(--space-3);
    grid-template-columns: repeat(auto-fit, minmax(180px, 1fr));
    margin: 0;
}
.facts dt {
    font-size: var(--type-0);
    font-weight: 500;
    color: var(--text-muted);
    margin-bottom: var(--space-1);
}
.facts dd { margin: 0; font-size: var(--type-2); }
.facts__link { color: var(--brand-ink); font-weight: 500; text-decoration-line: underline; }
.sku {
    display: block;
    color: var(--text-muted);
    font-family: var(--font-mono);
}
.chip-after { margin-inline-start: var(--space-2); }
</style>
