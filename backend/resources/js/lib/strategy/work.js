/*
 * The work of the plans in force, read across all of them: which piece of it wants a hand first, what waits for what, and the months it lies on.
 */
const DAY = 86_400_000;
const at = (day) => Date.parse(`${day}T00:00:00Z`);

const isOver = ({ step }) => ['done', 'dropped'].includes(step.state.value);
const isHeld = ({ step }) => step.state.value === 'held_up';
const hasLateStone = ({ milestones }) => milestones.some(({ is_late: late }) => late);

/** What a piece of work is narrowed by: the choices of the page, in their order. */
export const WHICH = {
    all: () => true,
    late: (one) => one.is_late || hasLateStone(one),
    held: (one) => isHeld(one) || one.conflicts.length > 0,
    open: (one) => !isOver(one),
};

/** What it looks like on its months. Late comes before what somebody said of it last. */
export const lookOf = (one) => (one.is_late ? 'late' : one.step.state.value);

const NEEDS = [(one) => one.is_late, (one) => one.conflicts.length > 0, isHeld, hasLateStone, (one) => !isOver(one), () => true];
const needOf = (one) => NEEDS.findIndex((holds) => holds(one));

/** The one that wants a hand first: what is late, then what contradicts itself or is held up, then what is due next. */
export const firstWork = (lines) => [...lines].sort((one, other) => needOf(one) - needOf(other) || (one.due_on ?? '9999').localeCompare(other.due_on ?? '9999'))[0] ?? null;

/** Who waits for whom among the lines shown: from one row down to another. */
export function threadsOf(lines) {
    const rows = new Map(lines.map((one, index) => [one.key, index]));

    return lines.flatMap((one, to) => (one.waits_for ?? []).filter((key) => rows.has(key)).map((key) => ({ key: `${key}>${one.key}`, from: rows.get(key), to, before: lines[rows.get(key)], after: one })));
}

/** The months all of it lies on, with today among them, and where a day stands on them out of a hundred. Null where no day is known. */
export function monthsOf(lines, today) {
    const days = lines.flatMap((one) => [one.starts_on, one.due_on, ...one.milestones.map(({ on }) => on)]).filter(Boolean).map(at);
    if (days.length === 0) return null;
    const [first, last] = [new Date(Math.min(at(today), ...days)), new Date(Math.max(at(today), ...days))];
    const [from, to] = [Date.UTC(first.getUTCFullYear(), first.getUTCMonth(), 1), Date.UTC(last.getUTCFullYear(), last.getUTCMonth() + 1, 1)];
    const place = (time) => ((time - from) / (to - from)) * 100;
    const months = [];
    for (let index = 0, time = from; time < to; index += 1, time = Date.UTC(first.getUTCFullYear(), first.getUTCMonth() + index, 1)) months.push({ day: new Date(time).toISOString().slice(0, 10), from: place(time) });

    return { months, starts: (day) => place(at(day)), ends: (day) => place(at(day) + DAY) };
}
