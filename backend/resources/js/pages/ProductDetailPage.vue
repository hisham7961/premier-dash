<script setup>
/*
 * One product.
 *
 * The page opens on how it has sold, not on what its SKU is: an owner who navigates to a
 * product already knows which product it is. The catalogue card is kept, at the foot,
 * because the unit and the list price are worth a glance and nowhere else carries them.
 *
 * The composition answers one question — is this product earning? — so revenue is set
 * large and alone, the three figures that qualify it sit beside it, and the margin figures
 * follow in a strip. Returns are a sentence, not three tiles of zeros: a product with no
 * returns should say so in six words and take six words of space.
 *
 * A figure that is an estimate carries that word wherever it stands, the sentence included, and
 * what it rests on is said beneath. One that is not there says why, and is never printed as nought.
 *
 * Every figure comes from the Business Intelligence engine with one filter — this product —
 * so the revenue here and the same question in the Data Explorer are the same number. The
 * labels come with the figures, from the metric registry, so adding a metric to the page is
 * a server change and this file does not hold a second catalogue.
 */
import { computed, onMounted, ref, watch } from 'vue';
import { useRoute } from 'vue-router';
import OpenableLink from '../components/legal/OpenableLink.vue';
import PageBody from '../components/PageBody.vue';
import PageHeader from '../components/PageHeader.vue';
import AskButton from '../components/AskButton.vue';
import DateFilterSheet from '../components/DateFilterSheet.vue';
import Sheet from '../components/layout/Sheet.vue';
import SheetPart from '../components/layout/SheetPart.vue';
import MoneyText from '../components/MoneyText.vue';
import ChangeBadge from '../components/ChangeBadge.vue';
import EstimateMark from '../components/EstimateMark.vue';
import RowNotes from '../components/RowNotes.vue';
import BarList from '../components/BarList.vue';
import TrendChart from '../components/TrendChart.vue';
import StateBlock from '../components/StateBlock.vue';
import StatusChip from '../components/StatusChip.vue';
import CompanyChip from '../components/CompanyChip.vue';
import ProductMarketsCard from '../components/legal/products/ProductMarketsCard.vue';
import { figure, isolate } from '../components/figureText.js';
import { decimalSign, formatDecimal, formatPercent, moneyDecimals } from '../lib/money.js';
import { records } from '../api/endpoints.js';
import { useResource } from '../composables/useResource.js';
import { useCompanyChips } from '../composables/companyChips.js';
import { useAuthStore } from '../stores/auth.js';
import { useFilterStore } from '../stores/filters.js';
import { useI18n } from '../i18n/index.js';
import { formatBucket, formatList, formatNumber, formatDate, quantityDecimals } from '../lib/format.js';
import { changeChannel, isAvailable, isEstimate } from '../lib/metric.js';

const route = useRoute();
const auth = useAuthStore();
const filters = useFilterStore();
const { t, tn, locale } = useI18n();

const filterOpen = ref(false);

const { data, state, error, load, blocked } = useResource((signal) =>
    records.product(route.params.id, filters.query, signal),
);

const product = computed(() => data.value?.data ?? null);

/*
 * Note 6's company label, in the header beside the brand and the active state.
 *
 * `source.companies` and not `selling_companies`: Odoo shares a product between the companies
 * of one database, so most products are pinned to none and draw no chip here at all, and that
 * is the honest answer — "which of my companies sell this" is a different question, derived
 * from the order lines, and the facts block below answers it in words. A chip taken from the
 * sellers would read as ownership of a record that has no owner.
 *
 * Empty unless the reader's scope covers more than one company: `composables/companyChips.js`.
 */
const { showCompanyChips } = useCompanyChips();
const headerCompanies = computed(() => (showCompanyChips.value ? product.value?.source?.companies ?? [] : []));

// V3 §21–§25's source company and source connection, as a quiet line in the facts block.
// The rationale, and why the two names are compared on the server, is on OrderDetailPage.
const sourceFacts = computed(() => {
    const source = product.value?.source;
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

    /*
     * V3 §25's "selling companies". Odoo shares most products across the companies of one
     * database, so `source.companies` is empty for them and this is the only row that answers
     * "whose product is this". It is drawn even when the answer is none, because "no company
     * has sold it yet" is a fact about the product and an absent row is not.
     *
     * Withheld and empty are kept apart: a reader without `sales.view` is told the figure
     * needs a permission rather than shown a blank, which would read as "nobody sells it".
     */
    const sellers = product.value?.selling_companies ?? [];
    rows.push({
        key: 'selling',
        label: t('recordSource.sellingCompanies'),
        value: product.value?.selling_companies_unavailable_reason
            ? t('recordSource.sellingCompaniesWithheld')
            : (sellers.length
                ? formatList(sellers.map((company) => company.name), locale.value)
                : t('recordSource.sellingCompaniesNone')),
    });

    return rows;
});
const performance = computed(() => product.value?.performance ?? null);
const available = computed(() => performance.value?.state === 'ok');
const period = computed(() => performance.value?.period ?? {});
const currency = computed(() => data.value?.meta?.currency ?? product.value?.currency ?? null);

/*
 * The reporting currency's precision, for the figures on this page that are stated in it: the
 * trend and the buyers list, both of which take one number for a whole series. The KPI tiles
 * carry their own `decimals` per figure and are left to it — passing a number there overrode
 * what the server said about each one.
 */
const reportingPlaces = computed(() => moneyDecimals(
    data.value?.meta?.currency_decimals,
    product.value?.currency_decimals,
));

/*
 * The detail endpoint returns a single on-hand figure as well as the warehouse split; the
 * per-location rows live on /stock, which this page links to rather than duplicating.
 */
const onHand = computed(() => product.value?.quantity_on_hand ?? null);

/** Each metric's own definition, by id, as the registry wrote it. */
const defs = computed(() =>
    Object.fromEntries((performance.value?.definitions ?? []).map((d) => [d.id, d])),
);

function label(id) {
    const def = defs.value[id];
    if (!def) return id;
    return locale.value === 'ar' ? def.label_ar : def.label;
}

/*
 * A percentage change is only shown where the two periods are the same length. Thirty days
 * set against twelve days of the month before produces a number that means nothing, and the
 * page says as much rather than leaving a silent gap.
 */
const comparable = computed(() => performance.value?.comparison?.comparable_length === true);

/*
 * A metric's movement, or nothing where there is none to state.
 *
 * Gated on the change channel, not on `percent`: the movement of a figure that is itself a
 * percentage — this page shows margin and return rate among them — arrives as points, and asking
 * only about `percent` would have hidden those badges outright. `favourable` comes off the row,
 * which is the registry's own verdict; the page no longer re-derives it from the definition.
 */
function change(id) {
    if (!comparable.value) return null;
    const row = performance.value?.change?.[id];
    if (!row || changeChannel(row) === null) return null;
    return {
        percent: row.percent,
        points: row.points,
        direction: row.direction ?? null,
        favourable: row.favourable ?? null,
    };
}

/** A quantity with the decimals it has: two and a half kilograms are neither two nor three. */
const quantity = (value) => formatNumber(value, { locale: locale.value, decimals: quantityDecimals(value) });

/** For the notes beneath a group of figures. One the reader may not see was not sent, and is not missing. */
const noted = (ids) => ids.filter((id) => defs.value[id]).map((id) => ({ label: label(id), of: () => period.value?.[id] ?? null }));

/** The reading of a metric as a line of text, with its unit where it has one. */
function reading(id) {
    const metric = period.value?.[id];
    if (!isAvailable(metric)) return null;

    const def = defs.value[id];
    const type = def?.value_type;

    if (type === 'percent' || type === 'ratio') {
        return { text: formatPercent(metric.value, { locale: locale.value }), unit: null };
    }

    const units = metric.meta?.units ?? [];
    const convertedFrom = metric.meta?.converted_from ?? [];

    return {
        text: quantity(metric.value),
        // Odoo records a unit of measure per line. Where a product has been sold in more
        // than one, §9 forbids presenting the sum as a meaningful piece count, so the units
        // are named instead of a single one being assumed.
        unit: units.length === 1 ? units[0] : null,
        mixedUnits: units.length > 1 ? units.join('، ') : null,
        unitUnknown: metric.meta?.units_unknown === true,
        // Several units of one category: the figure IS a sum, converted with Odoo's own
        // ratios, and says so rather than looking like a figure that needed no conversion.
        convertedUnits: convertedFrom.length > 1
            ? { to: metric.meta?.converted_to ?? units[0], from: convertedFrom.join('، ') }
            : null,
    };
}

/** The three figures that qualify the headline: how much moved, how often, to how many. */
const QUALIFIERS = ['qty_delivered', 'order_count', 'customer_count'];
const qualifiers = computed(() =>
    QUALIFIERS.filter((id) => defs.value[id]).map((id) => ({
        id,
        label: label(id),
        metric: period.value?.[id] ?? null,
        reading: reading(id),
        change: change(id),
    })),
);

/** What is left of the revenue once cost and discount are taken off it. One that is not there is not drawn, and why is said beneath. */
const EARNS = ['gross_profit', 'margin_percent', 'average_selling_price', 'discount_amount'];
const earns = computed(() =>
    EARNS.filter((id) => defs.value[id] && isAvailable(period.value?.[id])).map((id) => ({
        id,
        label: label(id),
        money: defs.value[id].value_type === 'money',
        metric: period.value[id],
        reading: reading(id),
        change: change(id),
    })),
);

/*
 * Gross profit is earned on the order lines that carry a cost recorded at the time of sale.
 * Where some lines do not, the figure covers less than the whole period and says so: a
 * margin quoted over an unknown share of trade is worse than no margin at all.
 */
const costCoverage = computed(() => {
    const meta = period.value?.gross_profit?.meta;
    if (!meta || meta.lines_with_cost === undefined) return null;
    const withCost = Number(meta.lines_with_cost ?? 0);
    const without = Number(meta.lines_without_cost ?? 0);
    if (without === 0) return t('products.costAll');
    return t('products.costSome', {
        with: formatNumber(withCost, { locale: locale.value, decimals: 0 }),
        total: formatNumber(withCost + without, { locale: locale.value, decimals: 0 }),
    });
});

/** A figure inside a sentence: its digits and unit kept together, and the word where it is an estimate. */
function told(metric, printed) {
    if (!isAvailable(metric)) return null;

    return isEstimate(metric) ? `${printed(metric)} (${t('metric.estimate')})` : printed(metric);
}

const goodsReturned = (metric) => {
    const units = metric.meta?.units ?? [];
    const digits = quantity(metric.value);

    return isolate(units.length === 1 ? `${digits} ${units[0]}` : digits);
};
const moneyReturned = (metric) => figure(
    formatDecimal(metric.value, { decimals: moneyDecimals(metric.decimals), locale: locale.value }),
    metric.currency ?? currency.value,
);

const RETURNS = ['returned_qty', 'returned_value', 'return_rate'];

/*
 * Returns as one sentence, because for most products the sentence is "none".
 *
 * None is said only where both figures are there, neither is an estimate and both are nought. A figure
 * that is not there is left out of the sentence, and why is said beneath it.
 */
const returns = computed(() => {
    const [goods, money, rate] = RETURNS.map((id) => period.value?.[id] ?? null);
    const none = [goods, money].every((metric) => metric?.state === 'ok' && decimalSign(metric.value) === 0);
    if (none) return { sentence: t('products.noReturns'), notes: [] };

    const qty = told(goods, goodsReturned);
    const value = told(money, moneyReturned);
    const share = told(rate, (metric) => isolate(formatPercent(metric.value, { locale: locale.value })));

    return {
        sentence: [
            qty && value && t('products.returnedLine', { qty, value }),
            qty && !value && t('products.returnedQuantity', { qty }),
            !qty && value && t('products.returnedValue', { value }),
            value && share && t('products.returnedShare', { rate: share }),
        ].filter(Boolean).join(' '),
        notes: noted(RETURNS),
    };
});

/** Revenue by bucket, in the shape TrendChart reads. */
const trend = computed(() =>
    (performance.value?.trend?.points ?? [])
        .filter((point) => isAvailable(point.revenue))
        .map((point) => ({ bucket: point.bucket, value: point.revenue.value, count: point.qty_delivered?.value })),
);

const partialBuckets = computed(() => performance.value?.trend?.partial_buckets ?? []);

/** The chart dashes its tail only when the tail itself is the short bucket. */
const partialFrom = computed(() => {
    const last = trend.value.length - 1;
    return partialBuckets.value.includes(last) ? last : null;
});

const shortBucketNote = computed(() => {
    if (!partialBuckets.value.length || !trend.value.length) return null;
    const grain = performance.value?.trend?.grain ?? null;
    const names = partialBuckets.value
        .map((index) => trend.value[index]?.bucket)
        .filter(Boolean)
        .map((bucket) => formatBucket(bucket, grain, locale.value, { long: true }));
    return names.length
        ? t('products.shortBuckets', { buckets: formatList(names, locale.value) })
        : null;
});

const buyers = computed(() =>
    (performance.value?.customers?.rows ?? []).map((row) => ({
        label: row.labels?.customer ?? '—',
        value: row.metrics?.revenue?.value ?? null,
        revenue: row.metrics?.revenue ?? null,
        count: row.metrics?.qty_delivered ?? null,
        id: row.keys?.customer ?? null,
    })),
);

/** For the notes beneath the buyers: what each took, and what it came to. */
const bought = computed(() => [
    { label: label('qty_delivered'), of: (row) => row.count },
    { label: label('revenue'), of: (row) => row.revenue },
]);

const warehouses = computed(() => performance.value?.warehouses ?? null);

/** The two readings of the stock, in the order they are drawn. */
const held = computed(() => ['available_quantity', 'stock_quantity'].map((id) => ({
    id,
    label: t(id === 'stock_quantity' ? 'products.onHand' : 'stock.available'),
    total: warehouses.value?.totals?.[id] ?? null,
    of: (row) => row.metrics?.[id] ?? null,
})));

const warehouseName = (row) => row.labels?.warehouse ?? '—';

const comparisonDates = computed(() => {
    const range = performance.value?.comparison?.range;
    if (!range?.start || !range?.end) return null;
    return `${formatDate(range.start, locale.value)} – ${formatDate(range.end, locale.value)}`;
});

const modeLabel = computed(() => {
    const written = performance.value?.comparison?.mode_label;
    if (!written) return null;
    return written[locale.value] ?? written.en;
});

onMounted(load);
watch(() => filters.query, () => load(), { deep: true });
watch(() => route.params.id, () => load());
</script>

<template>
    <PageBody>
        <StateBlock v-if="blocked" :state="error?.status === 404 ? 'missing' : state" page @retry="load" />
        <StateBlock v-else-if="!product" state="loading" page :rows="5" />

        <template v-else>
            <PageHeader :title="product.name" :subtitle="product.sku" show-range @open-filters="filterOpen = true">
                <template #actions>
                    <CompanyChip
                        v-for="company in headerCompanies"
                        :key="company.id"
                        :company="company"
                    />
                    <AskButton kind="product" :id="product.id" :label="product.name" />
                    <StatusChip v-if="product.brand" tone="brand" :label="product.brand.name" />
                    <StatusChip
                        :tone="product.active ? 'positive' : 'neutral'"
                        :label="product.active ? t('products.active') : t('products.inactive')"
                    />
                </template>
            </PageHeader>

            <template v-if="available">
                <!-- The answer to the page's question, set alone, with the three facts that
                     qualify it beside it. -->
                <section class="lede">
                    <div class="lede__main">
                        <p class="t-label lede__caption">{{ label('revenue') }}</p>
                        <p class="lede__figure"><MoneyText :metric="period.revenue" /></p>
                        <p v-if="change('revenue')" class="lede__change">
                            <ChangeBadge
                                :percent="change('revenue').percent"
                                :points="change('revenue').points"
                                :direction="change('revenue').direction"
                                :favourable="change('revenue').favourable"
                            />
                            <span class="lede__against">
                                {{ t('products.against', { period: modeLabel }) }}
                                <bdi v-if="comparisonDates" class="lede__dates">{{ comparisonDates }}</bdi>
                            </span>
                        </p>
                        <p v-else-if="!comparable" class="lede__change lede__change--muted">
                            {{ t('products.notComparable') }}
                        </p>
                    </div>

                    <dl class="lede__facts">
                        <div v-for="fact in qualifiers" :key="fact.id" class="fact">
                            <dt class="fact__label">{{ fact.label }}</dt>
                            <dd class="fact__value">
                                <span v-if="fact.reading" class="num">{{ fact.reading.text }}</span>
                                <span v-else class="fact__none">{{ t('metric.unavailable') }}</span>
                                <span v-if="fact.reading?.unit" class="fact__unit">{{ fact.reading.unit }}</span>
                                <EstimateMark :metric="fact.metric" />
                                <ChangeBadge
                                    v-if="fact.change"
                                    :percent="fact.change.percent"
                                    :points="fact.change.points"
                                    :direction="fact.change.direction"
                                    :favourable="fact.change.favourable"
                                />
                            </dd>
                            <dd v-if="fact.reading?.mixedUnits" class="fact__note">
                                {{ t('products.mixedUnits', { units: fact.reading.mixedUnits }) }}
                            </dd>
                            <dd v-else-if="fact.reading?.convertedUnits" class="fact__note">
                                {{
                                    t('products.convertedUnits', {
                                        to: fact.reading.convertedUnits.to,
                                        from: fact.reading.convertedUnits.from,
                                    })
                                }}
                            </dd>
                            <dd v-else-if="fact.reading?.unitUnknown" class="fact__note">{{ t('products.unitUnknown') }}</dd>
                        </div>
                    </dl>

                    <RowNotes class="lede__why" :figures="noted(['revenue', ...QUALIFIERS])" missing />
                </section>

                <!-- What is left of it. One bounded region, hairline-separated: these four
                     figures answer one question between them. -->
                <section v-if="earns.length" class="strip">
                    <h2 class="t-h3 strip__heading">{{ t('products.earns') }}</h2>
                    <div class="strip__row">
                        <div v-for="item in earns" :key="item.id" class="strip__cell">
                            <p class="strip__label">{{ item.label }}</p>
                            <p class="strip__value">
                                <MoneyText v-if="item.money" :metric="item.metric" />
                                <template v-else>
                                    <span class="num">{{ item.reading?.text ?? '—' }}</span>
                                    {{ ' ' }}<EstimateMark :metric="item.metric" />
                                </template>
                            </p>
                            <ChangeBadge
                                v-if="item.change"
                                :percent="item.change.percent"
                                :points="item.change.points"
                                :direction="item.change.direction"
                                :favourable="item.change.favourable"
                            />
                        </div>
                    </div>
                    <p v-if="costCoverage" class="strip__note">{{ costCoverage }}</p>
                    <p v-if="returns.sentence" class="strip__note">{{ returns.sentence }}</p>
                    <RowNotes class="strip__why" :figures="[...noted(EARNS), ...returns.notes]" missing />
                </section>
            </template>

            <StateBlock
                v-else-if="performance?.reason === 'not_permitted'"
                state="forbidden"
                :title="t('products.performanceForbidden')"
            />

            <Sheet>
                <SheetPart v-if="available && trend.length" :title="t('products.trend')" :note="currency" flush>
                <TrendChart
                    :points="trend"
                    :currency="currency"
                    :decimals="reportingPlaces"
                    :partial-from="partialFrom"
                    :grain="performance?.trend?.grain"
                    :label="label('revenue')"
                />
                <p v-if="shortBucketNote" class="note">{{ shortBucketNote }}</p>
                </SheetPart>

                <SheetPart
                    v-if="available && performance.customers?.available"
                    :title="t('products.buyers')"
                    :note="t('app.inCurrency', {
                        label: tn('products.ofCustomers', Number(performance.customers.total), { count: formatNumber(performance.customers.total, { locale, decimals: 0 }) }),
                        currency,
                    })"
                    flush
                >
                <BarList
                    :rows="buyers"
                    :currency="currency"
                    :decimals="reportingPlaces"
                    count-key="count"
                    count-label="products.unitsSold"
                    :empty-text="t('products.noBuyers')"
                />
                <RowNotes class="card__why" :figures="bought" :rows="buyers" :name-of="(row) => row.label" missing />
                </SheetPart>

                <SheetPart v-if="warehouses?.available && warehouses.rows.length" :title="t('products.byWarehouse')" flush>
                <table class="stock">
                    <thead>
                        <tr>
                            <th scope="col">{{ t('stock.warehouse') }}</th>
                            <th v-for="one in held" :key="one.id" scope="col" class="stock__figure">{{ one.label }}</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-for="row in warehouses.rows" :key="row.keys.warehouse">
                            <th scope="row"><bdi>{{ warehouseName(row) }}</bdi></th>
                            <td v-for="one in held" :key="one.id" class="stock__figure" :class="{ stock__muted: one.id !== 'stock_quantity' }">
                                <template v-if="!isAvailable(one.of(row))">{{ t('metric.unavailable') }}</template>
                                <span v-else class="num">{{ quantity(one.of(row).value) }}</span>
                                {{ ' ' }}<EstimateMark :metric="one.of(row)" />
                            </td>
                        </tr>
                    </tbody>
                    <tfoot v-if="warehouses.totals">
                        <tr>
                            <th scope="row">{{ t('stock.allWarehouses') }}</th>
                            <td v-for="one in held" :key="one.id" class="stock__figure" :class="{ stock__muted: one.id !== 'stock_quantity' }">
                                <template v-if="!isAvailable(one.total)">{{ t('metric.unavailable') }}</template>
                                <span v-else class="num">{{ quantity(one.total.value) }}</span>
                                {{ ' ' }}<EstimateMark :metric="one.total" />
                            </td>
                        </tr>
                    </tfoot>
                </table>
                <RowNotes class="card__why" :figures="held" :rows="warehouses.rows" :name-of="warehouseName" missing />

                <!-- The server's own sentence about what these quantities are, and the way to the same figures by
                     location. It carries a link, so it is a line of the part rather than a note behind a mark. -->
                <p class="note">
                    {{ locale === 'ar' ? warehouses.note_ar : warehouses.note }}
                    <OpenableLink :to="`/stock?product_id=${product.id}`" class="note__link">
                        {{ t('products.seeByLocation') }}
                    </OpenableLink>
                </p>
                </SheetPart>

                <!-- Where it is filed: the catalogue's own words about the thing, beside the parts rather than under
                     them, because nobody opens a product to read its unit of measure. -->
                <template #margin>
                    <p class="margin__title">{{ t('products.catalogue') }}</p>
                    <dl class="facts">
                    <div v-for="fact in sourceFacts" :key="fact.key"><dt>{{ fact.label }}</dt><dd><bdi>{{ fact.value }}</bdi></dd></div>
                    <div><dt>{{ t('products.sku') }}</dt><dd class="mono">{{ product.sku ?? '—' }}</dd></div>
                    <div><dt>{{ t('products.uom') }}</dt><dd>{{ product.unit ?? '—' }}</dd></div>
                    <div>
                        <dt>{{ t('products.price') }}</dt>
                        <dd><MoneyText :value="product.list_price" :currency="product.currency" :decimals="moneyDecimals(product.currency_decimals)" /></dd>
                    </div>
                    <div v-if="product.cost !== undefined">
                        <dt>{{ t('products.cost') }}</dt>
                        <dd><MoneyText
                            :value="product.cost"
                            :currency="product.cost_currency ?? product.currency"
                            :decimals="moneyDecimals(product.cost_currency_decimals, product.currency_decimals)"
                        /></dd>
                    </div>
                    <div v-if="onHand !== null">
                        <dt>{{ t('products.onHand') }}</dt>
                        <dd class="num">{{ quantity(onHand) }} {{ product.unit ?? '' }}</dd>
                    </div>
                        <div v-if="product.synced_at">
                            <dt>{{ t('freshness.lastUpdated') }}</dt>
                            <dd>{{ formatDate(product.synced_at, locale) }}</dd>
                        </div>
                    </dl>
                </template>
            </Sheet>

            <ProductMarketsCard v-if="auth.can('legal.view')" :product-id="product.id" />
        </template>

        <DateFilterSheet :open="filterOpen" @close="filterOpen = false" />
    </PageBody>
</template>

<style scoped>
/* The margin's own name, quieter than a part's: it heads facts, not figures. */
.margin__title { margin: 0 0 var(--space-3); font-size: var(--type-0); font-weight: 500; color: var(--text-3); }
/* The headline. A border and a change of surface, not a shadow: nothing here floats. */
.lede {
    display: grid;
    gap: var(--space-4);
    padding: var(--space-5);
    background: var(--surface);
    border-radius: var(--radius-xl);
}
@media (min-width: 900px) {
    .lede {
        grid-template-columns: minmax(0, 1fr) auto;
        align-items: start;
        gap: var(--space-6);
        padding: var(--space-5) var(--space-6);
    }
}
/* Beneath both halves, over the whole width. */
.lede__why { grid-column: 1 / -1; }
.lede__caption {
    margin: 0 0 var(--space-1);
    color: var(--text-muted);
}
.lede__figure {
    margin: 0;
    font-size: var(--type-6);
    line-height: var(--leading-tight);
    font-weight: 500;
    font-variant-numeric: tabular-nums;
}
.lede__change {
    margin: var(--space-2) 0 0;
    display: flex;
    align-items: baseline;
    gap: var(--space-2);
    flex-wrap: wrap;
    font-size: var(--type-1);
}
.lede__change--muted { color: var(--text-muted); }
.lede__against { color: var(--text-muted); }
.lede__dates { margin-inline-start: var(--space-1); font-variant-numeric: tabular-nums; }

.lede__facts {
    margin: 0;
    display: grid;
    gap: var(--space-3);
    padding-top: var(--space-1);
}
@media (min-width: 900px) {
    .lede__facts {
        grid-auto-flow: column;
        grid-auto-columns: minmax(8.5rem, max-content);
        gap: 0;
        border-inline-start: 1px solid var(--border);
    }
    .lede__facts > .fact {
        border-inline-start: 1px solid var(--border);
        padding-inline: var(--space-5);
    }
    .lede__facts > .fact:first-child {
        border-inline-start: 0;
        padding-inline-start: var(--space-6);
    }
    .lede__facts > .fact:last-child { padding-inline-end: 0; }
}
.fact__label { font-size: var(--type-0); font-weight: 500; color: var(--text-muted); margin: 0 0 var(--space-1); }
.fact__value {
    margin: 0;
    display: flex;
    align-items: baseline;
    gap: var(--space-2);
    font-size: var(--type-4);
    font-weight: 500;
    font-variant-numeric: tabular-nums;
}
.fact__unit { font-size: var(--type-0); font-weight: 500; color: var(--text-muted); }
.fact__none { font-size: var(--type-1); font-weight: 500; color: var(--text-muted); }
.fact__note { margin: var(--space-1) 0 0; font-size: var(--type-0); color: var(--text-subtle); }

/* The margin figures. One region, one heading, hairline between the columns. */
.strip {
    padding: var(--space-4) var(--space-5);
    background: var(--surface);
    border-radius: var(--radius-xl);
}
.strip__heading { margin: 0 0 var(--space-3); }
.strip__row {
    display: grid;
    gap: var(--space-4);
    grid-template-columns: repeat(auto-fit, minmax(150px, 1fr));
}
.strip__cell { border-inline-start: 1px solid var(--border); padding-inline-start: var(--space-4); }
.strip__cell:first-child { border-inline-start: 0; padding-inline-start: 0; }
.strip__label { margin: 0 0 var(--space-1); font-size: var(--type-0); font-weight: 500; color: var(--text-muted); }
.strip__value {
    margin: 0 0 var(--space-1);
    font-size: var(--type-4);
    line-height: var(--leading-head);
    font-weight: 500;
    font-variant-numeric: tabular-nums;
}
.strip__note { margin: var(--space-3) 0 0; font-size: var(--type-0); color: var(--text-muted); }
.strip__note + .strip__note { margin-top: var(--space-1); }
.strip__why,
.card__why { margin-top: var(--space-3); }

.facts {
    display: grid;
    gap: var(--space-3);
    grid-template-columns: repeat(auto-fit, minmax(160px, 1fr));
    margin: 0;
}
.facts dt { font-size: var(--type-0); font-weight: 500; color: var(--text-muted); margin-bottom: var(--space-1); }
.facts dd { margin: 0; font-size: var(--type-2); }

.stock { width: 100%; border-collapse: collapse; }
.stock th,
.stock td { padding: var(--space-2) 0; text-align: start; font-size: var(--type-1); }
.stock thead th {
    font-size: var(--type-0);
    font-weight: 500;
    color: var(--text-muted);
    border-bottom: 1px solid var(--border);
    padding-bottom: var(--space-2);
}
.stock tbody th { font-weight: 500; }
.stock tbody tr + tr th,
.stock tbody tr + tr td { border-top: 1px solid var(--border); }
.stock tfoot th,
.stock tfoot td {
    border-top: 1px solid var(--border-strong);
    font-weight: 500;
    padding-top: var(--space-2);
}
.stock__figure { text-align: end; font-variant-numeric: tabular-nums; }
.stock__muted { color: var(--text-muted); font-weight: 500; }

.note { margin: 0; font-size: var(--type-0); color: var(--text-muted); }
.note__link { color: var(--brand-ink); font-weight: 500; text-decoration: none; margin-inline-start: var(--space-2); }
</style>
