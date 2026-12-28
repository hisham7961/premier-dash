/* Every page has a center, every center there is has a page, and each has hues and a pattern of its own to wear. */
import test from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { centerOf, centerOfMenu } from './centerOf.js';
import { CENTER, HUE } from './designTokens.js';

test('an address leads to one center, and a longer name is not a place within a shorter one', () => {
    assert.equal(centerOf('/'), 'overview');
    assert.equal(centerOf('/statistics'), 'overview');
    assert.equal(centerOf('/legal/calendar'), 'legal');
    assert.equal(centerOf('/finance/consolidation/3'), 'finance');
    assert.equal(centerOf('/orders/17'), 'sales');
    assert.equal(centerOf('/stockroom'), 'overview', 'a place of another name is not the stock');
});

test('every center is worn by a page of the application, and every group of the menu wears one there is', () => {
    const paths = [...readFileSync(new URL('../router.js', import.meta.url), 'utf8').matchAll(/path: '(\/[^':(]*)/g)].map(([, path]) => path.replace(/\/$/, '') || '/');
    assert.deepEqual([...new Set(paths.map(centerOf))].sort(), Object.keys(CENTER).sort());
    const groups = [...readFileSync(new URL('../components/SideNav.vue', import.meta.url), 'utf8').matchAll(/key: '(group\w+|admin)'/g)].map(([, key]) => key);
    assert.ok(groups.length >= 9);
    for (const key of groups) assert.ok(CENTER[centerOfMenu(key)], key);
});

test('each center has two hues there are, a pair no other has, and a pattern no other has', () => {
    const all = Object.values(CENTER);
    for (const { a, b } of all) assert.ok(HUE[a] && HUE[b] && a !== b);
    assert.equal(new Set(all.map(({ a, b }) => `${a} ${b}`)).size, all.length);
    assert.equal(new Set(all.map(({ pattern }) => pattern)).size, all.length);
    const drawn = readFileSync(new URL('../components/frame/CenterLight.vue', import.meta.url), 'utf8');
    for (const { pattern } of all) assert.match(drawn, new RegExp(`\\b${pattern}:`), `${pattern} is not drawn`);
});
