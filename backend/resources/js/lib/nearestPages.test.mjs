import assert from 'node:assert/strict';
import { test } from 'node:test';
import { lettersApart, nearestPages } from './nearestPages.js';

const pages = ['/', '/finance', '/finance/consolidation', '/sales', '/stock', '/legal', '/legal/risks'].map((to) => ({ to }));
const near = (address) => nearestPages(address, pages).map(({ to }) => to);

test('an address with a slip in it leads to the page that was meant', () => {
    assert.equal(lettersApart('financ', 'finance'), 1);
    assert.deepEqual(near('/financ'), ['/finance']);
    assert.deepEqual(near('/Sales/'), ['/sales']);
    assert.deepEqual(near('/legal/risk?x=1'), ['/legal/risks', '/legal']);
});

test('one that lies under a page leads to that page, the nearest first', () => {
    assert.deepEqual(near('/finance/consolidation/what'), ['/finance/consolidation', '/finance']);
});

test('one that is like nothing leads nowhere, and the start is not guessed', () => {
    assert.deepEqual(near('/zebra'), []);
    assert.deepEqual(near('/'), []);
});
