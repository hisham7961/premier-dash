/* What a version of something written says, held against its own steps and against the version before it. */

const NUMBERED = /^\s*(?:[\d٠-٩]+\s*[.):-]|[-*•])\s*/u;
const bare = (line) => line.replace(NUMBERED, '').trim();
const linesOf = (text) => (text ?? '').split(/\r?\n/).map((line) => line.trim()).filter(Boolean);
export const mustBeDone = (step) => step.is_must !== false && step.is_must !== 'no';

/**
 * The words of a version that its steps do not say already: many a text is its steps once more, with a number before each, and its short form the
 * first of them.
 *
 * @returns {{ summary: ?string, text: ?string }}
 */
export function besideItsSteps({ summary, text, steps }) {
    const said = (steps ?? []).map((step) => (step.text ?? '').trim());
    const lines = linesOf(text).map(bare);
    const isTheSteps = said.length > 0 && lines.length === said.length && lines.every((line, at) => line === said[at]);

    return { summary: summary && ![...said, ...linesOf(text), ...lines].includes(summary.trim()) ? summary : null, text: text && !isTheSteps ? text : null };
}

/**
 * The steps as they are written, each with what it changes, and at the end those that are left out.
 *
 * @param {object[]} written
 * @param {?object[]} held the steps of the version in force, or null where none is
 * @param {string[]} parts what beside its words makes a step another one
 * @returns {{ key: string, at: ?number, step: object, how: ?('new'|'other'|'gone'), before: ?object }[]}
 */
export function stepsAgainst(written, held, parts) {
    const same = (one, other) => (one.text ?? '').trim() === (other.text ?? '').trim();
    const has = (step, part) => (part === 'is_must' ? mustBeDone(step) : step[part] || null);
    const rows = written.map((step, at) => {
        const before = held?.find((one) => same(one, step)) ?? null;
        const how = held === null ? null : before === null ? 'new' : parts.some((part) => String(has(before, part)) !== String(has(step, part))) ? 'other' : null;

        return { key: `at-${at}`, at, step, how, before: how === 'other' ? before : null };
    });

    return [...rows, ...(held ?? []).filter((one) => !written.some((step) => same(one, step))).map((step, at) => ({ key: `gone-${at}`, at: null, step, how: 'gone', before: null }))];
}

/** The lines of a text that are new against another one, and those that are gone from it. */
export function linesAgainst(text, before) {
    const [now, was] = [linesOf(text), linesOf(before)];
    const [isNow, isWas] = [new Set(now), new Set(was)];

    return { come: now.filter((line) => !isWas.has(line)), gone: was.filter((line) => !isNow.has(line)) };
}

/**
 * The steps of a version with how the cases went at each: how many of them went around it, or did it in another order. What no step of this version
 * is about comes back beside them.
 *
 * @param {object[]} steps
 * @param {?object} followed as `/procedures/{id}` answers it
 */
export function wayOf(steps, followed) {
    const isKnown = followed?.is_known === true;
    const told = isKnown ? followed.steps : [];
    const untold = new Set(isKnown ? followed.not_measured : []);
    const isOf = (one) => (step) => step.activity !== null && step.activity === one.activity;

    return {
        steps: steps.map((step, at) => {
            const its = told.filter((one) => isOf(one)(step));
            const around = its.find(({ how }) => how === 'skipped')?.count ?? 0;

            return { ...step, at, isMust: mustBeDone(step), told: its, isMeasured: isKnown && !untold.has(step.text), around: followed?.cases > 0 ? Math.min(1, around / followed.cases) : 0 };
        }),
        elsewhere: told.filter((one) => !steps.some(isOf(one))),
        unmeasured: [...untold].filter((text) => !steps.some((step) => step.text === text)),
    };
}

/**
 * A step a case went around, in the words of the version the case was worked by, and else of any other. The source knows it by a code alone,
 * which stays where no version names it.
 * @param {object[]} versions as `/procedures/{id}` answers them
 * @returns {(activity: string, version?: number) => string}
 */
export function stepSaid(versions) {
    const of = (its, activity) => its?.steps?.find((step) => step.activity === activity)?.text;

    return (activity, version = null) => of(versions.find((one) => one.version === version), activity) ?? versions.map((one) => of(one, activity)).find(Boolean) ?? activity;
}
