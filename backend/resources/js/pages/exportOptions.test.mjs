/*
 * An export asks the question the screen is showing.
 *
 * `exportAs()` used to send the report id, the format, the range and the currency, and
 * nothing else: an owner who set the tax switch to including tax and grouped by salesperson
 * exported a file of net revenue grouped by customer — the report's own defaults — and
 * nothing on the file said the question had been replaced. The screen's own `run()` sends
 * `options()`, which carries the tax presentation, the grouping, the grain, the sort and its
 * direction, so the two calls are now built from one function.
 *
 * Lifted out of the single-file component and executed, in the shape `recordSource.test.mjs`
 * uses, rather than re-implemented here: a test that re-implements the function only asserts
 * that the test agrees with itself.
 */
import test from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';

const source = readFileSync(new URL('./ReportsPage.vue', import.meta.url), 'utf8');

/** One named function declaration out of the page, as a callable. */
function lift(name, args, state) {
    const opening = `function ${name}(`;
    const start = source.indexOf(opening);
    assert.notEqual(start, -1, `ReportsPage.vue declares no ${name}()`);
    const end = source.indexOf('\n}\n', start);
    assert.notEqual(end, -1, `ReportsPage.vue's ${name}() is not closed as expected`);

    const snippet = source.slice(start, end + '\n}'.length);
    // eslint-disable-next-line no-new-func
    const build = new Function(...args, `${snippet}\nreturn ${name};`);
    return build(...args.map((key) => state[key]));
}

/* The screen, with a non-default choice made in every control an export can carry. */
const state = {
    filters: {
        analyticsQuery: {
            range: 'last_30_days',
            tax_basis: 'accrual',
            companies: [1],
            currency: 'KWD',
            tax: 'including',
        },
    },
    page: { value: 3 },
    perPage: { value: 50 },
    sort: { value: 'order_count' },
    direction: { value: 'asc' },
    grouping: { value: 'salesperson' },
    grain: { value: 'month' },
};

const ARGS = ['filters', 'page', 'perPage', 'sort', 'direction', 'grouping', 'grain'];

test('the export carries every option the screen was run with', () => {
    const options = lift('options', ARGS, state)();
    const exportOptions = lift('exportOptions', [...ARGS, 'options'], { ...state, options: () => options })();

    // The five that were dropped, each the one the owner actually chose.
    assert.equal(exportOptions.tax, 'including');
    assert.deepEqual(exportOptions.dimensions, ['salesperson']);
    assert.equal(exportOptions.sort, 'order_count');
    assert.equal(exportOptions.direction, 'asc');
    assert.equal(exportOptions.grain, 'month');

    // Nothing the screen sends may be missing from the file's question, pagination aside.
    for (const key of Object.keys(options)) {
        if (key === 'page' || key === 'per_page') continue;
        assert.deepEqual(
            exportOptions[key],
            options[key],
            `${key} is on the screen's question and not on the export's`,
        );
    }
});

test('an export is not paginated', () => {
    // A file covers the whole answer. Sending page 3 of it would hand the owner a file that
    // begins in the middle of their own report and says nothing about where it starts.
    const options = lift('options', ARGS, state)();
    const exportOptions = lift('exportOptions', [...ARGS, 'options'], { ...state, options: () => options })();

    assert.equal(options.page, 3, 'the screen no longer paginates, so this test is out of date');
    assert.ok(!('page' in exportOptions));
    assert.ok(!('per_page' in exportOptions));
});

test('exportAs sends the options rather than only the range', () => {
    /*
     * The call site, read rather than run: `exportsApi.create` is what reaches the server and
     * the regression is a payload that leaves the options out of it.
     */
    const call = source.slice(source.indexOf('await exportsApi.create({'));
    const payload = call.slice(0, call.indexOf('});'));
    assert.match(payload, /\.\.\.exportOptions\(\)/, 'exportAs() sends no run options');
});
