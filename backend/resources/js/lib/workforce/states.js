/*
 * How every state of the center is told: a tone and a mark. Its word is `workforce.parts.states.<of>.<state>`.
 * The server says which state it is; nothing here works one out. One it says and this client does not
 * know is told as not known, and never as the nearest.
 */
const [good, waits, bad, busy, quiet] = ['positive', 'warning', 'danger', 'info', 'neutral'];

export const STATES = {
    /** What somebody in the office is doing: `state` of a figure. */
    figure: {
        working: [busy, 'running'], meeting: [busy, 'meeting'], reviewing: [busy, 'audit'],
        waiting_answer: [waits, 'definitions'], waiting_approval: [waits, 'decisions'], queued: [quiet, 'pending'],
        available: [quiet, 'free'], paused: [waits, 'pause'], stopping: [waits, 'stop'], blocked: [bad, 'blocked'],
        failed: [bad, 'alert'], done: [good, 'check'], off: [quiet, 'power'], unknown: [quiet, 'unknown'],
    },
    /** Where work stands: the stage of an order. */
    order: {
        requested: [quiet, 'pending'], draft: [quiet, 'free'], planned: [quiet, 'pending'], queued: [quiet, 'pending'],
        waiting: [quiet, 'pending'], retry_scheduled: [waits, 'pending'], reopened: [waits, 'pending'],
        needs_answer: [waits, 'definitions'], needs_approval: [waits, 'decisions'], blocked: [bad, 'blocked'], paused: [waits, 'pause'],
        failed: [bad, 'alert'], running: [busy, 'running'], in_review: [busy, 'audit'], stopping: [waits, 'stop'],
        completed: [good, 'check'], closed: [good, 'check'], cancelled: [quiet, 'close'], unknown: [quiet, 'unknown'],
    },
    /** A piece of work another center has: the state of its task. */
    task: { open: [quiet, 'pending'], in_progress: [busy, 'running'], blocked: [bad, 'blocked'], done: [good, 'check'], cancelled: [quiet, 'close'], unknown: [quiet, 'unknown'] },
    /** Where a project of the Chief of Staff stands, and one version of its plan. */
    project: {
        planning: [waits, 'definitions'], proposed: [waits, 'decisions'], running: [busy, 'running'], stuck: [bad, 'blocked'], to_decide: [waits, 'decisions'],
        completed: [good, 'check'], refused: [bad, 'close'], cancelled: [quiet, 'close'], unknown: [quiet, 'unknown'],
    },
    plan: { asks: [waits, 'definitions'], proposed: [waits, 'decisions'], accepted: [good, 'check'], replaced: [quiet, 'sync'], refused: [bad, 'close'], unknown: [quiet, 'unknown'] },
    /** A step of a plan that is no piece of work: not begun yet, or gone without. */
    part: { not_begun: [quiet, 'pending'], left_out: [quiet, 'close'], unknown: [quiet, 'unknown'] },
    /** How a result stands. Only `passed` counts as one. */
    result: {
        passed: [good, 'check'], in_review: [busy, 'audit'], made: [quiet, 'pending'], sent_back: [waits, 'alert'], refused: [bad, 'close'], kept_back: [waits, 'stop'], unknown: [quiet, 'unknown'],
    },
    /** One attempt at the work: its state while it lasts, and how it ended. */
    run: {
        queued: [quiet, 'pending'], running: [busy, 'running'], stopping: [waits, 'stop'], left: [waits, 'alert'], completed: [good, 'check'], in_review: [busy, 'audit'], needs_answer: [waits, 'definitions'],
        needs_approval: [waits, 'decisions'], retry: [waits, 'pending'], blocked: [bad, 'blocked'], failed: [bad, 'alert'], cancelled: [quiet, 'close'], stopped: [waits, 'pause'], unknown: [quiet, 'unknown'],
    },
    /** One step of an attempt. */
    step: {
        waiting: [quiet, 'free'], running: [busy, 'running'], done: [good, 'check'], kept: [good, 'check'], skipped: [quiet, 'close'], asks: [waits, 'definitions'], needs_approval: [waits, 'pending'], refused: [waits, 'blocked'], failed: [bad, 'alert'],
        stopped: [waits, 'pause'], unclear: [waits, 'alert'], unknown: [quiet, 'unknown'],
    },
    /** How far an employee may work here: the state of a deployment. */
    deployment: {
        draft: [quiet, 'free'], testing: [busy, 'running'], in_review: [busy, 'audit'], approved: [good, 'decisions'],
        active: [good, 'check'], limited: [waits, 'sliders'], suspended: [bad, 'pause'], retired: [quiet, 'power'], unknown: [quiet, 'unknown'],
    },
    /** How far a version of an employee has come. */
    version: {
        draft: [quiet, 'free'], testing: [busy, 'running'], in_review: [busy, 'audit'], approved: [good, 'check'], refused: [bad, 'close'], replaced: [quiet, 'power'], unknown: [quiet, 'unknown'],
    },
    office: { on: [good, 'check'], off: [quiet, 'power'], paused: [waits, 'pause'], stopped: [bad, 'stop'], none: [quiet, 'free'], unknown: [quiet, 'unknown'] },
    approval: {
        pending: [waits, 'pending'], approved: [good, 'check'], rejected: [bad, 'close'], withdrawn: [quiet, 'close'],
        superseded: [quiet, 'sync'], expired: [quiet, 'pending'], consumed: [good, 'check'], unknown: [quiet, 'unknown'],
    },
    /** What was put to rest: asked for, come to rest, or let go on. `stopping` is no stop yet and is never told as one. */
    hold: { stopping: [waits, 'running'], rests: [bad, 'pause'], lifted: [good, 'check'], unknown: [quiet, 'unknown'] },
    /** Permissions lent for a time. */
    grant: {
        asked: [waits, 'pending'], in_force: [good, 'check'], refused: [bad, 'close'], withdrawn: [quiet, 'close'], taken_back: [quiet, 'close'], ran_out: [quiet, 'pending'],
        unknown: [quiet, 'unknown'],
    },
    /** Whether something remembered is told: the state of an item of the memory or of what is common. */
    knowledge: {
        proposed: [waits, 'pending'], approved: [good, 'check'], coming: [quiet, 'pending'], refused: [bad, 'close'], expired: [quiet, 'power'], replaced: [quiet, 'sync'],
        withdrawn: [quiet, 'close'], unknown: [quiet, 'unknown'],
    },
    /** Whether a skill can be used: `standingOf` of `lib/workforce/skills.js`. */
    skill: {
        ready: [good, 'check'], on: [good, 'check'], missing: [waits, 'alert'], refused: [quiet, 'blocked'], elsewhere: [quiet, 'free'],
        waiting: [waits, 'pending'], failed: [bad, 'alert'], off: [quiet, 'power'], unknown: [quiet, 'unknown'],
    },
    /** How one use of a skill ended. */
    use: { done: [good, 'check'], nothing_found: [quiet, 'free'], needs_input: [waits, 'definitions'], refused: [waits, 'blocked'], failed: [bad, 'alert'], unknown: [quiet, 'unknown'] },
    /** What comes again: its state, and `paused` where a pause lies over it. */
    schedule: { proposed: [waits, 'definitions'], on: [good, 'check'], paused: [waits, 'pause'], stopped: [bad, 'stop'], ended: [quiet, 'power'], unknown: [quiet, 'unknown'] },
    /** What came of one of its times. */
    turn: { given: [good, 'check'], made_up: [waits, 'check'], still_open: [waits, 'running'], missed: [bad, 'alert'], refused: [bad, 'blocked'], told: [good, 'check'], unknown: [quiet, 'unknown'] },
    /** What came of something that was heard of. */
    heard: { waiting: [quiet, 'pending'], given: [good, 'check'], joined: [good, 'sync'], nothing: [quiet, 'close'], unknown: [quiet, 'unknown'] },
    /** A look at a result: asked for, or given. */
    look: { waiting: [waits, 'audit'], given: [good, 'check'], unknown: [quiet, 'unknown'] },
    /** A meeting, from being asked for to its end. */
    meeting: { asked: [waits, 'decisions'], planned: [quiet, 'pending'], open: [busy, 'meeting'], ended: [good, 'check'], called_off: [quiet, 'close'], declined: [quiet, 'close'], unknown: [quiet, 'unknown'] },
    /** One point of the minutes: a question, an option, a decision or an action. */
    point: {
        noted: [quiet, 'free'], open: [waits, 'definitions'], answered: [good, 'check'], proposed: [waits, 'pending'], approved: [good, 'check'], refused: [bad, 'close'],
        given: [good, 'check'], withdrawn: [quiet, 'close'], unknown: [quiet, 'unknown'],
    },
    /** What somebody did in a meeting. Being invited is no attendance. */
    attendance: {
        invited: [quiet, 'free'], joined: [good, 'check'], left: [quiet, 'check'],
        gave: [good, 'check'], works_on_it: [busy, 'running'], waits_for_somebody: [waits, 'alert'], gave_nothing: [waits, 'alert'], could_not: [bad, 'blocked'], not_asked_yet: [quiet, 'pending'], unknown: [quiet, 'unknown'],
    },
    /** What a review said. */
    verdict: { passed: [good, 'check'], changes: [waits, 'alert'], rejected: [bad, 'close'], escalated: [waits, 'decisions'], none: [quiet, 'unknown'], unknown: [quiet, 'unknown'] },
};

/** @returns {{key: string, tone: string, icon: string}} */
export function toldAs(of, state) {
    const key = Object.hasOwn(STATES[of], state ?? '') ? state : 'unknown';
    const [tone, icon] = STATES[of][key];

    return { key, tone, icon };
}
