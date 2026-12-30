/*
 * The dates of the compliance calendar, laid out by month and by day.
 *
 * A date here is a day on a calendar and never an instant, so everything is reckoned in UTC and
 * nothing moves with the clock of the reader's machine.
 */
import { daysIn } from './intl.js';

const at = (on) => new Date(`${on}T00:00:00Z`);
const iso = (date) => date.toISOString().slice(0, 10);

/** The spans a reader picks from, in days ahead of today. The first is what the server answers unasked. */
export const SPANS = ['90', '30', '365'];

/** The day so many days after another. */
export function daysFrom(on, days) {
    const date = at(on);
    date.setUTCDate(date.getUTCDate() + days);

    return iso(date);
}

/**
 * What falls on each day, under its month, a day once however much falls on it.
 *
 * @returns {Array<{month: string, days: Array<{on: string, holidays: object[], entries: object[]}>}>}
 */
export function byMonth(entries, holidays = []) {
    const days = new Map();
    const day = (on) => days.get(on) ?? days.set(on, { on, holidays: [], entries: [] }).get(on);

    holidays.forEach((holiday) => day(holiday.on).holidays.push(holiday));
    entries.forEach((entry) => day(entry.on).entries.push(entry));

    const months = new Map();
    for (const one of [...days.values()].sort((a, b) => a.on.localeCompare(b.on))) {
        const month = one.on.slice(0, 7);
        months.set(month, [...(months.get(month) ?? []), one]);
    }

    return [...months].map(([month, held]) => ({ month, days: held }));
}

/**
 * The days of a month under whose they are, so that a company is named once and not on every line: `[{ key, entity, days }]`, in the
 * order their first days come. Days off are no company's, and stand first under no name.
 */
export function byCompany(days) {
    const whose = new Map();
    days.filter(({ holidays }) => holidays.length > 0).forEach(({ on, holidays }) => whose.set('none', [...(whose.get('none') ?? []), { on, holidays, entries: [] }]));
    const companies = new Map();
    days.forEach(({ on, entries }) => entries.forEach((entry) => {
        const key = entry.entity?.id ?? 'none';
        const held = whose.get(key) ?? whose.set(key, []).get(key);
        const day = held.find((one) => one.on === on) ?? held[held.push({ on, holidays: [], entries: [] }) - 1];
        day.entries.push(entry);
        companies.set(key, entry.entity ?? null);
    }));

    return [...whose].map(([key, held]) => ({ key, entity: companies.get(key) ?? null, days: held }));
}

/** A month as rows of seven days from Sunday, with null where the row reaches into another month. */
export function weeksOf(month) {
    const first = at(`${month}-01`);
    const last = new Date(Date.UTC(first.getUTCFullYear(), first.getUTCMonth() + 1, 0)).getUTCDate();
    const cells = [...Array(first.getUTCDay()).fill(null), ...Array.from({ length: last }, (_, index) => `${month}-${String(index + 1).padStart(2, '0')}`)];
    while (cells.length % 7 > 0) cells.push(null);

    return Array.from({ length: cells.length / 7 }, (_, row) => cells.slice(row * 7, row * 7 + 7));
}

/** The name of a weekday, 1 for Monday to 7 for Sunday, as the server numbers them. */
export function weekdayName(day, locale, width = 'long') {
    return daysIn(locale, { weekday: width, timeZone: 'UTC' }).format(new Date(Date.UTC(2024, 0, day)));
}

/** The weekday a date falls on, by name. */
export const weekdayOf = (on, locale) => weekdayName(((at(on).getUTCDay() + 6) % 7) + 1, locale);

/** What makes one date uncertain: what it rests on, and a day off that may still move it. */
const doubts = ({ because, day_off: dayOff }) => [
    because,
    dayOff?.code === 'may_move' && because?.code !== 'it_may_move_off_a_day_off' && dayOff,
].filter(Boolean);

/**
 * Each reason a date is not certain, once, with how many dates it stands for.
 *
 * @returns {Array<{code: string, words: object, count: number}>}
 */
export function whyNotCertain(entries) {
    const reasons = new Map();
    entries.filter((entry) => entry.standing.code === 'uncertain').flatMap(doubts).forEach((why) => {
        const held = reasons.get(why.code) ?? { code: why.code, words: why, count: 0 };
        reasons.set(why.code, { ...held, count: held.count + 1 });
    });

    return [...reasons.values()].sort((a, b) => b.count - a.count);
}

/** The dates that fall on a day off under a rule that does not say what follows from it. */
export const leftThere = (entries) => entries.filter((entry) => entry.day_off?.needs_a_look).length;

/** What is on record about the days nobody works, a line for each place. */
export function byPlace(workingDays) {
    const places = new Map();
    workingDays.forEach(({ jurisdiction, year, weekend, is_complete: whole, not_whole: lacking }) => {
        const held = places.get(jurisdiction.id) ?? { ...jurisdiction, weekend, years: [] };
        held.years.push({ year, whole, lacking: (lacking ?? []).filter(({ id }) => id !== jurisdiction.id) });
        places.set(jurisdiction.id, held);
    });

    return [...places.values()];
}
