import test from 'node:test';
import assert from 'node:assert/strict';

// The formatting module reads the page's time zone as it loads.
globalThis.window = {};

const { areWithEachOther, isOpen, olderRate, ownDays, settledOn } = await import('./consolidation.js');

const [north, south, east] = [{ id: 1, name: 'North' }, { id: 2, name: 'South' }, { id: 3, name: 'East' }];
const lone = (company, other, mayBe = []) => ({ company, with: other, may_be: mayBe });

test('two documents go together only where each is with the company of the other', () => {
    assert.equal(areWithEachOther(lone(north, south), lone(south, north)), true);
    assert.equal(areWithEachOther(lone(north, south), lone(south, east)), false);
    assert.equal(areWithEachOther(lone(north, east), lone(south, north)), false);
    // A sale and a purchase of one company are no dealing between two.
    assert.equal(areWithEachOther(lone(north, south), lone(north, south)), false);
});

test('a contact that may be the other company is enough, and one that may only be others is not', () => {
    assert.equal(areWithEachOther(lone(north, null, [south, east]), lone(south, north)), true);
    assert.equal(areWithEachOther(lone(north, null, [east]), lone(south, north)), false);
});

test('a document of a company this reader does not hold is with nobody', () => {
    assert.equal(areWithEachOther(lone(null, null), lone(null, null)), false);
    assert.equal(areWithEachOther(lone(north, null), lone(null, north)), false);
});

test('what is said of a contact wants looking into until the pair counts', () => {
    assert.equal(isOpen({ code: 'contact_not_recognised' }, { counts: false }), true);
    assert.equal(isOpen({ code: 'contact_not_recognised' }, { counts: true }), false);
    assert.equal(isOpen({ code: 'the_currencies_differ' }, { counts: false }), false);
});

test('a rate says of which day it is only where it is older than what it stands for', () => {
    assert.equal(olderRate({ period: '2026-03-31', given_on: '2026-03-31' }), null);
    assert.equal(olderRate({ period: '2026-03-31', given_on: '2026-03-02' }), '2026-03-02');
    assert.equal(olderRate({ period: '2026-01', given_on: '2026-01-01' }), null);
    assert.equal(olderRate({ period: '2026-01', given_on: '2025-12-15' }), '2025-12-15');
    assert.equal(olderRate({ period: '2026-01', given_on: null }), null);
});

test('a part says of which days it is only where nobody would expect them', () => {
    const period = { from: '2026-01-01', to: '2026-03-31' };

    assert.equal(ownDays({ days: null }, period), null);
    assert.equal(ownDays({ days: { from: '2026-01-01', to: '2026-03-31' } }, period), null);
    assert.equal(ownDays({ days: { from: null, to: '2026-03-31' } }, period), null);
    assert.equal(ownDays({ days: { from: null, to: '2025-12-31' } }, period), null);
    assert.deepEqual(ownDays({ days: { from: '2026-02-15', to: '2026-03-31' } }, period), { from: '2026-02-15', to: '2026-03-31' });
    assert.deepEqual(ownDays({ days: { from: null, to: '2026-02-14' } }, period), { from: null, to: '2026-02-14' });
});

test('each thing a report waits for leads to the list it is settled in', () => {
    assert.deepEqual(settledOn({ code: 'may_be_inside' }), { page: 'matches', list: 'contacts' });
    assert.deepEqual(settledOn({ code: 'dealings_changed' }), { page: 'matches', list: 'verified' });
    assert.deepEqual(settledOn({ code: 'dealings_left_in' }), { page: 'matches', list: null });
    assert.deepEqual(settledOn({ code: 'still_inside' }), { page: 'entries', list: null });
    assert.deepEqual(settledOn({ code: 'entry_on_no_account' }), { page: 'entries', list: null });
    assert.deepEqual(settledOn({ code: 'paid_out_of_its_equity' }), { page: 'entries', list: null });
    assert.deepEqual(settledOn({ code: 'entry_takes_too_much' }), { page: 'entries', list: null });
    // A rate comes from Odoo, and no page of the group has it.
    assert.equal(settledOn({ code: 'rate_missing' }), null);
});
