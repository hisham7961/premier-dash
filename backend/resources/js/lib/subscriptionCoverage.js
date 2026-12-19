/*
 * The Coverage tab's two cards, as functions rather than as expressions inside a template.
 *
 * This file exists because of a defect, and the defect is worth writing down. The coverage
 * card was written against a payload shape the endpoint does not emit: it read
 * `connection_name`, `observed_from`, `days_observed` and `gap_days` off the connection
 * object, while `GET /api/v1/analytics/subscriptions/coverage` sends `connection` and nests
 * the three observation figures under `observation`. Reading an absent property in a Vue
 * template is not an error — it is `undefined` — so the card rendered an untitled panel
 * reporting "0" days observed and "0" days missing over a record holding two and eight, and
 * no console error, no screenshot and no test said anything. The mapping lived inside the
 * template, where nothing could reach it. Now it does not.
 *
 * The second rule here is the platform's own: a figure this platform has not measured is
 * never rendered as a zero. `SubscriptionCoverage::forConnection()` returns
 * `days_observed: 0, gap_days: 0` for a connection with no observation record at all — that
 * is the absence of a measurement, not a measurement of nought — so a row whose observation
 * record is empty reports both as unavailable (`null`) and the card prints the em dash it
 * prints for every other unavailable figure.
 */

/** Whether a value is a real, finite number we can print as a count. */
function count(value) {
    if (value === null || value === undefined || value === '') return null;
    const n = Number(value);
    return Number.isFinite(n) ? n : null;
}

/**
 * One connection's row on the coverage card.
 *
 * @param {object} connection one entry of `data.connections`, exactly as the API sends it
 * @returns {{id: ?number, name: ?string, observing: boolean, shape: ?string,
 *            observedFrom: ?string, daysObserved: ?number, gapDays: ?number,
 *            spanDays: ?number, subscriptionsLastSeen: ?number}}
 */
export function coverageRow(connection) {
    const source = connection ?? {};
    const observation = source.observation && typeof source.observation === 'object'
        ? source.observation
        : null;

    /*
     * `observation.from` is the first day an observation was written down for this
     * connection. `history_from` is the day the connection was told to start observing, which
     * is the fallback when the first run has not landed yet — and it is what the Flutter
     * client reads for the same row, so the two clients agree.
     */
    const observedFrom = observation?.from ?? source.history_from ?? null;

    // No first day means no observation record, so the counts are absences, not noughts.
    const observed = observedFrom === null ? null : observation;

    return {
        id: count(source.connection_id),
        name: typeof source.connection === 'string' && source.connection !== ''
            ? source.connection
            : null,
        observing: Boolean(source.observing),
        shape: source.shape ?? null,
        observedFrom,
        daysObserved: count(observed?.days_observed),
        gapDays: count(observed?.gap_days),
        spanDays: count(observed?.span_days),
        subscriptionsLastSeen: count(observed?.subscriptions_last_seen),
    };
}

/**
 * One billing period's row on the periods card.
 *
 * `meta.periods` is `BillingPeriod::toArray()` — the recurrence units a contract can bill on,
 * with how many months each cycle is worth and whether that conversion is exact. It is not a
 * list of coverage states, and the card used to read `period.range` and `period.state` off it
 * and get `undefined` for both, which rendered four rows labelled `subscriptions.coverage.undefined`.
 *
 * @param {object} period one entry of `meta.periods`
 * @param {string} locale 'ar' or 'en'
 */
export function billingPeriodRow(period, locale) {
    const source = period ?? {};
    const label = locale === 'ar' ? source.label_ar : source.label;

    return {
        key: source.key ?? null,
        label: label ?? source.label ?? source.key ?? null,
        monthsPerCycle: source.months_per_cycle ?? null,
        // An inexact cycle is one whose month-equivalent is an approximation — a week is
        // 0.229984 of a month, and a figure divided by it is not a monthly figure.
        exact: Boolean(source.exact),
    };
}
