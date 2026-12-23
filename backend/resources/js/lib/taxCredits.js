/*
 * A tax credit in words: where the tax was paid, on what, and what a rule lets come off.
 */
import { asWritten, inLocale } from './bilingual.js';
import { formatDateRange } from './format.js';
import { decimalsOf, formatDecimal } from './money.js';

/** An amount and its currency inside a sentence, to its own last place. */
export const amountIn = (value, currency, locale) => [formatDecimal(value, { decimals: decimalsOf(value, 0), locale }), currency].filter(Boolean).join(' ');

const inWords = (metric, locale) => (metric?.value === null || metric?.value === undefined ? '' : amountIn(metric.value, metric.currency, locale));

/** What a credit of the register says about tax paid in another country, a sentence each. */
export function paidAbroad(credit, { t, tn, locale }) {
    if (!credit.taxed_in) return [];

    return [
        t(`legal.taxEntry.credits.paid.${credit.taxed_on}`, { place: asWritten(inLocale(credit.taxed_in, 'name', locale)) }),
        credit.income && t('legal.taxEntry.credits.income', { amount: amountIn(credit.income, credit.currency, locale) }),
        // To a reader of the documents themselves they are listed beneath.
        credit.documents > 0 && !(credit.withheld_from?.length > 0) && tn('legal.taxEntry.credits.madeFrom', credit.documents),
    ];
}

/**
 * Each credit the server looked at for one tax, with why it counts or does not. One without an amount
 * is not drawn: a payload of an older server names some by their number alone.
 */
export function creditRows(held, { t, locale }) {
    const row = (standing, tone) => (credit) => ({
        key: `${standing} ${credit.credit_id}`,
        name: credit.taxed_in
            ? t('legal.otherTax.credit.paidIn', { place: asWritten(inLocale(credit.taxed_in, 'name', locale)) })
            : t('legal.otherTax.credit.any'),
        about: [
            credit.period && formatDateRange(credit.period.from, credit.period.to, locale),
            ...(credit.reasons ?? []).map((reason) => inLocale(reason, 'reason', locale)),
            inLocale(credit, 'remark', locale),
        ],
        state: t(`legal.otherTax.credit.${standing}`),
        tone,
        metric: credit.amount,
    });
    const those = (list) => (list ?? []).filter((credit) => credit.amount);

    return [
        ...those(held?.counted).map(row('counted', 'positive')),
        ...those(held?.review_required).map(row('review', 'warning')),
        ...those(held?.excluded).map(row('aside', 'neutral')),
    ];
}

/** The most an approved rule lets come off for tax paid in other countries, and how it was worked out. */
export const limitRows = (held, { t, locale }) => (held?.limits ?? []).map((limit) => ({
    key: limit.key,
    name: limit.country
        ? t('legal.otherTax.credit.limitOf', { place: asWritten(inLocale(limit.country, 'name', locale)) })
        : t('legal.otherTax.credit.limitOfAll'),
    about: [
        t('legal.otherTax.credit.within', { claimed: inWords(limit.claimed, locale), counted: inWords(limit.counted, locale) }),
        inLocale(limit, 'how', locale),
    ],
    metric: limit.limit,
}));
