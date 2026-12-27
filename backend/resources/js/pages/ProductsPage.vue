<script setup>
/*
 * Products.
 *
 * The cost column exists only when the API says `meta.cost_visible`. Not greyed out, not
 * shown as dashes — absent, so the table does not disclose that there is a cost to see.
 */
import { computed, onMounted } from 'vue';
import PageBody from '../components/PageBody.vue';
import PageHeader from '../components/PageHeader.vue';
import UiCard from '../components/UiCard.vue';
import UiInput from '../components/UiInput.vue';
import UiSwitch from '../components/UiSwitch.vue';
import DataTable from '../components/DataTable.vue';
import TablePager from '../components/TablePager.vue';
import StatusChip from '../components/StatusChip.vue';
import CompanyChip from '../components/CompanyChip.vue';
import MoneyText from '../components/MoneyText.vue';
import { moneyDecimals } from '../lib/money.js';
import { records } from '../api/endpoints.js';
import { useResource } from '../composables/useResource.js';
import { useListQuery } from '../composables/useListQuery.js';
import { useCompanyChips } from '../composables/companyChips.js';
import { useTerminologyStore } from '../stores/terminology.js';
import { useI18n } from '../i18n/index.js';
import { sharedCurrency } from '../lib/columns.js';

const { t } = useI18n();

/*
 * What this business calls what it sells — V3 §15. A services company sells Services, not
 * Products; every other activity in the registry says nothing about the word, and for those
 * the default stands.
 *
 * The heading takes the plural and the name column the singular, from the same table: a
 * heading reading "الخدمات" over a column reading "المنتج" is the half-translation §15 is not
 * worth having.
 */
const terminology = useTerminologyStore();
terminology.load();

const { query, params, setPage, setPerPage, setSort, setFilter } = useListQuery({
    defaults: { sort: 'sku', direction: 'asc' },
    onChange: () => load(),
});

const { data, state, load, blocked } = useResource((signal) => records.products(params(), signal));

const rows = computed(() => data.value?.data ?? []);
const meta = computed(() => data.value?.meta ?? null);
const costVisible = computed(() => Boolean(meta.value?.cost_visible));

// One currency across the page goes in the heading; a mixed page says it on every row.
const pageCurrency = computed(() => sharedCurrency(rows.value));
const inCurrency = (label) => (pageCurrency.value
    ? t('app.inCurrency', { label, currency: pageCurrency.value })
    : label);

/*
 * A cost of zero is Odoo's way of saying nobody has entered one, not that the goods were
 * free, and the inventory valuation excludes those products for exactly that reason. The
 * column says so rather than printing 0.000, which reads as a real price.
 */
const hasCost = (row) => row.cost != null && Number(row.cost) > 0;

/*
 * Note 6's company label, beside the name rather than in a column of its own — the one list
 * where that is the right shape.
 *
 * Odoo shares a product between the companies of one database, so `products.company_id` is
 * null for most of them and the row is honestly company-less: a column of its own would be a
 * column of dashes, and the suppliers list already states the rule that a column of dashes
 * invites the owner to ask why the screen is broken. A product that IS pinned to one company
 * is the exception worth marking, so the chip rides in the name cell and appears only on those
 * rows. "Which of my companies sell this" is a different question, derived from the order
 * lines, and the product's own page answers it in words.
 */
const { showCompanyChips } = useCompanyChips();

const columns = computed(() => {
    const list = [
        { key: 'sku', label: t('products.sku'), sortable: true, mono: true, defaultDirection: 'asc' },
        { key: 'name', label: terminology.term('product', t('products.name')), sortable: true, defaultDirection: 'asc' },
        { key: 'brand', label: t('products.brand') },
        { key: 'unit', label: t('products.uom') },
        { key: 'price', label: inCurrency(t('products.price')), sortable: true, align: 'end', numeric: true },
    ];
    if (costVisible.value) {
        list.push({ key: 'cost', label: inCurrency(t('products.cost')), sortable: true, align: 'end', numeric: true });
    }
    list.push({ key: 'active', label: t('products.active'), align: 'center' });
    return list;
});

onMounted(load);
</script>

<template>
    <PageBody>
        <PageHeader :title="terminology.term('products', t('products.title'))" />

        <UiCard padded>
            <div class="filters">
                <UiInput
                    :model-value="query.search ?? ''"
                    :placeholder="t('app.search')"
                    @update:model-value="setFilter('search', $event)"
                />
                <UiSwitch
                    :model-value="query.unbranded === '1' || query.unbranded === 1"
                    :label="t('admin.brands.name')"
                    @update:model-value="setFilter('unbranded', $event ? 1 : null)"
                />
                <UiSwitch
                    :model-value="query.include_archived === '1' || query.include_archived === 1"
                    :label="t('products.active')"
                    @update:model-value="setFilter('include_archived', $event ? 1 : null)"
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
                :empty-text="t('products.empty')"
                :row-to="(row) => `/products/${row.id}`"
                @sort="setSort"
                @retry="load"
            >
                <template #cell-name="{ row }">
                    <span class="product">
                        <bdi>{{ row.name ?? '—' }}</bdi>
                        <!-- `labelled` left on: unlike the other lists this chip has no column
                             heading above it, so it has to name itself to a screen reader. -->
                        <CompanyChip v-if="showCompanyChips && row.company_id" :company-id="row.company_id" size="sm" />
                    </span>
                </template>
                <template #cell-brand="{ row }"><bdi>{{ row.brand?.name ?? '—' }}</bdi></template>
                <template #cell-price="{ row }">
                    <MoneyText :value="row.list_price" :currency="row.currency" :decimals="moneyDecimals(row.currency_decimals)" :show-currency="!pageCurrency" />
                </template>
                <template #cell-cost="{ row }">
                    <span v-if="!hasCost(row)" class="no-cost" :title="t('products.costNotRecorded')">—</span>
                    <MoneyText
                        v-else
                        :value="row.cost"
                        :currency="row.cost_currency ?? row.currency"
                        :decimals="moneyDecimals(row.cost_currency_decimals, row.currency_decimals)"
                        :show-currency="!pageCurrency || row.cost_currency !== row.currency"
                    />
                </template>
                <template #cell-active="{ row }">
                    <StatusChip :tone="row.active ? 'positive' : 'neutral'" :label="row.active ? t('app.yes') : t('app.no')" />
                </template>
            </DataTable>

            <template #footer>
                <TablePager :meta="meta" @page="setPage" @per-page="setPerPage" />
            </template>
        </UiCard>
    </PageBody>
</template>

<style scoped>
/* The chip wraps under a long product name rather than stretching the column. */
.product {
    display: inline-flex;
    align-items: center;
    flex-wrap: wrap;
    gap: var(--space-2);
}
.no-cost {
    color: var(--text-muted);
}

.filters {
    display: grid;
    gap: var(--space-2);
    grid-template-columns: 1fr;
    align-items: center;
}
@media (min-width: 900px) {
    .filters { grid-template-columns: 2fr auto auto; }
}
</style>
