/*
 * The stock breakdown's reading rules, as assertions.
 *
 * The owner's note was that the inventory screen does not say where an item is or how much is
 * left. The risk in answering that is the opposite failure: a breakdown that fills in the gaps
 * it does not know about, so a branch the mirror holds nothing for reads as a branch with
 * nothing on the shelf. A buyer acts on the second and not on the first.
 *
 * So these tests are mostly about what the module refuses to do.
 */
import test from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { dirname, join } from 'node:path';
import { fileURLToPath } from 'node:url';

import { coverage, hasUsefulLocations, isUnplaced, placeKey, placesOf, shareOf } from './places.js';

const HERE = dirname(fileURLToPath(import.meta.url));

const warehouse = (id, name, onHand, locations = []) => ({
    warehouse: { id, name, code: null },
    on_hand: onHand,
    reserved: '0',
    free_to_use: onHand,
    lot_count: 0,
    counted_at: null,
    locations,
});

test('the places shown are the ones the server sent, never padded out', () => {
    const row = { places: [warehouse(1, 'Main Store', '10')] };

    // The company has seven warehouses and this item is in one of them. Nothing here grows the
    // list to seven: a warehouse the mirror holds no quant for is not a warehouse holding zero.
    assert.equal(placesOf(row).length, 1);
    assert.deepEqual(placesOf({ places: null }), []);
    assert.deepEqual(placesOf(undefined), []);
});

test('a place whose warehouse is unknown is found rather than dropped', () => {
    const unplaced = { warehouse: null, on_hand: '4', locations: [] };

    assert.equal(isUnplaced(unplaced), true);
    assert.equal(isUnplaced(warehouse(1, 'Main Store', '10')), false);

    // Keyed by what it is: there is no id, and at most one of it per item.
    assert.equal(placeKey(unplaced), 'unplaced');
    assert.equal(placeKey(warehouse(3, 'Cold Room', '7')), 'w3');
});

test('a bar is a bar, never NaN and never a figure', () => {
    assert.equal(shareOf('25', '100'), 25);
    // A real holding is never invisible.
    assert.equal(shareOf('0.001', '100'), 1);
    assert.equal(shareOf('200', '100'), 100);

    for (const absent of [null, undefined, '', 'nonsense']) {
        assert.equal(shareOf(absent, '100'), 0, `${absent} must not become NaN%`);
        assert.equal(shareOf('10', absent), 0, `a total of ${absent} must not become NaN%`);
    }

    // A total of nought cannot be divided by, and a negative holding gets no bar: a bar does
    // not run backwards, and a sliver would read as "a little in stock".
    assert.equal(shareOf('10', '0'), 0);
    assert.equal(shareOf('-40', '100'), 0);
});

test('coverage says nothing unless the payload says how many warehouses there are', () => {
    const row = {
        places: [warehouse(1, 'Main Store', '10'), { warehouse: null, on_hand: '4', locations: [] }],
    };

    assert.deepEqual(coverage(row, { warehouses_in_scope: 7 }), { named: 1, total: 7 });

    /*
     * The fallback a caller would otherwise reach for is the number of places, which would print
     * "1 of 1" and claim the breakdown is exhaustive. Absent means absent.
     */
    for (const meta of [{}, null, { warehouses_in_scope: 0 }, { warehouses_in_scope: null }]) {
        assert.equal(coverage(row, meta), null);
    }
});

test('locations are shown when they say something the warehouse line did not', () => {
    assert.equal(hasUsefulLocations(warehouse(1, 'Main', '10', [])), false);
    assert.equal(
        hasUsefulLocations(warehouse(1, 'Main', '10', [{ id: null, name: null, on_hand: '10' }])),
        false,
        'an unnamed single location repeats the line above it',
    );
    assert.equal(
        hasUsefulLocations(warehouse(1, 'Main', '10', [{ id: 2, name: 'WH/Stock/Shelf A', on_hand: '10' }])),
        true,
    );
});

test('no total on the breakdown is added up in the browser', () => {
    /*
     * The figures are `numeric(20,6)` decimal strings and the server already summed them. A
     * `reduce` over them here would be float arithmetic against figures an owner reconciles
     * with Odoo — the rule `lib/money.js` states for money, which holds for a quantity for the
     * same reason. `shareOf` divides deliberately and only to size a bar, which is why it is the
     * one place arithmetic is allowed and why it returns an integer percentage rather than a
     * figure anybody could mistake for stock.
     */
    const source = readFileSync(join(HERE, 'places.js'), 'utf8');

    assert.equal(/\.reduce\(/.test(source), false, 'the breakdown is summing figures in the browser');
    assert.equal(/parseFloat|parseInt/.test(source), false, 'a decimal string is being parsed as a float');
});

test('the breakdown renders the server places and iterates no warehouse catalogue', () => {
    const panel = readFileSync(join(HERE, 'ItemPlaces.vue'), 'utf8');

    assert.match(panel, /v-for="place in places"/, 'the panel no longer renders the payload places');
    assert.equal(
        /v-for="[^"]*warehouse(Rows|Options|s)\b/.test(panel),
        false,
        'the panel is iterating a warehouse list, which would show a row for one holding nothing',
    );
});
