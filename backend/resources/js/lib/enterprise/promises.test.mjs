/* How a promise of a contract is drawn, and which figures of its passage it was read from. */
import test from 'node:test';
import assert from 'node:assert/strict';
import { drawingOf, markedIn } from './promises.js';

const of = (kind, body, more = {}) => ({ kind: { value: kind }, body, ...more });
const taken = (words, figures) => markedIn(words, figures).filter(({ isTaken }) => isTaken).map((one) => one.words);

test('a step is full only as far as was counted, and above means more than that', () => {
    const steps = [{ from: '100', percent: '2' }, { from: '200', percent: '4', is_over: true }];
    const at = (value) => drawingOf(of('rebate', { steps, measure: 'amount' }), { amount: { value }, pieces: '0' }).steps.map(({ isReached }) => isReached);

    assert.deepEqual([at('99'), at('100'), at('200'), at('200.01')], [[false, false], [true, false], [true, false], [true, true]]);
    assert.deepEqual(drawingOf(of('rebate', { steps, measure: 'amount' })).steps.map(({ isReached }) => isReached), [true, true], 'With nothing counted it is the promise alone.');
});

test('days are dots, a credit grows up to its cap, and a word has no drawing', () => {
    assert.deepEqual(drawingOf(of('payment', { days: 30, early_days: 10, early_percent: '2' })), { form: 'days', days: 30, early: 10 });
    assert.deepEqual(drawingOf(of('credit', { percent: '4', per: 'week', most_percent: '10' })).heights, [40, 80, 100]);
    assert.equal(drawingOf(of('exclusive', { countries: ['KW'] })), null);
    assert.equal(drawingOf(of('least_quantity', { least: '100', measure: 'amount' })), null, 'Nothing is said of how far it is where nothing was counted.');
    assert.equal(drawingOf(of('least_quantity', { least: '200', measure: 'pieces' }), { pieces: '50', amount: null }).share, 25);
});

test('an amount for each lies between its least and its most, and is marked only where it is written', () => {
    const body = { per: 'parcel', fixed: '0.75', least_each: '0.5', most_each: '2' };

    assert.deepEqual(drawingOf(of('fee', body)), { form: 'between', from: 25, at: 37.5 });
    assert.equal(drawingOf(of('fee', { ...body, percent: '3' })).at, null, 'A share of the parcel is not known here, so nothing is marked.');
    assert.equal(drawingOf(of('fee', { per: 'parcel', fixed: '0.75', most_each: '2' })), null, 'Without a least there is no span.');
});

test('a figure is found in its passage as either script writes it, and the words stay as they are', () => {
    const words = 'A rebate of 5% once purchases exceed KWD 100,000, asked for in 60 days. خصم ٣٫٥٪ من ١٢٠٬٠٠٠.';

    assert.deepEqual(taken(words, ['100000', '5', '3.5', '120000', 'KWD']), ['5%', '100,000', '٣٫٥٪', '١٢٠٬٠٠٠']);
    assert.equal(markedIn(words, ['5']).map((one) => one.words).join(''), words);
});
