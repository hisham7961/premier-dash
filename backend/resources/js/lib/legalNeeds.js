/*
 * What a part of the Legal & Compliance Center needs from outside, as sentences.
 */
import { said } from './legalDuty.js';

/** `missing` asks somebody to act. What a person gives every time is neither here nor missing. */
export const NEED_TONES = { there: 'positive', missing: 'warning', each_time: 'neutral' };

/** Who can supply it, and what is so until they do. */
export const needSentences = (need, t, locale) => [
    t('legal.needs.who', { who: said(need.who, locale) }),
    need.standing.code === 'there' ? null : t('legal.needs.untilThen', { what: said(need.until_then, locale) }),
].filter(Boolean);

/** Every need once, with the parts that ask for it, the ones that wait for it first. */
export function needsOfAll(parts) {
    const found = new Map();

    for (const part of parts) {
        for (const need of part.needs) {
            const held = found.get(need.key) ?? { ...need, waiting: [], better: [] };
            (need.nothing_without_it ? held.waiting : held.better).push(part);
            found.set(need.key, held);
        }
    }

    const order = ['missing', 'each_time', 'there'];

    return [...found.values()].sort((a, b) => order.indexOf(a.standing.code) - order.indexOf(b.standing.code) || b.waiting.length - a.waiting.length);
}
