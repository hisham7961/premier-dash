/*
 * What was agreed between related parties, in words. `say` is `{ t, locale }` with the locale as a
 * string, and nothing here works anything out.
 */
import { figure } from '../components/figureText.js';
import { formatDate } from './format.js';
import { formatDecimal } from './money.js';
import { plainDecimal } from './legalProducts.js';

export const AGREEMENT_KINDS = ['loan', 'shared_expense', 'management_fee', 'royalty', 'dividend'];
export const SIDES = ['provider', 'receiver'];
export const DAY_COUNTS = ['actual_365', 'actual_360', 'thirty_360'];
export const ALLOCATION_BASES = ['headcount', 'revenue', 'usage', 'fixed_key'];
export const PRICE_BASES = ['fixed', 'cost_plus', 'share_of_revenue', 'share_of_sales'];
export const EVIDENCE_PURPOSES = ['contract', 'rate_benchmark', 'service_rendered', 'allocation_basis', 'invoice', 'settlement', 'other'];

/** The kinds of agreement something is paid under, so that a tax may be withheld from it. */
export const PAID_UNDER = ['loan', 'management_fee', 'royalty', 'dividend'];

/**
 * What it is called. Whoever typed that often named the other side in it, so somebody who may not be
 * told who that is reads the kind of agreement in its place.
 */
export const agreementName = ({ title, kind }, t) => title ?? t(`legal.crossBorder.agreement.kind.${kind}`);

/** An amount inside a line of text. A table and a lead figure use `MoneyText`. */
export const amountText = (money, locale) => figure(formatDecimal(money.amount, { decimals: money.decimals, locale }), money.currency);

export const percentText = (value) => (value === null || value === undefined ? null : `${plainDecimal(value)}%`);

/** The terms this kind has, for `FactList`: what nobody filled in is left out. */
export function termFacts({ terms }, { t, locale }) {
    const word = (group) => (value) => t(`legal.crossBorder.agreement.${group}.${value}`);
    const day = (value) => formatDate(value, locale);
    const said = {
        principal: (value) => amountText(value, locale),
        annual_rate_percent: percentText,
        day_count: word('dayCount'),
        allocation_basis: word('basis'),
        price_basis: word('price'),
        price_rate_percent: percentText,
        declared_on: day,
        payable_on: day,
        gross_amount: (value) => amountText(value, locale),
        shareholding: ({ percentage, withheld }) => (withheld ? t('legal.shared.withheld') : percentText(percentage)),
    };

    return Object.keys(said).filter((term) => terms[term] !== null).map((term) => ({
        key: term,
        label: t(`legal.crossBorder.agreement.term.${term}`),
        value: said[term](terms[term]),
        note: term === 'shareholding' && !terms[term].is_confirmed ? t('legal.crossBorder.agreement.holding.unconfirmed') : null,
    }));
}
