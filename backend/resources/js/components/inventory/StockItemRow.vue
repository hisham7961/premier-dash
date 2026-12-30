<script setup>
/*
 * One item of the stock register, read as a line: what it is, how much of it there is, and — on opening — where.
 *
 * Four columns under one head that names them once: the item, where it lies, what that is worth, and how much there is
 * of it in the item's own unit. Where it lies is a bar cut by its places, each in the hue its shelf has in the drawing of
 * the page, and at the end of each what orders hold there is hatched; the places stand by name under it with how much
 * lies in them. So "where is it, and how much is left" is read down the list and no row has to be opened for it. Every
 * bar is as long as the next, because a kilogram and a unit have no length in common.
 *
 * Opened, a row tells the shelves within each place. In a narrow window the columns stand under the name, and each figure says what it is.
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
import { isUnplaced, placeKey, placesOf, shareOf } from './places.js';

const props = defineProps({
    item: { type: Object, required: true },
    meta: { type: Object, default: null },
    /** Whether the company needs naming at all: with one company in view it is noise. */
    showCompany: { type: Boolean, default: false },
    /** What the name is, for whoever cannot see the line: the register's own word for one row. */
    nameLabel: { type: String, default: null },
    /** The currency the head of the list already carries: a figure in it is not followed by its code again. */
    currency: { type: String, default: null },
    /** The hue a place has on this page. */
    hueOf: { type: Function, default: () => null },
});

const { t } = useI18n();

const MOST_NAMED = 3;
/** Each place with its part of the item, and how much of that part orders hold. */
const places = computed(() => placesOf(props.item).map((place) => ({
    key: placeKey(place),
    name: isUnplaced(place) ? t('stock.unplaced') : place.warehouse.name,
    held: place.on_hand,
    share: shareOf(place.on_hand, props.item?.total?.on_hand),
    promised: shareOf(place.reserved, place.on_hand),
    hue: props.hueOf(place),
})));
const named = computed(() => (places.value.length > MOST_NAMED + 1 ? places.value.slice(0, MOST_NAMED) : places.value));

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
          <span v-for="word in standing" :key="word" class="item__standing">{{ word }}</span>
          <CompanyChip v-if="showCompany" :company-id="item.company_id" size="sm" />
        </span>
      </span>

      <span class="item__shelf">
        <span class="item__bar" aria-hidden="true"><i v-for="place in places.filter(({ share }) => share > 0)" :key="place.key" :class="place.hue ? `hue-${place.hue}` : null" :style="{ flexGrow: place.share }"><b :style="{ inlineSize: `${100 - place.promised}%` }" /></i></span>
        <span class="item__under">
          <span v-for="place in named" :key="place.key" class="item__place" :class="place.hue ? `hue-${place.hue}` : null"><i aria-hidden="true" /><bdi>{{ place.name }}</bdi> <FigureText :value="place.held" kind="quantity" /></span>
          <span v-if="named.length < places.length">{{ t('stock.morePlaces', { n: places.length - named.length }) }}</span>
          <span v-if="places.length === 0">{{ t('stock.noPlaces') }}</span>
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
        <span v-if="held !== null" class="item__free"><span v-if="item.total?.reserved">{{ t('stock.reserved') }} <FigureText :value="item.total.reserved" kind="quantity" /></span> <span>{{ t('stock.freeToUse') }} <FigureText :value="held" kind="quantity" /></span></span>
      </span>
    </summary>

    <ItemPlaces :item="item" :meta="meta" :hue-of="hueOf" />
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
/* A piece for each place, its solid part free and the end of it hatched: what orders hold there. */
.item__bar { display: flex; gap: var(--space-1); block-size: 14px; }
.item__bar i { flex: 1 1 0; min-inline-size: 6px; overflow: hidden; border-radius: var(--corner-mark); background: repeating-linear-gradient(135deg, var(--hue, var(--text-3)) 0 2px, transparent 2px 6px); box-shadow: inset 0 0 0 1px var(--hue, var(--text-3)); }
.item__bar i:first-child { border-start-start-radius: var(--corner-pill); border-end-start-radius: var(--corner-pill); }
.item__bar i:last-child { border-start-end-radius: var(--corner-pill); border-end-end-radius: var(--corner-pill); }
.item__bar b { display: block; block-size: 100%; background: var(--hue, var(--text-3)); }
.item__place i { display: inline-block; inline-size: 8px; block-size: 8px; margin-inline-end: var(--space-1); border-radius: var(--corner-mark); background: var(--hue, var(--text-3)); }
.item__place :deep(.fig) { color: var(--text-2); font-weight: var(--weight-name); }
.item__free { grid-column: 1 / -1; display: flex; flex-wrap: wrap; justify-content: flex-end; gap: 0 var(--space-3); font-size: var(--type-0); font-weight: var(--weight-text); color: var(--text-3); }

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
    .item__summary { grid-template-columns: 1.25rem minmax(0, 1fr) auto auto; column-gap: var(--space-2); }
    .item__summary::before { grid-row: 1; }
    .item__name { grid-area: 1 / 2; }
    .item__amount { display: contents; }
    .item__amount > :not(.item__free) { grid-row: 1; align-self: start; }
    .item__amount > .item__unit { padding-block-start: var(--space-1); }
    .item__shelf { grid-area: 2 / 2 / auto / -1; }
    .item__amount > .item__free { grid-area: 3 / 2 / auto / -1; justify-content: space-between; font-size: var(--type-1); }
    .item__worth { grid-area: 4 / 2 / auto / -1; display: flex; justify-content: space-between; gap: var(--space-3); font-size: var(--type-1); }
    .item__label { display: inline; }
}
</style>
