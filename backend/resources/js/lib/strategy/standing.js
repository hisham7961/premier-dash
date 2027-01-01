/*
 * How several companies stand beside one another: the lines the server sends about them, taken apart by what each is read for. The health of
 * a company leads, what waits for a decision and what went wrong stand beside it, and the rest is laid out by its matter.
 */
import { dayOn } from '../format.js';
import { inOrder, isTold } from './group.js';

const HEALTH = 'plans.health';
const DECISIONS = 'board.decisions';
const ASKED = 'group.capital_asked';
const OPTIONS = 'group.capital_options';
const INCIDENTS = 'guard.incidents';

/** The matter a line belongs to, by the part of the center that says it, and the hue of that matter. */
const MATTERS = [
    { key: 'plans', of: ['plans', 'board'], hue: 'teal' }, { key: 'markets', of: ['chances', 'markets', 'group'], hue: 'violet' },
    { key: 'outside', of: ['presence', 'rivals', 'look'], hue: 'sky' }, { key: 'profile', of: ['know'], hue: 'azure' },
];
const OTHER = { key: 'other', hue: 'graphite' };
/** What is reckoned of a hundred is drawn on a hundred, and what is counted on the most any of them has. */
const OF_A_HUNDRED = ['presence.score', 'know.completeness'];

export const numberOf = (of) => {
    const value = of?.fact?.value ?? of?.fact?.figure?.metric?.value ?? null;

    return value !== null && /^-?\d+(\.\d+)?$/.test(String(value)) ? Number(value) : null;
};
const lineOf = (lines, key) => lines.find((one) => one.key === key) ?? null;
const ofCompany = (line, id) => line?.of.find((one) => one.company_id === id) ?? null;

/** The health of each company by the measure of its own kind of business: where it has one, that one, and else why it has none. */
export function healthsOf(lines, companies) {
    const measures = lines.filter(({ key }) => key.startsWith(HEALTH));

    return measures.length === 0 ? [] : companies.map(({ id }) => {
        const own = measures.map((line) => ({ line, of: ofCompany(line, id) }));
        const said = own.find(({ of }) => of && isTold(of)) ?? own.find(({ of }) => of?.fact) ?? own[0];

        return { id, title: said.line.title, isKnown: isTold(said.of ?? { fact: null }), fact: said.of?.fact ?? null, why: said.of?.fact?.why_none ?? said.of?.why_none ?? null };
    });
}

/** What waits to be decided: how many decisions each has open, and what capital each asks for. */
export const waitingIn = (lines) => ({ decisions: lineOf(lines, DECISIONS), asked: lineOf(lines, ASKED) });
export const incidentsIn = (lines) => lineOf(lines, INCIDENTS);

/** What is left for the grid: the lines that tell them apart under their matter, and by name those that say nothing or nought of every one. */
export function laidByMatter(lines, isTaken) {
    const left = inOrder(lines).filter((line) => !isTaken(line.key));
    const isNought = (line) => line.of.every((of) => isTold(of) && numberOf(of) === 0);
    const apart = left.filter((line) => line.of.some(isTold) && !isNought(line));
    const matterOf = ({ key }) => MATTERS.find(({ of }) => of.includes(key.split('.')[0])) ?? OTHER;
    const drawn = (line) => {
        const most = OF_A_HUNDRED.includes(line.key) ? 100 : Math.max(...line.of.map((of) => numberOf(of) ?? 0));
        const days = [...new Set(line.of.filter(isTold).map(({ fact }) => dayOn(fact.as_of ?? '')))];

        return {
            key: line.key, title: line.title,
            /** One day for all of them is said with the name of the line. */
            asOf: days.length === 1 && days[0] !== '' ? days[0] : null,
            of: Object.fromEntries(line.of.map((of) => [of.company_id, { of, share: most > 0 && numberOf(of) !== null ? Math.max(0, numberOf(of) / most) * 100 : null }])),
        };
    };

    return {
        matters: [...MATTERS, OTHER].map(({ key, hue }) => ({ key, hue, lines: apart.filter((line) => matterOf(line).key === key).map(drawn) })).filter((one) => one.lines.length > 0),
        nought: left.filter(isNought).map(({ title }) => title),
        unknown: left.filter((line) => !line.of.some(isTold)),
    };
}

/** What the first window has told does not stand in the grid again. */
export const isLed = (key) => key.startsWith(HEALTH) || [DECISIONS, ASKED, OPTIONS, INCIDENTS].includes(key);
