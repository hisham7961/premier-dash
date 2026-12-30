import assert from 'node:assert/strict';
import { test } from 'node:test';
// What a page looks for as it loads stands here too.
import '../testing/openPage.mjs';
import { heldInWords, leafInWords } from './legalRuleForm.js';

const words = { t: (key, values) => (key === 'legal.law.pair' ? `${values.label}: ${values.value}` : { 'app.yes': 'Yes', 'app.no': 'No' }[key] ?? key), locale: 'en' };
const choice = (key, options, more = {}) => ({ key, type: 'choice', label: key, options: options.map(([value, label]) => ({ value, label })), ...more });

test('boxes read as words: a choice as its label, a day as a day, and one that is empty or not asked is left out', () => {
    const fields = [
        choice('often', [['quarter', 'Every quarter']]), { key: 'from', type: 'date', label: 'From' }, { key: 'once', type: 'yes_no', label: 'Once' },
        { key: 'rate', type: 'percent', label: 'Rate' }, { key: 'empty', type: 'text', label: 'Empty' }, { key: 'hidden', type: 'text', label: 'Hidden', when: () => false },
        choice('several', [['a', 'Food'], ['b', 'Water']], { type: 'several' }),
    ];
    const held = { often: 'quarter', from: '2026-01-31', once: 'no', rate: '5', empty: '', hidden: 'x', several: ['a', 'b'] };

    assert.deepEqual(heldInWords(fields, held, words).map(({ label, text }) => [label, text]), [
        ['often', 'Every quarter'], ['From', 'Jan 31, 2026'], ['Once', 'No'], ['Rate', '5%'], ['several', 'Food, Water'],
    ]);
});

test('a condition is read out whole, and that it compares goes without saying', () => {
    const fields = [choice('input', [['employees', 'People employed']]), choice('op', [['compare', 'Compared with a value'], ['exists', 'Is on record']]), choice('comparison', [['>=', 'is at least']]), { key: 'value_number', type: 'number', label: 'Value' }];

    assert.equal(leafInWords(fields, { input: 'employees', op: 'compare', comparison: '>=', value_number: '5' }, words), 'People employed is at least 5');
    assert.equal(leafInWords(fields, { input: 'employees', op: 'exists', comparison: '', value_number: '' }, words), 'People employed Is on record');
});
