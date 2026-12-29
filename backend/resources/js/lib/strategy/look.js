/*
 * Words and colours of what is looked for outside and followed. The server names every state itself, as
 * `{ code, en, ar }`; here is what stands around those names, and nothing of their meaning.
 */
import { countryName, languageName } from '../countries.js';
import { decimalsOf, formatDecimal } from '../money.js';
import { formatDate, formatList, formatNumber } from '../format.js';
import { said } from '../legalDuty.js';

export const RUN_TONES = { waiting: 'info', running: 'info', paused: 'warning', finished: 'positive', stopped: 'neutral', failed: 'danger' };
export const STEP_TONES = { waiting: 'neutral', running: 'info', done: 'positive', not_done: 'warning' };
export const DECISION_TONES = { suggested: 'info', confirmed: 'positive', excluded: 'neutral', rejected: 'neutral' };
export const STRENGTH_TONES = { strong: 'positive', weak: 'warning', set_aside: 'neutral' };
export const CLAIM_TONES = { agreed: 'positive', single: 'neutral', disagreed: 'warning', unconfirmed: 'warning' };
export const STANDS_TONES = { fresh: 'positive', stale: 'warning', not_seen_yet: 'info', cannot: 'danger', held: 'warning', suggested: 'info', snoozed: 'neutral', paused: 'neutral', stopped: 'neutral' };
export const LIST_TONES = { watched: 'positive', paused: 'warning', stopped: 'neutral' };
export const WEIGHT_TONES = { minor: 'neutral', notable: 'info', major: 'warning' };

/** What the server lets somebody choose from, for a field or a filter. */
export const optionsFrom = (codes, locale) => (codes ?? []).map((one) => ({ value: one.code, label: said(one, locale) }));

/** `{ USD: '0.02' }` in one line, or null where nothing was paid. */
export function paidOf(paid, locale) {
    const sums = Object.entries(paid ?? {}).map(([currency, amount]) => `${formatDecimal(amount, { locale, decimals: Math.max(2, decimalsOf(amount)) })} ${currency}`);

    return sums.length > 0 ? formatList(sums, locale) : null;
}

/** Digits that name a thing and count nothing. */
const AS_WRITTEN = ['gtin', 'sku', 'mpn'];

/** A value that was read of a page: an amount with its currency, a country by its name, a day as a day. */
export function readValue(one, locale, what = null) {
    if (one?.value === null || one?.value === undefined || one.value === '') return null;
    if (one.said) return said(one.said, locale);
    if (one.currency) return `${formatDecimal(one.value, { locale, decimals: one.decimals ?? decimalsOf(one.value) })} ${one.currency}`;
    if (AS_WRITTEN.includes(what)) return String(one.value);
    if (what === 'country') return countryName(one.value, locale);
    if (/^\d{4}-\d{2}-\d{2}/.test(one.value)) return formatDate(one.value.slice(0, 10), locale);
    if (/^-?\d+(\.\d+)?$/.test(one.value)) return `${formatNumber(one.value, { locale, decimals: decimalsOf(one.value, 0) })}${one.unit ? ` ${one.unit}` : ''}`;

    return one.value;
}

/** A name that only repeats what it is the name of says nothing. */
export const saysSomething = (claim) => !(claim.what.code === 'name' && claim.values.length === 1 && claim.values[0].value === claim.about);

/** In which language and country something is searched. */
export const whereOf = ({ language, country }, locale) => formatList([languageName(language, locale), countryName(country, locale)].filter(Boolean), locale);

/** Only an address of the web is a link, whatever was kept as one. */
export const webAddress = (address) => (/^https?:\/\//i.test(address ?? '') ? address : null);

/** How many addresses of a followed word came with the answer and how many are kept, where that is fewer than all. */
export function shownOf(now) {
    const [n, all] = [now?.pages?.length ?? 0, now?.known ?? 0];

    return n > 0 && n < all ? { n, all } : null;
}
