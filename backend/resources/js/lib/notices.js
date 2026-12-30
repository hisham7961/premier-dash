/*
 * What the notifications page needs of a notice and of an alert, from what the server sends.
 */
import { formatDate } from './format.js';

/** The engine's severities. `critical` is what older notices call `danger`. */
export const NOTICE_TONES = { danger: 'danger', critical: 'danger', warning: 'warning', info: 'info', success: 'positive' };

/** The words of a notice in the language on screen, whichever one the server answered in. */
export const inLanguage = (item, field, locale) => (locale === 'ar'
    ? item[`${field}_ar`] || item[field]
    : item[`${field}_en`] || item[field]);

/**
 * Notices under the day they came, the newest day first, each day once.
 *
 * @returns {Array<{key: string, name: string, items: Array}>}
 */
export function daysOf(items, { t, locale, now = new Date() }) {
    const named = (date) => formatDate(date, locale);
    const near = { [named(now)]: t('notifications.today'), [named(new Date(now.getTime() - 86400000))]: t('notifications.yesterday') };
    const days = new Map();
    for (const item of items) {
        const key = named(item.created_at);
        if (!days.has(key)) days.set(key, { key, name: near[key] ?? key, at: item.created_at, items: [] });
        days.get(key).items.push(item);
    }

    return [...days.values()].sort((a, b) => Date.parse(b.at) - Date.parse(a.at));
}

/** Whether a notice repeats the name of the one over it and nothing else: weight and name alike, its own words under it, and nobody to take it on. */
export function saysTheSame(item, over) {
    return Boolean(over && item.body && !item.needs_answer && !over.needs_answer
        && item.title === over.title && item.title_ar === over.title_ar && item.severity === over.severity);
}

/** Which side of the business a kind of alert speaks of. What is of no centre is of the business itself. */
const SIDES = [
    ['groupCompliance', /^legal_|^product_paper_/],
    ['groupStrategy', /^strategy_|^rival_/],
    ['groupWorkforce', /^workforce_/],
    ['groupEnterprise', /^enterprise_/],
];

/** Alerts by the side they speak of, the business first. */
export function sidesOf(entries, { t }) {
    const sideOf = ({ type }) => SIDES.find(([, its]) => its.test(type))?.[0] ?? null;

    return [null, ...SIDES.map(([key]) => key)]
        .map((key) => ({ key: key ?? 'business', name: key === null ? t('notifications.business') : t(`nav.${key}`), entries: entries.filter((entry) => sideOf(entry) === key) }))
        .filter(({ entries: its }) => its.length > 0);
}

/**
 * Where a notice leads, or null where this client has no such page.
 *
 * @param {{resolve: (address: string) => {name: string}}} router
 */
export function pageOf({ deep_link: address }, router) {
    if (!address?.startsWith('/')) return null;

    return router.resolve(address).name === 'not-found' ? null : address;
}

/** The limits an alert can be given, with what each one is a number of. */
export function limitsOf({ thresholds = [], rule }, { t, currency }) {
    return [
        { key: 'threshold_amount', label: t('notifications.amount', { currency: rule?.threshold_currency ?? currency }), inputmode: 'decimal' },
        { key: 'threshold_qty', label: t('notifications.quantity'), inputmode: 'decimal' },
        { key: 'threshold_days', label: t('notifications.days'), inputmode: 'numeric' },
    ].filter(({ key }) => thresholds.includes(key)).map((limit) => ({ ...limit, held: rule?.[limit.key] ?? '' }));
}

/**
 * Everything about one alert as it is to be from now on, because the server keeps what it is sent.
 *
 * A channel is named only where somebody chose one: an alert that names none follows what is
 * connected, today and later. One that was chosen and is no longer there is left out, or the alert
 * could not even be switched off.
 */
export function alertBody(entry, { enabled, limits, currency, ways }) {
    const { rule } = entry;
    const chosen = rule?.channels_chosen ? rule.channels.filter((key) => ways.some((way) => way.key === key && way.available)) : [];
    const amount = limits.threshold_amount ?? '';

    return {
        type: entry.type,
        enabled,
        ...(rule?.max_per_day ? { max_per_day: rule.max_per_day } : {}),
        ...(chosen.length > 0 ? { channels: chosen } : {}),
        ...Object.fromEntries(Object.entries(limits).map(([key, value]) => [key, value === '' ? null : value])),
        // A currency says nothing without an amount beside it.
        ...(amount === '' ? {} : { threshold_currency: rule?.threshold_currency ?? currency }),
    };
}
