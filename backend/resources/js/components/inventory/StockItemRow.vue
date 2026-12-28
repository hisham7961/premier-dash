<script setup>
/*
 * One item of the stock register, read as a line: what it is, how much of it there is, and — on opening — where.
 *
 * Four columns under one head that names them once: the item, its shelf, what the shelf is worth, and how much is on it
 * in the item's own unit. The shelf is a bar: all of it is what is on hand, and what orders already hold is cut out of
 * its end. Every bar is as long as the next, because a kilogram and a unit have no length in common; what the bar tells
 * is how much of this item is spoken for, and the figures under it say so in numbers. An item of which nothing is
 * promised has a whole bar and no words under it.
 *
 * In a narrow window the columns stand under the name, and each figure says what it is.
 *
 * ## Why the row expands rather than linking away
 *
 * "وين وكم باقي" is a question about THIS item while reading a list of items. A page per item would answer it one
 * product at a time and lose the comparison, which is the thing the list is for. Opening in place keeps both — and
 * because the whole page's breakdown arrives in the same response, opening a row is not a request: a reader can open
 * five in a second and the screen does not go and fetch five times.
 *
 * A plain `<details>` rather than a managed open flag: the disclosure triangle, the keyboard behaviour and the
 * screen-reader semantics are the browser's, and a div with a click handler reimplements all three badly.
 */
import { computed } from 'vue';
import CompanyChip from '../CompanyChip.vue';
import FigureText from '../ui/FigureText.vue';
import ItemPlaces from './ItemPlaces.vue';
import { useI18n } from '../../i18n/index.js';
import { moneyDecimals } from '../../lib/money.js';
import { shareOf } from './places.js';

const props = defineProps({
    item: { type: Object, required: true },
    meta: { type: Object, default: null },
    /** Whether the company needs naming at all: with one company in view it is noise. */
    showCompany: { type: Boolean, default: false },
    /** What the name is, for whoever cannot see the line: the register's own word for one row. */
    nameLabel: { type: String, default: null },
    /** The currency the head of the list already carries: a figure in it is not followed by its code again. */
    currency: { type: String, default: null },
});

const { t } = useI18n();

/*
 * How many places to promise before the row is opened. Counted from the payload, including the one whose warehouse the
 * mirror could not name — a row that said "2 warehouses" and opened on three lines would be the breakdown
 * contradicting its own summary.
 */
const placeCount = computed(() => (Array.isArray(props.item?.places) ? props.item.places.length : 0));

/** The item's valuation, or the reason there is none. Absent entirely without the permission. */
const value = computed(() => props.item?.value ?? null);

/*
 * Said only where it adds something. Where nothing is reserved the two figures are the same number twice, and a line
 * that repeats itself hides the row where they differ — which is the only reason the second figure is here.
 */
const held = computed(() => {
    const onHand = props.item?.total?.on_hand;
    const free = props.item?.total?.free_to_use;

    return onHand === free || free === null || free === undefined ? null : free;
});

/** How much of the shelf is free, as a share of it. */
const free = computed(() => shareOf(props.item?.total?.free_to_use, props.item?.total?.on_hand));

/* What is not ordinary about the row. Stock the mirror could not place is the one thing that is. */
const standing = computed(() => (props.item?.has_unplaced_stock ? [t('stock.someUnplaced')] : []));
</script>

<template>
  <details class="item">
    <summary class="item__summary">
      <span class="item__name">
        <span class="item__called" dir="auto"><span v-if="nameLabel" class="sr-only">{{ nameLabel }}</span>{{ item.product?.name ?? '—' }}</span>
        <span class="item__under">
          <bdi v-if="item.product?.sku" class="num">{{ item.product.sku }}</bdi>
          <span>{{ t('stock.placesCount', { n: placeCount }) }}</span>
          <span v-for="word in standing" :key="word" class="item__standing">{{ word }}</span>
          <CompanyChip v-if="showCompany" :company-id="item.company_id" size="sm" />
        </span>
      </span>

      <span class="item__shelf">
        <span class="item__bar" aria-hidden="true"><span v-if="held === null || free > 0" class="item__free" :style="{ inlineSize: held === null ? '100%' : `${free}%` }" /></span>
        <span v-if="held !== null" class="item__under">
          <span>{{ t('stock.freeToUse') }} <FigureText :value="held" kind="quantity" /></span>
          <span v-if="item.total?.reserved">{{ t('stock.reserved') }} <FigureText :value="item.total.reserved" kind="quantity" /></span>
        </span>
      </span>

      <!-- What the stock is worth, where the reader may be told and the server could say. Stock Odoo never priced is not
           stock worth nothing: the cell is a dash, and the line under the count says once how many there are. -->
      <span v-if="value" class="item__worth figure-column">
        <span class="item__label">{{ t('stock.value') }}</span>
        <FigureText
          v-if="value.amount !== null"
          :value="value.amount"
          :currency="value.currency"
          :decimals="moneyDecimals(value.currency_decimals)"
          :show-currency="value.currency !== currency"
        />
        <template v-else-if="value.unavailable_reason === 'not_recorded'"><span aria-hidden="true">—</span><span class="sr-only">{{ t('stock.valueWithheld.not_recorded') }}</span></template>
        <span v-else class="item__why">{{ t(`stock.valueWithheld.${value.unavailable_reason}`) }}</span>
      </span>

      <span class="item__amount figure-column">
        <span class="sr-only">{{ t('stock.onHand') }}</span>
        <FigureText :value="item.total?.on_hand" kind="quantity" />
        <span v-if="item.unit" class="item__unit" dir="auto">{{ item.unit }}</span>
      </span>
    </summary>

    <ItemPlaces :item="item" :meta="meta" />
  </details>
</template>

<style scoped>
/*
 * No rule under a row: the Control Room holds rows apart with space and alignment, and the register keeps the one
 * hairline under its head (SYSTEM.md, 28 December). An open row takes a quiet ground instead, which says which of
 * them is being read without drawing a box inside a box.
 */
.item[open] { background: var(--up); border-radius: var(--corner-inner); }
/* The columns are the list's own (`--stock-columns`), so that its head and its rows cannot part. */
.item__summary {
    display: grid;
    grid-template-columns: var(--stock-columns);
    align-items: center;
    gap: var(--space-2) var(--space-5);
    padding: var(--space-3) var(--table-inset, var(--space-5));
    cursor: pointer;
    min-height: 44px;
}
/* The mark that says which way the row turns is the product's own, on every `summary` (`app.css`). */
.item__summary:hover { background: var(--up); }
.item__name { min-width: 0; }
.item__called { display: block; font-size: var(--type-2); font-weight: var(--weight-name); overflow-wrap: anywhere; }
.item__under { display: flex; flex-wrap: wrap; align-items: baseline; gap: 0 var(--space-3); min-width: 0; color: var(--text-3); font-size: var(--type-1); }
.item__under > span { white-space: nowrap; }
.item__standing { color: var(--text-2); }

.item__shelf { display: grid; gap: var(--space-1); min-width: 0; }
/* The whole shelf hatched is what is promised; what is free lies solid over its start. */
.item__bar { display: block; block-size: 12px; overflow: hidden; border-radius: var(--corner-pill); background: repeating-linear-gradient(135deg, var(--amber-hue) 0 2px, transparent 2px 6px); box-shadow: inset 0 0 0 1px var(--amber-hue); }
.item__free { display: block; block-size: 100%; border-radius: var(--corner-pill); background: linear-gradient(90deg, var(--amber-hue), var(--amber-lit)); }
[dir='rtl'] .item__free { background: linear-gradient(270deg, var(--amber-hue), var(--amber-lit)); }

.item__worth { text-align: var(--side-of-figures); font-size: var(--type-2); white-space: nowrap; }
.item__why { color: var(--text-3); white-space: normal; }
.item__label { display: none; color: var(--text-3); }
.item__amount { display: grid; grid-template-columns: minmax(0, 1fr) 4.75rem; align-items: baseline; gap: var(--space-2); font-size: var(--type-3); font-weight: var(--weight-name); text-align: var(--side-of-figures); white-space: nowrap; }
/*
 * The unit keeps a width of its own, so that the quantities of the rows line up at their point whatever they are
 * counted in — "Kilograms" is three times the width of "Hours", and without this the digits stepped in and out of
 * line down the register (SYSTEM.md: figures aligned at the point).
 */
.item__unit { overflow: hidden; text-overflow: ellipsis; font-size: var(--type-0); color: var(--text-3); text-align: start; }

/* Narrow: the name and the quantity share the first line, and the shelf and its worth stand under them. */
@media (max-width: 899px) {
    .item__summary { grid-template-columns: 1.25rem minmax(0, 1fr) auto; }
    .item__summary::before { grid-row: 1; }
    .item__name { grid-area: 1 / 2; }
    .item__amount { grid-area: 1 / 3; grid-template-columns: auto auto; align-self: start; }
    .item__shelf { grid-area: 2 / 2 / auto / -1; }
    .item__worth { grid-area: 3 / 2 / auto / -1; display: flex; justify-content: space-between; gap: var(--space-3); }
    .item__label { display: inline; }
}
</style>
