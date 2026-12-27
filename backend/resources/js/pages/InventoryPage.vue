<script setup>
/*
 * Inventory.
 *
 * The "no threshold set" panel is deliberate: a product with no rule is not healthy stock,
 * it is unmonitored stock, and showing it as neither low nor fine is how a stockout gets
 * missed. It is reported as its own number with a route to fix it.
 *
 * ## What the first tile is, and is not
 *
 * The owner's note of this round asked, of this screen: *"الكمية المتوفرة شو هي؟"* — a fair
 * question, because the tile's figure is stock ON HAND, before anything reserved against an
 * order is taken off it, added across every warehouse of every company in view. "Available" is
 * also the word the stock list used for the figure that IS net of reservations, so one word
 * named two figures on two screens of the same module. Three things answer it here: the tile
 * carries a note saying in one line what it counts, the card's disclosure now publishes the
 * registry's definitions of all three quantities rather than only the total, and the tile links
 * to the per-item view where each item's warehouses are broken out.
 *
 * ## Which company each line belongs to
 *
 * The low-stock and unmonitored lists are keyed by product AND company, and until now printed
 * only the product — so two companies short of the same item read as the same line twice.
 * `CompanyChip` names the company in the colour the owner chose for it, and only when more than
 * one appears: with a single company in view the chip would repeat the page heading on every
 * row.
 */
import { computed, onMounted, ref, watch } from 'vue';
import PageBody from '../components/PageBody.vue';
import PageHeader from '../components/PageHeader.vue';
import DateFilterSheet from '../components/DateFilterSheet.vue';
import FreshnessBanners from '../components/FreshnessBanners.vue';
import FreshnessLine from '../components/FreshnessLine.vue';
import MetricGrid from '../components/MetricGrid.vue';
import MetricTile from '../components/MetricTile.vue';
import MetricNotes from '../components/MetricNotes.vue';
import UiCard from '../components/UiCard.vue';
import StatusChip from '../components/StatusChip.vue';
import AlertBanner from '../components/AlertBanner.vue';
import StateBlock from '../components/StateBlock.vue';
import UiButton from '../components/UiButton.vue';
import CompanyChip from '../components/CompanyChip.vue';
import { analytics } from '../api/endpoints.js';
import { useResource } from '../composables/useResource.js';
import { useFilterStore } from '../stores/filters.js';
import { useAuthStore } from '../stores/auth.js';
import { useCompanyChips } from '../composables/companyChips.js';
import { useOpenable } from '../composables/useOpenable.js';
import { useI18n } from '../i18n/index.js';
import { formatNumber, formatDate } from '../lib/format.js';
import { emptyText } from '../lib/metric.js';

const filters = useFilterStore();
const auth = useAuthStore();
const { t, tn, locale } = useI18n();
const opens = useOpenable();

const filterOpen = ref(false);
const { data, state, load, blocked } = useResource((signal) => analytics.inventory(filters.query, signal));

const payload = computed(() => data.value?.data ?? null);
const meta = computed(() => payload.value?.meta ?? null);
const attention = computed(() => payload.value?.attention ?? {});
/** Whether there is stock to say anything about: the lists below are made of what this figure counts. */
const stock = computed(() => payload.value?.position?.products_in_stock ?? null);
const unconfigured = computed(() => attention.value.thresholds_not_set ?? null);

/*
 * The unmonitored products, shortened.
 *
 * The server sends every one of them, and on this dataset that is sixty-four rows of a product
 * nobody has set a threshold for — a list that ran past the fold three times and pushed the two
 * cards this screen is actually about off the top of the page. The count is the figure that
 * matters and the banner above already states it; the list is the evidence, and ten rows of
 * evidence is as convincing as sixty. The rest open on request.
 */
const UNMONITORED_SHOWN = 10;

const showAllUnmonitored = ref(false);

const unmonitored = computed(() => {
    const rows = unconfigured.value?.products ?? [];

    return showAllUnmonitored.value ? rows : rows.slice(0, UNMONITORED_SHOWN);
});

const unmonitoredHidden = computed(() =>
    Math.max(0, (unconfigured.value?.products ?? []).length - UNMONITORED_SHOWN));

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

function expiryTone(days) {
    if (days < 0) return 'danger';
    if (days <= 14) return 'warning';
    return 'neutral';
}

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

            <MetricGrid :columns="4">
                <MetricTile
                    :label="t('inventory.quantity_on_hand')"
                    :metric="payload?.position?.quantity_on_hand"
                    kind="quantity"
                    icon="stock"
                    accent="brand"
                    :note="t('inventory.onHandNote')"
                    to="/stock"
                />
                <MetricTile :label="t('inventory.stock_value')" :metric="payload?.position?.stock_value" icon="inventory" accent="positive" compact />
                <MetricTile :label="t('inventory.estimated_stock_value')" :metric="payload?.position?.estimated_stock_value" icon="estimate" accent="info" compact :note="withoutCostNote" />
                <MetricTile :label="t('inventory.products_in_stock')" :metric="payload?.position?.products_in_stock" kind="count" icon="products" accent="brand" />
            </MetricGrid>

            <!--
                `reserved_quantity` and `available_quantity` are on this list and are not on a
                tile. They are here because the tile above says "الكمية المتوفرة" and means
                neither of them, and a reader asking which of the three they are looking at has
                to be able to read all three definitions in one place. `MetricNotes` drops a key
                no dictionary carries, so these resolve through the registry the same way the
                stock list's do.
            -->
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

            <AlertBanner
                v-if="unconfigured && unconfigured.count > 0"
                tone="warning"
                :title="t('inventory.thresholdsNotSet')"
                :body="thresholdsBody"
            >
                <template #actions>
                    <UiButton v-if="opens('/admin/thresholds')" size="sm" @click="$router.push('/admin/thresholds')">
                        {{ t('inventory.setThreshold') }}
                    </UiButton>
                </template>
            </AlertBanner>

            <div class="split">
                <UiCard :title="t('inventory.lowStock')">
                    <ul v-if="(attention.low_stock ?? []).length" class="rows">
                        <li v-for="row in attention.low_stock" :key="`${row.product_id}-${row.company_id}`" class="row">
                            <span class="row__main">
                                <span class="row__name" dir="auto">{{ row.name }}</span>
                                <span class="row__meta">
                                    <span class="mono">{{ row.sku }}</span>
                                    <CompanyChip v-if="showCompanyChips" :company-id="row.company_id" size="sm" />
                                </span>
                            </span>
                            <span class="row__numbers">
                                <span class="num row__qty">{{ formatNumber(row.quantity, { locale }) }}</span>
                                <span class="t-body-sm row__threshold num">
                                    / {{ formatNumber(row.threshold, { locale }) }}
                                </span>
                            </span>
                        </li>
                    </ul>
                    <p v-else class="t-body-sm empty">{{ emptyText(stock, t('inventory.noLowStock'), t, locale) }}</p>
                </UiCard>

                <UiCard :title="t('inventory.expiringLots')">
                    <ul v-if="(attention.expiring_lots ?? []).length" class="rows">
                        <li v-for="row in attention.expiring_lots" :key="row.lot" class="row">
                            <span class="row__main">
                                <span class="row__name" dir="auto">{{ row.product }}</span>
                                <span class="row__meta">
                                    <span class="mono">{{ row.lot }}</span>
                                    <span>{{ formatDate(row.expiry_date, locale) }}</span>
                                </span>
                            </span>
                            <span class="row__numbers">
                                <StatusChip
                                    :tone="expiryTone(row.days_remaining)"
                                    :label="row.days_remaining < 0
                                        ? t('inventory.expired')
                                        : `${row.days_remaining} ${t('inventory.daysRemaining')}`"
                                />
                                <span class="num row__qty">{{ formatNumber(row.quantity, { locale }) }}</span>
                            </span>
                        </li>
                    </ul>
                    <p v-else class="t-body-sm empty">{{ emptyText(stock, t('inventory.noExpiring'), t, locale) }}</p>
                </UiCard>
            </div>

            <UiCard v-if="unconfigured && (unconfigured.products ?? []).length" :title="t('inventory.thresholdsNotSet')">
                <ul class="rows">
                    <li v-for="row in unmonitored" :key="`${row.product_id}-${row.company_id}`" class="row">
                        <span class="row__main">
                            <span class="row__name" dir="auto">{{ row.name }}</span>
                            <span class="row__meta">
                                <span class="mono">{{ row.sku }}</span>
                                <CompanyChip v-if="showCompanyChips" :company-id="row.company_id" size="sm" />
                            </span>
                        </span>
                        <span class="num row__qty">{{ formatNumber(row.quantity, { locale }) }}</span>
                    </li>
                </ul>

                <UiButton
                    v-if="unmonitoredHidden && !showAllUnmonitored"
                    variant="ghost"
                    size="sm"
                    class="rows__more"
                    @click="showAllUnmonitored = true"
                >
                    {{ tn('inventory.showAllUnmonitored', unmonitoredHidden, { count: unmonitoredHidden }) }}
                </UiButton>
            </UiCard>
        </template>

        <DateFilterSheet :open="filterOpen" @close="filterOpen = false" />
    </PageBody>
</template>

<style scoped>
.split {
    display: grid;
    gap: var(--space-4);
    grid-template-columns: 1fr;
}
@media (min-width: 1000px) {
    .split { grid-template-columns: 1fr 1fr; }
}
.rows__more { margin-block-start: var(--space-2); }
.rows {
    list-style: none;
    margin: 0;
    padding: 0;
    display: flex;
    flex-direction: column;
}
.row {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: var(--space-3);
    padding: var(--space-3) 0;
    border-bottom: 1px solid var(--border);
    min-height: 44px;
}
.row:last-child { border-bottom: 0; }
.row__main {
    display: flex;
    flex-direction: column;
    min-width: 0;
}
.row__name {
    font-size: var(--type-1);
    font-weight: 500;
    overflow-wrap: anywhere;
}
.row__meta {
    display: flex;
    align-items: center;
    gap: var(--space-2);
    color: var(--text-subtle);
    font-size: var(--type-0);
}
.row__numbers {
    display: flex;
    align-items: center;
    gap: var(--space-2);
    flex-shrink: 0;
}
.row__qty { font-weight: 500; font-size: var(--type-1); }
.row__threshold { color: var(--text-muted); }
.empty { margin: 0; color: var(--text-subtle); }
</style>
