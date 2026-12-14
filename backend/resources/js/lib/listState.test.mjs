/*
 * A shared link has to open on the page it was copied from.
 */
import test from 'node:test';
import assert from 'node:assert/strict';

import { adoptQuery } from './listState.js';

const SHAPE = { page: 1, per_page: 25, sort: null, direction: null };

test('a filter the page never declared is still read back from the link', () => {
    // This is the whole point: `search`, `overdue` and `warehouse_id` are added by
    // setFilter at runtime and appear in no page's defaults.
    const state = adoptQuery({ search: 'acme', overdue: '1', warehouse_id: '4' }, SHAPE);

    assert.deepEqual(state, { search: 'acme', overdue: '1', warehouse_id: '4' });
});

test('the declared numbers come back as numbers', () => {
    const state = adoptQuery({ page: '3', per_page: '50' }, SHAPE);

    assert.equal(state.page, 3);
    assert.equal(state.per_page, 50);
});

test('an unreadable number falls back to the page default rather than NaN', () => {
    const state = adoptQuery({ page: 'last' }, SHAPE);

    assert.equal(state.page, 1);
});

test('a repeated parameter is taken once, not as an array', () => {
    // `?state=done&state=cancel` would otherwise be written back as `state=done,cancel`,
    // which the API reads as one unknown status and matches nothing.
    const state = adoptQuery({ state: ['done', 'cancel'] }, SHAPE);

    assert.equal(state.state, 'done');
});

test('nothing in the link means nothing is overridden', () => {
    assert.deepEqual(adoptQuery({}, SHAPE), {});
    assert.deepEqual(adoptQuery(undefined, SHAPE), {});
});

test('a key with no value is left to the default instead of becoming undefined', () => {
    // vue-router gives `?overdue` a null value; spreading that over the defaults would
    // replace a real default with null.
    const state = adoptQuery({ overdue: null, sort: undefined }, SHAPE);

    assert.deepEqual(state, {});
});
