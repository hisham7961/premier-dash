import { strict as assert } from 'node:assert';
import test from 'node:test';
import { MAX_SERIES, OTHER, isAdditive, shapeSeries } from './series.js';

const ok = (value) => ({ state: 'ok', value: String(value), currency: 'KWD', decimals: 3 });
const gone = (reason = 'not_recorded') => ({ state: 'unavailable', reason });

/** A row as the engine sends it for `revenue, by month, by category`. */
const row = (bucket, id, label, metric) => ({
    bucket,
    keys: { category: id },
    labels: { category: label },
    metrics: { revenue: metric },
});

const options = (overrides = {}) => ({
    metric: 'revenue',
    dimension: 'category',
    additive: true,
    labelOf: (r) => r?.labels?.category ?? '',
    bucketLabel: (b) => String(b).slice(0, 7),
    bucketFull: (b) => String(b),
    otherLabel: 'Other',
    ...overrides,
});

test('one grouping and no buckets is a single run of points', () => {
    const rows = [
        { keys: { category: 1 }, labels: { category: 'Devices' }, metrics: { revenue: ok(10) } },
        { keys: { category: 2 }, labels: { category: 'Services' }, metrics: { revenue: ok(4) } },
    ];

    const shaped = shapeSeries(rows, options());

    assert.equal(shaped.mode, 'single');
    assert.deepEqual(shaped.categories.map((c) => c.label), ['Devices', 'Services']);
    assert.equal(shaped.series.length, 1);
    assert.deepEqual(shaped.series[0].data, [10, 4]);
});

test('buckets with no grouping stay a single series over time', () => {
    const rows = [
        { bucket: '2026-11-01', metrics: { revenue: ok(10) } },
        { bucket: '2026-12-01', metrics: { revenue: ok(14) } },
    ];

    const shaped = shapeSeries(rows, options({ dimension: null }));

    assert.equal(shaped.mode, 'single');
    assert.deepEqual(shaped.categories.map((c) => c.label), ['2026-11', '2026-12']);
    assert.deepEqual(shaped.series[0].data, [10, 14]);
});

test('buckets and a grouping become one series per member, stacked when additive', () => {
    const rows = [
        row('2026-12-01', 13, 'Devices', ok(36)),
        row('2026-12-01', 16, 'Services', ok(35)),
        row('2026-11-01', 13, 'Devices', ok(20)),
        row('2026-11-01', 16, 'Services', ok(50)),
    ];

    const shaped = shapeSeries(rows, options());

    assert.equal(shaped.mode, 'stacked');
    assert.deepEqual(shaped.categories.map((c) => c.label), ['2026-11', '2026-12'], 'oldest first');
    assert.deepEqual(shaped.series.map((s) => s.label), ['Services', 'Devices'], 'biggest contributor leads');
    assert.deepEqual(shaped.series[0].data, [50, 35]);
    assert.deepEqual(shaped.series[1].data, [20, 36]);
});

test('a measure whose parts cannot be added is grouped, never stacked', () => {
    const rows = [
        row('2026-12-01', 13, 'Devices', ok(22)),
        row('2026-12-01', 16, 'Services', ok(31)),
    ];

    const shaped = shapeSeries(rows, options({ additive: false }));

    assert.equal(shaped.mode, 'grouped', 'stacking margins paints a total margin nobody measured');
});

test('a member missing from a bucket leaves a gap, not a nought', () => {
    const rows = [
        row('2026-11-01', 13, 'Devices', ok(20)),
        row('2026-12-01', 13, 'Devices', ok(30)),
        row('2026-12-01', 16, 'Services', ok(5)),
    ];

    const shaped = shapeSeries(rows, options());
    const services = shaped.series.find((s) => s.label === 'Services');

    assert.deepEqual(services.data, [null, 5]);
});

test('an unavailable figure plots as a gap and weighs nothing in the ranking', () => {
    const rows = [
        row('2026-12-01', 13, 'Devices', gone()),
        row('2026-12-01', 16, 'Services', ok(5)),
    ];

    const shaped = shapeSeries(rows, options());

    assert.equal(shaped.series[0].label, 'Services', 'a figure nobody can read does not outrank one you can');
    assert.deepEqual(shaped.series[1].data, [null]);
});

test('the tail of an additive measure is summed into one honest remainder', () => {
    const rows = [];
    for (let n = 0; n < MAX_SERIES + 3; n += 1) {
        rows.push(row('2026-12-01', n, `C${n}`, ok(100 - n)));
    }

    const shaped = shapeSeries(rows, options());

    assert.equal(shaped.series.length, MAX_SERIES + 1);
    assert.equal(shaped.series[MAX_SERIES].id, OTHER);
    // The three smallest: 100-8, 100-9, 100-10.
    assert.deepEqual(shaped.series[MAX_SERIES].data, [92 + 91 + 90]);
    assert.equal(shaped.omitted, 0, 'nothing was hidden — it was added up');
});

test('the tail of a measure that cannot be added is dropped and counted, never averaged', () => {
    const rows = [];
    for (let n = 0; n < MAX_SERIES + 2; n += 1) {
        rows.push(row('2026-12-01', n, `C${n}`, ok(100 - n)));
    }

    const shaped = shapeSeries(rows, options({ additive: false }));

    assert.equal(shaped.series.length, MAX_SERIES);
    assert.equal(shaped.series.some((s) => s.id === OTHER), false, 'averaging averages is fabrication');
    assert.equal(shaped.omitted, 2, 'so the chart can say so in words');
});

test('a remainder bucket where the whole tail is silent shows a gap', () => {
    const rows = [];
    for (let n = 0; n < MAX_SERIES; n += 1) {
        rows.push(row('2026-11-01', n, `C${n}`, ok(100 - n)));
        rows.push(row('2026-12-01', n, `C${n}`, ok(100 - n)));
    }
    // One tail member, reporting in November only.
    rows.push(row('2026-11-01', 99, 'Tail', ok(3)));

    const shaped = shapeSeries(rows, options());
    const other = shaped.series.find((s) => s.id === OTHER);

    assert.deepEqual(other.data, [3, null], 'December has no remainder, which is not a remainder of nought');
});

test('additivity is read off the server contract, not guessed from the unit', () => {
    assert.equal(isAdditive({ aggregation: 'additive', totals_by_sum: true }), true);
    assert.equal(isAdditive({ aggregation: 'ratio', totals_by_sum: false }), false, 'a margin is money-shaped and not summable');
    assert.equal(isAdditive({ aggregation: 'semi_additive', totals_by_sum: false }), false);
    assert.equal(isAdditive({ aggregation: 'additive' }), true, 'the class alone is enough when the flag is absent');
    assert.equal(isAdditive(null), false, 'no contract, no stacking');
});

test('an empty answer shapes to nothing without throwing', () => {
    const shaped = shapeSeries([], options());

    assert.equal(shaped.mode, 'single');
    assert.deepEqual(shaped.categories, []);
    assert.deepEqual(shaped.series[0].data, []);
    assert.deepEqual(shapeSeries(undefined, options()).categories, []);
});

test('a bucket carries the key the server spelled, so partial buckets can be matched', () => {
    const rows = [
        row('2026-11-01 00:00:00', 13, 'Devices', ok(20)),
        row('2026-12-01 00:00:00', 13, 'Devices', ok(30)),
    ];

    const shaped = shapeSeries(rows, options());

    assert.deepEqual(
        shaped.categories.map((c) => c.key_raw),
        ['2026-11-01 00:00:00', '2026-12-01 00:00:00'],
        'the label is for reading and cannot be matched against',
    );
});

test('a flat run of points carries its own bucket key, or null where there is none', () => {
    const bucketed = shapeSeries(
        [{ bucket: '2026-12-01', metrics: { revenue: ok(1) } }],
        options({ dimension: null }),
    );
    assert.equal(bucketed.categories[0].key_raw, '2026-12-01');

    const ranked = shapeSeries(
        [{ keys: { category: 1 }, labels: { category: 'Devices' }, metrics: { revenue: ok(1) } }],
        options(),
    );
    assert.equal(ranked.categories[0].key_raw, null, 'a ranking has no bucket to name');
});
