/*
 * The way of the work of an office: at which station how much of it stands, and which employees stand there now. The counts are the
 * server's; nothing is added up, a station nobody counted is left out, and an employee whose state belongs to no station has no work in hand.
 */
const STATIONS = [
    ['work.queued', 'graphite', ['queued']], ['work.waiting', 'graphite', []], ['work.running', 'teal', ['working', 'stopping']], ['work.needs_answer', 'amber', ['waiting_answer']],
    ['work.needs_approval', 'amber', ['waiting_approval']], ['work.in_review', 'sky', ['reviewing']], ['work.stuck', 'coral', ['failed', 'blocked']], ['work.done_today', 'teal', ['done']],
];
const IDLE = ['meeting', 'available', 'paused', 'off', 'unknown'];
/** Discs beside each other in a station. */
const ROW = 4;
const EACH = [1, 2, 5, 10, 20, 50, 100, 200, 500, 1000];

/**
 * `{ stations: [{ key, count, hue, discs, who }], each, high, idle: [{ state, who }] }`: `discs` how many to draw, `each` how many pieces of work one is, the same
 * at all of them, and `high` how many rows of `ROW` the fullest needs.
 */
export function stationsOf(counts, figures = [], { each: most = 30 } = {}) {
    const staff = figures.filter(({ being }) => being === 'ai');
    const counted = STATIONS.map(([key, hue, states]) => ({ key, hue, count: counts.work[key.split('.')[1]], who: staff.filter(({ state }) => states.includes(state)) })).filter(({ count }) => count !== undefined);
    const top = Math.max(...counted.map(({ count }) => count));
    const each = EACH.find((n) => top / n <= most) ?? EACH.at(-1);
    const stations = counted.map((one) => ({ ...one, discs: one.count > 0 ? Math.max(1, Math.round(one.count / each)) : 0 }));
    const placed = new Set(stations.flatMap(({ who }) => who));
    const rest = staff.filter((one) => !placed.has(one));
    const stateOf = ({ state }) => (IDLE.includes(state) ? state : 'unknown');

    return { stations, each, high: Math.max(3, Math.ceil(Math.max(...stations.map(({ discs }) => discs)) / ROW)), idle: IDLE.map((state) => ({ state, who: rest.filter((one) => stateOf(one) === state) })).filter(({ who }) => who.length > 0) };
}

/** Whose a row of a list is: the employee or colleague who has it, or for an employee its department. */
export const keyOf = (row, kind) => (kind === 'employees' ? `of ${row.department?.id ?? 'none'}` : `with ${row.who?.id ?? 'nobody'}`);

/**
 * With whom the rows lie, whoever has most first: `[{ key, who, count }]`, or for employees `[{ key, names, faces, count }]` by department. Nothing where the rows
 * name nobody, or where they all lie with one.
 */
export function heldBy(rows, kind, faceOf = (row) => row) {
    if (!['work', 'schedules', 'employees'].includes(kind)) return [];

    const all = [...Map.groupBy(rows, (row) => keyOf(row, kind))].map(([key, its]) => (kind === 'employees'
        ? { key, names: its[0].department, faces: its.map(faceOf), count: its.length }
        : { key, who: its[0].who, count: its.length }));

    return all.length < 2 ? [] : all.sort((one, other) => other.count - one.count);
}
