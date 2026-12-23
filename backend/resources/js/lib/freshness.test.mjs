/*
 * The freshness envelope answers more than one question at once, and the banners have to read
 * all of its answers rather than only the loudest.
 */
import { test } from 'node:test';
import assert from 'node:assert/strict';
import {
    bannersOf,
    failingModels,
    isDemo,
    isFailing,
    isNeverSynced,
    isStale,
    neverSyncedCount,
    neverSyncedModels,
    staleBannerApplies,
    staleModels,
} from './freshness.js';

/* The payload a real `Freshness::overall()` emits when one step has never completed and
   another completed a month ago: `state` reports the more serious of the two and the lists
   name both. Reading `state` alone loses the second dataset entirely. */
const bothAtOnce = {
    state: 'never_synced',
    demo: false,
    stale_models: ['invoices'],
    never_synced_models: ['lots'],
};

test('a response that is never-read on one dataset and late on another says both', () => {
    assert.equal(isNeverSynced(bothAtOnce), true);
    assert.equal(staleBannerApplies(bothAtOnce), true, 'the month-cold dataset is still cold');
    assert.deepEqual(staleModels(bothAtOnce), ['invoices']);
    assert.deepEqual(neverSyncedModels(bothAtOnce), ['lots']);
    assert.equal(neverSyncedCount(bothAtOnce), 1);
});

test('a failing dataset does not silence a different dataset that is merely late', () => {
    const payload = { state: 'failing', failing_models: ['payments'], stale_models: ['invoices'] };

    assert.equal(isFailing(payload), true);
    assert.equal(staleBannerApplies(payload), true);
    assert.deepEqual(failingModels(payload), ['payments']);
});

test('a state-only stale response draws the stale banner', () => {
    assert.equal(staleBannerApplies({ state: 'stale' }), true);
    assert.equal(isStale({ state: 'stale' }), true);
});

/* With nothing named there is no second dataset to speak for, and the banner above it already
   says more about the same silence. */
test('a state-only never-read response draws no stale banner', () => {
    assert.equal(staleBannerApplies({ state: 'never_synced' }), false);
    assert.equal(isNeverSynced({ state: 'never_synced' }), true);
    assert.equal(neverSyncedCount({ state: 'never_synced' }), null, 'not "0 data sets"');
});

test('a state-only failing response draws no stale banner', () => {
    assert.equal(staleBannerApplies({ state: 'failing' }), false);
    assert.equal(isFailing({ state: 'failing' }), true);
});

test('a current response answers no to everything', () => {
    const fresh = {
        state: 'fresh',
        demo: false,
        stale_models: [],
        failing_models: [],
        never_synced_models: [],
    };

    assert.equal(isDemo(fresh), false);
    assert.equal(isFailing(fresh), false);
    assert.equal(isStale(fresh), false);
    assert.equal(isNeverSynced(fresh), false);
    assert.equal(staleBannerApplies(fresh), false);
});

/* A page renders before its first response arrives, and `meta?.freshness` is null until then.
   None of these may throw, and none may claim anything is wrong. */
test('no response yet is not a finding about the data', () => {
    for (const nothing of [null, undefined, {}]) {
        assert.equal(isDemo(nothing), false);
        assert.equal(isFailing(nothing), false);
        assert.equal(isStale(nothing), false);
        assert.equal(isNeverSynced(nothing), false);
        assert.equal(staleBannerApplies(nothing), false);
        assert.deepEqual(staleModels(nothing), []);
        assert.equal(neverSyncedCount(nothing), null);
    }
});

/* The server sends lists; a malformed or half-migrated payload must not crash a dashboard. */
test('a non-list where a list belongs is read as no names', () => {
    const malformed = { state: 'fresh', stale_models: 'invoices', never_synced_models: 3 };

    assert.deepEqual(staleModels(malformed), []);
    assert.equal(neverSyncedCount(malformed), null);
    assert.equal(staleBannerApplies(malformed), false);
});

test('demo is read from the envelope as well as the session', () => {
    assert.equal(isDemo({ demo: true }), true);
    assert.equal(isDemo({ demo: 'true' }), false, 'only the boolean the API documents');
});

/* Two Odoo accounts behind one page. Together they are as old as the older one, and a banner that
   did not say which is late would let a reader blame the figures of the account that is current. */
const current = { id: 1, name: 'First account', read: true, state: 'fresh', demo: false };
const late = { id: 2, name: 'Second account', read: true, state: 'stale', demo: false, stale_models: ['invoices'], data_as_of: '2026-11-23T09:00:00+00:00' };
const drawn = (freshness, demoMode = false) => bannersOf(freshness, demoMode).map(({ kind, account }) => [kind, account]);

test('over two accounts the banner names the one that is late', () => {
    assert.deepEqual(drawn({ state: 'stale', accounts: [current, late] }), [['stale', 'Second account']]);
});

test('with one account in view nothing is named, because there is no other', () => {
    assert.deepEqual(drawn({ state: 'stale', accounts: [late] }), [['stale', null]]);
    assert.deepEqual(drawn({ state: 'stale', stale_models: ['invoices'] }), [['stale', null]]);
});

test('an account switched off is said to be switched off, and not to be late', () => {
    const off = { ...late, read: false, stale_models: [] };

    assert.deepEqual(drawn({ state: 'stale', accounts: [current, off] }), [['switched_off', 'Second account']]);
});

/* The installation runs on demonstration data for one of them, and the other one is the business. */
test('demonstration data is said of the account that shows it', () => {
    const shown = { ...current, demo: true };

    assert.deepEqual(drawn({ state: 'fresh', accounts: [shown, { ...late, state: 'fresh', stale_models: [] }] }, true), [['demo', 'First account']]);
    assert.deepEqual(drawn({ state: 'fresh', accounts: [shown] }), [['demo', null]]);
});
