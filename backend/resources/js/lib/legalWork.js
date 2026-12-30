/*
 * What the page of one's own work says and offers, from what the server sends.
 */
import { calledApart } from './bilingual.js';
import { daysIn } from './intl.js';
import { weekdayName } from './legalCalendar.js';

/** What is late first, and what has no date last. */
export const DUE_STATES = ['overdue', 'next_7_days', 'next_30_days', 'later', 'no_date'];

/** The groups that have something in them, in that order. */
export const byDue = (items) => DUE_STATES
    .map((code) => ({ code, items: items.filter(({ due }) => due.code === code) }))
    .filter((group) => group.items.length > 0)
    .map((group) => ({ ...group, words: group.items[0].due }));

/** What each thing a holder may say makes of the work. */
export const STEP_STATES = { start: 'in_progress', resume: 'in_progress', stop: 'blocked', done: 'done' };

/** In a menu of people: the work nobody has. */
export const NOBODY = 'nobody';

/** What the list of everybody's work is asked for, from the one choice of a person. */
export function whoseWork({ person, ...rest }) {
    if (!person) return rest;

    return person === NOBODY ? { ...rest, unassigned: 1 } : { ...rest, assigned_to: person };
}

/** The colour each state of a piece of work is said in. */
export const WORK_TONES = { open: 'neutral', in_progress: 'info', blocked: 'warning', done: 'positive', cancelled: 'neutral' };

/** Of the work about a register entry or a requirement: a review that was asked for and is not finished. */
export const isOpenReview = ({ what, state }) => what.code === 'compliance_review' && !['done', 'cancelled'].includes(state.code);

/** What usually comes next, first. Work that ends with a decision elsewhere is not finished from a list. */
export function stepsFor({ kind, state, closes_here: closesHere, may_hand_on: mayHandOn }) {
    if (kind.code !== 'task') return [];

    return [
        ...({ open: ['start', 'done'], in_progress: ['done', 'stop'], blocked: ['resume', 'done'] }[state.code] ?? []).filter((step) => step !== 'done' || closesHere),
        ...(mayHandOn ? ['handOn'] : []),
    ];
}

/** Where the law may still name a day that is not here. */
const LEAVES_IT_OPEN = ['the_subject_states_no_date', 'the_date_was_read_and_nobody_confirmed_it', 'the_subject_is_out_of_this_callers_reach'];

/**
 * Why a piece of work shows no legal deadline, by the server's word for it. Work given for a day,
 * about something that has none of its own, leaves nothing to explain.
 */
export const noDeadlineOf = ({ deadline_absence: why, target_on: target }) => (why && (!target || LEAVES_IT_OPEN.includes(why)) ? why : null);

/* ── Work that comes round ─────────────────────────────────────────────────────────────── */

const BY_THE_MONTH = ['monthly', 'quarterly', 'annual'];

/** An hour of the day as a clock shows it, 0 to 23. */
export const clockTime = (hour) => `${String(hour).padStart(2, '0')}:00`;

/** "January", or with a day "January 10". Neither belongs to a year. */
const inTheYear = (month, day, locale) => daysIn(locale, { month: 'long', timeZone: 'UTC', ...(day ? { day: 'numeric' } : {}) })
    .format(new Date(Date.UTC(2024, month - 1, day ?? 1)));

/** "Every Sunday at 09:00". A weekday is 0 for Sunday here, as the server numbers these. */
export function turnOf({ cadence, weekday, day_of_month: day, month, hour }, { t, locale }) {
    const at = clockTime(hour);
    const words = cadence.code === 'quarterly' ? `quarterly${month ?? 1}` : cadence.code;

    return t(`legal.inbox.recurring.turn.${words}`, {
        at,
        day: cadence.code === 'weekly' ? weekdayName(weekday || 7, locale) : day,
        on: cadence.code === 'annual' ? inTheYear(month ?? 1, day, locale) : null,
    });
}

/** What setting one up asks for. `people` are those it may be given to. */
export function recurringFields({ cadences, people, changing = false }, { t, locale, said }) {
    const words = (key) => t(`legal.inbox.recurring.${key}`);
    const count = (n, from = 1) => Array.from({ length: n }, (_, at) => at + from);

    return [
        { key: 'title', type: 'text', label: words('what'), required: true, wide: true },
        { key: 'detail', type: 'long', label: words('how') },
        { key: 'assigned_to', type: 'choice', label: words('who'), required: true, options: people.map((person) => ({ value: String(person.id), label: calledApart(person) })) },
        { key: 'cadence', type: 'choice', label: words('cadence'), required: true, options: cadences.map((one) => ({ value: one.code, label: said(one, locale) })) },
        { key: 'weekday', type: 'choice', label: words('weekday'), required: true, when: ({ cadence }) => cadence === 'weekly', options: count(7, 0).map((day) => ({ value: String(day), label: weekdayName(day || 7, locale) })) },
        { key: 'month', type: 'choice', label: words('quarterMonth'), required: true, when: ({ cadence }) => cadence === 'quarterly', options: count(3).map((month) => ({ value: String(month), label: words(`quarterMonths.${month}`) })) },
        { key: 'month', type: 'choice', label: words('month'), required: true, when: ({ cadence }) => cadence === 'annual', options: count(12).map((month) => ({ value: String(month), label: inTheYear(month, null, locale) })) },
        { key: 'day_of_month', type: 'number', label: words('day'), hint: words('dayHint'), required: true, when: ({ cadence }) => BY_THE_MONTH.includes(cadence) },
        { key: 'hour', type: 'choice', label: words('hour'), hint: words('hourHint'), required: true, start: '9', options: count(24, 0).map((hour) => ({ value: String(hour), label: clockTime(hour) })) },
        { key: 'days_to_do_it', type: 'number', label: words('days'), hint: words('daysHint') },
        ...(changing ? [{ key: 'enabled', type: 'yes_no', label: words('on'), required: true }] : []),
    ];
}

const boxed = (value) => (value === null || value === undefined ? null : String(value));

/** One that exists, as its form opens on it. */
export const heldOf = (row) => ({
    title: row.title,
    detail: row.detail,
    cadence: row.cadence.code,
    weekday: boxed(row.weekday),
    month: boxed(row.month),
    day_of_month: boxed(row.day_of_month),
    hour: boxed(row.hour),
    days_to_do_it: boxed(row.days_to_do_it),
    assigned_to: boxed(row.assignee?.id),
    enabled: row.enabled,
});
