<script setup>
/*
 * Where one item's stock is, and how much is left in each place.
 *
 * The owner's note, in his own words: *"المخازن والمجموع من الصنف. طريقة ظهور البيانات كأنها
 * جامدة وحادة — لازم يكون عارفين هذا الصنف وين وكم باقي."* The quant list answered that only by
 * being scrolled and added up by eye, and a page boundary in the middle of a product made even
 * that wrong.
 *
 * So this is the item's own panel: every warehouse it is held in, with a bar for its share of
 * the total and the locations inside it beneath that. The bar is an aid and never the figure —
 * `DESIGN_SYSTEM.md` makes that the rule for every meter in this client, and here it is also a
 * correctness matter: the number printed is the server's decimal string, and the bar is an
 * integer percentage that cannot be mistaken for it.
 *
 * ## Three figures, each said rather than implied
 *
 * On hand, reserved and free to use are different answers, and a column headed with a figure and
 * no statement of which of the three it is was the complaint. Each is labelled, and the panel
 * carries `MetricNotes` bound to the registry keys the server names in `meta.figures` — so the
 * definition a reader opens is the one the query engine computes from, not prose written here.
 *
 * ## Absence
 *
 * A warehouse this item is not listed under holds no stock position in the mirror. That is not
 * the same claim as "zero on the shelf", so no row is drawn for it: Odoo writes no quant for a
 * product that has never been in a location and deletes the quant when the last unit leaves.
 * What the panel does instead is say how many of the reader's warehouses it IS naming, so the
 * breakdown cannot be read as exhaustive when it is not. A place whose warehouse the mirror
 * could not resolve is the opposite case — real stock, unknown branch — and it is shown, named
 * as unplaced, because dropping it would make the parts stop adding to the whole.
 */
import { computed } from 'vue';
import StatusChip from '../StatusChip.vue';
import { coverage, hasUsefulLocations, isUnplaced, placeKey, placesOf, shareOf } from './places.js';
import { useI18n } from '../../i18n/index.js';
import { formatDay, formatNumber, quantityDecimals } from '../../lib/format.js';

const props = defineProps({
    /** One row of `GET /inventory/by-item`. */
    item: { type: Object, required: true },
    /** That response's `meta`, for the warehouse count and the registry keys. */
    meta: { type: Object, default: null },
    /** The hue a place has on this page, where the page gives it one. */
    hueOf: { type: Function, default: () => null },
});

const { t, locale } = useI18n();

const places = computed(() => placesOf(props.item));
const held = computed(() => coverage(props.item, props.meta));

const quantity = (value) => formatNumber(value, { locale: locale.value, decimals: quantityDecimals(value) });

/** The unit, appended only where the mirror knows one: a guessed unit is worse than none. */
const withUnit = (value) => {
    const figure = quantity(value);

    return props.item?.unit ? `${figure} ${props.item.unit}` : figure;
};
</script>

<template>
    <section class="places">
        <!-- The row above has the total, what is held of it and what is free. Here each place stands beside the next, with what lies where in it. -->
        <ul v-if="places.length" class="places__list">
            <li v-for="place in places" :key="placeKey(place)" class="place" :class="hueOf(place) ? `hue-${hueOf(place)}` : null">
                <p class="place__top">
                    <span class="place__name" dir="auto"><i aria-hidden="true" />{{ isUnplaced(place) ? t('stock.unplaced') : place.warehouse.name }}</span>
                    <span v-if="!isUnplaced(place) && place.warehouse.code" class="place__code mono">{{ place.warehouse.code }}</span>
                    <span class="place__qty num">{{ withUnit(place.on_hand) }}</span>
                </p>
                <p class="place__meta">
                    <span v-if="Number(place.reserved) > 0">{{ t('stock.reservedHere', { n: quantity(place.reserved) }) }}</span>
                    <span v-if="place.lot_count > 0">{{ t('stock.lotsHere', { n: place.lot_count }) }}</span>
                    <span v-if="place.counted_at">{{ t('stock.countedOn', { date: formatDay(place.counted_at, locale) }) }}</span>
                </p>

                <!-- Why unplaced stock is here at all, said where the reader meets it rather than in a note at the bottom of the page. -->
                <p v-if="isUnplaced(place)" class="place__note">{{ t('stock.unplacedWhy') }}</p>

                <ul v-if="hasUsefulLocations(place)" class="locations">
                    <li v-for="(location, index) in place.locations" :key="location.id ?? `l${index}`" class="location">
                        <span dir="auto">{{ location.name ?? t('stock.locationUnnamed') }}</span>
                        <span class="num">{{ quantity(location.on_hand) }}</span>
                        <span class="location__bar" aria-hidden="true"><i :style="{ inlineSize: `${shareOf(location.on_hand, place.on_hand)}%` }" /></span>
                    </li>
                </ul>
            </li>
        </ul>

        <!-- Not an empty state for "no stock": the row is only shown because the item has a position, so places with nothing in them means
             the mirror has no location for any of it. Saying which is the difference between a gap and a figure. -->
        <StatusChip v-else tone="warning" :label="t('stock.noPlaces')" />

        <!-- How much of the breakdown this is. Printed only when the payload says how many warehouses there are; the number of places is not
             an answer to that question. -->
        <p v-if="held" class="places__coverage">{{ t('stock.heldInWarehouses', { named: held.named, total: held.total }) }}</p>
    </section>
</template>

<style scoped>
.places { display: grid; gap: var(--space-4); padding: var(--space-2) var(--table-inset, var(--space-5)) var(--space-5); }
.places__list, .locations { margin: 0; padding: 0; list-style: none; }
.places__list { display: grid; grid-template-columns: repeat(auto-fit, minmax(min(100%, 280px), 1fr)); gap: var(--space-5) var(--space-6); }
.places__coverage { margin: 0; font-size: var(--type-0); color: var(--text-3); }
.place { min-width: 0; }
.place p { margin: 0; }
.place__top { display: flex; flex-wrap: wrap; align-items: baseline; gap: 0 var(--space-2); }
.place__name { font-size: var(--type-2); font-weight: var(--weight-name); overflow-wrap: anywhere; }
.place__name i { display: inline-block; inline-size: 10px; block-size: 10px; margin-inline-end: var(--space-2); border-radius: var(--corner-mark); background: var(--hue, var(--line)); }
.place__code { font-size: var(--type-0); color: var(--text-3); }
.place__qty { margin-inline-start: auto; font-size: var(--type-3); font-weight: var(--weight-name); }
.place__meta { display: flex; flex-wrap: wrap; gap: 0 var(--space-3); font-size: var(--type-0); color: var(--text-3); }
.place__note { font-size: var(--type-1); line-height: var(--leading-body); color: var(--watch); }
.locations { display: grid; gap: var(--space-2); margin-block-start: var(--space-3); }
.location { display: grid; grid-template-columns: minmax(0, 1fr) auto; gap: var(--space-1) var(--space-3); font-size: var(--type-1); color: var(--text-2); overflow-wrap: anywhere; }
.location__bar { grid-column: 1 / -1; block-size: 4px; border-radius: var(--corner-pill); background: var(--line); }
.location__bar i { display: block; block-size: 100%; border-radius: inherit; background: var(--hue, var(--text-3)); }
</style>
