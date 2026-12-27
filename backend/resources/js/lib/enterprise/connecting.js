/* How the states of a connected system look, and what its forms ask for. Every word of a state comes with the answer of the server. */
import { formatDate, formatNumber } from '../format.js';

export const ACCOUNT = { draft: 'neutral', validated: 'info', authorised: 'info', tested: 'info', active: 'positive', needs_authority: 'danger', paused: 'warning', disconnected: 'neutral', retired: 'neutral' };
export const HEALTH = { healthy: 'positive', degraded: 'warning', failing: 'danger', halted: 'warning', unknown: 'neutral' };
export const COVERAGE = { whole: 'positive', holes: 'warning', late: 'warning', partial: 'danger', never: 'neutral', halted: 'neutral', not_read: 'neutral' };
export const RUN = { queued: 'neutral', running: 'info', whole: 'positive', partial: 'warning', stopped: 'warning', failed: 'danger' };
export const CONNECTOR = { live_verified: 'positive', sandbox_verified: 'positive', fixture_tested: 'info', implemented: 'neutral', catalogued: 'neutral', blocked_external: 'neutral', degraded: 'warning', retired: 'neutral' };
export const HOST = { asked: 'warning', approved: 'positive', refused: 'neutral', taken_back: 'neutral' };
export const SOURCE = { found: 'warning', given: 'positive', ended: 'neutral' };
export const STEP = { done: 'positive', now: 'info', waits: 'warning', later: 'neutral' };

/** A key that is written over several lines loses them in a box of one. */
const HAS_LINES = /private_key|certificate/;

/** What a right consists of, each typed once and never shown again. */
export const rightFields = (connector, word, named) => [
    ...connector.connect.secrets.map((one) => ({ key: one.key, type: 'secret', lines: HAS_LINES.test(one.key), label: named(one), hint: named({ name: one.says, name_ar: one.says_ar }) ?? undefined, required: !one.is_optional, wide: true })),
    { key: 'ends_at', type: 'date', label: word('steps.ends'), hint: word('steps.endsHint') },
];

/** As the address takes it: the parts of the right on their own, and an empty optional one is not sent. */
export const rightBody = ({ ends_at: ends, ...typed }) => ({ secrets: Object.fromEntries(Object.entries(typed).filter(([, value]) => value)), ...(ends ? { ends_at: ends } : {}) });

export const settingFields = (connector, named) => connector.connect.settings.map((one) => ({
    key: one.key, label: named(one), hint: named({ name: one.says, name_ar: one.says_ar }) ?? undefined, required: !one.is_optional, placeholder: one.example ?? undefined,
    ...(one.one_of ? { type: 'choice', options: one.one_of.map((value) => ({ value, label: value })) } : { type: 'text' }),
}));

const MINUTES_OF = [[1440, 'everyDays'], [60, 'everyHours'], [1, 'everyMinutes']];

/** A rhythm in the largest unit that holds it whole. */
export function rhythm(minutes, tn, locale) {
    const [size, key] = MINUTES_OF.find(([one]) => minutes % one === 0);
    const n = minutes / size;

    return tn(`enterprise.center.reading.${key}`, n, { n: formatNumber(n, { locale }) });
}

/** The rhythms one can choose between: those a provider allows, with the usual one and the one it has now among them. */
export function rhythms({ least_minutes: least, usual_minutes: usual, most_minutes: most }, now) {
    return [...new Set([10, 15, 30, 60, 180, 360, 720, 1440, 10080, 43200, least, usual, now].filter((one) => one !== null && one !== undefined && one >= least && one <= most))].sort((a, b) => a - b);
}

const at = (moment) => new Date(moment).getTime();
const DAY = 86_400_000;

/**
 * What of a stream is there, as parts of one line between its first and its last day: `{ from, to, share, isHole }`. A
 * hole of an hour in two years would be no pixel, so each has a least width.
 */
export function partsOf({ from, to, holes }) {
    if (from === null || to === null) return [];
    const [begin, end] = [Math.min(at(from), ...holes.map((one) => at(one.from))), Math.max(at(to), ...holes.map((one) => at(one.to)))];
    const parts = [];
    let reached = begin;

    for (const hole of [...holes].sort((one, other) => at(one.from) - at(other.from))) {
        if (at(hole.from) > reached) parts.push({ from: reached, to: at(hole.from), isHole: false });
        parts.push({ from: at(hole.from), to: at(hole.to), isHole: true });
        reached = Math.max(reached, at(hole.to));
    }
    if (reached < end || parts.length === 0) parts.push({ from: reached, to: end, isHole: false });

    const whole = Math.max(end - begin, DAY);

    return parts.map((part) => ({ ...part, share: Math.max((part.to - part.from) / whole, part.isHole ? 0.012 : 0) }));
}

/** The days of a hole in words: it ends within its last day, so one of a day says that day once. */
export function daysOfHole({ from, to }, word, locale) {
    const [first, last] = [formatDate(from, locale), formatDate(to, locale)];

    return first === last ? word('reading.missingDay', { from: first }) : word('reading.missingDays', { from: first, to: last });
}

/** The day of a moment as an address takes it. */
export const dayOf = (moment, zone) => new Intl.DateTimeFormat('en-CA', { timeZone: zone ?? undefined, year: 'numeric', month: '2-digit', day: '2-digit' }).format(new Date(moment));

/** Every clock a source can have, as the browser knows them. */
export const ZONES = () => (typeof Intl.supportedValuesOf === 'function' ? Intl.supportedValuesOf('timeZone') : ['Asia/Kuwait', 'UTC']);

const WEEK = 7 * 86_400_000;
/** A right that is there and ends within a week: it is said where the account is opened, while renewing it costs no missing day. */
export const endsSoon = (secret) => secret.is_there && secret.until !== null && !secret.is_over && new Date(secret.until).getTime() - Date.now() < WEEK;
