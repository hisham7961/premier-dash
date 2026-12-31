/*
 * The creatives of a page put together by what they say. A platform counts every form of a text as a creative of its own, so one text
 * comes back once for each picture, film and account it ran in; what it is about is the same in all of them.
 */
import { ORDER } from '../designTokens.js';

const NEVER = '\u0000';

/** One entry for each text, in the order the server named them. A creative without a text of its own stands alone under its key. */
export function textsOf(rows) {
    const texts = new Map();
    for (const one of rows) {
        const id = one.headline === null || one.headline === undefined ? `${NEVER}${one.source}:${one.key}` : one.headline;
        if (!texts.has(id)) texts.set(id, { key: id, name: one.headline ?? one.key, hasText: id === one.headline, creatives: [] });
        texts.get(id).creatives.push({ ...one, id: `${one.source}:${one.key}` });
    }

    return [...texts.values()].map((text) => ({ ...text, words: wordsOf(text.creatives), without: text.creatives.filter(({ theme }) => !theme).length }));
}

/** Each word that was said and how many creatives carry it, the most used first. */
export function wordsOf(creatives) {
    const counts = new Map();
    for (const { theme } of creatives) if (theme) counts.set(theme, (counts.get(theme) ?? 0) + 1);

    return [...counts].map(([name, count]) => ({ name, count })).sort((a, b) => b.count - a.count);
}

/** The hue of a word: its place among the words of the company. What comes after the last hue is told by its name alone. */
export const hueOf = (word, known) => ORDER[known.indexOf(word)] ?? 'chalk';

/** The text that most creatives without a word share: with it one answer says the most. */
export const nextOf = (texts) => texts.filter(({ without }) => without > 0).reduce((most, one) => (most === null || one.without > most.without ? one : most), null);

/** What is ticked when a word is given: those that have none, or all of them where each has one. */
export const toBeSaid = ({ creatives, without }) => creatives.filter(({ theme }) => without === 0 || !theme);

/** The accounts of what was ticked, each with its keys: the server is told account by account. */
export const byAccount = (creatives) => [...Map.groupBy(creatives, ({ source }) => source)].map(([source, its]) => ({ source, creatives: its.map(({ key }) => key) }));
