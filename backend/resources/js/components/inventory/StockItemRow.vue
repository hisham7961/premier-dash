<script setup>
/*
 * One item in the stock list: who owns it, how much there is, and — on opening — where.
 *
 * This is the row the owner's note asks for. Four things were missing from the quant list and
 * three of them are here:
 *
 *  - **Whose stock this is.** `CompanyChip` carries the company's name in the colour the owner
 *    chose for it, so a reading that spans several companies says whose each figure is instead
 *    of leaving two identically named products looking like duplicates of one another.
 *  - **What the number means.** The headline is on hand, and free to use sits beside it in
 *    words, because the two are different answers and a bare figure cannot say which it is. The
 *    full definitions are in the panel below, bound to the server's own registry keys.
 *  - **Where it is.** The row opens into `ItemPlaces`.
 *
 * ## Why the row expands rather than linking away
 *
 * "وين وكم باقي" is a question about THIS item while reading a list of items. A page per item
 * would answer it one product at a time and lose the comparison, which is the thing the list is
 * for. Opening in place keeps both — and because the whole page's breakdown arrives in the same
 * response, opening a row is not a request: a reader can open five in a second and the screen
 * does not go and fetch five times.
 *
 * A plain `<details>` rather than a managed open flag: the disclosure triangle, the keyboard
 * behaviour and the screen-reader semantics are the browser's, and a div with a click handler
 * reimplements all three badly.
 */
import { computed } from 'vue';
import CompanyChip from '../CompanyChip.vue';
import MoneyText from '../MoneyText.vue';
import StatusChip from '../StatusChip.vue';
import ItemPlaces from './ItemPlaces.vue';
import { useI18n } from '../../i18n/index.js';
import { formatNumber } from '../../lib/format.js';
import { moneyDecimals } from '../../lib/money.js';

const props = defineProps({
    item: { type: Object, required: true },
    meta: { type: Object, default: null },
    /** Whether the company needs naming at all: with one company in view it is noise. */
    showCompany: { type: Boolean, default: false },
});

const { t, locale } = useI18n();

const quantity = (value) => formatNumber(value, { locale: locale.value, decimals: 2 });

/*
 * How many places to promise before the row is opened. Counted from the payload, including the
 * one whose warehouse the mirror could not name — a row that said "2 warehouses" and opened on
 * three lines would be the breakdown contradicting its own summary.
 */
const placeCount = computed(() => (Array.isArray(props.item?.places) ? props.item.places.length : 0));

/** The item's valuation, or the reason there is none. Absent entirely without the permission. */
const value = computed(() => props.item?.value ?? null);
</script>

<template>
    <details class="item">
        <summary class="item__summary">
            <span class="item__identity">
                <span class="item__name" dir="auto">{{ item.product?.name ?? '—' }}</span>
                <span class="item__sub">
                    <span v-if="item.product?.sku" class="mono">{{ item.product.sku }}</span>
                    <CompanyChip v-if="showCompany" :company-id="item.company_id" size="sm" />
                </span>
            </span>

            <span class="item__figures">
                <span class="item__pair">
                    <span class="item__label">{{ t('stock.onHand') }}</span>
                    <span class="item__qty num">{{ quantity(item.total?.on_hand) }}</span>
                </span>
                <span class="item__pair">
                    <span class="item__label">{{ t('stock.freeToUse') }}</span>
                    <span class="item__free num">{{ quantity(item.total?.free_to_use) }}</span>
                </span>
                <span v-if="item.unit" class="item__unit" dir="auto">{{ item.unit }}</span>
                <!-- What the figure is worth, where the reader may be told and the server could
                     say. `unavailable_reason` is printed rather than a zero: stock Odoo never
                     priced, or priced in two currencies, is not stock worth nothing. -->
                <span v-if="value" class="item__value">
                    <MoneyText
                        v-if="value.amount !== null"
                        :value="value.amount"
                        :currency="value.currency"
                        :decimals="moneyDecimals(value.currency_decimals)"
                    />
                    <span v-else class="item__novalue">{{ t(`stock.valueWithheld.${value.unavailable_reason}`) }}</span>
                </span>
            </span>

            <span class="item__where">
                <StatusChip
                    v-if="item.has_unplaced_stock"
                    tone="warning"
                    :label="t('stock.someUnplaced')"
                />
                <span class="item__places">{{ t('stock.placesCount', { n: placeCount }) }}</span>
            </span>
        </summary>

        <ItemPlaces :item="item" :meta="meta" />
    </details>
</template>

<style scoped>
.item {
    border-bottom: 1px solid var(--border);
}
.item:last-child { border-bottom: 0; }

.item__summary {
    display: grid;
    grid-template-columns: auto minmax(0, 1fr);
    gap: var(--space-2) var(--space-3);
    align-items: center;
    padding: var(--space-3) var(--space-5);
    cursor: pointer;
    min-height: 44px;
}
/* The one hover tint in this client: `DataTable` paints a clickable row with it, and a row
   that opens is the same affordance. */
.item__summary:hover { background: var(--surface-sunken); }

@media (max-width: 899px) { .item__summary > :not(.item__identity) { grid-column: 2; } .item__where { justify-content: flex-start; } }
@media (min-width: 900px) {
    .item__summary { grid-template-columns: auto minmax(0, 1fr) auto 6rem; }
}

.item__identity {
    display: flex;
    flex-direction: column;
    gap: var(--space-1);
    min-width: 0;
}
.item__name {
    font-size: var(--type-1);
    font-weight: 500;
    overflow: hidden;
    text-overflow: ellipsis;
    white-space: nowrap;
}
.item__sub {
    display: flex;
    align-items: center;
    gap: var(--space-2);
    font-size: var(--type-0);
    color: var(--text-subtle);
}
.item__figures {
    display: flex;
    align-items: baseline;
    gap: var(--space-1) var(--space-3);
    flex-wrap: wrap;
}
.item__pair {
    display: flex;
    flex-direction: column;
    gap: 0;
}
.item__label {
    font-size: var(--type-0);
    color: var(--text-muted);
}
.item__qty {
    font-size: var(--type-2);
    font-weight: 500;
}
.item__free {
    font-size: var(--type-1);
    font-weight: 500;
    color: var(--text-muted);
}
.item__unit {
    font-size: var(--type-0);
    color: var(--text-subtle);
}
.item__value {
    font-size: var(--type-0);
    color: var(--text-muted);
}
.item__novalue { color: var(--text-subtle); }
.item__where {
    display: flex;
    align-items: center;
    gap: var(--space-2);
    justify-content: flex-end;
}
.item__places {
    font-size: var(--type-0);
    color: var(--text-subtle);
    white-space: nowrap;
}
/* What is counted stands under what is counted. */
@media (min-width: 900px) {
    .item__figures { display: grid; grid-template-columns: 7rem 8rem 5rem 9rem; }
    .item__value { text-align: end; }
}
</style>
