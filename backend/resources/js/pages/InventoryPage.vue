<script setup>
/*
 * Inventory: what runs out, what is past its date or close to it, and what nobody watches?
 *
 * The page leads with what the stock is worth, and beside it what waits for somebody: batches past their date, items at
 * their minimum. The batches stand on the days they have left: what is past runs one way, what is still good the other. A
 * batch the signal has told, with its number, its day and how many there are, is not told again in the rows beside it:
 * those are the ones that can still be sold. A product with no minimum is not healthy stock, it is unmonitored stock, and
 * showing it as neither low nor fine is how a stockout gets missed: all of them are one band at the end, with one act.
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
import CompanyChip from '../components/CompanyChip.vue';
import Bullet from '../components/charts/Bullet.vue';
import DataTable from '../components/DataTable.vue';
import FoldedPart from '../components/legal/FoldedPart.vue';
import DayLine from '../components/DayLine.vue';
import DotCount from '../components/layout/DotCount.vue';
import OpenableLink from '../components/legal/OpenableLink.vue';
import PageComing from '../components/layout/PageComing.vue';
import LeadArea from '../components/layout/LeadArea.vue';
import NeedsYou from '../components/layout/NeedsYou.vue';
import Tile from '../components/layout/Tile.vue';
import NoteLine from '../components/ui/NoteLine.vue';
import { analytics } from '../api/endpoints.js';
import { useTerminologyStore } from '../stores/terminology.js';
import { useResource } from '../composables/useResource.js';
import { useFilterStore } from '../stores/filters.js';
import { useAuthStore } from '../stores/auth.js';
import { useCompanyChips } from '../composables/companyChips.js';
import { useI18n } from '../i18n/index.js';
import { formatDay, formatList, formatNumber } from '../lib/format.js';
import { basesOf } from '../lib/untold.js';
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

// The figure stands over it, so the sentence says what it counts and how many are watched.
const thresholdsBody = computed(() => {
    const row = unconfigured.value;
    if (!row) return '';

    return `${t('inventory.unwatchedSays')} ${tn('inventory.thresholdsCoveredBody', row.covered, { covered: row.covered })}`;
});

const position = computed(() => payload.value?.position ?? {});
const low = computed(() => attention.value.low_stock ?? []);
const lots = computed(() => attention.value.expiring_lots ?? []);
const past = computed(() => lots.value.filter((lot) => lot.days_remaining < 0));
const count = (value) => ({ metric: { state: 'ok', value: String(value) }, kind: 'count' });

/** Two measures: what Odoo recorded, and each quantity at its cost of today. Where they come to the same amount it is written once, and said. */
const agrees = computed(() => {
    const [kept, reckoned] = [position.value.stock_value, position.value.estimated_stock_value];

    return isAvailable(kept) && isAvailable(reckoned) && kept.currency === reckoned.currency && kept.value === reckoned.value;
});
const facts = computed(() => [
    ...(agrees.value ? [] : [{ key: 'estimated', label: t('inventory.estimated_stock_value'), metric: position.value.estimated_stock_value }]),
    // Units that do not convert have no sum. The line under the drawing says so, and no place is kept for a figure that cannot be.
    ...(isAvailable(position.value.quantity_on_hand) ? [{ key: 'onHand', label: t('inventory.quantity_on_hand'), metric: position.value.quantity_on_hand, kind: 'quantity' }] : []),
    { key: 'products', label: t('inventory.products_in_stock'), metric: position.value.products_in_stock, kind: 'count' },
    { key: 'batches', label: t('inventory.expiringLots'), metric: { state: 'ok', value: String(lots.value.length) }, kind: 'count' },
]);

/** How the figures of the lead are to be read: what the quantity counts or why it is not there, and what the estimate leaves out. */
const notes = computed(() => {
    const [onHand, estimate] = [position.value.quantity_on_hand, position.value.estimated_stock_value];

    return [
        // What is not in them comes first, for a small window folds the rest: whose stock was not read, or not all of it.
        ...basesOf([
            { name: t('inventory.stock_value'), metric: position.value.stock_value }, { name: t('inventory.estimated_stock_value'), metric: estimate?.basis === 'current_standard_cost' ? null : estimate },
            { name: t('inventory.quantity_on_hand'), metric: onHand }, { name: t('inventory.products_in_stock'), metric: position.value.products_in_stock },
        ], { t, locale: locale.value }).map(({ why, names }) => `${formatList(names, locale.value)}: ${why}`),
        t('inventory.onHandNote'),
        onHand && !isAvailable(onHand) ? unavailableText(onHand, t, locale.value) : null,
        estimate?.state === 'estimated' ? t('inventory.estimateNote') : null,
        withoutCostNote.value,
    ];
});

/* In the order they are taken: what may not be sold any more, what is running out. What nobody would notice running out has a block of its own. */
const waiting = computed(() => [
    past.value.length > 0 ? { key: 'past', count: past.value.length, kind: t('inventory.pastDate'), figure: count(past.value.length), lots: told.value, leads: { to: '/stock?expired_only=1&sort=expiry&direction=asc', label: t('sales.openThem') } } : null,
    low.value.length > 0 ? { key: 'low', count: low.value.length, kind: t('inventory.lowStock'), figure: count(low.value.length) } : null,
].filter(Boolean));

/** The batches as days from today, the one that is past or soonest first, as the server ordered them. */
const expiring = computed(() => lots.value.map((lot) => ({ key: `${lot.lot}-${lot.company_id ?? ''}`, name: lot.product ?? lot.lot, days: Number(lot.days_remaining), lot })));
/** The batches the signal tells in full, as many as it has room for, and the others, which are read as rows beside it. */
const told = computed(() => expiring.value.filter((one) => one.days < 0).slice(0, 3));
const others = computed(() => expiring.value.filter((one) => !told.value.includes(one)));
const nameOf = (id) => (showCompanyChips.value ? companies.value.find((one) => one.id === id)?.name : null);
const tellsOf = ({ lot }) => [lot.lot, formatDay(lot.expiry_date, locale.value), nameOf(lot.company_id)].filter(Boolean);
/** The batch somebody points at, in the drawing or in the list under it: the other of the two lights it as well. */
const near = ref(null);
const lotColumns = computed(() => [
    { key: 'name', label: terminology.term('product', t('products.name')), primary: true },
    { key: 'lot', label: t('inventory.lot') },
    ...(showCompanyChips.value ? [{ key: 'company', label: t('stock.company') }] : []),
    { key: 'date', label: t('inventory.lastDayOf') },
    { key: 'days', label: t('inventory.daysRemaining'), figure: true },
    { key: 'quantity', label: t('stock.onHand'), align: 'end', numeric: true },
]);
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
const { companies, showCompanyChips } = useCompanyChips();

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

        <PageComing v-if="blocked || (state === 'loading' && !payload)" :state="state" form="bay" :reach="88" :rows="[410, 200]" @retry="load" />

        <template v-else>
            <FreshnessBanners :freshness="meta?.freshness" :demo-mode="auth.demoMode" />

            <!--
                The register with its summary drawn over it: what the stock is worth stands on the days its batches have left, what
                may not be sold any more grips into the foot, and the batches themselves are read under it.
            -->
            <LeadArea :label="t('inventory.stock_value')" :metric="position.stock_value" :facts="facts" :finding="agrees ? t('inventory.sameAtCost') : null" to="/stock" form="bay" :reach="88" :rows="[410, 200]">
                <DayLine v-if="expiring.length" v-model:near="near" :items="expiring" :label="t('inventory.expiringLots')" :today="t('range.today')" :write="daysLeft" :height="236" />
                <p v-else class="quiet">{{ emptyText(stock, t('inventory.noExpiring'), t, locale) }}</p>
                <NoteLine :notes="notes" :most="2" />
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
                <template #beside="{ grips }">
                    <NeedsYou :title="t('finance.needsYou')" :items="waiting" :nothing="t('inventory.nothingWaits')" :grips="grips">
                        <template #first="{ item }">
                            <!-- Each batch that may not be sold any more, with how long ago and how many: as many as have room. -->
                            <ul v-if="item.lots" class="waits__lots">
                                <li v-for="one in item.lots" :key="one.key" @pointerenter="near = one.key" @pointerleave="near = null"><b dir="auto">{{ one.name }}</b><span>{{ daysLeft(one.days) }}</span><small><bdi v-for="word in tellsOf(one)" :key="word">{{ word }}</bdi></small><i class="num">{{ formatNumber(one.lot.quantity, { locale }) }}</i></li>
                            </ul>
                            <DotCount v-else class="waits__dots" :count="item.count" :lines="4" />
                        </template>
                        <template #acts="{ item }"><OpenableLink v-if="item.leads" class="waits__act" :to="item.leads.to">{{ item.leads.label }}</OpenableLink></template>
                    </NeedsYou>
                </template>
                <!-- What can still be sold, the one with the fewest days first. -->
                <template v-if="others.length" #others>
                    <Tile class="lots" :title="told.length ? t('inventory.stillGood') : t('inventory.expiringLots')">
                        <DataTable :columns="lotColumns" :rows="others" row-key="key" figure="days" @pointerleave="near = null">
                            <template #cell-name="{ row }"><span class="lots__name" dir="auto" @pointerenter="near = row.key"><i :class="row.days < 0 ? 'hue-coral' : 'hue-amber'" />{{ row.name }}</span></template>
                            <template #cell-lot="{ row }"><bdi class="num">{{ row.lot.lot }}</bdi></template>
                            <template #cell-company="{ row }"><CompanyChip :company-id="row.lot.company_id" size="sm" :labelled="false" /></template>
                            <template #cell-date="{ row }">{{ formatDay(row.lot.expiry_date, locale) }}</template>
                            <template #cell-days="{ row }"><span class="lots__left" :class="row.days < 0 ? 'hue-coral' : 'hue-amber'">{{ daysLeft(row.days) }}</span></template>
                            <template #cell-quantity="{ row }">{{ formatNumber(row.lot.quantity, { locale }) }}</template>
                        </DataTable>
                    </Tile>
                </template>
            </LeadArea>
            <Tile v-if="short.length" :title="t('inventory.lowStock')" :wide="12">
                <Bullet :items="short" :plan-name="t('inventory.threshold')" :label="t('inventory.lowStock')" kind="number" hue="teal" />
            </Tile>
            <!-- What nobody watches: how many, a dot each, and the one act that ends it. -->
            <Tile class="blind" :title="t('inventory.thresholdsNotSet')" hue="amber" :wide="12" :to="unconfigured?.count > 0 ? '/admin/thresholds' : null">
                <div class="blind__row">
                    <p class="blind__figure big">{{ formatNumber(unconfigured?.count ?? 0, { locale }) }}</p>
                    <p class="blind__says">{{ thresholdsBody }}</p>
                    <DotCount class="blind__dots" :count="Number(unconfigured?.count ?? 0)" :lines="2" />
                </div>
            </Tile>

            <!-- One act and not a page of names: the line says how many, and the names open from it. -->
            <FoldedPart v-if="(unconfigured?.products ?? []).length" :label="t('inventory.unwatchedNames')" says="">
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
.waits__act { display: inline-flex; align-items: center; min-block-size: var(--frame-touch); padding-inline: var(--space-5); border-radius: var(--corner-pill); background: var(--on); color: var(--off); font-size: var(--type-1); font-weight: var(--weight-name); text-decoration: none; }
.waits__lots { display: grid; gap: var(--space-2); margin: 0 0 auto; padding: 0; list-style: none; }
.waits__lots li { display: grid; grid-template-columns: minmax(0, 1fr) auto; gap: 0 var(--space-3); padding: var(--space-3) var(--space-4); border-radius: var(--corner-inner); background: color-mix(in srgb, var(--on) 10%, transparent); font-size: var(--type-1); line-height: var(--leading-head); }
.waits__lots b { font-weight: var(--weight-name); overflow-wrap: anywhere; text-align: -webkit-match-parent; text-align: match-parent; }
.waits__lots span { grid-row: 2; font-size: var(--type-1); }
.waits__lots small { display: flex; flex-wrap: wrap; gap: 0 var(--space-3); grid-row: 3; font-size: var(--type-0); color: var(--text-2); }
.waits__lots i { grid-area: 1 / 2 / 4 / 3; align-self: center; font-size: var(--type-3); font-style: normal; font-weight: var(--weight-name); }
.waits__dots { max-inline-size: 280px; margin-block: var(--space-4) auto; }
.blind__row { display: grid; grid-template-columns: auto minmax(0, 34ch) minmax(0, 1fr); align-items: center; gap: var(--space-3) var(--space-6); padding-inline-end: var(--space-8); }
.blind__figure { margin: 0; font-size: var(--type-6); }
.blind__says { margin: 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-2); }
@media (max-width: 720px) { .blind__row { grid-template-columns: auto minmax(0, 1fr); padding-inline-end: 0; } .blind__dots { grid-column: 1 / -1; } }
.lots__name, .lots__left { display: inline-flex; align-items: center; gap: var(--space-2); font-weight: var(--weight-name); }
.lots__name i { flex: none; inline-size: 10px; block-size: 10px; border-radius: var(--corner-mark); background: var(--hue); }
.lots__left { padding: var(--space-1) var(--space-3); border-radius: var(--corner-pill); background: color-mix(in srgb, var(--hue) 20%, transparent); }
.unwatched :deep(a) { display: inline-flex; align-items: center; min-block-size: var(--frame-touch); }
.unwatched { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: var(--space-2) var(--space-4); margin: 0 0 var(--space-3); color: var(--text-2); font-size: var(--type-1); }
.quiet { margin: 0; color: var(--text-2); font-size: var(--type-1); }
.item { font-weight: var(--weight-name); }
.item__sku { display: block; color: var(--text-3); font-size: var(--type-0); }
</style>
