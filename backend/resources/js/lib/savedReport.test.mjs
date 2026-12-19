/*
 * A saved setup has to survive the round trip.
 *
 * What the page sends is validated field by field by the server, which refuses anything the
 * chosen report does not offer; what comes back has to put the same controls back on screen.
 * The two directions live in one module so they cannot drift, and these tests are what say
 * they have not.
 */
import test from 'node:test';
import assert from 'node:assert/strict';

const { definitionFrom, stateFrom } = await import('./savedReport.js');

const ranking = { id: 'sales_by_product', visualisation: 'bar' };
const series = { id: 'sales_over_time', grain: 'monthly', visualisation: 'line' };

test('a setup carries the report, the cut, the sort and the period', () => {
    const payload = definitionFrom({
        report: 'sales_by_product',
        grouping: 'brand',
        grain: null,
        respondsToTax: true,
        tax: 'including',
        sort: 'gross_profit',
        direction: 'asc',
        perPage: 50,
        visualisation: 'table',
        range: 'this_quarter',
    });

    assert.deepEqual(payload, {
        report: 'sales_by_product',
        dimensions: ['brand'],
        tax: 'including',
        sort: 'gross_profit',
        direction: 'asc',
        per_page: 50,
        visualisation: 'table',
        range: 'this_quarter',
    });
});

test('a page number is never part of a setup', () => {
    const payload = definitionFrom({ report: 'invoices', perPage: 25, range: 'last_30_days', page: 7 });

    assert.equal('page' in payload, false);
    assert.equal('sql' in payload, false);
});

test('a custom period carries its two dates, and a named one does not', () => {
    const custom = definitionFrom({
        report: 'invoices', perPage: 25, range: 'custom', start: '2026-01-01', end: '2026-03-31',
    });
    assert.equal(custom.start, '2026-01-01');
    assert.equal(custom.end, '2026-03-31');

    const named = definitionFrom({
        report: 'invoices', perPage: 25, range: 'last_month', start: '2026-01-01', end: '2026-03-31',
    });
    assert.equal('start' in named, false);
    assert.equal('end' in named, false);
});

test('a tax presentation is only promised by a report that answers to it', () => {
    const silent = definitionFrom({ report: 'invoices', perPage: 25, range: 'this_year', tax: 'including' });
    assert.equal('tax' in silent, false);
});

test('the bucket the server chose is kept, so a setup reopens on the same buckets', () => {
    const payload = definitionFrom({
        report: 'sales_over_time', perPage: 25, range: 'last_365_days', grain: null, metaGrain: 'monthly',
    });

    assert.equal(payload.grain, 'monthly');
});

test('a stored setup comes back as the controls that made it', () => {
    const state = stateFrom(
        {
            report: 'sales_by_product',
            dimensions: ['brand'],
            sort: 'revenue',
            direction: 'desc',
            per_page: 50,
            visualisation: 'table',
            tax: 'including',
            range: 'custom',
            start: '2026-01-01',
            end: '2026-03-31',
        },
        ranking,
    );

    assert.equal(state.grouping, 'brand');
    assert.equal(state.perPage, 50);
    assert.equal(state.visualisation, 'table');
    assert.equal(state.tax, 'including');
    assert.equal(state.range, 'custom');
    assert.equal(state.end, '2026-03-31');
});

test('a setup saved before the drawing was stored opens as its report is drawn', () => {
    assert.equal(stateFrom({ report: 'sales_over_time' }, series).visualisation, 'line');
    assert.equal(stateFrom({ report: 'sales_by_product' }, ranking).visualisation, 'table');
});

test('what the page sends is what the page reads back', () => {
    const before = {
        report: 'sales_over_time',
        grouping: null,
        grain: 'weekly',
        respondsToTax: true,
        tax: 'excluding',
        sort: 'revenue',
        direction: 'desc',
        perPage: 100,
        visualisation: 'area',
        range: 'last_90_days',
    };

    const after = stateFrom(definitionFrom(before), series);

    assert.equal(after.report, before.report);
    assert.equal(after.grain, before.grain);
    assert.equal(after.sort, before.sort);
    assert.equal(after.direction, before.direction);
    assert.equal(after.perPage, before.perPage);
    assert.equal(after.visualisation, before.visualisation);
    assert.equal(after.tax, before.tax);
    assert.equal(after.range, before.range);
});
