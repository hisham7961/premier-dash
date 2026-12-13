/*
 * Reading a Metric from the API.
 *
 * A metric is `{ state, value, currency?, decimals?, meta? }`. `state` is 'ok' or a reason
 * the figure could not be produced — a missing exchange rate, no cost data, a permission
 * the caller does not hold. An unavailable metric carries `value: null`.
 *
 * It is NEVER rendered as zero. A dashboard that shows 0 KWD for "no cost data on file"
 * tells the owner a lie that looks like a fact, so the UI prints the reason instead.
 */

export function isAvailable(metric) {
    return Boolean(metric) && metric.state === 'ok' && metric.value !== null && metric.value !== undefined;
}

export function metricValue(metric) {
    return isAvailable(metric) ? metric.value : null;
}

export function metricDecimals(metric, fallback = 0) {
    return metric?.decimals ?? fallback;
}

/** The translated explanation for an unavailable metric. */
export function unavailableText(metric, t, locale) {
    if (!metric) return t('metric.missing');
    if (locale === 'ar' && metric.detail_ar) return metric.detail_ar;
    if (metric.detail) return metric.detail;
    return t(`metric.state.${metric.state}`, {}, t('metric.unavailable'));
}

/** Tone for a change: positive/negative/neutral, independent of which colour that is. */
export function changeTone(percentMetric, { inverted = false } = {}) {
    const direction = percentMetric?.meta?.direction;
    if (!direction || direction === 'flat') return 'neutral';
    const good = direction === 'up';
    return (inverted ? !good : good) ? 'positive' : 'danger';
}
