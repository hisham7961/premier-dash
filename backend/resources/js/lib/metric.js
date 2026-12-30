/*
 * Reading a Metric from the API.
 *
 * A metric is `{ state, value, currency?, decimals?, basis?, meta? }`. `state` is one of
 * four: `ok`, `estimated` — a real figure, arrived at from an approximation and carrying
 * the basis it used — `range`, which carries `low` and `high` and NO value, or `unavailable`,
 * which carries a reason and `value: null`.
 *
 * A `range` is a figure known only to lie between two bounds: a penalty rule that gives a band, or
 * two mutually exclusive rules that bound one between them. It has no single value on purpose —
 * the midpoint is a number nobody computed and either bound is true only at one end — so
 * `isAvailable()` answers false for it and `rangeOf()` is how it is read. That ordering is
 * deliberate: a screen that has not been taught the state shows "not available" rather than a
 * wrong number.
 *
 * It is NEVER rendered as zero. A dashboard that shows 0 KWD for "no cost data on file"
 * tells the owner a lie that looks like a fact, so the UI prints the reason instead. Nor is
 * an estimate hidden: for a while this file treated anything that was not `ok` as missing,
 * and the estimated stock value — which the server computes and labels — showed on every
 * screen as "Not available".
 */

import { decimalSign } from './money.js';
import { daysIn } from './intl.js';

/** States that carry a single figure to show. `range` is deliberately not one of them. */
const WITH_VALUE = ['ok', 'estimated'];

/** Every state the server can send. Held against the server's own list by a coverage test. */
export const METRIC_STATES = ['ok', 'estimated', 'range', 'unavailable'];

export function isAvailable(metric) {
    return Boolean(metric)
        && WITH_VALUE.includes(metric.state)
        && metric.value !== null
        && metric.value !== undefined;
}

/** True for a figure that is real but approximate, and must be badged as such. */
export function isEstimate(metric) {
    return Boolean(metric) && metric.state === 'estimated' && metric.value !== null;
}

/**
 * True for a figure known only to lie between two bounds.
 *
 * Kept apart from `isEstimate` because the two render differently — one number with a badge
 * against two numbers with a word between them — while both are approximations and neither may
 * be shown bare. A range missing one of its bounds is not a range: it answers false here and
 * falls to the unavailable branch, rather than rendering half a band.
 *
 * @param {{state?: string, low?: string|number|null, high?: string|number|null}|null} metric
 */
export function isRange(metric) {
    return Boolean(metric)
        && metric.state === 'range'
        && metric.low !== null && metric.low !== undefined
        && metric.high !== null && metric.high !== undefined;
}

/**
 * The two bounds of a range, or null.
 *
 * Null rather than a pair of nulls, so a caller that forgets to check gets nothing to render
 * instead of "null – null".
 *
 * @returns {{low: string|number, high: string|number, currency: string|null, decimals: number}|null}
 */
export function rangeOf(metric) {
    if (!isRange(metric)) return null;

    return {
        low: metric.low,
        high: metric.high,
        currency: metric.currency ?? null,
        decimals: metric.decimals ?? 0,
    };
}

export function metricValue(metric) {
    return isAvailable(metric) ? metric.value : null;
}

export function metricDecimals(metric, fallback = 0) {
    return metric?.decimals ?? fallback;
}

/**
 * The translated explanation for an unavailable metric.
 *
 * The server sends its own sentence in both languages, which is the most specific thing
 * available, so that wins. The fallback is keyed on `reason` — the state is always the word
 * "unavailable", and keying on it meant the dictionary of reasons was never once consulted.
 */
export function unavailableText(metric, t, locale) {
    if (!metric) return t('metric.missing');
    if (locale === 'ar' && metric.detail_ar) return metric.detail_ar;
    if (metric.detail) return metric.detail;
    return t(`metric.reason.${metric.reason}`, {}, t('metric.unavailable'));
}

/**
 * What stands in the place of a list or a chart that holds nothing.
 *
 * "Nothing is below its threshold" is a statement about the stock, and nobody can make it over stock
 * that was never read. The figure the same rows are made of knows which of the two it is.
 */
export function emptyText(metric, otherwise, t, locale) {
    return metric?.state === 'unavailable' ? unavailableText(metric, t, locale) : otherwise;
}

const A_DAY_IN_WORDS = /(?<![\d-])\d{4}-\d{2}-\d{2}(?![\d-]|T)/g;
/** A calendar day as `formatDate` writes one. Written here and not borrowed, because that file needs a window and this one is read without one. */
const asRead = (day, locale) => daysIn(locale, { timeZone: 'UTC', day: 'numeric', month: 'short', year: 'numeric' }).format(new Date(day));

/**
 * The translated basis for an estimated metric — why the figure is approximate.
 *
 * Shaped exactly like `unavailableText` above, and for the same reason: the server sends either
 * a short code the dictionary names, or the sentence itself in both languages, and a code has no
 * spaces in it. Shared rather than written out per component, because the first component to
 * write it out was the only one that badged an estimate at all.
 */
export function basisText(metric, t, locale) {
    const code = metric?.basis;
    if (!code) return t('metric.estimateNote');

    if (/\s/.test(code)) {
        // A day the server set into its sentence the way a machine writes it is written the way the reader reads days.
        return ((locale === 'ar' ? metric.basis_ar : code) || code).replace(A_DAY_IN_WORDS, (day) => asRead(day, locale));
    }

    return t(`metric.basis.${code}`, {}, t('metric.estimateNote'));
}

/**
 * True for a quantity some of whose invoice lines may be the cost of a sale and not the sale.
 *
 * The server counts them beside the figure. Such a figure can move because its lines were read again
 * and nothing was sold, so the way it moved is no news of either kind and takes no colour.
 */
export function mayHoldCosts(metric) {
    return Number(metric?.meta?.unclassified_rows ?? 0) > 0;
}

/**
 * Which of a delta's two change channels to render, and in what unit.
 *
 * The server fills exactly one of `percent` and `points`, decided from the metric registry: a
 * figure that is itself a percentage moves in percentage points, and everything else moves by a
 * percentage of itself. A margin going from 40% to 50% has risen ten points; calling that "+25%"
 * is arithmetically true of the figure and false of the business, and it was on the dashboard.
 *
 * The choice is not re-derived here. A client-side list of which metrics are percentages is
 * exactly what had already drifted out of step with the registry, so this reads which channel
 * arrived rather than deciding which should have.
 */
export function changeChannel(delta) {
    if (isAvailable(delta?.percent)) return { metric: delta.percent, unit: 'percent' };
    if (isAvailable(delta?.points)) return { metric: delta.points, unit: 'points' };
    return null;
}

/**
 * The tone of a distance from plan. The server says whether it is welcome, by whether the plan is one to
 * earn or one to spend; the sign alone never does, and where nothing was said nothing is coloured.
 */
export function toneOfVariance(metric, favourable) {
    if (!isAvailable(metric) || typeof favourable !== 'boolean') return 'neutral';

    return favourable ? 'positive' : 'danger';
}

/** Tone for a change: positive/negative/neutral, independent of which colour that is. */
export function changeTone(percentMetric, { inverted = false, direction = null, favourable = null, unjudged = false } = {}) {
    if (unjudged || mayHoldCosts(percentMetric)) return 'neutral';

    /*
     * Where the server says whether the movement is welcome, that settles it. The registry
     * declares `higher_is_better` per metric and the comparison payload now carries the verdict,
     * so the question is answered once, server-side, from the definition. `inverted` is the older
     * channel — a caller's own assertion — and it still works for the screens that have no
     * definition to hand, such as a target against its achievement.
     */
    if (typeof favourable === 'boolean') {
        const stated = direction ?? percentMetric?.meta?.direction ?? null;
        if (stated === 'flat') return 'neutral';
        if (stated === null && decimalSign(percentMetric?.value) === 0) return 'neutral';
        return favourable ? 'positive' : 'danger';
    }

    /*
     * Both producers now state the direction beside the percentage; the dashboard headline
     * used to record it inside the metric's own meta instead, which is still read as a
     * fallback. Where neither is present the figure's own sign decides — a fall printed in
     * neutral grey, as this once did for every comparison-engine figure, tells the reader
     * nothing.
     */
    const stated = direction ?? percentMetric?.meta?.direction ?? null;
    const resolved = stated ?? (() => {
        const sign = decimalSign(percentMetric?.value);
        return sign > 0 ? 'up' : sign < 0 ? 'down' : 'flat';
    })();

    if (!resolved || resolved === 'flat') return 'neutral';
    const good = resolved === 'up';
    return (inverted ? !good : good) ? 'positive' : 'danger';
}
