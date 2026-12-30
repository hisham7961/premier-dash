/*
 * What the pages of the analyses read alike: what a point says beside its words, how its places lie to either side of the middle, and which
 * analysis wants a hand first. Nothing here is worked out that the server did not send.
 */
import { asWritten } from '../bilingual.js';
import { formatList, formatNumber, quantityDecimals } from '../format.js';
import { formatPercent } from '../money.js';
import { sentenceOf } from './words.js';

/** The kinds whose points are words under places. The others are drawn from figures. */
export const PLACED = ['swot', 'pestle', 'forces'];
/** The kinds the figures of the company can be asked for points of. */
export const LOOKED = ['swot', 'forces'];

/** The hue of a place: what helps and what hurts, within and around us. The other places are all of one weight. */
const HUES = { strength: 'teal', weakness: 'coral', opportunity: 'sky', threat: 'amber', rivalry: 'coral' };
export const hueOf = (place) => HUES[place] ?? 'violet';

export const textOf = (point, locale) => sentenceOf(point.said, locale) ?? point.text;

/** What a point says beside its words, by the kind it belongs to: sentences, or `{ text, tone }` for one that wants attention. */
export function saysOf({ says }, { t, locale }) {
    if (!says) return [];
    const word = (key, values) => t(`strategy.plans.points.${key}`, values);
    const percent = (value, signed = false) => formatPercent(value, { locale, signed, decimals: Math.min(quantityDecimals(value), 2) });
    const isShare = Boolean(says.our_share);

    return [
        isShare ? word('shares', { ours: percent(says.our_share), rival: percent(says.largest_rival_share), growth: percent(says.growth), year: says.year }) : null,
        says.definition ? word('counts', { what: asWritten(says.definition) }) : null,
        says.basis === 'proxy' ? { text: word('proxy', { what: asWritten(says.stands_for) }), tone: 'danger' } : null,
        says.basis === 'published' && isShare ? (says.quote ? word('quoted', { words: asWritten(says.quote) }) : { text: word('notQuoted'), tone: 'danger' }) : null,
        says.levers?.length ? word('changes', { levers: formatList(says.levers.map((one) => `${t(`strategy.plans.levers.${one.lever}`)} ${percent(one.percent, true)}`), locale) }) : null,
        says.amount ? word('asks', { amount: `${formatNumber(says.amount, { locale, decimals: quantityDecimals(says.amount) })} ${says.currency}`, use: t(`strategy.plans.uses.${says.use}`), basis: t(`strategy.parts.project.bases.${says.basis}`) }) : null,
    ].filter(Boolean);
}

/** The analysis somebody could go on with now: one with suggestions nobody decided on, else one that is empty. */
export function firstAnalysis(rows) {
    const live = rows.filter(({ state }) => state?.value !== 'ended');

    return live.find(({ suggested }) => suggested > 0) ?? live.find(({ points, suggested }) => points === 0 && !suggested) ?? null;
}
