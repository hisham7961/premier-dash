/*
 * What the server says about a tower, a brief and a meeting, as the pages draw it.
 */
import { decimalsOf } from '../money.js';
import { formatBucket, formatDate, formatList, formatNumber } from '../format.js';
import { figureNotes } from '../figureNotes.js';
import { unavailableText } from '../metric.js';
import { daysIn } from '../intl.js';

/** The day a point of a brief is of, and that it is old or was put right since. Null where nobody said one. */
export function dayOfPoint({ on, stale }, { t, locale }) {
    const when = on ? formatDate(on, locale) : null;

    return stale ? t(stale === 'corrected' ? 'strategy.parts.evidence.corrected' : 'strategy.parts.fresh.old', { when: when ?? t('strategy.parts.fresh.unknown') }) : when;
}

/** On what the figure of a point rests or why it is not known, where the sentence of the point does not say it. */
export const notesOfPoint = ({ figure }, said, { t, locale }) => (figure
    ? figureNotes([{ label: '', metric: figure.metric }], { t, locale, basis: true }).map(({ text }) => text).filter((text) => !said.includes(text))
    : []);

/** The rhythms, in the order the server keeps them. A critical event has none. */
export const RHYTHMS = ['daily', 'weekly', 'monthly', 'quarterly', 'annual'];
export const DECISIONS = ['market_entry', 'pricing', 'investment', 'new_offer', 'market_shift', 'discontinue', 'supplier_change', 'other'];
export const TOWER_DAYS = [7, 30, 90];
export const FILES = ['pdf', 'xlsx', 'csv'];
/** The colour each outcome of a message has beside its word. One that waits for the morning is no fault. */
export const OUTCOME_TONES = { accepted: 'positive', quiet_hours: 'info', failed: 'danger', dead_address: 'warning' };

export const briefAt = (id) => `/strategy/briefings/${id}`;

/**
 * The cards of one question: what stands on a card of its own, and what is only named because nothing is
 * known of it. A tower on its first day has little else, and a wall of empty cards would hide what there is.
 */
export const cardsOf = (cards) => ({
    known: cards.filter(({ state }) => state !== 'unknown'),
    unknown: cards.filter(({ state }) => state === 'unknown'),
});

/** What a point rests on, out of what the whole brief brings along. Null where it names nothing. */
export function evidenceOf(evidence, fact) {
    const named = evidence ? fact.evidence_ids ?? [] : [];
    const rows = (evidence?.rows ?? []).filter(({ id }) => named.includes(id));

    return named.length === 0 ? null : { rows, withheld: rows.length < named.length };
}

/** The sections of a brief by what they came to. One that is told in part stands with what it told. */
export const sectionsOf = (sections) => ({
    told: sections.filter(({ state, facts, more = 0 }) => state === 'told' && (facts.length > 0 || more > 0)),
    unchanged: sections.filter(({ state }) => state === 'nothing_changed'),
    withheld: sections.filter(({ state, facts, more = 0, some_are_withheld: some }) => state === 'withheld' || (state === 'told' && facts.length === 0 && more === 0 && some)),
});

const MOST_DAYS = 3;

/**
 * One line of a brief for `TrendChart`, with its gaps in words. A point that is not known stays a gap in it:
 * `gaps` names the first few days of each reason and how many there are.
 */
export function lineOf(points, grain, t, locale) {
    const known = points.find(({ metric }) => metric?.value !== null && metric?.value !== undefined)?.metric ?? null;
    const named = ({ from }) => (grain === 'day' ? formatDate(from, locale) : formatBucket(from, grain, locale, { long: true }));
    const why = new Map();
    points.filter(({ metric }) => (metric?.value ?? null) === null).forEach((point) => {
        const reason = unavailableText(point.metric, t, locale);
        why.set(reason, [...(why.get(reason) ?? []), point]);
    });

    return {
        points: points.map(({ from, metric }) => ({ bucket: from, value: metric?.value ?? null })),
        currency: known?.currency ?? null,
        decimals: known === null ? 0 : known.decimals ?? decimalsOf(known.value),
        isKnown: known !== null,
        gaps: [...why].map(([reason, days]) => ({
            why: reason,
            count: days.length,
            days: formatList([
                ...days.slice(0, MOST_DAYS).map(named),
                ...(days.length > MOST_DAYS ? [t('strategy.office.brief.more', { n: formatNumber(days.length - MOST_DAYS, { locale }) })] : []),
            ], locale),
        })),
    };
}

/** Sunday is 0, as the server counts them. The first of January 2023 was one. */
export const weekdayName = (day, locale, long = true) => daysIn(locale, { weekday: long ? 'long' : 'short', timeZone: 'UTC' }).format(new Date(Date.UTC(2023, 0, 1 + day)));
export const monthName = (month, locale) => daysIn(locale, { month: 'long', timeZone: 'UTC' }).format(new Date(Date.UTC(2023, month - 1, 1)));
/** An hour of a clock, as every clock of the application is written. */
export const hourName = (hour) => `${String(hour).padStart(2, '0')}:00`;

/** How a card stands, what presses most first. */
const PRESSES = ['act', 'watch', 'unknown', 'plain', 'good'];

/** How a matter can stand, what presses most first, each with its colour. A state without a word of its own presses nobody. */
export const STANDS = { act: 'coral', watch: 'amber', unknown: 'graphite', plain: 'sky', good: 'teal' };
export const standOf = ({ state }) => (state in STANDS ? state : 'plain');

/** What several companies say to one question, a line for each card: what presses at any of them comes first. */
export const linesOfTheGroup = (question, companies, titleOf) => {
    const titles = new Map();
    const ranks = new Map();
    companies.forEach(({ cards }) => cards.filter((card) => card.question === question).forEach((card) => {
        if (!titles.has(card.key)) titles.set(card.key, titleOf(card));
        ranks.set(card.key, Math.min(ranks.get(card.key) ?? PRESSES.length, PRESSES.includes(card.state) ? PRESSES.indexOf(card.state) : PRESSES.length));
    }));

    return [...titles].sort(([one], [other]) => ranks.get(one) - ranks.get(other)).map(([key, label]) => ({
        key, label, facts: Object.fromEntries(companies.map(({ company, cards }) => [String(company.id), cards.find((card) => card.key === key) ?? null])),
    }));
};

/** How grave a point is, the gravest first. One nobody weighed presses no more than the least. */
export const GRAVITIES = ['critical', 'high', 'medium', 'low'];
export const GRAVITY_HUES = { critical: 'coral', high: 'amber', medium: 'sky', low: 'rest' };
export const gravityOf = ({ severity }) => (GRAVITIES.includes(severity) ? severity : 'low');
/** The gravest first, and among those as grave as each other in the order they came. */
export const byGravity = (facts) => [...facts].sort((one, other) => GRAVITIES.indexOf(gravityOf(one)) - GRAVITIES.indexOf(gravityOf(other)));

/** What leads a brief: its gravest point where one is critical or high, with the part it is from; otherwise nothing. */
export function gravestOf(sections) {
    const all = sections.flatMap((section) => section.facts.map((fact) => ({ section, fact, severity: fact.severity })));
    const first = byGravity(all)[0];

    return first && ['critical', 'high'].includes(first.severity) ? first : null;
}

/** The figures a brief tells of the business, each taken apart into its name, the figure and what is said of it after that. */
export function figuresOf(sections, sentence) {
    return sections.flatMap(({ facts }) => facts).filter(({ figure }) => figure?.metric).map((fact) => {
        const said = sentence(fact.said) ?? '';
        const [, name, after] = said.match(new RegExp(`^([^:]+): .*?${fact.figure.metric.currency ?? '\\d'}[,،]\\s*(.+)$`, 'u')) ?? [];

        return { key: fact.key, fact, id: fact.figure.id, name: name ?? null, says: after ?? said, metric: fact.figure.metric };
    });
}
