/*
 * No chart turns a figure nobody measured into a nought.
 *
 * Every branch of `AnalysisChart.buildOption()` passes `null` through to ECharts, which draws
 * it as a gap, and the tooltip and the total both skip it — every branch but one. The donut
 * built its slices with `value: only.data[index] ?? 0`, so a category this engine could not
 * value was painted as a named segment of length nought, labelled "0", indistinguishable from
 * a category that genuinely sold nothing. A ring asserts that each slice is a share of one
 * whole; an unmeasured category is not a share of nought, and on a ring there is no gap to
 * draw it as. It is left off and counted in a note instead.
 *
 * No finding named this. It was found while fixing the two charting findings next to it, and
 * it is the platform's cardinal rule — missing data is never presented as zero — broken on
 * the one mark whose whole claim is about proportions.
 *
 * Two halves: the branch itself, lifted and run, and a scan so the next chart cannot do it
 * again somewhere else.
 */
import test from 'node:test';
import assert from 'node:assert/strict';
import { readdirSync, readFileSync } from 'node:fs';
import { dirname, join } from 'node:path';
import { fileURLToPath } from 'node:url';

const COMPONENTS = dirname(fileURLToPath(import.meta.url));
const analysisChart = readFileSync(join(COMPONENTS, 'AnalysisChart.vue'), 'utf8');

/** The donut's slice builder, exactly as the component ships it, as a callable. */
function donutSlices(categories, values) {
    const at = analysisChart.indexOf('data: categories');
    assert.notEqual(at, -1, 'AnalysisChart.vue no longer builds its donut slices from categories');

    // Up to the line that closes the `data:` entry — the last line of the expression whose
    // indentation returns to the property's own level.
    const tail = analysisChart.slice(at);
    const end = tail.indexOf('\n                },');
    assert.notEqual(end, -1, "the donut's series entry is not closed as expected");

    const expression = tail.slice('data: '.length, end).replace(/,\s*$/, '');

    // The mark of an estimate is written behind a name by two helpers of the component.
    // eslint-disable-next-line no-new-func
    return new Function('categories', 'only', 'withMark', 'isEstimate', `return (${expression});`)(
        categories,
        { data: values, raw: values.map((value) => ({ value })) },
        (words, estimate) => (estimate ? `${words} (estimate)` : words),
        (metric) => metric?.estimate === true,
    );
}

test('a category with no figure is not drawn as a slice of nought', () => {
    const slices = donutSlices(
        [{ label: 'Kuwait' }, { label: 'Dubai' }, { label: 'Doha' }],
        ['4000.000', null, '1000.000'],
    );

    assert.deepEqual(slices, [
        { name: 'Kuwait', value: '4000.000' },
        { name: 'Doha', value: '1000.000' },
    ]);

    // The specific regression: no slice may carry a zero that stands in for an absence.
    assert.ok(
        !slices.some((slice) => slice.name === 'Dubai'),
        'the unmeasured category is on the ring',
    );
    assert.ok(
        !slices.some((slice) => slice.value === 0 || slice.value === '0'),
        'an unavailable figure is drawn as nought',
    );
});

test('a genuine nought is still a category the ring names', () => {
    // The distinction this is all for: nothing sold is a measurement, and it keeps its place.
    const slices = donutSlices([{ label: 'Kuwait' }, { label: 'Dubai' }], ['4000.000', '0.000']);

    assert.deepEqual(slices, [
        { name: 'Kuwait', value: '4000.000' },
        { name: 'Dubai', value: '0.000' },
    ]);
});

test('every measured category keeps its slice', () => {
    const slices = donutSlices(
        [{ label: 'a' }, { label: 'b' }],
        ['1.000', '2.000'],
    );
    assert.equal(slices.length, 2);
});

test('the chart says how many groups it left off the ring', () => {
    // Dropping the slice is only half of it: a ring missing parts it does not mention is a
    // ring a reader will read as whole.
    const at = analysisChart.indexOf('const donutUnmeasured = computed(');
    assert.notEqual(at, -1, 'nothing counts the unmeasured slices');
    assert.match(analysisChart, /t\('chart\.donutUnmeasured', \{ n: donutUnmeasured \}\)/);

    const en = readFileSync(join(COMPONENTS, '../i18n/en.js'), 'utf8');
    const ar = readFileSync(join(COMPONENTS, '../i18n/ar.js'), 'utf8');
    assert.match(en, /donutUnmeasured:/);
    assert.match(ar, /donutUnmeasured:/);
});

test('no chart component coerces an unavailable figure to zero', () => {
    /*
     * The class, not the instance. `?? 0` or `|| 0` on the value a mark is drawn from turns
     * "we could not measure this" into "this is nought" — and it does so silently, because
     * the mark looks exactly like a measured nought. A count or an index may default to zero;
     * a figure on a chart may not.
     */
    const offenders = [];
    const DRAWN_VALUE = /\b(value|data)\s*:\s*[^,\n]*\?\?\s*0\b|\b(value|data)\s*:\s*[^,\n]*\|\|\s*0\b/;

    const kit = readdirSync(join(COMPONENTS, 'charts')).filter((name) => /\.(vue|js)$/.test(name)).map((name) => join('charts', name));
    assert.ok(kit.length > 20, 'the drawings are not being read');

    for (const name of [...readdirSync(COMPONENTS).filter((one) => one.endsWith('.vue') && /Chart|Spark|Bar|Waterfall|Heatmap|Ranking|Progress|Gauge/i.test(one)), ...kit]) {

        readFileSync(join(COMPONENTS, name), 'utf8').split('\n').forEach((line, i) => {
            const trimmed = line.trimStart();
            if (trimmed.startsWith('//') || trimmed.startsWith('*')) return;
            if (DRAWN_VALUE.test(line)) offenders.push(`${name}:${i + 1} ${trimmed}`);
        });
    }

    assert.deepEqual(offenders, [], 'a chart draws an unavailable figure as nought');
});
