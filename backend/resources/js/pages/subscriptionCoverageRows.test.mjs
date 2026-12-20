/*
 * The Coverage tab against the response the API actually sends.
 *
 * `GET /api/v1/analytics/subscriptions/coverage` answers with a connection object keyed
 * `connection_id, connection, discovery_state, shape, observing, history_from, observation`,
 * and the observation figures live inside `observation`: `from`, `to`, `days_observed`,
 * `span_days`, `gap_days`, `subscriptions_last_seen`. The card was written against
 * `connection_name`, `observed_from`, `days_observed` and `gap_days` at the top level — none
 * of which is sent — so it drew an untitled panel over a record of two days observed and
 * eight missing and printed "0" for both. Reading an absent property in a Vue template is
 * silent: no console error, and the screenshot sweep could not see it either.
 *
 * So the mapping is a function and this is the test of it. The payloads below are the real
 * shape: the first is `tools/screens/fixtures/subscriptions-coverage.json`, captured from the
 * live controller, and the second carries the figures the refuter measured against a seeded
 * connection (observing since 2026-12-10, two days observed, eight missing).
 *
 * The periods half is the same defect twice: `meta.periods` is `BillingPeriod::toArray()`,
 * whose keys are `unit/interval/key/label/label_ar/months_per_cycle/exact`, and the card read
 * `period.range` and `period.state`, drawing four rows labelled with a raw translation key.
 */
import test from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';

import { billingPeriodRow, coverageRow } from '../lib/subscriptionCoverage.js';

const captured = JSON.parse(
    readFileSync(
        new URL('../../../../tools/screens/fixtures/subscriptions-coverage.json', import.meta.url),
        'utf8',
    ),
);

/* A connection that has been observed: the shape the endpoint sends once runs exist. */
const observed = {
    connection_id: 4,
    connection: 'Test',
    discovery_state: 'present',
    shape: 'sale.subscription',
    observing: true,
    history_from: '2026-12-10',
    observation: {
        from: '2026-12-10',
        to: '2026-12-19',
        days_observed: 2,
        span_days: 10,
        gap_days: 8,
        subscriptions_last_seen: 14,
    },
};

test('an observed connection reports its name and all three observation figures', () => {
    const row = coverageRow(observed);

    // The four the card prints. Every one of these was undefined, "—", 0 and 0 before.
    assert.equal(row.name, 'Test');
    assert.equal(row.observedFrom, '2026-12-10');
    assert.equal(row.daysObserved, 2);
    assert.equal(row.gapDays, 8);

    // And nothing the card prints may be empty when the record is not.
    for (const [field, value] of Object.entries({
        name: row.name,
        observedFrom: row.observedFrom,
        daysObserved: row.daysObserved,
        gapDays: row.gapDays,
    })) {
        assert.ok(
            value !== null && value !== undefined && value !== '',
            `${field} is empty for a connection whose record holds it`,
        );
    }

    assert.equal(row.id, 4);
    assert.equal(row.observing, true);
    assert.equal(row.shape, 'sale.subscription');
    assert.equal(row.spanDays, 10);
    assert.equal(row.subscriptionsLastSeen, 14);
});

test('a connection with no observation record reports absence, not nought', () => {
    /*
     * `SubscriptionCoverage::forConnection()` returns zeros for a connection it has never
     * observed. Those are not measurements of nought and must not be drawn as a count:
     * "0 days observed, 0 days missing" reads as a complete observation record with nothing
     * in the period, which is the opposite of the truth.
     */
    const [connection] = captured.data.connections;
    assert.equal(connection.observation.days_observed, 0, 'the captured payload has moved');

    const row = coverageRow(connection);
    assert.equal(row.name, 'Primary');
    assert.equal(row.observedFrom, null);
    assert.equal(row.daysObserved, null);
    assert.equal(row.gapDays, null);
    assert.equal(row.observing, false);
});

test('the keys the old template read are not on the payload at all', () => {
    /*
     * The regression this file exists for. If a future change points the card back at a
     * top-level `connection_name` or `days_observed`, this says plainly that the endpoint
     * sends neither — which is the sentence nobody had to hand when the card was written.
     */
    const [connection] = captured.data.connections;
    for (const absent of ['connection_name', 'observed_from', 'days_observed', 'gap_days']) {
        assert.ok(
            !(absent in connection),
            `the payload does carry ${absent} — this test is out of date, not the card`,
        );
    }
    for (const present of ['connection', 'observation', 'history_from', 'connection_id']) {
        assert.ok(present in connection, `the payload no longer carries ${present}`);
    }
});

test('the card never reads a connection object it was not given', () => {
    const row = coverageRow(undefined);
    assert.equal(row.name, null);
    assert.equal(row.daysObserved, null);
    assert.equal(row.gapDays, null);
    assert.equal(row.observing, false);
});

test('a billing period renders its own label in both languages, not a coverage state', () => {
    const periods = captured.meta.periods;
    assert.ok(periods.length > 0, 'the captured payload sends no periods');

    for (const period of periods) {
        // The two keys the card used to read.
        assert.ok(!('range' in period), 'a period now carries a range');
        assert.ok(!('state' in period), 'a period now carries a state');

        for (const locale of ['en', 'ar']) {
            const row = billingPeriodRow(period, locale);
            assert.ok(row.key, 'a period row has no key, so v-for has no stable identity');
            assert.ok(row.label, `a period row has no ${locale} label`);
            assert.ok(
                !String(row.label).includes('undefined'),
                'a period row label is built from a key the payload does not send',
            );
            assert.ok(row.monthsPerCycle !== null, 'a period row has no cycle length');
        }
    }

    const monthly = periods.find((period) => period.key === 'month');
    assert.equal(billingPeriodRow(monthly, 'en').label, monthly.label);
    assert.equal(billingPeriodRow(monthly, 'ar').label, monthly.label_ar);
    assert.equal(billingPeriodRow(monthly, 'en').exact, true);

    const weekly = periods.find((period) => period.key === 'week');
    // A week is 0.229984 of a month: a figure divided by it is not a monthly figure, and the
    // card says so rather than letting the number stand on its own.
    assert.equal(billingPeriodRow(weekly, 'en').exact, false);
});
