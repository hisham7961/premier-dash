/*
 * A period of a rule, in words: over what a limit is measured, how often a thing falls due, and what
 * a charge is for each of. The law sets windows of any length, so a number of months is read out of
 * the window's own name and is not a list kept here.
 */
const MONTHS = /^rolling_(\d+)_months$/;

function inWords(period, { counted, named }, { t, tn }, values = {}, fallback = undefined) {
    const months = MONTHS.exec(period)?.[1];

    return months ? tn(counted, Number(months), { ...values, n: months }) : t(`${named}.${period}`, values, fallback);
}

/** "the last 24 months" */
export const windowText = (window, words) => inWords(window, { counted: 'legal.threshold.rolling', named: 'legal.threshold.window' }, words);

/** "every quarter" */
export const oftenText = (period, words) => inWords(period, { counted: 'legal.scenario.every.months', named: 'legal.scenario.every' }, words);

/** "100.000 KWD for each quarter", or the charge alone where the rule names no period. */
export const chargeText = (charge, per, words) => (per
    ? inWords(per, { counted: 'legal.risk.terms.per.months', named: 'legal.risk.terms.per' }, words, { charge }, charge)
    : charge);
