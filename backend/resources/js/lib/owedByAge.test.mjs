import assert from 'node:assert/strict';
import test from 'node:test';
import { agesOf } from './owedByAge.js';

test('the ages stand from what is not due to what is oldest, and one nobody could state has no amount', () => {
    const ok = (value) => ({ state: 'ok', value });
    const ages = agesOf({ current: ok('5'), overdue_1_30: ok('4'), overdue_31_60: { state: 'unavailable', value: null }, overdue_61_90: ok('2'), overdue_90_plus: ok('1') }, (key) => key);
    assert.deepEqual(ages.map(({ value }) => value), ['5', '4', null, '2', '1']);
    assert.equal(ages[0].name, 'finance.ageingCurrent');
    assert.equal(ages.at(-1).hue, 'coral');
    assert.deepEqual(agesOf(null, (key) => key), []);
});
