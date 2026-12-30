/*
 * What the tower, the day, the schedules and the health read out of the answers of the server: which numbers
 * stand under which question, how a rhythm is said in words, and what the form of a schedule holds and sends.
 */
import { asWritten, inLocale, saidIn } from '../bilingual.js';
import { formatDateTime } from '../format.js';
import { whatChanged } from '../formFields.js';
import { daysIn } from '../intl.js';

/** The list a number of the tower opens, by the same query. One of another office than the one in view names it. */
export const listOf = (count, office = null) => `/workforce/tower/${count}${office === null ? '' : `?office=${office}`}`;

/** What is a thing that is counted, and not only how some of them stand: its words bend with the number (`counts.said`). */
export const BENDS = new Set(['work.needs_answer', 'work.needs_approval', 'projects.stuck', 'projects.to_decide', 'projects.late', 'schedules.missed', 'schedules.due_and_waiting', 'schedules.proposed', 'schedules.stopped', 'quality.for_you', 'quality.waiting_long', 'approvals.for_you']);
/** What is wrong, that first which holds up most. `bad` wants somebody now, `waits` will if nobody looks. */
const WRONG = [
    ['work.stuck', 'bad'], ['work.late', 'bad'], ['work.failed_today', 'bad'], ['projects.stuck', 'bad'], ['projects.late', 'bad'], ['schedules.stopped', 'bad'],
    ['schedules.missed', 'waits'], ['schedules.due_and_waiting', 'waits'], ['work.at_risk', 'waits'], ['quality.waiting_long', 'waits'],
];
/** What waits for this reader, and what for a word of somebody. */
const FOR_YOU = ['approvals.for_you', 'quality.for_you'];
const FOR_SOMEBODY = ['work.needs_answer', 'work.needs_approval', 'projects.to_decide', 'schedules.proposed'];

/** What else is so, by whom or what it is of, once the way of the work and the employees have said theirs. A number that is nought is left out, but for the first. */
export const NOW = {
    employees: ['busy', 'free'],
    work: ['critical', 'high'],
    projects: ['open', 'to_decide', 'finished_today'],
    schedules: ['today', 'proposed', 'paused'],
    quality: ['waiting', 'given_today', 'sent_back_today'],
};

const countOf = (counts, key) => key.split('.').reduce((at, name) => at?.[name], counts);

/** `[{ key, count, tone }]` of those that are counted and are not nought. What nobody counts is no nought: `not_counted` says it. */
const those = (counts, some) => some.map(([key, tone]) => ({ key, tone, count: countOf(counts, key) })).filter(({ count }) => count > 0);

export const wrongIn = (counts) => those(counts, WRONG);
/** The clock of the server does not look: nothing begins, and nothing is found stuck or missed. A sentence, or null while it does. */
export const clockStands = (clock, t, locale) => (clock.late ? t(`workforce.ops.health.look.${clock.last ? 'late' : 'never'}`, { when: formatDateTime(clock.last, locale) }) : null);
export const waitsForYou = (counts) => those(counts, FOR_YOU.map((key) => [key, 'plain']));
export const waitsForSomebody = (counts) => those(counts, FOR_SOMEBODY.map((key) => [key, 'plain']));
export const elseNow = (counts) => Object.entries(NOW).filter(([group]) => counts[group]).map(([group, keys]) => ({
    group, counts: keys.map((key, at) => ({ key: `${group}.${key}`, count: counts[group][key], isFirst: at === 0 })).filter(({ count, isFirst }) => count !== undefined && (count > 0 || isFirst)),
}));

/** What stands small beside an office among others. Its work stands along its way. Here a nought is told: beside other offices one that is left out reads as not known. */
const BESIDE = ['employees.at_work', 'employees.busy'];
export const besideIn = (counts) => BESIDE.map((key) => ({ key, count: countOf(counts, key) }));

/* ── A schedule as a sentence ─────────────────────────────────────────────────────────── */

/** `Asia/Kuwait` as people call its time: Kuwait Time, توقيت الكويت. */
export function clockOf(zone, locale) {
    try {
        return daysIn(locale, { timeZone: zone, timeZoneName: 'shortGeneric' }).formatToParts(new Date()).find(({ type }) => type === 'timeZoneName').value;
    } catch {
        return zone;
    }
}

/** On which days: every Sunday, on day 5 of each month. */
export const daysOf = ({ every, on_day: on }, t) => (every === 'week' ? t(`workforce.ops.every.on.${on}`) : t(`workforce.ops.every.${every}`, { day: on }));

/** Every Sunday at 08:00, Kuwait Time, Layla prepares “The week” for Finance. */
export function rhythmOf(schedule, t, locale) {
    const say = (key, words) => t(`workforce.ops.sentence.${key}`, words);
    const { who } = schedule;
    const words = { days: daysOf(schedule, t), at: schedule.at, clock: clockOf(schedule.zone, locale), work: asWritten(saidIn(schedule.work ?? schedule.names, locale)), who: asWritten(inLocale(who, 'name', locale)), department: asWritten(inLocale(who, 'department', locale)) };
    if (schedule.does === 'day_end') return say('day_end', { ...words, who: asWritten(inLocale(schedule.for, 'name', locale) ?? say('whoever')) });

    if (schedule.does === 'project' && who) return say('project', words);

    return say(who === null ? 'nobody' : words.department ? 'work' : 'workOfNone', words);
}

/** How it stands: a pause lies over what is on, and is said in its place. */
export const standsAs = (schedule) => (schedule.paused ? 'paused' : schedule.state);

/** What stopped or holds it, in a sentence of the server or in the words of whoever paused it. */
export const whyOf = (schedule, locale) => (schedule.paused ? asWritten(schedule.paused.why) || null : saidIn(schedule.state_why ?? schedule.waits, locale));

/* ── The form ─────────────────────────────────────────────────────────────────────────── */

const EVERY = ['day', 'workday', 'week', 'month', 'quarter'];
const TWO = /^\d{1,2}:\d{2}$/;
/** `8:00` is meant as `08:00`, and so it is sent. */
export const hourOf = (typed) => (TWO.test(String(typed ?? '').trim()) ? String(typed).trim().padStart(5, '0') : String(typed ?? '').trim());

/**
 * @param {object} of what the office offers: `{ staff: [{ value, label, plans }], kindsOf: (deployment) => [{ value, label }] }`
 * @param {object|null} [schedule] the one that is changed
 */
export function scheduleFields(of, t, locale, schedule = null) {
    const say = (key) => t(`workforce.ops.form.${key}`);
    const isWork = (values) => (schedule ? schedule.does : values.does) !== 'day_end';
    const isOurs = schedule === null || !schedule.of_the_terms;
    /** The Chief of Staff takes a request that several work on. Everybody else does one piece of work. */
    const plans = (values) => isWork(values) && of.staff.some((one) => one.plans && one.value === String(values.deployment ?? ''));
    const isProject = (values) => (schedule ? schedule.does === 'project' : plans(values) && values.comes_to === 'project');
    const isOne = (values) => isWork(values) && !isProject(values);
    const isIts = (test) => (values) => test(schedule && !isOurs ? schedule : values);
    const days = Array.from({ length: 7 }, (_, at) => ({ value: String(at + 1), label: t(`workforce.ops.every.names.${at + 1}`) }));

    return [
        ...(schedule ? [] : [
            { key: 'does', type: 'choice', label: say('does'), options: ['work', 'day_end'].map((value) => ({ value, label: say(`doing.${value}`) })), required: true, wide: true, start: 'work' },
            { key: 'deployment', type: 'choice', label: say('who'), options: of.staff, required: true, wide: true, when: isWork },
            { key: 'comes_to', type: 'choice', label: say('comesTo'), hint: say('comesToHint'), options: ['work', 'project'].map((value) => ({ value, label: say(`comesToA.${value}`) })), required: true, wide: true, when: plans, start: 'work' },
        ]),
        ...(isOurs ? [
            { key: 'method', type: 'choice', label: say('what'), hint: say('whatHint'), options: (values) => of.kindsOf(schedule ? schedule.who?.id : values.deployment), wide: true, when: isOne },
            { key: 'question', type: 'long', label: say('question'), hint: say('questionHint'), wide: true, when: isOne },
            { key: 'request', type: 'long', label: say('request'), hint: say('requestHint'), required: true, wide: true, when: isProject },
            { key: 'every', type: 'choice', label: say('every'), options: (values) => (isWork(values) ? EVERY : EVERY.slice(0, 2)).map((value) => ({ value, label: say(`rhythm.${value}`) })), required: true },
        ] : []),
        { key: 'at', type: 'text', label: say('at'), hint: say('atHint'), placeholder: '08:00', required: true },
        { key: 'on_week', type: 'choice', label: say('onWeek'), options: days, required: true, when: isIts(({ every }) => every === 'week') },
        { key: 'on_month', type: 'number', label: say('onMonth'), hint: say('onMonthHint'), required: true, when: isIts(({ every }) => ['month', 'quarter'].includes(every)) },
        ...(isOurs ? [
            { key: 'name', type: 'text', label: say('name'), hint: say('nameHint'), wide: true, when: isWork, rest: true },
            { key: 'priority', type: 'choice', label: say('priority'), options: ['low', 'normal', 'high', 'urgent'].map((value) => ({ value, label: t(`workforce.work.priority.${value}`) })), when: isWork, start: 'normal', rest: true },
        ] : []),
        { key: 'from_on', type: 'date', label: say('from'), rest: true },
    ];
}

/**
 * What will come of the boxes as they are filled in, as the sentence the schedule will be; null until they say who, what, how often and at what hour.
 * @param {object} of `{ zone, staff, kindsOf }`, and in `schedule` the one that is changed
 */
export function willBe(values, of, t, locale) {
    const { schedule = null } = of;
    const all = { ...(schedule ?? {}), ...values, at: hourOf(values.at ?? schedule?.at) };
    const on = all.every === 'week' ? values.on_week || schedule?.on_day : ['month', 'quarter'].includes(all.every) ? values.on_month || schedule?.on_day : null;
    if (!all.every || !TWO.test(all.at) || (['week', 'month', 'quarter'].includes(all.every) && !on)) return null;
    if (all.does === 'day_end') return rhythmOf({ ...all, on_day: on, zone: of.zone, for: schedule?.for ?? null }, t, locale);
    const who = schedule?.who ?? of.staff.filter(({ value }) => value === String(values.deployment ?? '')).map(({ label }) => ({ name: label, name_ar: label }))[0];
    const work = [values.name, values.comes_to === 'project' || schedule?.does === 'project' ? values.request : null, of.kindsOf(schedule ? schedule.who?.id : values.deployment).find(({ value }) => value === values.method)?.label, values.question, saidIn(schedule?.names ?? null, locale)].find((one) => String(one ?? '').trim());

    return who && work ? rhythmOf({ ...all, on_day: on, zone: of.zone, does: values.comes_to === 'project' ? 'project' : all.does, who, names: { en: work, ar: work }, work: null }, t, locale) : null;
}

/** A schedule, or a part of the day that would fit, as the boxes hold it. */
export function inBoxes(schedule) {
    const isWeek = schedule.every === 'week';

    return {
        does: schedule.does, deployment: schedule.deployment ? String(schedule.deployment) : '', method: schedule.method?.key ?? schedule.method ?? '', question: schedule.does === 'project' ? '' : schedule.question ?? '', request: schedule.does === 'project' ? schedule.question ?? '' : '', every: schedule.every, at: schedule.at,
        on_week: isWeek ? String(schedule.on_day ?? '') : '', on_month: isWeek ? '' : String(schedule.on_day ?? ''), name: '', priority: schedule.priority ?? 'normal', from_on: schedule.from_on ?? '',
    };
}

/**
 * What `POST schedules` and `PATCH schedules/{id}` take, out of the boxes. Of one that is changed only what is
 * another goes along: whoever says what is done has it done for themselves from then on, and moving its hour says no such thing.
 */
export function scheduleSays(filled, schedule = null) {
    const { on_week: week, on_month: month, at, deployment, comes_to: comesTo, request, ...body } = schedule === null ? filled : whatChanged(filled, inBoxes(schedule));
    const every = body.every ?? schedule?.every;
    const day = every === 'week' ? week : ['month', 'quarter'].includes(every) ? month : null;

    return {
        ...body, ...(comesTo === 'project' ? { does: 'project' } : {}), ...(request ? { question: request } : {}), ...(at ? { at: hourOf(at) } : {}), ...(deployment ? { deployment: Number(deployment) } : {}), ...(day ? { on_day: Number(day) } : {}),
        // What it did by a skill alone it does by the kind of work from now on: one of the two.
        ...(schedule?.skill && body.method ? { skill: null } : {}),
        ...(schedule ? { seen: schedule.seen } : {}),
    };
}

/** The times ahead, day by day on the clock of the office, those without any as well: that there is none is an answer. */
export function byDay(times, days, today) {
    const [year, month, day] = today.split('-').map(Number);

    return Array.from({ length: days }, (_, at) => new Date(Date.UTC(year, month - 1, day + at)).toISOString().slice(0, 10))
        .map((on) => ({ day: on, times: times.filter((one) => one.day.slice(0, 10) === on) }));
}

/** The day it is where the office is. */
export const todayIn = (zone, now = new Date()) => daysIn('en-CA', { timeZone: zone, year: 'numeric', month: '2-digit', day: '2-digit' }).format(now);
/** A day before or after another. */
export const dayFrom = (day, by) => new Date(Date.parse(`${day}T00:00:00Z`) + by * 86400000).toISOString().slice(0, 10);
