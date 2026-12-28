<script setup>
/*
 * Inventory: what runs out, what is past its date or close to it, and what nobody watches?
 *
 * The page leads with what the stock is worth, and beside it what waits for somebody: batches past their date, items at
 * their minimum, and the items nobody gave a minimum. A product with no rule is not healthy stock, it is unmonitored
 * stock, and showing it as neither low nor fine is how a stockout gets missed. Then the batches as days from today: what
 * is past runs one way, what is still good for some days the other.
 *
 * ## The quantity on hand, and what it is not
 *
 * The owner's note asked of this figure: *"الكمية المتوفرة شو هي؟"*. It is stock ON HAND, before anything reserved
 * against an order is taken off it, added across every warehouse of every company in view. The line under the lead says
 * so, the definitions of all three quantities stand behind the disclosure, and the stock register breaks each item out.
 *
 * ## Which company each line belongs to
 *
 * The lists are keyed by product AND company. `CompanyChip` names the company in the colour the owner chose for it, and
 * only when more than one can appear.
 */
import { computed, onMounted, ref, watch } from 'vue';
import PageBody from '../components/PageBody.vue';
import PageHeader from '../components/PageHeader.vue';
import DateFilterSheet from '../components/DateFilterSheet.vue';
import FreshnessBanners from '../components/FreshnessBanners.vue';
import FreshnessLine from '../components/FreshnessLine.vue';
import MetricNotes from '../components/MetricNotes.vue';
import StateBlock from '../components/StateBlock.vue';
import CompanyChip from '../components/CompanyChip.vue';
import Bars from '../components/charts/Bars.vue';
import Bullet from '../components/charts/Bullet.vue';
import DataTable from '../components/DataTable.vue';
import FoldedPart from '../components/legal/FoldedPart.vue';
import OpenableLink from '../components/legal/OpenableLink.vue';
import LeadArea from '../components/layout/LeadArea.vue';
import NeedsYou from '../components/layout/NeedsYou.vue';
import Tile from '../components/layout/Tile.vue';
import TileGrid from '../components/layout/TileGrid.vue';
import NoteLine from '../components/ui/NoteLine.vue';
import { analytics } from '../api/endpoints.js';
import { isolate } from '../components/figureText.js';
import { useTerminologyStore } from '../stores/terminology.js';
import { useResource } from '../composables/useResource.js';
import { useFilterStore } from '../stores/filters.js';
import { useAuthStore } from '../stores/auth.js';
import { useCompanyChips } from '../composables/companyChips.js';
import { useI18n } from '../i18n/index.js';
import { formatFacts, formatNumber, formatDate } from '../lib/format.js';
import { emptyText, isAvailable, unavailableText } from '../lib/metric.js';

const filters = useFilterStore();
const auth = useAuthStore();
const { t, tn, locale } = useI18n();
const terminology = useTerminologyStore();
terminology.load();

const filterOpen = ref(false);
const { data, state, load, blocked } = useResource((signal) => analytics.inventory(filters.query, signal));

const payload = computed(() => data.value?.data ?? null);
const meta = computed(() => payload.value?.meta ?? null);
const attention = computed(() => payload.value?.attention ?? {});
/** Whether there is stock to say anything about: the lists below are made of what this figure counts. */
const stock = computed(() => payload.value?.position?.products_in_stock ?? null);
const unconfigured = computed(() => attention.value.thresholds_not_set ?? null);

/*
 * Stock whose cost Odoo never recorded is left out of the estimate rather than valued at
 * zero, so the tile says how much it is not covering.
 */
const withoutCostNote = computed(() => {
    const count = payload.value?.position?.estimated_stock_value?.meta?.products_without_cost ?? 0;
    return count > 0 ? tn('inventory.excludedWithoutCost', count) : null;
});

// Two counts, two nouns to agree with: the sentence is built from a pluralised half each.
const thresholdsBody = computed(() => {
    const row = unconfigured.value;
    if (!row) return '';

    return `${tn('inventory.thresholdsNotSetBody', row.count, { n: row.count })} ${tn('inventory.thresholdsCoveredBody', row.covered, { covered: row.covered })}`;
});

const position = computed(() => payload.value?.position ?? {});
const low = computed(() => attention.value.low_stock ?? []);
const lots = computed(() => attention.value.expiring_lots ?? []);
const past = computed(() => lots.value.filter((lot) => lot.days_remaining < 0));
const count = (value) => ({ metric: { state: 'ok', value: String(value) }, kind: 'count' });

const facts = computed(() => [
    { key: 'estimated', label: t('inventory.estimated_stock_value'), metric: position.value.estimated_stock_value },
    { key: 'onHand', label: t('inventory.quantity_on_hand'), metric: position.value.quantity_on_hand, kind: 'quantity' },
    { key: 'products', label: t('inventory.products_in_stock'), metric: position.value.products_in_stock, kind: 'count' },
]);

/** How the figures of the lead are to be read: what the quantity counts or why it is not there, and what the estimate leaves out. */
const notes = computed(() => {
    const [onHand, estimate] = [position.value.quantity_on_hand, position.value.estimated_stock_value];

    return [
        t('inventory.onHandNote'),
        onHand && !isAvailable(onHand) ? unavailableText(onHand, t, locale.value) : null,
        estimate?.state === 'estimated' ? t('inventory.estimateNote') : null,
        withoutCostNote.value,
    ];
});

/* In the order they are taken: what may not be sold any more, what is running out, and what nobody would notice running out. */
const waiting = computed(() => [
    past.value.length > 0 ? { key: 'past', kind: t('inventory.pastDate'), figure: count(past.value.length), title: formatFacts(past.value.slice(0, 2).map((lot) => lot.product), locale.value), leads: { to: '/stock?expired_only=1&sort=expiry&direction=asc', label: t('sales.openThem') } } : null,
    low.value.length > 0 ? { key: 'low', kind: t('inventory.lowStock'), figure: count(low.value.length) } : null,
    unconfigured.value?.count > 0 ? { key: 'unwatched', kind: t('inventory.thresholdsNotSet'), figure: count(unconfigured.value.count), title: thresholdsBody.value, leads: { to: '/admin/thresholds', label: t('inventory.setThreshold') } } : null,
].filter(Boolean));

/** The batches as days from today, the one that is past or soonest first, as the server ordered them. */
const expiring = computed(() => lots.value.map((lot) => ({ key: `${lot.lot}-${lot.company_id ?? ''}`, name: lot.product ?? lot.lot, value: String(lot.days_remaining), lot })));
function daysLeft(value) {
    const days = Number(value);
    if (days === 0) return t('inventory.lastDay');

    return tn(days < 0 ? 'inventory.daysPast' : 'inventory.daysLeft', Math.abs(days), { n: formatNumber(Math.abs(days), { locale: locale.value, decimals: 0 }) });
}

/** What is on hand against the minimum somebody set for it. */
const short = computed(() => low.value.map((row) => ({ key: `${row.product_id}-${row.company_id}`, name: row.name, value: row.quantity, plan: row.threshold, note: row.sku, isShort: true, to: `/products/${row.product_id}` })));

const unwatchedColumns = computed(() => [
    { key: 'name', label: terminology.term('product', t('products.name')), primary: true },
    ...(showCompanyChips.value ? [{ key: 'company', label: t('stock.company') }] : []),
    { key: 'quantity', label: t('stock.onHand'), align: 'end', numeric: true },
]);

/*
 * Whether these lists have to say which company each line belongs to.
 *
 * Asked once, through `useCompanyChips`, and never derived from the rows on screen: a list that
 * happens to hold one company's products today would otherwise drop the chip and put it back
 * tomorrow, and the same question would be answered differently here and on the stock screen.
 */
const { showCompanyChips } = useCompanyChips();

onMounted(load);
watch(() => filters.query, () => load(), { deep: true });
</script>

<template>
    <PageBody>
        <PageHeader :title="t('inventory.title')" show-range @open-filters="filterOpen = true">
            <template #actions>
                <FreshnessLine :freshness="meta?.freshness" />
            </template>
        </PageHeader>

        <StateBlock v-if="blocked" :state="state" @retry="load" />
        <StateBlock v-else-if="state === 'loading' && !payload" state="loading" :rows="6" />

        <template v-else>
            <FreshnessBanners :freshness="meta?.freshness" :demo-mode="auth.demoMode" />

            <LeadArea :label="t('inventory.stock_value')" :metric="position.stock_value" :facts="facts" to="/stock">
                <NoteLine :notes="notes" />
                <!-- All three quantities are defined here, because "available" has been read as each of them. -->
                <MetricNotes
                    source="kpis"
                    :metrics="[
                        'stock_value',
                        'estimated_stock_value',
                        'stock_quantity',
                        'reserved_quantity',
                        'available_quantity',
                        'product_count',
                    ]"
                />
                <template #beside>
                    <NeedsYou :title="t('finance.needsYou')" :items="waiting" :nothing="t('inventory.nothingWaits')">
                        <template #acts="{ item }"><OpenableLink v-if="item.leads" class="waits__act" :to="item.leads.to">{{ item.leads.label }}</OpenableLink></template>
                    </NeedsYou>
                </template>
            </LeadArea>

            <TileGrid>
                <Tile class="lots" :title="t('inventory.expiringLots')" :wide="short.length ? 7 : 12">
                    <Bars v-if="expiring.length" :items="expiring" :label="t('inventory.daysRemaining')" kind="number" :write="daysLeft" bare>
                        <template #note="{ item }">{{ formatFacts([formatDate(item.lot.expiry_date, locale), t('inventory.pieces', { n: isolate(formatNumber(item.lot.quantity, { locale })) }), isolate(item.lot.lot)], locale) }}</template>
                    </Bars>
                    <p v-else class="quiet">{{ emptyText(stock, t('inventory.noExpiring'), t, locale) }}</p>
                </Tile>
                <Tile v-if="short.length" :title="t('inventory.lowStock')" :wide="5">
                    <Bullet :items="short" :plan-name="t('inventory.threshold')" :label="t('inventory.lowStock')" kind="number" />
                </Tile>
            </TileGrid>

            <!-- One act and not a page of names: the line says how many, and the names open from it. -->
            <FoldedPart v-if="(unconfigured?.products ?? []).length" :label="t('inventory.thresholdsNotSet')" :says="thresholdsBody">
                <p class="unwatched"><OpenableLink to="/admin/thresholds">{{ t('inventory.setThreshold') }}</OpenableLink><span v-if="!short.length">{{ emptyText(stock, t('inventory.noLowStock'), t, locale) }}</span></p>
                <DataTable :columns="unwatchedColumns" :rows="unconfigured.products" row-key="product_id" :most="10" :row-to="(row) => `/products/${row.product_id}`">
                    <template #cell-name="{ row }"><span dir="auto" class="item">{{ row.name }}</span><span v-if="row.sku" class="item__sku num" dir="ltr">{{ row.sku }}</span></template>
                    <template #cell-company="{ row }"><CompanyChip :company-id="row.company_id" size="sm" :labelled="false" /></template>
                    <template #cell-quantity="{ row }">{{ formatNumber(row.quantity, { locale }) }}</template>
                </DataTable>
            </FoldedPart>
        </template>

        <DateFilterSheet :open="filterOpen" @close="filterOpen = false" />
    </PageBody>
</template>

<style scoped>
/* The name of a batch carries its last day, how many there are and its number: it takes more of the row than a name alone. */
.lots :deep(.bars__list) { grid-template-columns: [name] minmax(0, 26rem) [track] minmax(0, 1fr) [figure] auto; }
@container (max-width: 560px) { .lots :deep(.bars__list) { grid-template-columns: [name] minmax(0, 1fr) [figure] auto; } }
.waits__act { color: inherit; font-weight: 500; text-decoration-line: underline; text-underline-offset: 4px; }
.unwatched { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: var(--space-2) var(--space-4); margin: 0 0 var(--space-3); color: var(--text-2); font-size: var(--type-1); }
.quiet { margin: 0; color: var(--text-2); font-size: var(--type-1); }
.item { font-weight: 500; }
.item__sku { display: block; color: var(--text-3); font-size: var(--type-0); }
</style>
