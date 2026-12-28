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
import MetricNotes from '../MetricNotes.vue';
import ProgressBar from '../ProgressBar.vue';
import StatusChip from '../StatusChip.vue';
import { coverage, hasUsefulLocations, isUnplaced, placeKey, placesOf, shareOf } from './places.js';
import { useI18n } from '../../i18n/index.js';
import { formatNumber, formatDate } from '../../lib/format.js';

const props = defineProps({
    /** One row of `GET /inventory/by-item`. */
    item: { type: Object, required: true },
    /** That response's `meta`, for the warehouse count and the registry keys. */
    meta: { type: Object, default: null },
});

const { t, locale } = useI18n();

const places = computed(() => placesOf(props.item));
const total = computed(() => props.item?.total?.on_hand ?? null);
const held = computed(() => coverage(props.item, props.meta));

/*
 * The registry ids the server names for its three quantities, so the explanation under this
 * panel is bound to the figures above it rather than to a list written here. A payload that
 * does not carry them — an older response — gets no disclosure rather than a guessed one.
 */
const figures = computed(() => {
    const named = props.meta?.figures;
    if (!named) return [];

    return [named.on_hand, named.reserved, named.free_to_use].filter(Boolean);
});

const quantity = (value) => formatNumber(value, { locale: locale.value, decimals: 2 });

/** The unit, appended only where the mirror knows one: a guessed unit is worse than none. */
const withUnit = (value) => {
    const figure = quantity(value);

    return props.item?.unit ? `${figure} ${props.item.unit}` : figure;
};
</script>

<template>
    <section class="places">
        <!-- The item's total, first and largest: it is the figure the places decompose. -->
        <header class="places__head">
            <p class="places__total">
                <span class="places__figure num">{{ quantity(total) }}</span>
                <span v-if="item.unit" class="places__unit" dir="auto">{{ item.unit }}</span>
            </p>
            <dl class="places__split">
                <div>
                    <dt>{{ t('stock.onHand') }}</dt>
                    <dd class="num">{{ quantity(item.total?.on_hand) }}</dd>
                </div>
                <div>
                    <dt>{{ t('stock.reserved') }}</dt>
                    <dd class="num">{{ quantity(item.total?.reserved) }}</dd>
                </div>
                <div>
                    <dt>{{ t('stock.freeToUse') }}</dt>
                    <dd class="num">{{ quantity(item.total?.free_to_use) }}</dd>
                </div>
            </dl>
        </header>

        <!-- How much of the breakdown this is. Printed only when the payload says how many
             warehouses there are; the number of places is not an answer to that question. -->
        <p v-if="held" class="places__coverage">
            {{ t('stock.heldInWarehouses', { named: held.named, total: held.total }) }}
        </p>

        <ul v-if="places.length" class="places__list">
            <li v-for="place in places" :key="placeKey(place)" class="place">
                <div class="place__top">
                    <span class="place__name" dir="auto">
                        <template v-if="isUnplaced(place)">{{ t('stock.unplaced') }}</template>
                        <template v-else>{{ place.warehouse.name }}</template>
                    </span>
                    <span v-if="!isUnplaced(place) && place.warehouse.code" class="place__code mono">
                        {{ place.warehouse.code }}
                    </span>
                    <span class="place__qty num">{{ withUnit(place.on_hand) }}</span>
                </div>

                <ProgressBar
                    :percent="shareOf(place.on_hand, total)"
                    :tone="isUnplaced(place) ? 'warning' : 'brand'"
                    :height="6"
                    :label="isUnplaced(place) ? t('stock.unplaced') : place.warehouse.name"
                />

                <p class="place__meta">
                    <span v-if="Number(place.reserved) > 0">
                        {{ t('stock.reservedHere', { n: quantity(place.reserved) }) }}
                    </span>
                    <span v-if="place.lot_count > 0">{{ t('stock.lotsHere', { n: place.lot_count }) }}</span>
                    <span v-if="place.counted_at">{{ t('stock.countedOn', { date: formatDate(place.counted_at, locale) }) }}</span>
                </p>

                <!-- Why unplaced stock is here at all, said where the reader meets it rather
                     than in a note at the bottom of the page. -->
                <p v-if="isUnplaced(place)" class="place__note">{{ t('stock.unplacedWhy') }}</p>

                <ul v-if="hasUsefulLocations(place)" class="locations">
                    <li v-for="(location, index) in place.locations" :key="location.id ?? `l${index}`" class="location">
                        <span class="location__name" dir="auto">{{ location.name ?? t('stock.locationUnnamed') }}</span>
                        <span class="location__qty num">{{ quantity(location.on_hand) }}</span>
                    </li>
                </ul>
            </li>
        </ul>

        <!-- Not an empty state for "no stock": the row is only shown because the item has a
             position, so places with nothing in them means the mirror has no location for any
             of it. Saying which is the difference between a gap and a figure. -->
        <StatusChip v-else tone="warning" :label="t('stock.noPlaces')" />

        <MetricNotes v-if="figures.length" :metrics="figures" :summary="t('stock.whatTheseMean')" />
    </section>
</template>

<style scoped>
.places {
    display: grid;
    gap: var(--space-3);
    padding: var(--space-3) var(--space-5) var(--space-4);
    background: var(--surface-sunken);
    border-radius: var(--corner-inner);
}
.places__head {
    display: flex;
    flex-wrap: wrap;
    align-items: baseline;
    justify-content: space-between;
    gap: var(--space-2) var(--space-4);
}
.places__total {
    display: flex;
    align-items: baseline;
    gap: var(--space-2);
    margin: 0;
}
.places__figure {
    font-size: var(--type-5);
    font-weight: 500;
    line-height: var(--leading-tight);
}
.places__unit {
    font-size: var(--type-1);
    font-weight: 500;
    color: var(--text-muted);
}
.places__split {
    display: flex;
    flex-wrap: wrap;
    gap: var(--space-1) var(--space-4);
    margin: 0;
}
.places__split dt {
    font-size: var(--type-0);
    color: var(--text-muted);
}
.places__split dd {
    margin: var(--space-1) 0 0;
    font-size: var(--type-1);
    font-weight: 500;
}
.places__coverage {
    margin: 0;
    font-size: var(--type-0);
    color: var(--text-subtle);
}
.places__list,
.locations {
    list-style: none;
    margin: 0;
    padding: 0;
}
.places__list {
    display: grid;
    gap: var(--space-3);
}
.place__top {
    display: flex;
    align-items: baseline;
    gap: var(--space-2);
    margin-block-end: var(--space-1);
}
.place__name {
    font-size: var(--type-1);
    font-weight: 500;
    overflow: hidden;
    text-overflow: ellipsis;
    white-space: nowrap;
}
.place__code {
    font-size: var(--type-0);
    color: var(--text-subtle);
}
.place__qty {
    margin-inline-start: auto;
    font-size: var(--type-1);
    font-weight: 500;
    flex-shrink: 0;
}
.place__meta {
    display: flex;
    flex-wrap: wrap;
    gap: var(--space-1) var(--space-3);
    margin: var(--space-1) 0 0;
    font-size: var(--type-0);
    color: var(--text-subtle);
}
.place__note {
    margin: var(--space-1) 0 0;
    font-size: var(--type-0);
    line-height: var(--leading-body);
    color: var(--warning-text);
}
.locations {
    display: grid;
    gap: var(--space-1);
    margin-block-start: var(--space-2);
    padding-inline-start: var(--space-3);
    border-inline-start: 2px solid var(--border);
}
.location {
    display: flex;
    align-items: baseline;
    justify-content: space-between;
    gap: var(--space-3);
    font-size: var(--type-0);
    color: var(--text-muted);
}
.location__name {
    overflow: hidden;
    text-overflow: ellipsis;
    white-space: nowrap;
}
.location__qty { flex-shrink: 0; }
</style>
