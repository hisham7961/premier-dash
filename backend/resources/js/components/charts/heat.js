/*
 * Five steps of one ground, for figures that are read as a pattern. Cut at the quantiles of what is there, so that one
 * great day does not press all the others into the palest step; or, where the steps are to be compared as amounts, cut
 * evenly up to the largest.
 */
import { known } from './scale.js';

export const STEPS = 5;

/** @returns {(value: unknown) => {look: 'unknown'|'none'|'over'|'under', step: number}} */
export function stepsOf(values, { evenly = false } = {}) {
    const there = values.map(known).filter((value) => value !== null && value !== 0).map(Math.abs).sort((a, b) => a - b);
    const cuts = [0.2, 0.4, 0.6, 0.8].map((part) => (evenly ? part * (there.at(-1) ?? 0) : there[Math.min(there.length - 1, Math.floor(part * there.length))]));

    return (value) => {
        const amount = known(value);
        if (amount === null) return { look: 'unknown', step: 0 };
        if (amount === 0) return { look: 'none', step: 0 };

        return { look: amount > 0 ? 'over' : 'under', step: cuts.filter((cut) => Math.abs(amount) > cut).length + 1 };
    };
}

/** The days of a stretch in columns of seven, the first one filled up to its weekday. Sunday comes first. */
export function weeksOf(days) {
    if (days.length === 0) return [];
    const out = [];
    let column = new Array(new Date(`${days[0].date}T00:00:00Z`).getUTCDay()).fill(null);
    days.forEach((_, index) => { column.push(index); if (column.length === 7) { out.push(column); column = []; } });
    if (column.length > 0) out.push([...column, ...new Array(7 - column.length).fill(null)]);

    return out;
}

/** Every day from the first to the last, those nobody has a figure for as well: a day left out is not a day of nought. */
export function filled(days) {
    if (days.length < 2) return days;
    const by = new Map(days.map((day) => [day.date, day]));
    const [first, last] = [days[0].date, days.at(-1).date].map((date) => Date.parse(`${date}T00:00:00Z`));
    if (!(last > first) || (last - first) / 86400000 > 1500) return days;

    return Array.from({ length: Math.round((last - first) / 86400000) + 1 }, (_, index) => { const date = new Date(first + index * 86400000).toISOString().slice(0, 10); return by.get(date) ?? { date, value: null }; });
}
