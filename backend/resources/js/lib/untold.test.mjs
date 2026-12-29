import assert from 'node:assert/strict';
import { test } from 'node:test';
import { untoldOf } from './untold.js';

const t = (key) => key;
const closed = { state: 'unavailable', value: null, reason: 'not_permitted', detail: 'You may not see this.', detail_ar: 'لا صلاحية.' };
const items = [
    { name: 'Orders', metric: { state: 'ok', value: 3 } },
    { name: 'Profit', metric: closed },
    { name: 'Margin', metric: closed },
    { name: 'Units', metric: { state: 'unavailable', value: null, detail: 'Two units that do not add.' } },
];

test('a reason that several figures share is said once, and one that a figure has alone stays with it', () => {
    const { told, untold } = untoldOf(items, { t, locale: 'en' });
    assert.deepEqual(told.map(({ name }) => name), ['Orders', 'Units']);
    assert.deepEqual(untold, [{ why: 'You may not see this.', names: ['Profit', 'Margin'] }]);
});

test('beside a drawing every figure that is not in it is named, one alone too, in the language of the page', () => {
    const { told, untold } = untoldOf(items, { t, locale: 'ar', least: 1 });
    assert.deepEqual(told.map(({ name }) => name), ['Orders']);
    assert.deepEqual(untold.map(({ why }) => why), ['لا صلاحية.', 'Two units that do not add.']);
});
