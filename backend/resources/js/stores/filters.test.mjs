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
const { canFollow, useFilterStore } = await import('./filters.js');

function storeFor(search) {
    window.location.search = search;
    sessionStorage._v = null;
    setActivePinia(createPinia());
    return useFilterStore();
}

test('a link that is followed shows its companies and its days, and only what the reader holds', () => {
    const store = storeFor('');
    store.setCompanies([1]);
    const granted = [{ id: 1 }, { id: 4 }, { id: 5 }];
    const link = { companies: '4,5', range: 'custom', start: '2026-07-04', end: '2026-07-04' };

    store.follow(link, granted, true);
    assert.deepEqual([store.companies, store.query.start, store.query.end], [[4, 5], '2026-07-04', '2026-07-04']);

    store.follow({ companies: '4,9' }, granted, true);
    store.follow({ companies: '1,4' }, granted, false);
    store.follow({ range: 'custom', start: '2026-02-31', end: '2026-03-01' }, granted, true);
    store.follow({}, granted, true);
    assert.deepEqual([store.companies, store.query.start], [[4, 5], '2026-07-04']);
});

test('the days of a link come with its companies or not at all', () => {
    const store = storeFor('');
    store.setCompanies([1]);
    const before = [store.query.start, store.query.end, store.query.range];
    const link = { companies: '4,5', range: 'custom', start: '2026-07-04', end: '2026-07-04' };

    store.follow(link, [{ id: 1 }, { id: 4 }, { id: 5 }], false);
    store.follow(link, [{ id: 1 }, { id: 4 }], true);
    assert.deepEqual([store.companies, store.query.start, store.query.end, store.query.range], [[1], ...before]);
    assert.ok(canFollow('4', [{ id: 4 }], false) && canFollow(undefined, [], false));
    assert.ok(!canFollow('4,5', [{ id: 4 }, { id: 5 }], false));
});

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

/* ── What the legal center is narrowed to ─────────────────────────────────────────────── */

test('a country, an activity and a day are sent under the names the server narrows by', () => {
    const store = storeFor('');
    assert.deepEqual(store.legalQuery, {});

    store.setLegalView({ jurisdiction: 3 });
    store.setLegalView({ activity: 'cosmetics', asOf: '2026-06-30' });
    assert.deepEqual(store.legalQuery, { jurisdiction_id: 3, activity_code: 'cosmetics', as_of: '2026-06-30' });

    // Taking one back leaves the others, and a sales figure is asked for without any of them.
    store.setLegalView({ activity: null });
    assert.deepEqual(store.legalQuery, { jurisdiction_id: 3, as_of: '2026-06-30' });
    assert.ok(!('jurisdiction_id' in store.query) && !('as_of' in store.query));
});

test('what was chosen is there when the page is opened again, and what is not a choice is dropped', () => {
    storeFor('').setLegalView({ jurisdiction: 3, activity: 'cosmetics', asOf: '2026-06-30' });
    setActivePinia(createPinia());
    assert.deepEqual(useFilterStore().legalQuery, { jurisdiction_id: 3, activity_code: 'cosmetics', as_of: '2026-06-30' });

    for (const saved of [{ jurisdiction: '3; DROP' }, { activity: '<b>' }, { asOf: '2026-02-31' }, { asOf: 'yesterday' }]) {
        window.location.search = '';
        sessionStorage._v = JSON.stringify(saved);
        setActivePinia(createPinia());
        assert.deepEqual(useFilterStore().legalQuery, {}, JSON.stringify(saved));
    }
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

/*
 * And the getter each caller actually reads, which is where the switch was lost.
 *
 * `query` carries `tax_basis` — the dashboard's two-way flag. `analyticsQuery` carries `tax`,
 * the engine's four-way presentation. The intelligence endpoints read only the second and
 * ignore the first, so a component that spread `query` showed net figures whatever the reader
 * had chosen, and a move between two presentations sharing a basis — "tax only" to "full
 * breakdown" — did not even redraw, because nothing in the payload had changed (BIA-02).
 *
 * Checked across every component and page rather than in the two that were wrong: the rule is
 * "an engine caller builds its question from `analyticsQuery`", and the next component to ask
 * the engine something should not be able to reintroduce this quietly.
 */
test('every caller of the intelligence engine sends the tax presentation', async () => {
    const { readdirSync, readFileSync, statSync } = await import('node:fs');

    const files = [];
    const walk = (dir) => {
        const at = new URL(`${dir}/`, import.meta.url);
        for (const entry of readdirSync(at)) {
            const path = new URL(entry, at);
            if (statSync(path).isDirectory()) walk(`${dir}/${entry}`);
            else if (entry.endsWith('.vue')) files.push([`${dir}/${entry}`, readFileSync(path, 'utf8')]);
        }
    };
    walk('../components');
    walk('../pages');

    assert.ok(files.length > 30, `only found ${files.length} components`);

    const offenders = files
        .filter(([, source]) => /\b(intelligence|reportsApi|savedAnalyses)\./.test(source))
        .filter(([, source]) => /filters\.query/.test(source))
        .map(([name]) => name);

    assert.deepEqual(offenders, [], 'these ask the engine with the dashboard’s tax flag');

    // And the two that were wrong are in the set being checked, so the rule above is not
    // vacuously true about files that no longer call the engine at all. The builder of dashboards
    // asks the engine for what a panel would show before it is kept, and is held to the same rule.
    const asking = files
        .filter(([, source]) => /\bintelligence\.query\(/.test(source))
        .map(([name]) => name);

    assert.deepEqual(asking.sort(), ['../components/CalendarHeatmap.vue', '../components/RankingPanel.vue', '../pages/DashboardBuilderPage.vue']);
});
