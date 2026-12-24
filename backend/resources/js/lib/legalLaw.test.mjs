import test from 'node:test';
import assert from 'node:assert/strict';

globalThis.window = {};

const { daysToSettle } = await import('./legalLaw.js');

test('what is to be settled about the days of a rule is said under its passage, in the language read', () => {
    const stands = { days_to_settle: [{ en: 'No day it begins on is written down.', ar: 'لم يُدوَّن يوم بدء العمل به.' }] };

    assert.deepEqual(daysToSettle(stands, 'en'), [{ text: 'No day it begins on is written down.', tone: 'danger' }]);
    assert.deepEqual(daysToSettle(stands, 'ar'), [{ text: 'لم يُدوَّن يوم بدء العمل به.', tone: 'danger' }]);
    assert.deepEqual(daysToSettle({ days_to_settle: [] }, 'en'), []);
});
