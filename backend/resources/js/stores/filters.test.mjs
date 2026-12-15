/*
 * The global filter, where a link names the period.
 *
 * A pasted link is untrusted input: it reaches the analytics endpoints as a range, so an
 * unknown preset or a malformed date must fall back to the default rather than be sent on.
 */
import test from 'node:test';
import assert from 'node:assert/strict';

globalThis.window = { location: { search: '' } };
globalThis.sessionStorage = {
    _v: null,
    getItem() { return this._v; },
    setItem(_key, value) { this._v = value; },
};

const { createPinia, setActivePinia } = await import('pinia');
const { useFilterStore } = await import('./filters.js');

function storeFor(search) {
    window.location.search = search;
    sessionStorage._v = null;
    setActivePinia(createPinia());
    return useFilterStore();
}

test('a link that names a period opens on that period', () => {
    const store = storeFor('?range=last_365_days');
    assert.equal(store.range, 'last_365_days');
    assert.equal(store.query.range, 'last_365_days');
});

test('a link may carry a custom range, and both dates must be real dates', () => {
    const good = storeFor('?range=custom&start=2026-01-01&end=2026-03-31');
    assert.equal(good.range, 'custom');
    assert.equal(good.query.start, '2026-01-01');
    assert.equal(good.query.end, '2026-03-31');

    // A custom range missing an end, or carrying something that is not a date, is not a
    // range at all; the default stands rather than a half-specified window being sent.
    assert.equal(storeFor('?range=custom&start=2026-01-01').range, 'last_30_days');
    assert.equal(storeFor('?range=custom&start=yesterday&end=today').range, 'last_30_days');
});

test('a period the server does not answer is ignored, not forwarded', () => {
    assert.equal(storeFor('?range=since_the_dawn_of_time').range, 'last_30_days');
    assert.equal(storeFor("?range=last_30_days'; DROP TABLE").range, 'last_30_days');
    assert.equal(storeFor('').range, 'last_30_days');
});

test('a period in the link beats the one saved from an earlier page', () => {
    window.location.search = '?range=last_7_days';
    sessionStorage._v = JSON.stringify({ range: 'this_year' });
    setActivePinia(createPinia());
    assert.equal(useFilterStore().range, 'last_7_days');
});

/*
 * One switch, two parameters, and they must never disagree.
 *
 * The older endpoints — the dashboard, the customer list, the exports — take `tax_basis`
 * with two values. The BI engine takes `tax` with four. They are the same question asked of
 * two generations of API, and a reader turns one control. If the store lets them drift, two
 * screens print revenue on opposite sides of VAT under the same heading, which is the kind of
 * defect an owner finds by not trusting the product any more.
 */
test('moving the tax basis moves the engine presentation with it', () => {
    const filters = storeFor('');

    filters.setTaxBasis('including_tax');
    assert.equal(filters.taxBasis, 'including_tax');
    assert.equal(filters.tax, 'including');

    filters.setTaxBasis('excluding_tax');
    assert.equal(filters.taxBasis, 'excluding_tax');
    assert.equal(filters.tax, 'excluding');

    // Anything that is not the inclusive value is the exclusive one, including nonsense from
    // a pasted link, and the engine follows that too rather than keeping a stale presentation.
    filters.setTaxBasis('including_tax');
    filters.setTaxBasis('nonsense');
    assert.equal(filters.taxBasis, 'excluding_tax');
    assert.equal(filters.tax, 'excluding');
});

test('moving the engine presentation moves the basis with it', () => {
    const filters = storeFor('');

    // The direction that always worked. `tax_only` and `breakdown` are questions about the tax
    // itself, so neither asks for figures that include it.
    for (const [presentation, basis] of [
        ['including', 'including_tax'],
        ['excluding', 'excluding_tax'],
        ['tax_only', 'excluding_tax'],
        ['breakdown', 'excluding_tax'],
    ]) {
        filters.setTax(presentation);
        assert.equal(filters.tax, presentation, presentation);
        assert.equal(filters.taxBasis, basis, presentation + ' basis');
    }
});
