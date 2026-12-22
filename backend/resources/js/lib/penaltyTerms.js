/*
 * What a penalty rule charges, in one line: "100.000 KWD a month, no more than 1,200.000 KWD".
 *
 * The figures are the server's; this only puts words around them.
 */
import { figure } from '../components/figureText.js';
import { decimalsOf, formatDecimal, formatPercent } from './money.js';
import { inLanguage } from './legalRisk.js';

const money = (metric, locale) => figure(formatDecimal(metric.value, { decimals: metric.decimals, locale }), metric.currency);
const share = (rate, locale) => figure(formatPercent(rate, { locale, decimals: decimalsOf(rate, 0) }));

/** @param {object|null} terms `terms` of a penalty rule or of an estimate */
export function termsInWords(terms, { t, locale }) {
    if (!terms) return null;

    const charge = terms.charge === 'amount'
        ? money(terms.amount_figure, locale)
        : t('legal.risk.terms.shareOf', {
            share: share(terms.percentage, locale),
            base: inLanguage(locale, terms.charged_on_label, terms.charged_on_label_ar) ?? t('legal.risk.terms.unsaidBase'),
        });

    const often = terms.per ? t(`legal.risk.terms.per.${terms.per}`, { charge }) : charge;
    if (!terms.cap) return often;

    return t('legal.risk.terms.upTo', {
        charge: often,
        cap: terms.cap_figure ? money(terms.cap_figure, locale) : share(terms.cap, locale),
    });
}
