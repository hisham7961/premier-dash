/*
 * The exchange rates an authority publishes: the form that takes them down as they were printed, and
 * what is said of who decided on a list of them. And the rate a figure was brought in at, in words.
 */
import { said } from './legalDuty.js';
import { formatDate, formatDateTime } from './format.js';
import { plainDecimal } from './legalProducts.js';

/**
 * "0.3075 KWD for 1 USD, published 1 July": a rate of the books, or one the authority publishes, which
 * says so and may be printed for a hundred of a currency.
 */
export const rateInWords = (rate, { t, locale }) => t(`legal.taxWork.working.${rate.units ? 'rateOfAuthority' : 'rateOf'}`, {
    rate: plainDecimal(rate.rate), currency: rate.currency, units: rate.units, per: rate.per, on: formatDate(rate.published_on, locale),
});

/** How a figure came into the currency of what it is compared with, and at which rate where one rate was taken for all of it. */
export const broughtIn = (converted, { t, locale }) => [
    said(converted, locale),
    converted?.rates?.length > 0 && t('legal.threshold.atRate', { rate: converted.rates.map((rate) => rateInWords(rate, { t, locale })).join('; ') }),
].filter(Boolean);

export const RATE_LIST_TONES = { proposed: 'warning', approved: 'positive', refused: 'neutral', withdrawn: 'neutral' };

/** Who did what with a list, and when, in the order it happened. */
export function decidedOn(list, { t, locale }) {
    /** Somebody who has left is still said to have done it. */
    const by = (key, who, when) => when && t(`legal.place.rates.${key}`, { name: who ?? t('legal.drafting.somebody'), when: formatDateTime(when, locale) });

    return [
        by('recordedBy', list.recorded_by, list.recorded_at),
        by(list.state.code === 'refused' ? 'refusedBy' : 'approvedBy', list.decided_by, list.decided_at),
        // The request that waits, where the list was not decided on the spot.
        list.request && by('askedBy', list.request.asked_by, list.request.asked_at),
        list.decision_note,
        by('withdrawnBy', list.withdrawn_by, list.withdrawn_at),
        list.withdrawn_because,
        // What stands between a waiting list and its approval, before anybody tries.
        list.state.code === 'proposed' && !list.text.is_accepted && { text: t('legal.place.rates.notAccepted'), tone: 'danger' },
        list.state.code === 'proposed' && list.text.is_accepted && !list.text.was_compared && { text: t('legal.place.rates.notCompared'), tone: 'danger' },
    ].filter(Boolean);
}

/** One list: the text it was read from and its rates, line by line. */
export const ratesFields = (text, { t }) => [
    text,
    { key: 'source_locator', type: 'text', label: t('legal.place.whereInText'), hint: t('legal.place.rates.whereHint'), wide: true },
    {
        key: 'rates',
        type: 'rows',
        label: t('legal.place.rates.asPrinted'),
        hint: t('legal.place.rates.asPrintedHint'),
        required: true,
        add: t('legal.place.rates.addOne'),
        of: [
            { key: 'of_amount', type: 'number', label: t('legal.place.rates.amount'), start: '1', required: true },
            { key: 'of_currency', type: 'text', label: t('legal.place.rates.currency'), hint: t('legal.place.currencyHint'), required: true },
            { key: 'in_amount', type: 'number', label: t('legal.place.rates.isWorth'), required: true },
            { key: 'in_currency', type: 'text', label: t('legal.place.rates.inCurrency'), required: true },
            { key: 'holds_from', type: 'date', label: t('legal.place.rates.from'), required: true },
            { key: 'holds_to', type: 'date', label: t('legal.place.rates.to'), hint: t('legal.place.rates.toHint') },
        ],
    },
];

/** What is on record, as those boxes show it. */
export const ratesHeld = (list) => ({
    legal_source_version_id: list.text.source_version_id,
    source_locator: list.source_locator,
    rates: list.rates.map(({ said, ...rate }) => rate),
});

/**
 * And what they say. One that holds for a day has one day. The server takes a list as a whole, so what
 * nobody touched is sent along with what somebody did.
 */
export const ratesBody = (body, list = null) => ({
    ...(list ? { legal_source_version_id: list.text.source_version_id } : {}),
    ...body,
    rates: (body.rates ?? []).map((rate) => ({
        ...rate,
        of_currency: String(rate.of_currency ?? '').toUpperCase(),
        in_currency: String(rate.in_currency ?? '').toUpperCase(),
        holds_to: rate.holds_to || rate.holds_from,
    })),
});
