/*
 * The days an answer covers, in the words the control over it uses, so the two never disagree. A stretch somebody chose
 * day by day is told by its two ends.
 */
import { formatDate } from './format.js';

/** @param {?{preset?: string, start?: string, end?: string}} range as the server states it in `meta.range` */
export function periodSaid(range, t, locale) {
    if (!range) return null;
    if (range.preset && range.preset !== 'custom') return t(`range.${range.preset}`);

    return range.start && range.end ? `${formatDate(range.start, locale)} \u2013 ${formatDate(range.end, locale)}` : null;
}
