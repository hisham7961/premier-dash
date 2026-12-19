import { strict as assert } from 'node:assert';
import test from 'node:test';
import { reconciles, walk } from './waterfall.js';

/** The shape the subscriptions bridge actually sends: unsigned decimal strings plus a sign. */
const bridge = () => [
    { id: 'opening', label: 'Opening', value: '48250.000', sign: 0 },
    { id: 'new', label: 'New', value: '6400.000', sign: 1 },
    { id: 'expansion', label: 'Expansion', value: '2150.000', sign: 1 },
    { id: 'contraction', label: 'Contraction', value: '1325.000', sign: -1 },
    { id: 'churned', label: 'Churned', value: '3900.000', sign: -1 },
    { id: 'closing', label: 'Closing', value: '51575.000', sign: 0 },
];

test('a total stands on nothing and is the figure itself', () => {
    const [opening] = walk([{ id: 'opening', value: '48250.000', sign: 0 }]);

    assert.equal(opening.base, 0);
    assert.equal(opening.span, 48250);
    assert.equal(opening.from, 0);
    assert.equal(opening.to, 48250);
});

test('a rise stands on the figure before it', () => {
    const [, rise] = walk([
        { id: 'opening', value: '48250.000', sign: 0 },
        { id: 'new', value: '6400.000', sign: 1 },
    ]);

    assert.equal(rise.from, 48250, 'it starts where the running figure was');
    assert.equal(rise.to, 54650, 'and leaves it higher by the amount');
    assert.equal(rise.base, 48250, 'so the bar is pedestalled at the lower end');
    assert.equal(rise.span, 6400, 'and is exactly as tall as the movement');
});

test('a fall stands on the figure after it, so the bar still spans what moved', () => {
    const [, fall] = walk([
        { id: 'opening', value: '48250.000', sign: 0 },
        { id: 'churned', value: '3900.000', sign: -1 },
    ]);

    assert.equal(fall.from, 48250);
    assert.equal(fall.to, 44350);
    assert.equal(fall.base, 44350, 'the lower of the two, which is where it ends');
    assert.equal(fall.span, 3900, 'a height, never negative');
});

test('a missing value contributes no bar rather than a bar of nought', () => {
    const rows = walk([
        { id: 'opening', value: '48250.000', sign: 0 },
        { id: 'expansion', value: null, sign: 1 },
        { id: 'new', value: '6400.000', sign: 1 },
    ]);

    assert.equal(rows[1].span, null, 'not 0 — missing is not zero');
    assert.equal(rows[1].base, null);
    assert.equal(rows[1].from, null);
    assert.equal(rows[1].to, null);
    assert.equal(rows[2].from, 48250, 'and the running figure carries on unchanged');
});

test('an unreadable value is treated as missing, not as a number', () => {
    for (const value of [undefined, '', 'unavailable', Number.NaN]) {
        const [row] = walk([{ id: 'x', value, sign: 1 }]);

        assert.equal(row.span, null, `${String(value)} draws no bar`);
    }
});

test('the closing total equals the opening plus the signed steps', () => {
    const rows = walk(bridge());
    const closing = rows[rows.length - 1];

    assert.equal(rows[4].to, 51575, 'the walk arrives at the stated closing figure');
    assert.equal(closing.to, 51575);
    assert.equal(closing.base, 0, 'and the closing bar is measured from zero, not floated');

    const check = reconciles(rows);
    assert.equal(check.agrees, true);
    assert.equal(check.difference, 0);
});

test('a closing total that disagrees with the steps is reported, not corrected', () => {
    const steps = bridge();
    steps[5].value = '60000.000';

    const rows = walk(steps);
    const check = reconciles(rows);

    assert.equal(check.agrees, false);
    assert.equal(rows[5].to, 60000, 'the server figure is still drawn as the server stated it');
    assert.equal(check.walked, 51575);
    assert.equal(check.stated, 60000);
    assert.equal(check.difference, -8425);
});

test('a bridge with a missing step is not called reconciled by accident', () => {
    const steps = bridge();
    steps[1].value = null;

    const check = reconciles(walk(steps));

    assert.equal(check.agrees, false, 'the stated closing includes new business the walk could not add');
    assert.equal(check.walked, 45175);
});

test('a server that signs its own figures cannot flip a bar upside down', () => {
    const [, fall] = walk([
        { id: 'opening', value: '48250.000', sign: 0 },
        { id: 'churned', value: '-3900.000', sign: -1 },
    ]);

    assert.equal(fall.to, 44350, 'a negative value for a fall still falls');
    assert.equal(fall.span, 3900);
});

test('an empty bridge walks to an empty list', () => {
    assert.deepEqual(walk([]), []);
    assert.deepEqual(walk(undefined), []);
    assert.equal(reconciles([]).agrees, true, 'nothing to disagree with');
});
