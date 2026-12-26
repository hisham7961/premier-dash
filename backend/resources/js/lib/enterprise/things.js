/* What the pages about things read out of the server's answers: which questions go together, and both sides field by field. */
import { sentenceOf } from '../strategy/words.js';

/** Only what the same rule asks for the same reason can be answered in one go, and nothing that something speaks against. */
export const likenessOf = (one) => (one.against.length > 0 || !one.may_decide ? null : [one.kind, one.rule.key, one.sureness.key, ...one.for.map(({ code }) => code)].join('|'));

export const goTogether = (chosen, one) => likenessOf(one) !== null && chosen.every((other) => likenessOf(other) === likenessOf(one));

/** What one part is called: by its name, or by what it goes by where it stands. */
export const nameOf = (part, locale) => sentenceOf(part.name, locale) ?? sentenceOf(part.calls, locale);

/** Both sides, a line for each thing any part of them says. `differs` where no two parts across say the same. */
export function besideEachOther(ours, theirs) {
    const titles = new Map([...ours, ...theirs].flatMap(({ values }) => values.map(({ key, title }) => [key, title])));
    const said = (parts, key) => parts.map((part) => ({ part, value: part.values.find((one) => one.key === key) })).filter(({ value }) => value);
    const plain = ({ value }) => JSON.stringify(typeof value.value === 'object' ? [value.value.value, value.value.currency, value.value.key, value.value.text] : String(value.value).trim().toLowerCase());

    return [...titles].map(([key, title]) => {
        const [one, other] = [said(ours, key), said(theirs, key)];

        return { key, title, ours: one, theirs: other, differs: one.length > 0 && other.length > 0 && !one.some((mine) => other.some((its) => plain(mine) === plain(its))) };
    });
}

export const SURE = { certain: 'positive', likely: 'info', weak: 'warning' };
