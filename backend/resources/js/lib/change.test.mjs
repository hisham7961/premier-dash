/*
 * Which change a badge prints, and what colour it gives it.
 *
 * Both answers used to be the client's own. The unit came from nowhere at all — every movement was
 * rendered behind a `%`, so a gross margin going from 40% to 50% was published as "+25%", which is
 * a true statement about the number and a false one about the business. The colour came from a
 * per-call-site `inverted` flag, correct on the web and two-thirds missing on the handset, so a
 * rise in discounts was green on a phone and red on a laptop.
 *
 * The server now decides both, from the metric registry, and these are the rules the clients read
 * them by. No component harness exists in this project, which is why the rules live in `lib/` and
 * the components hold only bindings.
 */

import assert from 'node:assert/strict';
import test from 'node:test';
import { changeChannel, changeTone } from './metric.js';
import { formatPoints } from './money.js';

const ok = (value, meta = {}) => ({ state: 'ok', value, meta });
const withheld = (reason) => ({ state: 'unavailable', value: null, reason });

test('a relative movement is read from the percentage channel', () => {
    const channel = changeChannel({ percent: ok('25.00'), points: withheld('measured_in_points') });

    assert.equal(channel.unit, 'percent');
    assert.equal(channel.metric.value, '25.00');
});

test('a percentage metric moves in points, and that is the channel read', () => {
    const channel = changeChannel({ percent: withheld('measured_in_points'), points: ok('10') });

    assert.equal(channel.unit, 'points');
    assert.equal(channel.metric.value, '10');
});

test('a movement with neither channel filled is no movement at all', () => {
    assert.equal(changeChannel({ percent: withheld('new_activity'), points: withheld('measured_in_points') }), null);
    assert.equal(changeChannel({}), null);
    assert.equal(changeChannel(null), null);
});

test('a payload from before the points channel existed still reads', () => {
    // The KPI calculator sends `percent` alone, with no `points` key. Every screen fed by it has
    // to keep working unchanged.
    const channel = changeChannel({ percent: ok('-4.55', { direction: 'down' }) });

    assert.equal(channel.unit, 'percent');
    assert.equal(channel.metric.value, '-4.55');
});

test('the server\'s verdict on whether a movement is welcome is the one used', () => {
    // A rise in discounts: direction up, and bad news. The registry says so and the payload
    // carries it, so the badge is red without the page keeping its own list of inverted metrics.
    assert.equal(changeTone(ok('400.00'), { direction: 'up', favourable: false }), 'danger');
    assert.equal(changeTone(ok('400.00'), { direction: 'up', favourable: true }), 'positive');

    // And a fall in them is the good news.
    assert.equal(changeTone(ok('-80.00'), { direction: 'down', favourable: true }), 'positive');
    assert.equal(changeTone(ok('-80.00'), { direction: 'down', favourable: false }), 'danger');
});

test('a verdict cannot colour a movement that did not happen', () => {
    assert.equal(changeTone(ok('0.00'), { direction: 'flat', favourable: false }), 'neutral');
    assert.equal(changeTone(ok('0'), { favourable: false }), 'neutral');
});

test('without a verdict the caller\'s own assertion still decides', () => {
    // Screens with no metric definition to hand — a target against its achievement — pass
    // `inverted` instead, and that path is unchanged.
    assert.equal(changeTone(ok('12.00'), { direction: 'up' }), 'positive');
    assert.equal(changeTone(ok('12.00'), { direction: 'up', inverted: true }), 'danger');
    assert.equal(changeTone(ok('-12.00'), { direction: 'down', inverted: true }), 'positive');
});

test('a verdict of false is not confused with no verdict', () => {
    // The trap this guards: `favourable` is declared on the badge without a type precisely so that
    // Vue does not cast an absent boolean prop to `false`. If `null` and `false` were treated
    // alike here, every screen that passes no verdict would have had its badge turned red.
    assert.equal(changeTone(ok('12.00'), { direction: 'up', favourable: null }), 'positive');
    assert.equal(changeTone(ok('12.00'), { direction: 'up', favourable: undefined }), 'positive');
    assert.equal(changeTone(ok('12.00'), { direction: 'up', favourable: false }), 'danger');
});

test('a direction stated inside the metric is read where the payload has none beside it', () => {
    assert.equal(changeTone(ok('-4.55', { direction: 'down' }), { favourable: true }), 'positive');
    assert.equal(changeTone(ok('-4.55', { direction: 'down' }), { favourable: false }), 'danger');
});

test('points are written to the same precision as the figures they came from', () => {
    // A margin of 36.23% against 37.30% is a movement of 1.07 points. At one decimal the badge
    // said 1.1, and a reader subtracting the two numbers in front of them got 1.07.
    assert.equal(formatPoints('-1.07', { unit: 'pts' }), '−1.07 pts');
    assert.equal(formatPoints('10', { unit: 'pts' }), '+10.00 pts');
    assert.equal(formatPoints('-8.5', { unit: 'pts' }), '−8.50 pts');
    // Zero keeps its sign, exactly as `formatPercent` does for a flat percentage — the badge
    // renders the em-dash glyph and a neutral tone over it anyway, and one rule beats two.
    assert.equal(formatPoints('0', { unit: 'pts' }), '+0.00 pts');
});

test('points carry the Arabic unit in Arabic, and the figure stays a figure', () => {
    const text = formatPoints('10', { locale: 'ar', unit: 'نقطة' });

    assert.ok(text.endsWith('نقطة'), text);
    assert.ok(/[\d٠-٩]/u.test(text), text);
});

test('a missing points figure prints the em dash, not a zero', () => {
    assert.equal(formatPoints(null, { unit: 'pts' }), '—');
    assert.equal(formatPoints(undefined, { unit: 'pts' }), '—');
    assert.equal(formatPoints('', { unit: 'pts' }), '—');
});
