<script setup>
/*
 * One item of the stock register, read as a line: what it is, how much of it there is, and — on opening — where.
 *
 * The line says the two things that decide whether this is the row somebody wants: the item's name, and how much is on
 * hand, in the item's own unit. Under them stand what it is filed by, what the stock is worth, how many places hold it,
 * and **free to use only where it differs from what is on hand**. Both figures were printed on every row before, each
 * under a label of its own, so twenty-five rows carried fifty labels and the rows where something is actually reserved
 * looked like all the others.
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
import RowLine from '../layout/RowLine.vue';
import ItemPlaces from './ItemPlaces.vue';
import { useI18n } from '../../i18n/index.js';
import { moneyDecimals } from '../../lib/money.js';

const props = defineProps({
    item: { type: Object, required: true },
    meta: { type: Object, default: null },
    /** Whether the company needs naming at all: with one company in view it is noise. */
    showCompany: { type: Boolean, default: false },
    /** What the name is, for whoever cannot see the line: the register's own word for one row. */
    nameLabel: { type: String, default: null },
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

/* What is not ordinary about the row. Stock the mirror could not place is the one thing that is. */
const standing = computed(() => (props.item?.has_unplaced_stock ? [t('stock.someUnplaced')] : []));
</script>

<template>
  <details class="item">
    <summary class="item__summary">
      <RowLine
        class="item__line"
        :name="item.product?.name ?? '—'"
        :name-label="nameLabel"
        :mark="item.product?.sku ?? null"
        :standing="standing"
        :figure-label="t('stock.onHand')"
      >
        <span class="item__amount">
          <FigureText :value="item.total?.on_hand" kind="quantity" />
          <span v-if="item.unit" class="item__unit" dir="auto">{{ item.unit }}</span>
        </span>

        <template #under>
          <span v-if="held !== null" class="item__free">
            {{ t('stock.freeToUse') }} <FigureText :value="held" kind="quantity" />
          </span>
          <!-- What the stock is worth, where the reader may be told and the server could say. `unavailable_reason` is
               printed rather than a zero: stock Odoo never priced, or priced in two currencies, is not stock worth
               nothing. -->
          <span v-if="value" class="item__value">
            <FigureText
              v-if="value.amount !== null"
              :value="value.amount"
              :currency="value.currency"
              :decimals="moneyDecimals(value.currency_decimals)"
            />
            <span v-else>{{ t(`stock.valueWithheld.${value.unavailable_reason}`) }}</span>
          </span>
          <span class="item__places">{{ t('stock.placesCount', { n: placeCount }) }}</span>
          <CompanyChip v-if="showCompany" :company-id="item.company_id" size="sm" />
        </template>
      </RowLine>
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

.item__summary {
    display: flex;
    align-items: baseline;
    gap: var(--space-3);
    padding: var(--space-3) var(--table-inset, var(--space-5));
    cursor: pointer;
    min-height: 44px;
}
/* The mark that says which way the row turns is the product's own, on every `summary` (`app.css`). */
.item__line { flex: 1 1 auto; min-width: 0; }
.item__amount { display: inline-flex; align-items: baseline; gap: var(--space-2); }
/* The one hover tint in this client: a row that opens is the same affordance as a row that leads somewhere. */
.item__summary:hover { background: var(--up); }

/*
 * The unit keeps a width of its own, so that the quantities of the rows line up at their point whatever they are
 * counted in — "Kilograms" is three times the width of "Hours", and without this the digits stepped in and out of
 * line down the register (SYSTEM.md: figures aligned at the point).
 */
.item__unit { min-inline-size: 4.75rem; font-size: var(--type-0); color: var(--text-3); }
.item__free, .item__value, .item__places { white-space: nowrap; }
</style>
