import assert from 'node:assert/strict';
import test from 'node:test';

// What writes a day reads `window` for the time zone as it loads.
globalThis.window = {};
const { untoldIn } = await import('./resultSays.js');

const REASON = { text: 'A permission for it is missing.', text_ar: 'تنقصه صلاحية.' };
const figure = (name, day) => ({ label: { en: name, ar: name }, said: REASON, as_of: day });
const told = (figures, unknown = []) => untoldIn({ unknown, parts: [] }, figures, 'en', 'As of').map((one) => ({ ...one, names: one.names.map((name) => name.replace(/[\u2066-\u2069]/g, '')), when: one.when?.replace(/[\u2066-\u2069]/g, '') ?? null }));

test('a figure not known says the day it would hold for, once where all of them agree', () => {
    assert.deepEqual(told([figure('Cash at the end', '2027-03-17'), figure('Lowest cash', '2027-03-17')]), [{ why: REASON.text, names: ['Cash at the end', 'Lowest cash'], when: 'As of Mar 17, 2027' }]);
});

test('two parts that ask for the same figures to different days name both days', () => {
    assert.deepEqual(told([figure('Cash at the end', '2027-03-20'), figure('Cash at the end', '2027-03-17')]), [{ why: REASON.text, names: ['Cash at the end'], when: 'As of Mar 17, 2027, Mar 20, 2027' }]);
});

test('figures that hold for different days each keep their own', () => {
    assert.deepEqual(told([figure('Cash at the end', '2027-03-17'), figure('Lowest cash', '2027-03-20'), figure('Reorder', null)]), [{ why: REASON.text, names: ['Cash at the end, As of Mar 17, 2027', 'Lowest cash, As of Mar 20, 2027', 'Reorder'], when: null }]);
});

test('a reason no figure has is said once, without a day', () => {
    assert.deepEqual(told([], [{ why: REASON, part: 'stock' }, { why: REASON, part: 'stock' }]), [{ why: REASON.text, names: [], when: null }]);
});
