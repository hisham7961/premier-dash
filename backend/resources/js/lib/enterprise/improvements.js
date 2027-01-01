/* What of an improvement brings it on, and how what came of it is coloured. A colour never stands without its word. */
import { amidLine } from '../bilingual.js';

export const OUTCOME_TONES = { won: 'positive', nothing: 'neutral', lost: 'danger' };

/** In the order of the road. The first of them that a reader may do now is the one to offer first. */
const ROAD = ['read_lesson', 'write_lesson', 'verify', 'carry_out', 'ask', 'recommend', 'find'];

/** @param {{stage: string, found: string|null, values: object[], may: string[]}|null} one */
export function nextOf(one) {
    if (one === null) return null;
    const isMeasured = one.values.some(({ kind, version }) => kind === 'measured' && version);
    if (one.stage === 'carried_out' && !isMeasured && one.may.includes('measure')) return 'measure';

    return ROAD.find((act) => one.may.includes(act) && !(act === 'recommend' && !one.found)) ?? null;
}

/** What a stage waits for, whoever takes it. */
const AFTER = { discovered: 'find', investigated: 'recommend', measured: 'recommend', simulated: 'recommend', recommended: 'ask', approved: 'carry_out', assigned: 'carry_out', verified: 'write_lesson' };
export function awaits(one) {
    if (one.lesson?.state === 'proposed') return 'read_lesson';
    if (one.stage === 'carried_out') return one.values.some(({ kind, version }) => kind === 'measured' && version) ? 'verify' : 'measure';

    return AFTER[one.stage] ?? 'find';
}

/** The other way to the same end, beside the step that is next: the board and not the approvals, somebody else and not oneself. */
const BESIDE = { find: ['look_into'], recommend: ['look_into'], ask: ['to_board'], carry_out: ['assign'], verify: ['measure'] };
export const besideNext = (one) => (BESIDE[nextOf(one) ?? awaits(one)] ?? []).filter((act) => one.may.includes(act) && act !== nextOf(one));

/*
 * The road as it was gone: every stage it has to pass, and those it may pass by only where it stands or stood in one. The day and the
 * person of each are of the last time it was reached.
 */
const PASSED = { opened: 'discovered', investigated: 'investigated', recommended: 'recommended', approved: 'approved', assigned: 'assigned', carried_out: 'carried_out', verified: 'verified', learned: 'learned', dropped: 'dropped' };
const STAGES = ['discovered', 'investigated', 'measured', 'simulated', 'recommended', 'approved', 'assigned', 'carried_out', 'verified', 'learned'];
const SOMETIMES = ['measured', 'simulated', 'assigned'];
export function roadOf(one) {
    const told = new Map([...one.steps].reverse().filter(({ what }) => PASSED[what]).map((step) => [PASSED[step.what], step]));
    const isOver = one.stage === 'dropped';
    const at = STAGES.indexOf(one.stage);
    const some = STAGES.filter((stage, n) => (isOver ? told.has(stage) : !SOMETIMES.includes(stage) || told.has(stage) || n === at));

    return [...some, ...(isOver ? ['dropped'] : [])].map((stage) => {
        const n = STAGES.indexOf(stage);
        const state = isOver || n < at || (n === at && one.ended_at) ? 'done' : n === at ? 'now' : 'ahead';
        const step = state === 'ahead' ? null : told.get(stage);

        return { stage, state, day: step ? (stage === 'carried_out' && one.done_on) || step.at : null, by: step?.by ?? null };
    });
}

/** The day until which nothing is late, where that is the very reason why money is not there yet. */
export const notLateBefore = (leak) => (leak.state === 'explained' && ['grace', 'timing', 'trial'].includes(leak.reason) ? leak.due_on : null);

/** What it brings and for what cause, on one line. Money that is missing because money is missing is said once. */
export const broughtBy = ({ kind, cause }, word) => [kind ? word(`kinds.${kind}`) : null, cause && !(kind === 'leak' && cause === 'money_missing') ? amidLine(word(`causes.${cause}`)) : null].filter(Boolean);

/** Whether it came to its end by itself, so that what came of it is what the page says now. */
export const isOver = (one) => Boolean(one.ended_at || (one.outcome && !nextOf(one) && !one.asked));
/** Whether what came of it is said there: not where it was let go, went into another, or still waits for a step. */
export const isOutcomeTold = (one) => !one.joined_to && one.stage !== 'dropped' && isOver(one);
