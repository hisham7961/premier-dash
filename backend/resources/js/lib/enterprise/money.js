/* What the pages of cases and of the way of money share. */

import { inOneLine } from '../bilingual.js';
import { sentenceOf } from '../strategy/words.js';

/** How a case stands: what waits for somebody, what is only late, and what is closed. */
export const CASE_TONES = { open: 'warning', reopened: 'danger', explained: 'info', settled: 'positive', accepted: 'neutral' };

/** Where the way of a record is shown. A record its reader may not see, or that is a whole day, has none. */
export const wayOf = (side, query = {}) => (side.hidden || side.gone || !side.key ? null : { path: `/enterprise/money/${side.kind.key}/${encodeURIComponent(side.origin)}/${encodeURIComponent(side.key)}`, query });

/** The company a page is about stays in its links. */
export const entityOf = (route) => (route.query.entity ? { entity: route.query.entity } : {});

/** Two records by kind and name: what a window about them says it is about. */
export const bothOf = (sides, locale) => inOneLine(sides.map((side) => [sentenceOf(side.kind?.title, locale), side.name].filter(Boolean).join(' ')), locale);

/** Evidence as the list of reasons reads it: a word both sides share stands once. */
export const asReasons = (evidence) => evidence.map(({ title, said }) => ({ code: title.key, title, ours: said, theirs: said, percent: null }));

/** The stages from the shop to the bank, and what leaves or goes beside that way, each in the hue of its matter. */
const STAGES = { orders: 'violet', charges: 'azure', payouts: 'teal', movements: 'azure' };
const BESIDE = { refunds: 'coral', disputes: 'coral', returns: 'amber', parcels: 'amber' };

/**
 * What the server says is tied, set out as the money goes: its stages in their order and the rest beside it, one row for each currency.
 *
 * @param {Array} told the rows of `money/agreed`
 * @param {(title: object) => string} say
 */
export function chainOf(told, say) {
    const gathered = (hues) => Object.entries(hues).map(([key, hue]) => ({ key, hue, rows: told.filter(({ dataset }) => dataset.key === key).map((one) => ({ ...one, currency: one.amount?.currency ?? '' })) }))
        .filter(({ rows }) => rows.length > 0).map((stage) => ({ ...stage, name: say(stage.rows[0].dataset.title) }));
    const others = Object.fromEntries(told.map(({ dataset }) => dataset.key).filter((key) => !(key in STAGES) && !(key in BESIDE)).map((key) => [key, 'sky']));

    return { stages: gathered(STAGES), beside: gathered({ ...BESIDE, ...others }) };
}
