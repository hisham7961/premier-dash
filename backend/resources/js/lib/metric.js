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

/** Tone for a change: positive/negative/neutral, independent of which colour that is. */
export function changeTone(percentMetric, { inverted = false, direction = null } = {}) {
    /*
     * Two payload shapes reach this. The KPI calculator records the direction inside the
     * metric's own meta; the comparison engine returns it beside the percentage. Where
     * neither is present the figure's own sign decides — a fall printed in neutral grey,
     * as this once did for every comparison-engine figure, tells the reader nothing.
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
