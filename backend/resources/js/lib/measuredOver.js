/*
 * Over what a limit is measured, in words. The law sets windows of any length, so a number of months
 * is read out of the window's own name and is not a list kept here.
 */
const MONTHS = /^rolling_(\d+)_months$/;

export function windowText(window, { t, tn }) {
    const months = MONTHS.exec(window)?.[1];

    return months ? tn('legal.threshold.rolling', Number(months), { n: months }) : t(`legal.threshold.window.${window}`);
}
