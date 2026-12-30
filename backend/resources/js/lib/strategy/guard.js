/*
 * What the pages of the guardians share: the codes the server sends with the colour each is drawn in,
 * where each thing is read, and the figures of an answer in the words of its reader.
 */
import { formatDate, formatDateRange, formatNumber, quantityDecimals } from '../format.js';
import { formatPercent, formatPoints } from '../money.js';
import { inLocale } from '../bilingual.js';

import { SEVERITIES } from './incidents.js';

export const GUARDIANS = ['revenue', 'profit', 'customer', 'inventory', 'supplier', 'cash', 'market', 'operational', 'sources', 'marketing', 'commerce', 'treasury', 'supply', 'technology', 'excellence', 'enterprise'];
export { SEVERITIES };
export const INCIDENT_STATES = ['open', 'taken', 'snoozed', 'muted', 'settled', 'closed'];
export const REMEDY_STATES = ['waiting', 'approved', 'underway', 'done', 'measured', 'refused', 'dropped'];
export const VERDICTS = ['right', 'false_alarm', 'known', 'not_worth_it'];
export const CADENCES = ['daily', 'weekly', 'monthly', 'quarterly'];
export const SENSITIVITIES = ['calm', 'normal', 'keen'];

export const INCIDENT_TONES = { open: 'warning', taken: 'info', snoozed: 'neutral', muted: 'neutral', settled: 'positive', closed: 'neutral' };
export const REMEDY_TONES = { offered: 'neutral', waiting: 'info', approved: 'info', underway: 'info', done: 'info', measured: 'neutral', refused: 'warning', dropped: 'neutral' };
export const OUTCOME_TONES = { reached: 'positive', partly: 'info', missed: 'warning', worse: 'danger', unknown: 'neutral' };
export const CLUE_TONES = { supports: 'info', contradicts: 'warning', alternative: 'warning', unknown: 'neutral', still: 'neutral' };
export const CHECK_TONES = { found: 'warning', good: 'positive', nothing: 'positive', unavailable: 'neutral', does_not_apply: 'neutral', withheld: 'neutral', held: 'warning', set_aside: 'warning', failed: 'danger', no_books: 'neutral' };
export const SOURCE_TONES = { read: 'positive', arriving: 'info', stale: 'warning', failed: 'danger', never: 'warning' };
export const PROPOSAL_TONES = { suggested: 'info', proposed: 'info', adopted: 'positive', refused: 'warning', withdrawn: 'neutral' };

export const guardianAt = (key) => `/strategy/guardians/${key}`;
export const incidentAt = (id) => `/strategy/incidents/${id}`;

/** `{ value, label }` for each of the codes, for a list to choose from. */
export const choicesOf = (codes, label) => codes.map((value) => ({ value, label: label(value) }));

/** The severities there are with how many of each, the gravest first. */
export const openOf = (open) => SEVERITIES.filter((severity) => (open?.[severity] ?? 0) > 0).map((severity) => ({ severity, count: open[severity] }));

export const totalOf = (open) => openOf(open).reduce((sum, { count }) => sum + count, 0);

/** A pair of days as the guardians send them. */
export const spanOf = (days, locale) => (days?.[0] ? (days[0] === days[1] ? formatDate(days[0], locale) : formatDateRange(days[0], days[1], locale)) : null);

/** A change in percent, or in points where the figure is a share itself. */
export function changeOf(change, inPoints, locale) {
    if (change === null || change === undefined || change === '') return null;

    return inPoints ? formatPoints(change, { locale }) : formatPercent(change, { locale, signed: true, decimals: Math.min(quantityDecimals(change), 1) });
}

export const percentOf = (value, locale, signed = false) => formatPercent(value, { locale, signed, decimals: Math.min(quantityDecimals(value), 2) });

export const plainOf = (value, locale) => formatNumber(value, { locale, decimals: Math.min(quantityDecimals(value), 2) });

/** What a guardian costs in a day, for a sentence: seconds become minutes once there are enough of them. */
export function costOf({ seconds_a_day: seconds, minutes_allowed: allowed, looks_at_most: looks, questions, is_measured: isMeasured }, locale) {
    const plain = (value) => formatNumber(value, { locale });
    const isLong = Number(seconds) >= 90;

    return { unit: isLong ? 'minutes' : 'seconds', time: plain(Math.max(1, Math.round(Number(seconds) / (isLong ? 60 : 1)))), looks: plain(looks), questions: plain(questions), allowed: allowed === null ? null : plain(allowed), isMeasured };
}

/** The hour a guardian begins at, as a clock shows it. */
export const hourOf = (hour) => `${String(hour).padStart(2, '0')}:00`;

export const nameOf = (one, locale) => inLocale(one, 'name', locale);

/** The points of a chart of the figure behind an incident. A month nobody read is a gap and not nought. */
export function courseOf(course) {
    const points = course.points.map(({ days, metric }) => ({ bucket: days[0], value: metric?.value ?? null }));
    const isPart = course.points.at(-1)?.is_whole === false;
    const known = course.points.find(({ metric }) => metric?.currency)?.metric;

    return {
        points, partialFrom: isPart ? points.length - 1 : null, until: course.points.at(-1)?.days[1] ?? null,
        currency: known?.currency ?? null, decimals: known?.decimals ?? (course.kind === 'count' ? 0 : 1),
    };
}

const WORK = ['waiting', 'approved', 'underway', 'done', 'measured'];

/** The steps of a remedy. One that is light waits for nobody. */
export const stepsOf = (remedy) => (remedy.needs_approval ? WORK : WORK.slice(2));

/** One that was refused or dropped stands where it stopped. */
export function stoppedAt(remedy) {
    if (remedy.state === 'refused') return 'waiting';
    if (remedy.state !== 'dropped') return null;

    return remedy.started_on ? 'underway' : remedy.needs_approval ? 'waiting' : 'underway';
}

const FURTHEST = { waiting: 'approve', approved: 'approve', underway: 'work', done: 'measure', measured: 'learn' };

/** How far an incident came: by the work that goes on and came furthest, or by its result once none does. */
export function stepOf(incident) {
    const isAt = (state) => incident.remedies.some((one) => one.state === state);
    const came = WORK.slice(0, 4).filter(isAt).at(-1) ?? WORK.slice(4).find(isAt);

    return came ? FURTHEST[came] : 'diagnose';
}

/** What a guardian found, the gravest first; one that is off or found nothing comes last. */
export const gravestOf = (one) => (one.is_on && openOf(one.open).length > 0 ? SEVERITIES.indexOf(openOf(one.open)[0].severity) : SEVERITIES.length);

/**
 * Where each guardian that is on stands between its last look and its next, on one scale of time with now on it. `last` and `next` are places in
 * percent, null where there is none. Places only: the times themselves are said in the row.
 */
export function watchesOf(guardians, now) {
    const on = guardians.filter((one) => one.is_on).sort((one, other) => gravestOf(one) - gravestOf(other));
    const time = Date.parse(now);
    const known = on.flatMap((one) => [one.looked_at, one.next_look_at]).filter(Boolean).map((value) => Date.parse(value));
    const from = Math.min(time, ...known);
    const until = Math.max(time, ...known);
    const at = (value) => (value ? ((Date.parse(value) - from) / Math.max(1, until - from)) * 100 : null);

    return { now: at(now), from: new Date(from).toISOString(), until: new Date(until).toISOString(), rows: on.map((one) => ({ one, last: at(one.looked_at), next: one.heard_since || one.is_waiting_to_look ? null : at(one.next_look_at) })) };
}
