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

test('what a record holds is shown in its box, and a box emptied is taken away rather than left as it was', () => {
    const held = { title: 'Late', title_ar: 'متأخر', confidence: '0.5700', insured: false, documents: ['a'], penalty: '100', penalty_currency: 'KWD', basis: 'assumed' };
    const values = openWith(fields, held);

    assert.deepEqual([values.confidence, values.insured], ['57', 'no']);
    assert.deepEqual(sendable(fields, values, held), { ...held, confidence: 0.57 });

    Object.assign(values, { confidence: '', documents: [], penalty: '' });
    const body = sendable(fields, values, held);
    assert.deepEqual([body.confidence, body.documents, body.penalty, body.penalty_currency], [null, [], null, null]);
});

test('words are sent as they were chosen, a percentage as it is written, and a row nobody filled in not at all', () => {
    const asked = [
        { key: 'activities', type: 'words' },
        { key: 'share', type: 'percent' },
        { key: 'bands', type: 'rows', of: [{ key: 'headcount', type: 'number' }, { key: 'salary', type: 'number' }] },
    ];
    const values = openWith(asked);
    assert.deepEqual(values.bands, [{ headcount: '', salary: '' }], 'a list of rows opens with one to fill in');
    assert.deepEqual(sendable(asked, values), {});

    Object.assign(values, { activities: ['trading'], share: '49٫5', bands: [{ headcount: '3', salary: '12,000' }, { headcount: '', salary: '' }] });
    assert.deepEqual(sendable(asked, values), { activities: ['trading'], share: '49.5', bands: [{ headcount: '3', salary: '12000' }] });
});
