import test from 'node:test';
import assert from 'node:assert/strict';
import { openWith, plainNumber, sendable } from './formFields.js';

test('a figure typed on an Arabic keyboard or pasted with commas is one plain decimal', () => {
    assert.equal(plainNumber('١٢٬٣٤٥٫٦٧٨'), '12345.678');
    assert.equal(plainNumber(' 12,345.678 '), '12345.678');
    assert.equal(plainNumber('۴۰'), '40');
    assert.equal(plainNumber(null), '');
});

const fields = [
    { key: 'title', type: 'both' },
    { key: 'penalty', type: 'money', currency: 'penalty_currency', startCurrency: 'KWD', when: (values) => values.basis !== '' },
    { key: 'basis', type: 'choice' },
    { key: 'confidence', type: 'share' },
    { key: 'insured', type: 'yes_no' },
    { key: 'documents', type: 'several' },
];

test('a box left empty is not sent, and neither is one that is not on show', () => {
    const values = openWith(fields);
    assert.deepEqual(sendable(fields, values), {});

    values.penalty = '100';
    assert.deepEqual(sendable(fields, values), {}, 'its field is not on show');

    Object.assign(values, { basis: 'assumed', title: ' Late ', title_ar: 'متأخر', confidence: '57', insured: 'no', documents: ['a'] });
    assert.deepEqual(sendable(fields, values), {
        title: 'Late', title_ar: 'متأخر', penalty: '100', penalty_currency: 'KWD', basis: 'assumed', confidence: 0.57, insured: false, documents: ['a'],
    });
});

test('a currency with no amount beside it says nothing', () => {
    assert.deepEqual(sendable(fields, { ...openWith(fields), basis: 'assumed', penalty_currency: 'AED' }), { basis: 'assumed' });
});
