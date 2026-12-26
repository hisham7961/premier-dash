/* Days and the steps of a course they fall into. Days are compared as they are written, `YYYY-MM-DD`: no clock and no zone has a part in it. */

/** How many days a step may be long at the most. */
const LONG = { day: 1, week: 7, month: 31, quarter: 92, year: 366 };

const asDays = (day) => Math.round(Date.parse(`${day.slice(0, 10)}T00:00:00Z`) / 86400000);

/** The place of the step a day falls into, or null where it is before the first or after the last. */
export function stepOf(day, steps, every) {
    const at = steps.findLastIndex((step) => step.slice(0, 10) <= day.slice(0, 10));
    if (at < 0) return null;

    return at < steps.length - 1 || asDays(day) - asDays(steps[at]) < (LONG[every] ?? 1) ? at : null;
}
