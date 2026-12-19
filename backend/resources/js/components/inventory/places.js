/*
 * Reading an item's places — the arithmetic-free half of the stock breakdown.
 *
 * Every figure on the breakdown is the server's own decimal string, printed as it arrived. What
 * is computed here is the width of a bar and the wording around it, which is presentation: a
 * quantity is `numeric(20,6)` and `40.5 + 12.25` in a browser is a figure nobody can reconcile
 * against Odoo. `lib/money.js` says the same thing about money and this file is its counterpart
 * for quantities — no total on screen is ever added up here.
 *
 * ## Why absence has its own vocabulary
 *
 * Two different nothings reach this file and they must not read alike:
 *
 *  - **A warehouse that is not listed.** Odoo writes no `stock.quant` for a product that has
 *    never been in a location and deletes the quant when the last unit leaves, so a warehouse
 *    absent from an item's places is the mirror having nothing to say about it. It is NOT zero
 *    stock, and nothing here invents a row for it — `placesOf()` returns exactly what the server
 *    sent, and there is deliberately no function that pads it out against a warehouse list.
 *  - **A place whose warehouse the mirror could not name.** The quant exists, the stock is real,
 *    and its branch is unknown. `isUnplaced()` finds it so the screen can say so, because the
 *    alternative — dropping it — is what `Quality\Checks\MissingWarehouseMappings` calls "the
 *    quiet kind of wrong": the company total counts it and every per-warehouse figure does not.
 */

/** The places the server sent for an item, and never one more. */
export function placesOf(row) {
    return Array.isArray(row?.places) ? row.places : [];
}

/** A place whose warehouse the mirror could not resolve. */
export function isUnplaced(place) {
    return !place?.warehouse;
}

/**
 * A stable `v-for` key. The unplaced bucket has no id to be keyed by and there is at most one
 * of it per item, so it is keyed by what it is.
 */
export function placeKey(place) {
    return isUnplaced(place) ? 'unplaced' : `w${place.warehouse.id}`;
}

/**
 * How wide a place's bar should be, as a percentage of the item's total.
 *
 * Presentation only, and defensive on purpose: a decimal string, a null, an empty string and a
 * total of nought all have to produce a bar rather than `NaN%`, which CSS silently drops and
 * which therefore looks like a bar of zero width — the one reading this breakdown must never
 * offer by accident.
 *
 * A negative holding — a stock correction posted against one branch — gets no bar at all. A bar
 * cannot be drawn backwards and clamping it to a sliver would read as "a little in stock" for a
 * figure the row prints as negative beside it.
 */
export function shareOf(value, total) {
    const part = Number(value);
    const whole = Number(total);

    if (!Number.isFinite(part) || !Number.isFinite(whole) || whole <= 0 || part <= 0) return 0;

    // At least a hairline, so a real holding is never invisible, and never past full.
    return Math.min(100, Math.max(1, Math.round((part / whole) * 100)));
}

/**
 * "Held in 2 of 7 warehouses", or nothing at all.
 *
 * Null rather than a guess whenever the payload does not carry `warehouses_in_scope`: the
 * fallback a caller would reach for is the number of places, and "held in 2 of 2" is a claim
 * that the breakdown is exhaustive — exactly the claim that cannot be made from the places
 * alone. An older response, or one from a surface that does not publish the count, says nothing.
 */
export function coverage(row, meta) {
    const total = Number(meta?.warehouses_in_scope);
    if (!Number.isInteger(total) || total <= 0) return null;

    const named = placesOf(row).filter((place) => !isUnplaced(place)).length;

    return { named, total };
}

/**
 * Whether a row's locations are worth showing under its warehouse.
 *
 * One location under a warehouse repeats the line above it with a longer name; two or more are
 * the answer to "where in the store". The unplaced bucket has no location to show either, since
 * what is unknown about it is exactly where it is.
 */
export function hasUsefulLocations(place) {
    const locations = Array.isArray(place?.locations) ? place.locations : [];

    return locations.length > 1 || (locations.length === 1 && Boolean(locations[0]?.name));
}
