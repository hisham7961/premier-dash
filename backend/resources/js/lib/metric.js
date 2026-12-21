/*
 * Reading a Metric from the API.
 *
 * A metric is `{ state, value, currency?, decimals?, basis?, meta? }`. `state` is one of
 * three: `ok`, `estimated` — a real figure, arrived at from an approximation and carrying
 * the basis it used — or `unavailable`, which carries a reason and `value: null`.
 *
 * It is NEVER rendered as zero. A dashboard that shows 0 KWD for "no cost data on file"
 * tells the owner a lie that looks like a fact, so the UI prints the reason instead. Nor is
 * an estimate hidden: for a while this file treated anything that was not `ok` as missing,
 * and the estimated stock value — which the server computes and labels — showed on every
 * screen as "Not available".
 */

import { decimalSign } from './money.js';

/** States that carry a figure to show. */
const WITH_VALUE = ['ok', 'estimated'];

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
        return (locale === 'ar' ? metric.basis_ar : code) || code;
    }

    return t(`metric.basis.${code}`, {}, t('metric.estimateNote'));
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

/** Tone for a change: positive/negative/neutral, independent of which colour that is. */
export function changeTone(percentMetric, { inverted = false, direction = null, favourable = null } = {}) {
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
