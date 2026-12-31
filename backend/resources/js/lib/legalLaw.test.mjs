import test from 'node:test';
import assert from 'node:assert/strict';

globalThis.window = {};

const { daysToSettle, stepsOf } = await import('./legalLaw.js');

test('what is to be settled about the days of a rule is said under its passage, in the language read', () => {
    const stands = { days_to_settle: [{ en: 'No day it begins on is written down.', ar: 'لم يُدوَّن يوم بدء العمل به.' }] };

    assert.deepEqual(daysToSettle(stands, 'en'), [{ text: 'No day it begins on is written down.', tone: 'danger' }]);
    assert.deepEqual(daysToSettle(stands, 'ar'), [{ text: 'لم يُدوَّن يوم بدء العمل به.', tone: 'danger' }]);
    assert.deepEqual(daysToSettle({ days_to_settle: [] }, 'en'), []);
});

test('every step of a version says whether it is done, for whoever does not see its mark', () => {
    const path = { steps: ['done', 'now', 'ahead'].map((state) => ({ step: state, state, name: { en: state, ar: state }, at: null, by: null, note: null })) };

    assert.deepEqual(stepsOf(path, { t: (key) => key, locale: 'en' }).map(({ stateName, spoken }) => [stateName, spoken]), [
        [null, 'legal.frame.done'], ['legal.law.now', 'legal.frame.notDone'], [null, 'legal.frame.notDone'],
    ]);
});
