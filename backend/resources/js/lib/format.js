/*
 * Dates, times and plain numbers.
 *
 * The business timezone is Asia/Kuwait and every timestamp from the API is UTC ISO-8601.
 * Formatting always names the timezone explicitly, so a laptop set to another zone still
 * shows the same "today" the backend used to compute the figures.
 */

const TZ = window.__PREMIER__?.timezone ?? 'Asia/Kuwait';

function dtf(locale, options) {
    return new Intl.DateTimeFormat(locale, { timeZone: TZ, ...options });
}

/** 13 Dec 2026 */
export function formatDate(value, locale = 'en') {
    if (!value) return '—';
    return dtf(locale, { day: '2-digit', month: 'short', year: 'numeric' }).format(new Date(value));
}

/** 13 Dec 2026, 15:04 */
export function formatDateTime(value, locale = 'en') {
    if (!value) return '—';
    return dtf(locale, {
        day: '2-digit',
        month: 'short',
        year: 'numeric',
        hour: '2-digit',
        minute: '2-digit',
        hour12: false,
    }).format(new Date(value));
}

/** 15:04 — used where the date is already obvious from context. */
export function formatTime(value, locale = 'en') {
    if (!value) return '—';
    return dtf(locale, { hour: '2-digit', minute: '2-digit', hour12: false }).format(new Date(value));
}

/** Y-m-d in the business timezone, for sending back to the API. */
export function toApiDate(date) {
    const parts = new Intl.DateTimeFormat('en-CA', {
        timeZone: TZ,
        year: 'numeric',
        month: '2-digit',
        day: '2-digit',
    }).formatToParts(date);
    const get = (type) => parts.find((p) => p.type === type).value;
    return `${get('year')}-${get('month')}-${get('day')}`;
}

/**
 * "4 minutes ago" — used only for freshness, where the age matters more than the clock
 * time. Everything else shows an absolute timestamp.
 */
export function formatAge(seconds, t) {
    if (seconds === null || seconds === undefined) return t('freshness.never');
    const s = Math.max(0, Math.round(seconds));
    if (s < 60) return t('freshness.secondsAgo', { n: s });
    if (s < 3600) return t('freshness.minutesAgo', { n: Math.round(s / 60) });
    if (s < 86400) return t('freshness.hoursAgo', { n: Math.round(s / 3600) });
    return t('freshness.daysAgo', { n: Math.round(s / 86400) });
}

/** Counts and quantities: grouped, no currency, locale separators. */
export function formatNumber(value, { locale = 'en', decimals = 0 } = {}) {
    if (value === null || value === undefined || value === '') return '—';
    const asString = String(value);
    // Quantities also arrive as decimal strings ("3269.000000"); trim to the places asked
    // for rather than parsing, so a six-decimal quantity does not render as 3269.000000.
    if (asString.includes('.')) {
        const [int, frac] = asString.split('.');
        const trimmed = decimals > 0 ? `${int}.${frac.slice(0, decimals).padEnd(decimals, '0')}` : int;
        return new Intl.NumberFormat(locale, {
            minimumFractionDigits: decimals,
            maximumFractionDigits: decimals,
        }).format(Number(trimmed));
    }
    return new Intl.NumberFormat(locale, {
        minimumFractionDigits: decimals,
        maximumFractionDigits: decimals,
    }).format(Number(asString));
}

/** Clamp a percentage string to 0–100 for a progress bar's width. */
export function progressWidth(percentString) {
    const n = Number(percentString);
    if (!Number.isFinite(n)) return 0;
    return Math.min(100, Math.max(0, n));
}
