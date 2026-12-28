<script setup>
/*
 * What one customer buys, on their own page.
 *
 * Note ٣, in the owner's words: "بدي تضيفلي خيار المنتجات، يعني لنعرف شو المنتجات اللي بسحبها أو
 * مهتم فيها — يعني إضافة: المنتجات، كل المنتجات اللي بياخذها بفواتيره." The three tabs beside this
 * one list documents; this one lists the goods inside them, so the question "what does this
 * customer actually take" stops being answered by opening invoices one at a time.
 *
 * ## It owns its own request
 *
 * Nothing here is fetched until the owner opens the tab — the page mounts this component on the
 * first switch to it and then keeps it — because a distributor's biggest customer has thousands
 * of invoice lines behind this answer and nobody should pay for them to read a phone number. The
 * aggregation itself is entirely server-side: every figure below arrives computed, and this file
 * formats and never calculates.
 *
 * ## Which period, and why the control exists
 *
 * The default is every invoice on file rather than the range in the page header, because "every
 * product he takes" is a fact about the customer and not about the month the page happens to be
 * filtered to — the segmentation panel on this same screen already makes that choice and says so.
 * The owner has an open question on it ("على مدة المُحدِّد المختارة، أم منذ بداية التعامل؟"), so
 * the control is here and the note under it names whichever is being read: a list that silently
 * followed, or silently ignored, the range picker above it would be read as the other one half
 * the time.
 *
 * ## What is not shown
 *
 * There is no total quantity. A customer who takes dressings by the box and powder by the
 * kilogram has no combined count, and the only honest thing a "total units" cell could hold is a
 * figure that is not one — so the footer totals the money and leaves the quantity column empty.
 * A single product's quantity can be unavailable for the same reason, and says so.
 */
import { computed, onMounted, ref, watch } from 'vue';
import UiSelect from '../UiSelect.vue';
import DataTable from '../DataTable.vue';
import EstimateMark from '../EstimateMark.vue';
import RowNotes from '../RowNotes.vue';
import StateBlock from '../StateBlock.vue';
import MoneyText from '../MoneyText.vue';
import CompanyChip from '../CompanyChip.vue';
import { records } from '../../api/endpoints.js';
import { useResource } from '../../composables/useResource.js';
import { useCompanyChips } from '../../composables/companyChips.js';
import { useFilterStore } from '../../stores/filters.js';
import { useTerminologyStore } from '../../stores/terminology.js';
import { useI18n } from '../../i18n/index.js';
import { formatPercent, moneyDecimals } from '../../lib/money.js';
import { formatDate, formatNumber, quantityDecimals } from '../../lib/format.js';
import { isAvailable, unavailableText } from '../../lib/metric.js';

const props = defineProps({
    /** The commercial identity in the URL, `<connectionId>:<odooId>`. */
    customerId: { type: String, required: true },
});

const filters = useFilterStore();
const { t, locale } = useI18n();

/*
 * What this business calls one of these — V3 §15. The same word the order and invoice lines are
 * headed with, so a services company reads "Service" here and on the documents behind it.
 */
const terminology = useTerminologyStore();
terminology.load();

/*
 * Whether a row says which company it belongs to — note 6's label, and the same rule every other
 * surface applies. A reader with one company, or one who has narrowed the switcher to a single
 * company, would get the identical chip on every row: a column spent on a word they already know.
 */
const { showCompanyChips } = useCompanyChips();

const basis = ref('all_time');

const { data, state, load, isLoading, blocked } = useResource((signal) =>
    records.customerProducts(props.customerId, { ...filters.query, basis: basis.value }, signal),
);

const rows = computed(() => data.value?.data ?? []);
const meta = computed(() => data.value?.meta ?? null);

const bases = computed(() => [
    { value: 'all_time', label: t('customers.products.basisAllTime') },
    { value: 'period', label: t('customers.products.basisPeriod') },
]);

/*
 * The figures are all in one reporting currency, so it is named once in the column heading
 * rather than repeated on every row — a finance column with no unit on it is the one thing this
 * screen may not have.
 */
const inCurrency = (label) => (meta.value?.currency
    ? t('app.inCurrency', { label, currency: meta.value.currency })
    : label);

const columns = computed(() => {
    const list = [
        { key: 'name', label: terminology.term('product', t('products.name')), primary: true },
    ];

    if (showCompanyChips.value) {
        list.push({ key: 'company', label: t('recordSource.company') });
    }

    list.push(
        { key: 'quantity', label: t('customers.products.quantity'), align: 'end', numeric: true },
        { key: 'value', label: inCurrency(t('customers.products.value')), align: 'end', numeric: true },
        { key: 'share', label: t('customers.products.share'), align: 'end', numeric: true },
        { key: 'last_invoice_date', label: t('customers.products.lastTaken'), nowrap: true },
    );

    return list;
});

/** For the notes beneath: the two figures of a row that may be an estimate or may not be there. */
const figures = computed(() => [
    { label: t('customers.products.quantity'), of: (row) => row.quantity },
    { label: t('customers.products.value'), of: (row) => row.value },
]);

/** The money total under the column it totals; `DataTable` renders it in a `tfoot`. */
const totals = computed(() => (meta.value?.total ? { value: meta.value.total } : null));

const withoutUnit = (metric) => metric?.meta?.units_unknown === true;

/** Said once beneath the table where it holds for every quantity in it, and else beside the row it is true of. */
const noUnits = computed(() => {
    const counted = rows.value.filter((row) => isAvailable(row.quantity));

    return counted.length > 0 && counted.every((row) => withoutUnit(row.quantity));
});

/** The unit a quantity is counted in, where it is honestly in one. See `UnitBasis` on the server. */
function unitOf(metric) {
    const units = metric?.meta?.units ?? [];
    if (units.length === 1) return units[0];

    return withoutUnit(metric) && !noUnits.value ? t('metric.unitUnknown') : null;
}

/*
 * The sentence under the control: which invoices are being read, then what they are read on.
 *
 * Assembled rather than one key per combination, because the parts are independently true — the
 * basis is the reader's choice and the tax basis is the page filter's — and a reader who changes
 * one should see one clause change.
 */
const notes = computed(() => {
    if (!meta.value) return [];

    return [
        meta.value.basis === 'period'
            ? t('customers.products.notePeriod')
            : t('customers.products.noteAllTime'),
        t('customers.products.sourceNote'),
        meta.value.tax_basis === 'including_tax'
            ? t('customers.products.taxIncluded')
            : t('customers.products.taxExcluded'),
        ...(noUnits.value ? [t('customers.products.unitsUnknown')] : []),
    ];
});

/** "The top 100 of 340", only where the list has actually been cut. */
const truncated = computed(() => {
    const shown = meta.value?.shown ?? 0;
    const products = meta.value?.products ?? 0;

    return products > shown
        ? t('customers.products.showing', {
            shown: formatNumber(shown, { locale: locale.value, decimals: 0 }),
            products: formatNumber(products, { locale: locale.value, decimals: 0 }),
        })
        : '';
});

/*
 * Lines on these invoices that no product accounts for — a courier charge typed in by hand, or a
 * product this mirror has not got a row for yet. Said out loud, because a reader comparing this
 * tab against the invoice total would otherwise go looking for a discrepancy that is explained
 * right here.
 */
const withoutProduct = computed(() => {
    const count = meta.value?.lines_without_product ?? 0;

    return count > 0
        ? t('customers.products.withoutProduct', { count: formatNumber(count, { locale: locale.value, decimals: 0 }) })
        : '';
});

/*
 * The one refusal this endpoint can answer with: more products than the engine will rank by value
 * in one pass. The list is empty rather than partial, and this says why — an empty table with no
 * reason reads as "this customer buys nothing", which is the opposite of what it means.
 */
const tooLarge = computed(() => (meta.value?.unavailable_reason === 'result_too_large'
    ? t('customers.products.tooLarge', {
        ceiling: formatNumber(meta.value?.ceiling, { locale: locale.value, decimals: 0 }),
    })
    : ''));

onMounted(load);
watch(basis, () => load());
watch(() => props.customerId, () => load());
/*
 * The period filter, which matters to this panel only while the reader is on the period basis —
 * but the request is remade either way. The alternative is remembering, per basis, whether the
 * data in hand was fetched under the current range, which is state to get wrong for the sake of
 * one query the server answers from the same aggregate.
 */
watch(() => filters.query, () => load(), { deep: true });
</script>

<template>
    <!--
        No card of its own: this panel is rendered inside the tabbed card on the customer's page,
        where the three document tables sit, so it supplies that card's own head-then-body shape
        rather than a second card inside the first.
    -->
    <div class="products">
        <div class="products__head">
            <UiSelect
                class="products__basis"
                :model-value="basis"
                :options="bases"
                :aria-label="t('customers.products.basisLabel')"
                @update:model-value="basis = $event"
            />
            <p v-for="note in notes" :key="note" class="note">{{ note }}</p>
            <p v-if="withoutProduct" class="note">{{ withoutProduct }}</p>
            <p v-if="truncated" class="note">{{ truncated }}</p>
            <p v-if="tooLarge" class="note note--caution">{{ tooLarge }}</p>
        </div>

        <StateBlock v-if="blocked" :state="state" @retry="load" />

        <template v-else>
            <DataTable
                :columns="columns"
                :rows="rows"
                row-key="product_id"
                :loading="isLoading && !rows.length"
                :empty-text="t('customers.products.empty')"
                :totals="totals"
                :totals-label="t('customers.products.total')"
                @retry="load"
            >
                <template #cell-name="{ row }">
                    <!-- dir="auto", because a Latin product name inside an Arabic table otherwise
                         has its trailing punctuation moved to the other end. -->
                    <span class="name" dir="auto">{{ row.name }}</span>
                    <span v-if="row.sku" class="name__sku" dir="ltr">{{ row.sku }}</span>
                </template>

                <template #cell-company="{ row, isTotal }">
                    <template v-if="!isTotal">
                        <!-- One chip per company that billed this product to this customer. A
                             hospital that buys the same dressing from two of the owner's
                             companies gets both, rather than the row claiming one of them. -->
                        <CompanyChip
                            v-for="id in row.company_ids ?? []"
                            :key="id"
                            :company-id="id"
                            size="sm"
                            :labelled="false"
                        />
                    </template>
                </template>

                <template #cell-quantity="{ row, isTotal }">
                    <!-- Nothing in the footer: see the note at the top of this file on why there
                         is no total quantity. -->
                    <template v-if="!isTotal">
                        <template v-if="isAvailable(row.quantity)">
                            {{ formatNumber(row.quantity.value, { locale, decimals: quantityDecimals(row.quantity.value) }) }}
                            <span v-if="unitOf(row.quantity)" class="unit">{{ unitOf(row.quantity) }}</span>
                            <!-- An estimate is never printed bare. A mirror part-way through the
                                 full resynchronisation answers `estimated` for a product whose
                                 rows are only partly classified, and the figure can be up to
                                 three times the truth. Why is said beneath the table as well. -->
                            {{ ' ' }}<EstimateMark :metric="row.quantity" />
                        </template>
                        <span v-else class="unavailable" :title="unavailableText(row.quantity, t, locale)">—</span>
                    </template>
                </template>

                <template #cell-value="{ row }">
                    <MoneyText
                        v-if="isAvailable(row.value)"
                        :metric="row.value"
                        :decimals="moneyDecimals(row.value.decimals, meta?.currency_decimals)"
                        :show-currency="false"
                    />
                    <span v-else class="unavailable" :title="unavailableText(row.value, t, locale)">—</span>
                </template>

                <template #cell-share="{ row, isTotal }">
                    <!-- Null where the share has no answer — an unconvertible value, or a customer
                         whose credit notes cancel their invoices and so has no spend to take a
                         share of. Never a zero standing in for one. -->
                    <template v-if="!isTotal">
                        {{ row.share_percent === null || row.share_percent === undefined
                            ? '—'
                            : formatPercent(row.share_percent, { locale, decimals: 1 }) }}
                    </template>
                </template>

                <template #cell-last_invoice_date="{ row, isTotal }">
                    <template v-if="!isTotal">{{ formatDate(row.last_invoice_date, locale) }}</template>
                </template>
            </DataTable>

            <RowNotes class="products__notes" :figures="figures" :rows="rows" :name-of="(row) => row.name" missing />
        </template>
    </div>
</template>

<style scoped>
/*
 * The head is padded and the table is not, because the card around this panel is `:padded="false"`
 * so that `DataTable` can run to its edges — the same arrangement the three document tabs have.
 * The bottom border is what separates the two without a second card's worth of chrome.
 */
.products__head {
    padding: 0 var(--space-5) var(--space-4);
    border-bottom: 1px solid var(--border);
}
.products__notes { padding: var(--space-4) var(--space-5); }
.note {
    margin: var(--space-2) 0 0;
    font-size: var(--type-0);
    color: var(--text-muted);
}
/* The same note in the tone that says something did not go as asked. The sentence carries the
   whole meaning on its own, so a reader who cannot see the colour loses nothing. */
.note--caution { color: var(--warning-text); }
.products__basis { max-width: 320px; }
.name { font-weight: 500; }
.name__sku {
    margin-inline-start: var(--space-2);
    font-size: var(--type-0);
    color: var(--text-muted);
    font-family: var(--font-mono);
}
/* The unit sits with the figure rather than in a column of its own: most catalogues have one
   unit, and a column that reads "Unit" forty times down a table earns nothing. */
.unit {
    margin-inline-start: var(--space-1);
    font-size: var(--type-0);
    color: var(--text-muted);
}
.unavailable {
    color: var(--text-muted);
    cursor: help;
}
</style>
