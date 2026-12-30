/* What the pages about things read out of the server's answers: which questions go together, and both sides field by field. */
import { sentenceOf } from '../strategy/words.js';

/** Only what the same rule asks for the same reason can be answered in one go, and nothing that something speaks against. */
export const likenessOf = (one) => (one.against.length > 0 || !one.may_decide ? null : [one.kind, one.rule.key, one.sureness.key, ...one.for.map(({ code }) => code)].join('|'));

export const goTogether = (chosen, one) => likenessOf(one) !== null && chosen.every((other) => likenessOf(other) === likenessOf(one));

/** What one part is called: by its name, or by what it goes by where it stands. */
export const nameOf = (part, locale) => sentenceOf(part.name, locale) ?? sentenceOf(part.calls, locale);

const nameIn = (part, locale) => (!part || part.hidden ? null : nameOf(part, locale));

/** The question in one sentence, for whoever hears it: "Is this the same as that?" */
export function asked(match, t, locale) {
    const { sides: [one, other], isOne } = sidesOf(match, t, locale);

    // Two of one name are told apart by where they stand.
    return isOne && one.origin && other.origin && one.origin !== other.origin
        ? t('enterprise.links.isItOneIn', { name: one.name, one: one.origin, other: other.origin })
        : t('enterprise.links.isItOne', { one: nameIn(match.ours[0], locale) ?? sentenceOf(match.name, locale), other: nameIn(match.theirs[0], locale) ?? t('enterprise.links.hidden') });
}

/** What the two sides are called and where they stand; `isOne` where both carry one name, which is then written once. */
export function sidesOf(match, t, locale) {
    const sides = ['ours', 'theirs'].map((side) => {
        const part = match[side][0] ?? null, name = nameIn(part, locale);

        return { side, name: name ?? (part?.hidden ? t('enterprise.links.hidden') : sentenceOf(match.name, locale)), origin: part ? sentenceOf(part.origin, locale) : null, isHidden: name === null };
    });

    return { sides, isOne: sides.every(({ isHidden }) => !isHidden) && sides[0].name === sides[1].name };
}

/** The hue of a kind is that of its matter: goods, people, what was sold, the world outside, what runs. */
const HUES = { product: 'amber', supplier: 'amber', customer: 'orchid', order: 'violet', campaign: 'sky', project: 'teal', place: 'sky' };
export const hueOfKind = (kind) => HUES[kind] ?? 'graphite';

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
