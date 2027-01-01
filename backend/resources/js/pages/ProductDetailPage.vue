<script setup>
/*
 * One product: does it earn, who takes it, and is there any of it left?
 *
 * The page leads with what it brought in, standing on the columns of its days, with how much moved, how often and to
 * how many beside the figure. Next to it is what is left of it, by warehouse: on the signal where it sells and the
 * shelf is empty. Then what remains of the revenue once cost and discount are taken off it, and who took it. The
 * catalogue's own words close the page, because nobody opens a product to read its unit.
 *
 * A figure that is an estimate carries that word wherever it stands, the sentence included, and what it rests on is
 * said beneath. One that is not there says why, and is never printed as nought.
 *
 * Every figure comes from the Business Intelligence engine with one filter — this product — so the revenue here and
 * the same question in the Data Explorer are the same number. The labels come with the figures, from the metric
 * registry, so adding a metric to the page is a server change and this file does not hold a second catalogue.
 */
import { computed, onMounted, ref, watch } from 'vue';
import { useRoute } from 'vue-router';
import OpenableLink from '../components/legal/OpenableLink.vue';
import PageBody from '../components/PageBody.vue';
import AskButton from '../components/AskButton.vue';
import DateFilterSheet from '../components/DateFilterSheet.vue';
import InBar from '../components/frame/InBar.vue';
import ScopePill from '../components/ScopePill.vue';
import DateRangePill from '../components/DateRangePill.vue';
import Bars from '../components/charts/Bars.vue';
import Columns from '../components/charts/Columns.vue';
import Share from '../components/records/Share.vue';
import RecordHead from '../components/layout/RecordHead.vue';
import Tile from '../components/layout/Tile.vue';
import RecordFacts from '../components/records/RecordFacts.vue';
import FigureText from '../components/ui/FigureText.vue';
import NoteLine from '../components/ui/NoteLine.vue';
import MoneyText from '../components/MoneyText.vue';
import ChangeBadge from '../components/ChangeBadge.vue';
import EstimateMark from '../components/EstimateMark.vue';
import RowNotes from '../components/RowNotes.vue';
import RecordAway from '../components/records/RecordAway.vue';
import StateBlock from '../components/StateBlock.vue';
import StatusChip from '../components/StatusChip.vue';
import CompanyChip from '../components/CompanyChip.vue';
import ProductMarketsCard from '../components/legal/products/ProductMarketsCard.vue';
import { figure, isolate } from '../components/figureText.js';
import { decimalSign, formatDecimal, formatPercent, moneyDecimals } from '../lib/money.js';
import { records } from '../api/endpoints.js';
import { useHighest } from '../composables/useHighest.js';
import { useResource } from '../composables/useResource.js';
import { useCompanyChips } from '../composables/companyChips.js';
import { useAuthStore } from '../stores/auth.js';
import { useFilterStore } from '../stores/filters.js';
import { useTerminologyStore } from '../stores/terminology.js';
import { useWindowName } from '../composables/useWindowName.js';
import { periodSaid } from '../lib/periodSaid.js';
import { whyMissing } from '../lib/figureNotes.js';
import { useI18n } from '../i18n/index.js';
import { formatBucket, formatFacts, formatList, formatNumber, formatDate, quantityDecimals } from '../lib/format.js';
import { changeChannel, isAvailable, isEstimate } from '../lib/metric.js';

const route = useRoute();
const auth = useAuthStore();
const filters = useFilterStore();
const { t, tn, locale } = useI18n();

const terminology = useTerminologyStore();
terminology.load();

const filterOpen = ref(false);

const { data, state, error, load, blocked } = useResource((signal) =>
    records.product(route.params.id, filters.query, signal),
);

const product = computed(() => data.value?.data ?? null);
/** The window is called after the record: a row of windows all reading "Products" is a row nobody can tell apart. */
useWindowName(() => [product.value?.name ?? null, terminology.term('product', t('products.name'))]);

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

/** The share of the revenue the cost leaves, where it is a part of a whole; a loss is told in its row and drawn as nothing. */
const marginRow = computed(() => earns.value.find(({ id }) => id === 'margin_percent') ?? null);
const left = computed(() => { const share = marginRow.value ? Number(marginRow.value.metric.value) : null; return share !== null && share >= 0 && share <= 100 ? share : null; });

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

/** What qualifies the figure that leads: how much moved, how often, to how many, each with how far it moved. */
const facts = computed(() => qualifiers.value.map((fact) => ({
    key: fact.id,
    label: fact.label,
    value: fact.reading === null ? t('metric.unavailable') : told(fact.metric, () => isolate([fact.reading.text, fact.reading.unit].filter(Boolean).join(' '))),
    change: fact.change,
})));

/** What a quantity is counted in, where that is not one unit the product has always been counted in. */
const unitNotes = computed(() => qualifiers.value.map(({ reading: read }) => {
    if (read?.mixedUnits) return t('products.mixedUnits', { units: read.mixedUnits });
    if (read?.convertedUnits) return t('products.convertedUnits', read.convertedUnits);

    return read?.unitUnknown ? t('products.unitUnknown') : null;
}));

/** Revenue by bucket. One the period does not cover in full is drawn as running and named beneath. */
const trend = computed(() =>
    (performance.value?.trend?.points ?? [])
        .filter((point) => isAvailable(point.revenue))
        .map((point) => ({ bucket: point.bucket, value: point.revenue.value })),
);
const COARSE = ['month', 'quarter', 'year'];
const columns = computed(() => {
    const grain = performance.value?.trend?.grain ?? 'day';

    return trend.value.map(({ bucket, value }, index) => ({
        key: bucket,
        name: COARSE.includes(grain) ? formatBucket(bucket, grain, locale.value, { long: true }) : formatDate(bucket, locale.value),
        short: formatBucket(bucket, grain, locale.value),
        value,
        ...(partialBuckets.value.includes(index) ? { kind: 'part' } : {}),
    }));
});
/** The day that brought most is the one that is written out. */
const atDay = useHighest(columns);

const partialBuckets = computed(() => performance.value?.trend?.partial_buckets ?? []);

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
    (performance.value?.customers?.rows ?? []).map((row, index) => ({
        key: row.keys?.customer ?? `row-${index}`,
        name: row.labels?.customer ?? '—',
        value: isAvailable(row.metrics?.revenue) ? row.metrics.revenue.value : null,
        revenue: row.metrics?.revenue ?? null,
        count: row.metrics?.qty_delivered ?? null,
        to: row.keys?.customer ? `/customers/${row.keys.customer}` : null,
    })),
);
/** How many of it they took, in words: a number of units only where the server could count them. */
const taken = (row) => (isAvailable(row.count) ? told(row.count, (metric) => tn('products.unitsSold', Number(metric.value), { n: quantity(metric.value) })) : null);
const buyersOf = computed(() => tn('products.ofCustomers', Number(performance.value?.customers?.total ?? 0), { count: formatNumber(performance.value?.customers?.total ?? 0, { locale: locale.value, decimals: 0 }) }));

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

/**
 * It was asked for in these days and there is none of it to send: that wants somebody. A thing Odoo keeps no stock of,
 * and one the reader may not see the stock of, says nothing here.
 */
const isOut = computed(() => product.value?.is_storable === true && onHand.value !== null && Number(onHand.value) <= 0
    && isAvailable(period.value?.order_count) && Number(period.value.order_count.value) > 0);
/** How much of what is on hand nobody has asked for yet, where the server states both. */
const freePart = computed(() => (isAvailable(held.value[0].total) && Number(onHand.value) > 0 ? Math.max(0, Number(held.value[0].total.value)) / Number(onHand.value) : null));
const inWarehouses = computed(() => (warehouses.value?.available ? warehouses.value.rows : []));
/** All of it in one place, and both figures known: the head has them already and names the place, and no table says them again. */
const isSpread = computed(() => inWarehouses.value.length > 1 || inWarehouses.value.some((row) => onHand.value === null || held.value.some((one) => !isAvailable(one.of(row)) || isEstimate(one.of(row)))));

/** What the catalogue says of it. A price and a cost each carry their own currency. */
const money = (value, code, decimals) => (value === null || value === undefined ? '—' : figure(formatDecimal(value, { decimals, locale: locale.value }), code));
const catalogue = computed(() => [
    { key: 'sku', label: t('products.sku'), value: product.value.sku ?? '—', isMark: Boolean(product.value.sku) },
    { key: 'unit', label: t('products.uom'), value: product.value.unit ?? '—' },
    { key: 'brand', label: t('products.brand'), value: product.value.brand?.name },
    { key: 'price', label: t('products.price'), value: money(product.value.list_price, product.value.currency, moneyDecimals(product.value.currency_decimals)) },
    product.value.cost !== undefined ? { key: 'cost', label: t('products.cost'), value: money(product.value.cost, product.value.cost_currency ?? product.value.currency, moneyDecimals(product.value.cost_currency_decimals, product.value.currency_decimals)) } : null,
    ...sourceFacts.value,
    { key: 'read', label: t('freshness.lastUpdated'), value: product.value.synced_at ? formatDate(product.value.synced_at, locale.value) : null },
].filter(Boolean));

/** Whether there is a wide column at all: a course of the days, or somebody who bought it. */
const hasSales = computed(() => available.value && (columns.value.length > 0 || Boolean(performance.value.customers?.available)));
/** With two or three buyers beside a table of warehouses the catalogue stands under the buyers, so that both columns end together. */
const isFew = computed(() => hasSales.value && isSpread.value && buyers.value.length < 4);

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
        <RecordAway v-if="blocked" kind="product" :state="state" :error="error" page back="/products" :list="terminology.term('products', t('products.title'))" @retry="load" />
        <StateBlock v-else-if="!product" state="loading" page :rows="5" />

        <template v-else>
            <InBar place="scope">
                <ScopePill />
                <DateRangePill @open="filterOpen = true" />
            </InBar>

            <RecordHead
                hue="amber"
                :kind="terminology.term('product', t('products.name'))"
                :name="product.name"
                :under="formatFacts([product.sku, product.brand?.name], locale) || null"
                :figure-label="available ? formatFacts([label('revenue'), periodSaid(data?.meta?.range, t, locale)], locale) : null"
                :told="available ? facts : []"
                :stands-in="isOut ? 'lime' : null"
                :stands="isOut ? 156 : 134"
            >
                <template v-if="available" #figure><FigureText :metric="period.revenue" reason /></template>
                <template v-if="available" #says>
                    <template v-if="change('revenue')"><ChangeBadge v-bind="change('revenue')" /> <span>{{ t('products.against', { period: modeLabel }) }} <bdi v-if="comparisonDates">{{ comparisonDates }}</bdi></span></template>
                    <span v-else-if="!comparable">{{ t('products.notComparable') }}</span>
                </template>
                <template v-if="onHand !== null" #standing>
                    <div class="left">
                        <p class="left__name">{{ t('products.onHand') }}</p>
                        <p class="left__figure"><FigureText :value="onHand" kind="quantity" /> <span v-if="product.unit" class="left__unit" dir="auto">{{ product.unit }}</span></p>
                        <p v-if="isOut" class="left__says">{{ t('products.soldOut') }}</p>
                        <Share v-else-if="freePart !== null" class="left__free" :of="freePart" hue="teal"><span class="left__unit">{{ t('stock.available') }} <FigureText :metric="held[0].total" kind="quantity" /></span></Share>
                        <OpenableLink :to="`/stock?product_id=${product.id}`" class="left__link">{{ t('products.seeByLocation') }}</OpenableLink>
                        <bdi v-if="inWarehouses.length === 1 && !isSpread" class="left__where">{{ warehouseName(inWarehouses[0]) }}</bdi>
                    </div>
                </template>
                <template #acts>
                    <CompanyChip v-for="company in headerCompanies" :key="company.id" :company="company" />
                    <!-- That it is still sold is the ordinary case and carries no word. -->
                    <StatusChip v-if="!product.active" tone="neutral" :label="t('products.inactive')" />
                    <AskButton kind="product" :id="product.id" :label="product.name" />
                </template>
            </RecordHead>
            <!-- Under the days sold it is said there. Without them nothing else would say why a figure of the head is not known. -->
            <template v-if="available && !columns.length">
                <NoteLine :notes="[...whyMissing(qualifiers, { t, locale }, [period.revenue]), ...unitNotes]" marked />
                <RowNotes :figures="noted(['revenue', ...QUALIFIERS])" />
            </template>

            <!--
                Two columns, each as long as what it holds: on the wide one what was sold day by day and who bought it, beside it what it
                leaves, where it lies and the catalogue. A product with one buyer has a short piece for him and no empty half beside a list.
            -->
            <div class="two" :class="{ 'two--one': !hasSales }">
                <div v-if="hasSales" class="two__side">
                    <Tile v-if="columns.length" rank="lead" :title="t('products.trend')" :period="periodSaid(data?.meta?.range, t, locale)">
                        <Columns v-model:at="atDay" :items="columns" :currency="currency" :decimals="reportingPlaces" :label="t('products.trend')" :height="236" />
                        <NoteLine :notes="[shortBucketNote, ...unitNotes]" />
                        <RowNotes :figures="noted(['revenue', ...QUALIFIERS])" missing />
                    </Tile>
                    <Tile v-if="available && performance.customers?.available" :title="t('products.buyers')" :period="buyersOf">
                        <Bars v-if="buyers.length" :items="buyers" :currency="currency" :decimals="reportingPlaces" :label="t('products.buyers')" ranked bare>
                            <template #figure="{ item }"><FigureText :metric="item.revenue" /></template>
                            <template #note="{ item }"><bdi>{{ taken(item) }}</bdi></template>
                        </Bars>
                        <p v-else class="none">{{ t('products.noBuyers') }}</p>
                        <RowNotes :figures="bought" :rows="buyers" :name-of="(row) => row.name" missing />
                    </Tile>
                    <Tile v-if="isFew" :title="t('products.catalogue')"><RecordFacts :facts="catalogue" /></Tile>
                </div>
                <div class="two__side">
                    <!-- Of what it was sold for, what is left once its cost is taken: the share as the block, what it comes to under it. -->
                    <Tile v-if="available && earns.length" :title="t('products.earns')" :hue="left === null ? null : 'violet'">
                        <template v-if="left !== null">
                            <p class="kept"><b class="big">{{ marginRow.reading.text }}</b> <span class="kept__of">{{ marginRow.label }} <EstimateMark :metric="marginRow.metric" /></span><ChangeBadge v-if="marginRow.change" v-bind="marginRow.change" /></p>
                            <span class="kept__bar" aria-hidden="true"><i :class="{ hatched: isEstimate(marginRow.metric) }" :style="{ inlineSize: `${left}%` }" /></span>
                        </template>
                        <dl class="earns">
                            <div v-for="item in earns.filter((one) => left === null || one !== marginRow)" :key="item.id">
                                <dt>{{ item.label }}</dt>
                                <dd class="figure-column">
                                    <MoneyText v-if="item.money" :metric="item.metric" />
                                    <template v-else><span class="num">{{ item.reading?.text ?? '—' }}</span>{{ ' ' }}<EstimateMark :metric="item.metric" /></template>
                                </dd>
                                <dd class="earns__moved"><ChangeBadge v-if="item.change" v-bind="item.change" /></dd>
                            </div>
                        </dl>
                        <NoteLine class="earns__notes" :notes="[returns.sentence, costCoverage]" />
                        <RowNotes :figures="[...noted(EARNS), ...returns.notes]" missing />
                    </Tile>
                    <StateBlock v-if="performance?.reason === 'not_permitted'" state="forbidden" :title="t('products.performanceForbidden')" />
                    <Tile v-if="isSpread" :title="t('stock.warehouse')">
                        <table class="left__places">
                            <thead>
                                <tr>
                                    <th scope="col">{{ t('stock.warehouse') }}</th>
                                    <th v-for="one in held" :key="one.id" scope="col">{{ one.label }}</th>
                                </tr>
                            </thead>
                            <tbody>
                                <tr v-for="row in inWarehouses" :key="row.keys.warehouse">
                                    <th scope="row"><bdi>{{ warehouseName(row) }}</bdi></th>
                                    <td v-for="one in held" :key="one.id"><FigureText :metric="one.of(row)" kind="quantity" /></td>
                                </tr>
                            </tbody>
                            <tfoot v-if="warehouses.totals && inWarehouses.length > 1">
                                <tr>
                                    <th scope="row">{{ t('stock.allWarehouses') }}</th>
                                    <td v-for="one in held" :key="one.id"><FigureText :metric="one.total" kind="quantity" /></td>
                                </tr>
                            </tfoot>
                        </table>
                        <RowNotes :figures="held" :rows="inWarehouses" :name-of="warehouseName" missing />
                        <template #foot>
                            <NoteLine :notes="[locale === 'ar' ? warehouses.note_ar : warehouses.note]" />
                        </template>
                    </Tile>
                    <Tile v-if="!isFew" :title="t('products.catalogue')"><RecordFacts :facts="catalogue" /></Tile>
                </div>
            </div>

            <ProductMarketsCard v-if="auth.can('legal.view')" :product-id="product.id" />
        </template>

        <DateFilterSheet :open="filterOpen" @close="filterOpen = false" />
    </PageBody>
</template>

<style scoped>
/* The signal stands for what wants somebody here; what is now on a chart is bone. */
:deep(.tile.tile) { --now: var(--bone); --on-now: var(--on-bone); --now-fill: var(--bone); }
/* What is noted here is read whole. */
:deep(.note__lines) { white-space: normal; }
.left { display: grid; grid-template-columns: auto minmax(0, 1fr); align-items: end; gap: 0 var(--space-6); }
.left__name { grid-column: 1 / -1; margin: 0; font-size: var(--type-2); font-weight: var(--weight-name); }
.left__figure { margin: 0; font-size: var(--type-6); font-weight: var(--weight-lead); line-height: var(--leading-tight); white-space: nowrap; }
.left__unit { color: var(--text-2); font-size: var(--type-1); font-weight: var(--weight-word); }
.left__free { max-inline-size: none; }
.left__says { margin: 0; font-size: var(--type-1); }
.left__places { inline-size: 100%; margin-block-start: var(--space-4); border-collapse: collapse; font-size: var(--type-1); }
.left__places th { padding-block: var(--space-2); font-weight: 400; text-align: start; }
.left__places thead th { color: var(--text-3); font-size: var(--type-0); border-block-end: 1px solid var(--line); }
.left__places :is(td, thead th:not(:first-child)) { padding-inline-start: var(--space-3); text-align: var(--side-of-figures); }
.left__places tfoot :is(th, td) { border-block-start: 1px solid var(--line); font-weight: 500; }
.left__where { color: var(--text-2); font-size: var(--type-1); text-align: end; }
.left__link { display: inline-flex; align-items: center; min-block-size: 36px; color: inherit; font-size: var(--type-1); text-decoration-line: underline; text-underline-offset: 4px; }
.two { display: grid; grid-template-columns: minmax(0, 1fr); gap: var(--frame-gap); }
.two__side { display: flex; flex-direction: column; gap: var(--frame-gap); min-inline-size: 0; }
.two__side > :last-child { flex: 1 1 auto; }
@media (min-width: 1000px) { .two:not(.two--one) { grid-template-columns: minmax(0, 7fr) minmax(0, 5fr); } }
.kept { display: flex; flex-wrap: wrap; align-items: baseline; gap: 0 var(--space-3); margin: 0; }
.kept b { font-size: var(--type-6); font-weight: var(--weight-lead); line-height: var(--leading-tight); }
.kept__of { font-size: var(--type-1); }
.kept__bar { display: block; block-size: 18px; margin-block: var(--space-3) var(--space-2); overflow: hidden; border-radius: var(--corner-pill); background: color-mix(in srgb, var(--on) 22%, transparent); }
.kept__bar i { display: block; block-size: 100%; --hatch-line: var(--on); border-radius: var(--corner-pill); }
.kept__bar i:not(.hatched) { background: var(--on); }
/* A name, its figure and how far it moved: the figures under each other, and the movements too. */
.earns { display: grid; grid-template-columns: minmax(0, 1fr) auto auto; margin: 0; }
.earns > div { display: grid; grid-column: 1 / -1; grid-template-columns: subgrid; align-items: baseline; column-gap: var(--space-4); padding-block: var(--space-3); }
.earns dt { color: var(--text-2); font-size: var(--type-1); }
.earns dd { margin: 0; font-weight: 500; text-align: var(--side-of-figures); }
.earns .earns__moved { font-size: var(--type-0); font-weight: 400; }
.earns__notes { margin-block-start: var(--space-3); }
.none { margin: 0; color: var(--text-2); font-size: var(--type-1); }
</style>
