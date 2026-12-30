/*
 * Money arrives from the API as a decimal STRING, with its currency and the number of
 * decimals that currency uses. It is never parsed into a Number for arithmetic: KWD has
 * three decimals, 0.1 + 0.2 is not 0.3 in binary floating point, and an executive
 * dashboard that quietly loses fils is worse than one that shows nothing.
 *
 * Everything here is presentation only. No total on screen is ever computed in the
 * browser — the API is the single source of every figure.
 */

import { numbersIn } from './intl.js';

/** Split "−1234.5" into sign and absolute digits without touching Number. */
function splitSign(decimal) {
    const text = String(decimal ?? '').trim();
    if (text.startsWith('-')) return { negative: true, digits: text.slice(1) };
    if (text.startsWith('+')) return { negative: false, digits: text.slice(1) };
    return { negative: false, digits: text };
}

/**
 * Round a decimal string to `places` decimals, half away from zero, as a string.
 * Done on the string so no value ever passes through a float.
 */
export function roundDecimalString(decimal, places) {
    const { negative, digits } = splitSign(decimal);
    const [intPartRaw, fracPartRaw = ''] = digits.split('.');
    const intPart = intPartRaw === '' ? '0' : intPartRaw;

    if (fracPartRaw.length <= places) {
        const padded = fracPartRaw.padEnd(places, '0');
        return (negative && !isZero(intPart, padded) ? '-' : '') + intPart + (places > 0 ? '.' + padded : '');
    }

    const keep = fracPartRaw.slice(0, places);
    const nextDigit = fracPartRaw.charCodeAt(places) - 48;

    let result = intPart + keep;
    if (nextDigit >= 5) {
        result = incrementDigits(result);
    }

    const cut = places === 0 ? result.length : result.length - places;
    const outInt = (result.slice(0, cut) || '0').replace(/^0+(?=\d)/, '');
    const outFrac = places === 0 ? '' : result.slice(cut).padStart(places, '0');

    return (negative && !isZero(outInt, outFrac) ? '-' : '') + outInt + (places > 0 ? '.' + outFrac : '');
}

/** Cut after so many places and never rounded up: a score just under a step does not reach it by being written. */
export const cutDecimalString = (decimal, places) => String(decimal).replace(new RegExp(`(\\.\\d{${places}})\\d+$`), '$1');

function isZero(intPart, fracPart) {
    return /^0*$/.test(intPart) && /^0*$/.test(fracPart);
}

/** Add one to a string of digits, carrying by hand. */
function incrementDigits(digits) {
    const out = digits.split('');
    let i = out.length - 1;
    while (i >= 0) {
        if (out[i] === '9') {
            out[i] = '0';
            i -= 1;
        } else {
            out[i] = String(Number(out[i]) + 1);
            return out.join('');
        }
    }
    return '1' + out.join('');
}

/** What a language writes between the thousands, and before what is less than one: every amount wants both, so they are asked for once. */
const separators = new Map();
function separatorsOf(locale) {
    if (!separators.has(locale)) {
        const written = (type, number, options) => numbersIn(locale, options).formatToParts(number).find((part) => part.type === type)?.value;
        separators.set(locale, { group: written('group', 1234567, { useGrouping: true }) ?? ',', decimal: written('decimal', 1.5) ?? '.' });
    }

    return separators.get(locale);
}

/** Group the integer part in threes, using the locale's own separators. */
function groupDigits(intDigits, locale) {
    const { group } = separatorsOf(locale);

    let out = '';
    for (let i = 0; i < intDigits.length; i += 1) {
        const fromEnd = intDigits.length - i;
        out += intDigits[i];
        if (fromEnd > 1 && (fromEnd - 1) % 3 === 0) out += group;
    }
    return out;
}

const decimalSeparator = (locale) => separatorsOf(locale).decimal;

/**
 * Format a decimal string for display.
 *
 * @param {string|number|null} decimal   the API's decimal string
 * @param {object} options
 * @param {number} options.decimals      how many decimals this currency uses
 * @param {string} options.locale
 * @param {boolean} options.compact      shorten large figures (1.2M) — never in tables
 * @param {boolean} options.signed       always show + or −
 */
/** How many decimals a tick of an axis needs to be told from the next one: prices below ten would all read 1, 1, 2. */
export function decimalsOfTick(value) {
    return Math.abs(value) >= 10 ? 0 : decimalsOf(String(Number(Number(value).toFixed(3))), 0);
}

/**
 * How many decimals an API amount carries, read off the figure rather than assumed.
 *
 * KWD, BHD and OMR take three decimals and JPY takes none, so a constant two prints
 * 665,756.00 where the books say 665,756.004 - a figure the owner would read aloud wrongly.
 * The server already wrote each amount at its own currency's precision, which makes the
 * figure itself the authority. A whole number carries no opinion, so it falls back.
 */
export function decimalsOf(amount, fallback = 2) {
    const text = String(amount ?? '').trim();
    const point = text.indexOf('.');

    if (point < 0) return fallback;

    const places = text.length - point - 1;
    return places > 0 ? places : fallback;
}

/**
 * How many decimals to print, taking the server's answer over anybody's assumption.
 *
 * Record rows used to arrive with a currency code and no precision, so all 45 money call sites
 * in this client hard-coded three — right for the dinar, and wrong for every other currency
 * this business trades in. A dirham total printed 1,234.500 where the books say 1,234.50, and
 * nothing on the screen said the third place was invented.
 *
 * The server now publishes the precision beside the code on every record row and in the meta of
 * every figure stated in the reporting currency, so a call site hands those candidates here in
 * the order it trusts them. `decimalsOf()` is deliberately NOT the fallback: amounts arrive at
 * the column's stored scale of six, so reading the places off the figure prints six of them.
 *
 * @param {...(number|null|undefined)} candidates
 */
export function moneyDecimals(...candidates) {
    for (const candidate of candidates) {
        if (Number.isInteger(candidate) && candidate >= 0 && candidate <= 6) return candidate;
    }

    /*
     * The platform's home currency, which is what every call site assumed before the server
     * answered. It is reached only where a payload predates the precision keys — an older
     * cached response, or a surface that is still to carry them — so it keeps the screen
     * reading as it did rather than silently changing a figure, and
     * `resources/js/lib/money.test.mjs` pins that it is three and why.
     */
    return 3;
}

export function formatDecimal(decimal, { decimals = 2, locale = 'en', compact = false, signed = false } = {}) {
    if (decimal === null || decimal === undefined || decimal === '') return '—';

    if (compact) {
        return formatCompact(decimal, { decimals, locale, signed });
    }

    const rounded = roundDecimalString(decimal, decimals);
    const { negative, digits } = splitSign(rounded);
    const [intPart, fracPart = ''] = digits.split('.');

    const sign = negative ? '−' : signed ? '+' : '';
    const body = groupDigits(intPart, locale) + (decimals > 0 ? decimalSeparator(locale) + fracPart : '');

    return sign + body;
}

const COMPACT_STEPS = [
    { digits: 10, suffix: 'B' },
    { digits: 7, suffix: 'M' },
    { digits: 4, suffix: 'K' },
];

/**
 * Shorten a large figure without floating point: cut digits off the integer part and
 * keep one decimal. Used only in hero tiles, never where a number must reconcile.
 */
function formatCompact(decimal, { decimals, locale, signed }) {
    const { negative, digits } = splitSign(String(decimal));
    const intPart = (digits.split('.')[0] || '0').replace(/^0+(?=\d)/, '');

    const step = COMPACT_STEPS.find((s) => intPart.length >= s.digits);
    if (!step) {
        return formatDecimal(decimal, { decimals, locale, signed });
    }

    const keep = intPart.length - (step.digits - 1);
    const head = intPart.slice(0, keep);
    const tail = intPart.slice(keep, keep + 1) || '0';

    const sign = negative ? '−' : signed ? '+' : '';
    return sign + groupDigits(head, locale) + decimalSeparator(locale) + tail + step.suffix;
}

/**
 * Percent, from the API's own string. Always signed when it represents a change, because
 * the design system forbids colour as the only channel for direction.
 */
export function formatPercent(decimal, { locale = 'en', signed = false, decimals = 2 } = {}) {
    if (decimal === null || decimal === undefined || decimal === '') return '—';
    return formatDecimal(decimal, { decimals, locale, signed }) + '%';
}

/**
 * A movement in percentage points, which is how a percentage metric's change is stated.
 *
 * Two decimals, the same as the percentage it sits beside and the same as the figures it is the
 * difference of. Rendered, a margin of 36.23% against 37.30% showed "−1.1 pts" at one decimal —
 * a reader who subtracts the two numbers on their own screen gets 1.07 and sees 1.1, which is
 * the sort of small disagreement this whole change is about. The insight engine rounds to a
 * tenth in prose, where a sentence is not arithmetic a reader checks.
 *
 * The unit word is passed in rather than appended here, because it is translated and this file
 * holds no dictionary.
 */
export function formatPoints(decimal, { locale = 'en', signed = true, unit = '', decimals = 2 } = {}) {
    if (decimal === null || decimal === undefined || decimal === '') return '—';
    const figure = formatDecimal(decimal, { decimals, locale, signed });
    return unit === '' ? figure : `${figure} ${unit}`;
}

/**
 * A document's own amount, with the sign its kind gives it.
 *
 * Odoo reports a customer credit note's `amount_total` and `amount_residual` as positive
 * magnitudes and keeps the sign on the `_signed` columns, which are in the company's currency
 * rather than the document's. So a register drawing the document's own figures draws an
 * unapplied credit as a debt — a red "Not paid" chip against 300.000 outstanding, next to an
 * open-balance tile two cards above that has already netted it off. A reader adding the column
 * up gets a different number from the tile, and the figure they are chasing is money the
 * business owes.
 *
 * The handset's invoice register already reads `is_credit_note` for its chip
 * (`mobile/lib/ui/screens/list_screens.dart`); this is the same rule for the amount, in the
 * one place both web registers can reach. Arithmetic on the string, not on a float: these
 * arrive at the column's stored scale of six.
 */
export function documentAmount(amount, isCreditNote) {
    if (!isCreditNote || amount === null || amount === undefined || amount === '') return amount;

    const text = String(amount).trim();

    // Already signed, or nought — a nought with a minus in front of it is not an improvement.
    if (text.startsWith('-') || decimalSign(text) === 0) return text;

    return `-${text}`;
}

/** Sign of a decimal string without parsing it. */
export function decimalSign(decimal) {
    const { negative, digits } = splitSign(String(decimal ?? '0'));
    const [intPart = '0', fracPart = ''] = digits.split('.');
    if (isZero(intPart, fracPart)) return 0;
    return negative ? -1 : 1;
}
