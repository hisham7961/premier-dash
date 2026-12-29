/* What a finding is drawn as: only out of the figures the server wrote, and not at all where it wrote none. */
import test from 'node:test';
import assert from 'node:assert/strict';
import { drawnOf, groupOf, lengthOf, numberIn } from './findings.js';

test('a finding stands under its matter, and one of no matter named here is about the data', () => {
    assert.equal(groupOf('receivables_growth'), 'money');
    assert.equal(groupOf('customer_inactivity'), 'customers');
    assert.equal(groupOf('a_check_nobody_named'), 'data');
});

test('the number is read out of what the server wrote, and a sentence is no number', () => {
    assert.equal(numberIn('\u2066777,186.282 KWD\u2069'), '777186.282');
    assert.equal(numberIn('39.0%'), '39.0');
    assert.equal(numberIn('−3.6'), '-3.6');
    assert.equal(numberIn(12), '12');
    assert.equal(numberIn('about 12 days'), null);
    assert.equal(numberIn(undefined), null);
});

test('two figures set against each other are drawn as two, a share as a share, and anything else is not drawn', () => {
    const two = drawnOf({ current: '463,332.392 KWD', previous: '201,558.125 KWD' });
    assert.deepEqual([two.now.value, two.now.said, two.before.value], ['463332.392', '463,332.392 KWD', '201558.125']);
    assert.equal(drawnOf({ share_percent: '62.0%' }).share.value, '62.0');
    assert.equal(drawnOf({ share_percent: '162.0%' }), null, 'a share over the whole has no place in it');
    assert.equal(drawnOf({ current: '12 KWD', previous: null }), null, 'one figure alone is not measured by a nought');
    assert.equal(drawnOf(undefined), null);
});

test('the longer mark is the whole length, and only a nought has none', () => {
    assert.equal(lengthOf('200', '100'), 100);
    assert.equal(lengthOf('100', '200'), 50);
    assert.equal(lengthOf('1', '100000'), 2);
    assert.equal(lengthOf('0', '100'), 0);
    assert.equal(lengthOf('-50', '100'), 50);
});
