import { strict as assert } from 'node:assert';
import test from 'node:test';
import { MAX_SERIES, OTHER, isAdditive, shapeSeries } from './series.js';
import { readFileSync } from 'node:fs';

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

test('a remainder is as sure as the least sure of its parts', () => {
    const months = ['2026-10-01', '2026-11-01', '2026-12-01'];
    const rows = [];
    for (let n = 0; n < MAX_SERIES; n += 1) {
        for (const month of months) rows.push(row(month, n, `C${n}`, ok(100 - n)));
    }
    const last = [ok(2), { ...ok(2), state: 'estimated' }, gone()];
    months.forEach((month, at) => rows.push(row(month, 98, 'Tail', ok(3)), row(month, 99, 'End', last[at])));

    const other = shapeSeries(rows, options()).series.find((s) => s.id === OTHER);

    assert.deepEqual(other.raw.map((metric) => metric.state), ['ok', 'estimated', 'unavailable']);
    assert.deepEqual(other.data, [5, 5, null], 'without the withheld part the sum is short by an amount nobody knows');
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

/*
 * ── A ring only divides a figure that adds up ─────────────────────────────────────────────
 *
 * The donut's rule is stated in prose on `WidgetKind` and was checked nowhere. Both pickers
 * offered it on row count alone — the Explorer for any figure with a dimension and no grain,
 * the Statistics Centre for any answer of three rows or fewer — so an owner could pick
 * "Margin %" or "Distinct customers" by salesperson and get four percentages drawn as
 * quarters of a circle, or customer counts whose slices double-count anyone who bought from
 * two salespeople. A ring asserts shares of a whole; a non-additive figure has no whole.
 */
test('the predicate the pickers read is the registry\'s own', () => {
    assert.equal(isAdditive({ id: 'revenue', totals_by_sum: true }), true);
    assert.equal(isAdditive({ id: 'margin_percent', totals_by_sum: false }), false);
    assert.equal(isAdditive({ id: 'customer_count', totals_by_sum: false }), false);
    assert.equal(isAdditive(null), false);
    assert.equal(isAdditive(undefined), false);
});

test('neither picker offers a ring for a figure that does not add up', () => {
    const explorer = readFileSync(new URL('../pages/ExplorerPage.vue', import.meta.url), 'utf8');
    const panel = readFileSync(new URL('../components/StatisticsPanelCard.vue', import.meta.url), 'utf8');

    for (const [name, source] of [['ExplorerPage', explorer], ['StatisticsPanelCard', panel]]) {
        assert.match(source, /isAdditive/, `${name} does not consult the aggregation`);
        assert.match(
            source,
            /donutIsHonest/,
            `${name} decides the donut on something other than whether the figure adds up`,
        );

        // The offer has to be behind the predicate, not merely near it.
        const offer = /if \(([^)]*)\)[^\n]*view\.donut/.exec(source)
            ?? /donutIsHonest\.value\) \{\s*\n[^\n]*view\.donut/.exec(source);
        assert.ok(offer, `${name} offers the donut unconditionally`);
        assert.match(String(offer[0]), /donutIsHonest/);
    }
});

test('a ring of two measures is two wholes, so it is not offered', () => {
    // Lifted from the Explorer, because "one metric" is half the rule and the easier half
    // to lose: a donut over two measures has no single total to be a share of.
    const explorer = readFileSync(new URL('../pages/ExplorerPage.vue', import.meta.url), 'utf8');
    const at = explorer.indexOf('const donutIsHonest = computed(');
    assert.notEqual(at, -1);
    const body = explorer.slice(at, explorer.indexOf('\n});', at) + '\n});'.length);

    const decide = (question, catalogue) => new Function(
        'computed', 'question', 'metrics', 'isAdditive',
        `${body}\nreturn donutIsHonest.value;`,
    )(
        (f) => ({ get value() { return f(); } }),
        question,
        { value: catalogue },
        isAdditive,
    );

    const CATALOGUE = [
        { id: 'revenue', totals_by_sum: true },
        { id: 'margin_percent', totals_by_sum: false },
    ];

    assert.equal(decide({ metrics: ['revenue'] }, CATALOGUE), true);
    assert.equal(decide({ metrics: ['margin_percent'] }, CATALOGUE), false);
    assert.equal(decide({ metrics: ['revenue', 'margin_percent'] }, CATALOGUE), false);
    assert.equal(decide({ metrics: [] }, CATALOGUE), false);
    assert.equal(decide({ metrics: ['not_in_the_catalogue'] }, CATALOGUE), false);
});
