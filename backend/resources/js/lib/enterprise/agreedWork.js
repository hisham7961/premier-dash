/*
 * What is agreed on a process, between the boxes of a form and what the server keeps.
 *
 * A form asks for rows; a definition is lists, and pairs by `from>to`. What a form does not ask for stays as it was.
 */

/** The two ends of a case, where an agreed time is for all of it. */
export const WHOLE = '*';
export const LISTS = ['starts', 'exits', 'optional', 'repeats', 'loose', 'fails'];
const OF_RECORDS = ['optional'];

/** Lists a form asks for: of a process our own records show, which steps there are is not a question. */
export const listsOf = (process) => (process.is_told ? LISTS : OF_RECORDS);

const flat = (ends = []) => [...new Set(ends.flat())];

/** What the boxes hold when the form opens over what is agreed now. */
export function asBoxes(process, currency) {
    const its = (process.waits ?? process.stands)?.definition ?? {};

    return {
        name: (process.waits ?? process.stands)?.name ?? '',
        steps: (its.steps ?? process.steps.map(({ key }) => key)).map((step) => ({ step })),
        ends: flat(its.ends),
        ...Object.fromEntries(LISTS.map((key) => [key, its[key] ?? []])),
        agreed: (its.agreed ?? []).map((one) => ({ ...one, to: one.to === WHOLE ? '' : one.to })),
        is: Object.entries(its.is ?? {}).map(([way, is]) => ({ from: way.split('>')[0], to: way.split('>')[1], is })),
        teams: Object.entries(its.teams ?? {}).map(([team, people]) => ({ team, people: String(people) })),
        amount: its.fixed?.amount ?? '',
        currency: its.fixed?.currency ?? currency,
    };
}

const same = (one, other) => one.length === other.length && one.every((key) => other.includes(key));
const filled = (rows = [], ...keys) => rows.filter((row) => keys.every((key) => row[key]));

/** The definition the server is asked to keep. */
export function asDefinition(process, typed) {
    const its = (process.waits ?? process.stands)?.definition ?? {};
    const ends = typed.ends ?? [];
    const steps = [...new Set(filled(typed.steps, 'step').map(({ step }) => step))];

    return {
        ...(process.is_told ? { steps, ends: same(ends, flat(its.ends)) ? its.ends ?? [] : ends.map((step) => [step]) } : {}),
        ...Object.fromEntries(listsOf(process).map((key) => [key, typed[key] ?? []])),
        agreed: filled(typed.agreed, 'from', 'hours').map(({ from, to, hours, in: by }) => ({ from, to: from === WHOLE ? WHOLE : to, hours, in: by || 'hours' })),
        is: Object.fromEntries(filled(typed.is, 'from', 'to', 'is').map(({ from, to, is }) => [`${from}>${to}`, is])),
        teams: Object.fromEntries(filled(typed.teams, 'team', 'people').map(({ team, people }) => [team, Number(people)])),
        fixed: typed.amount ? { amount: typed.amount, currency: typed.currency } : null,
    };
}
