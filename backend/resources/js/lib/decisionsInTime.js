/*
 * Decisions laid out by the day they were taken: where each stands on the line, and how high where several fall together.
 * One whose day is not known stands on no line, and the register still has it.
 */
const DAY = 86_400_000;
const REACHES = { registered: 'done', refused: 'refused', awaiting_registration: 'awaited' };

/**
 * @param {Array<object>} acts as the server gives them
 * @param {number} near how much of the line, in per cent, two beads need between them
 * @returns {{ beads: Array<{ id: number, at: number, level: number, held: boolean, authority: string|null }>, years: Array<{ year: number, at: number }>, levels: number }}
 */
export function laidInTime(acts, near = 7) {
    const dated = acts.filter(({ decided_on: on }) => on).map((act) => ({ act, when: Date.parse(act.decided_on) })).sort((a, b) => a.when - b.when);
    if (dated.length === 0) return { beads: [], years: [], levels: 0 };

    const first = dated[0].when;
    const span = Math.max(dated.at(-1).when - first, 30 * DAY);
    const where = (when) => 4 + ((when - first) / span) * 92;
    const last = [];
    const beads = dated.map(({ act, when }) => {
        const at = where(when);
        const free = last.findIndex((x) => at - x >= near);
        const level = free === -1 ? last.length : free;
        last[level] = at;

        return { id: act.id, at, level, held: act.record_state === 'recorded', authority: act.record_state === 'recorded' ? REACHES[act.effect?.state] ?? null : null };
    });

    const from = new Date(first).getUTCFullYear() + 1;
    const all = Array.from({ length: Math.max(0, new Date(first + span).getUTCFullYear() - from + 1) }, (_, n) => from + n);
    const step = Math.ceil(all.length / 6);

    return { beads, years: all.filter((_, n) => n % step === 0).map((year) => ({ year, at: where(Date.UTC(year, 0, 1)) })), levels: last.length };
}
