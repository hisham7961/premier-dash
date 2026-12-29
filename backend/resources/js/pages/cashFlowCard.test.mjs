/*
 * The engine's per-bucket refusals reach the reader.
 *
 * `BalanceChain` stops at the first flow it cannot value and every closing after it is
 * unavailable — one withheld permission, or one missing exchange rate on day twelve of
 * thirty, is enough. The cash page computed its line from the buckets that did close and put
 * the chart *and* the per-bucket table behind `v-if="series.length"`, so:
 *
 *  - a reader holding part of the finance permissions — the case the component-by-component
 *    withholding exists for — got a cash page with the headline reason shown and no bucket
 *    detail whatsoever, and could not see which flow was withheld or in which bucket;
 *  - a reader whose chain broke mid-horizon got a chart over the first eleven of thirty
 *    buckets, under a subtitle naming day thirty and with nothing saying it stopped short.
 *
 * The comment above the computed promised the opposite: "the shortfall rows alone are
 * plotted and the chart says so rather than drawing a line through gaps it invented". There
 * was no such note. The server side needed nothing — `CashFlowStatementTest` already proves
 * the payload carries a reason per bucket.
 *
 * There is no DOM on the web side, so this is the component's own `series` and `dropped`
 * lifted out and run, plus the structural rule about which element the guard sits on.
 */
import test from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';

const page = readFileSync(new URL('./CashFlowPage.vue', import.meta.url), 'utf8');

/*
 * The three computeds, lifted out of the single-file component and run.
 *
 * One slice rather than three, because they depend on each other: `dropped` is
 * `buckets.length - series.length`. Taken verbatim from the source, so the test cannot drift
 * away from the component by re-implementing it.
 */
function lift(name) {
    const from = page.indexOf('const buckets = computed(');
    assert.notEqual(from, -1, 'CashFlowPage.vue has no buckets computed');
    const last = page.indexOf('const firstUnavailable = computed(');
    assert.notEqual(last, -1, 'CashFlowPage.vue names no first unavailable bucket');
    const to = page.indexOf('\n});', last) + '\n});'.length;

    const block = page.slice(from, to);
    assert.match(block, /const dropped = computed\(/, 'nothing counts the dropped buckets');

    const preamble = 'const computed = (f) => ({ get value() { return f(); } });\n';

    // eslint-disable-next-line no-new-func
    const build = new Function('plan', `${preamble}${block}\nreturn { buckets, series, dropped, firstUnavailable };`);

    return (buckets) => build({ value: { buckets } })[name].value;
}

const ok = (bucket, value) => ({
    bucket,
    opening: { state: 'ok', value: '1.000' },
    inflow: { state: 'ok', value: '1.000' },
    outflow: { state: 'ok', value: '1.000' },
    closing: { state: 'ok', value },
});

const refused = (bucket, reason) => ({
    bucket,
    opening: { state: 'unavailable', reason },
    inflow: { state: 'unavailable', reason },
    outflow: { state: 'ok', value: '1.000' },
    closing: { state: 'unavailable', reason, value: null },
});

test('the line holds only the buckets that closed', () => {
    const series = lift('series');
    assert.deepEqual(
        series([ok('2026-12-01', '10.000'), refused('2026-12-02', 'missing_exchange_rate')]),
        [{ bucket: '2026-12-01', value: '10.000' }],
    );
});

test('the chart reports how many buckets it left out', () => {
    const dropped = lift('dropped');

    // Broken at bucket 4 of 6: the subtitle still names the whole horizon, so the count is
    // the only thing that can say the line stops short.
    const six = [
        ok('2026-12-01', '6.000'), ok('2026-12-02', '5.000'), ok('2026-12-03', '4.000'),
        refused('2026-12-04', 'missing_exchange_rate'),
        refused('2026-12-05', 'missing_exchange_rate'),
        refused('2026-12-06', 'missing_exchange_rate'),
    ];
    assert.equal(dropped(six), 3);

    // Nothing dropped is nothing said.
    assert.equal(dropped([ok('2026-12-01', '1.000'), ok('2026-12-02', '2.000')]), 0);

    // And the case the withholding exists for: no bucket closes at all.
    assert.equal(dropped([refused('2026-12-01', 'not_permitted'), refused('2026-12-02', 'not_permitted')]), 2);
});

test('the first bucket that could not close is named, with its reason', () => {
    const first = lift('firstUnavailable');

    assert.deepEqual(
        first([ok('2026-12-01', '1.000'), refused('2026-12-02', 'not_permitted'), refused('2026-12-03', 'not_permitted')]),
        { bucket: '2026-12-02', reason: 'not_permitted' },
    );
    assert.equal(first([ok('2026-12-01', '1.000')]), null);
});

test('the bucket table is not behind the chart\'s condition', () => {
    /*
     * The structural half, which is the defect itself: one `v-if` over a card holding both.
     * The table is where the engine's refusals are, so the less the chart can draw the more
     * the table is worth reading — exactly backwards from taking it away with the line.
     */
    const at = page.indexOf('v-if="balanceDays.length"');
    assert.notEqual(at, -1, 'nothing guards the drawing on having something to draw');

    // Whatever that condition guards, it is not the element that renders the buckets.
    const guarded = page.slice(at, page.indexOf('/>', at));
    assert.ok(
        !guarded.includes(':rows="buckets"') && !guarded.includes(':rows="plan.buckets"'),
        'the per-bucket table is inside the element guarded by the drawing\'s condition',
    );

    // And the sheet the table sits in opens on there being buckets, not on there being a line.
    assert.match(page, /<Sheet\s*\n\s*v-if="buckets\.length"/);
    assert.match(page, /<DataTable v-if="!isNarrow" :columns="bucketColumns" :rows="listed"/);

    // The rows are the periods in which something moves, or every one of them. A period that could not be worked out always moves.
    assert.match(page, /const listed = computed\(\(\) => \(every\.value \? buckets\.value : buckets\.value\.filter\(\(row\) => !isStill\(row\)\)\)\);/);
});

test('the truncation is said in words, in both languages', () => {
    // The drawing itself carries the sentence, as the part it could not draw, or as all it has to say.
    assert.match(page, /:partly="truncation"/);
    assert.match(page, /dropped\.value > 0 \?/);
    assert.match(page, /cashFlow\.bucketsWithoutClosing/);

    for (const dictionary of ['en.js', 'ar.js']) {
        const words = readFileSync(new URL(`../i18n/${dictionary}`, import.meta.url), 'utf8');
        assert.match(words, /bucketsWithoutClosing:/, `${dictionary} has no sentence for a truncated horizon`);
    }
});

test('the comment above the computed describes the code below it', () => {
    // The old one promised a note the component did not have, which is how the gap survived
    // a reading.
    const at = page.indexOf('const buckets = computed(');
    const preamble = page.slice(page.lastIndexOf('/*', at), at);
    assert.ok(
        !/the chart says so rather than drawing a line through gaps it invented/.test(preamble),
        'the comment still claims a note the component does not render',
    );
});
