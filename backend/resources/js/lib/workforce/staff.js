/*
 * The people and employees of an office as the registry tells of them, and what a move of one is asked with.
 * What may be done, and what it would change, is the server's: nothing here decides it.
 */

/**
 * The registry names a person or an employee by kind and number, the shared parts by `d12` or `u7`.
 *
 * @param {{kind: string, id: number, name: string}|null} one
 */
export function whoOf(one) {
    if (!one) return null;
    if (one.being) return one;
    const isAi = one.kind !== 'person';

    return {
        ...one, id: `${isAi ? 'd' : 'u'}${one.id}`, being: isAi ? 'ai' : 'human', name_ar: one.name_ar ?? null, title: one.title ?? null, title_ar: one.title_ar ?? null,
        department: one.department?.name ?? null, department_ar: one.department?.name_ar ?? null, look: one.look ?? { cast: null },
        to: isAi ? `/workforce/employees/${one.id}` : `/workforce/people/${one.id}`,
    };
}

/** The number in `d12` or `u7`, for the address of what it names. */
export const numberOf = (id) => Number(String(id ?? '').slice(1)) || null;
export const isEmployee = (id) => String(id ?? '').startsWith('d');

/** Every way an employee can be moved. The states are the server's; the first three are other requests. */
export const PLACE = 'place';
export const PROMOTION = 'promotion';
export const TRANSFER = 'transfer';
/** After these it does not work here any more, so what it has in hand goes to somebody first. */
export const ENDS = ['retired', TRANSFER];

const LINES = { manager: ['manager_deployment_id', 'manager_user_id'], reviewer: ['reviewer_deployment_id', 'reviewer_user_id'] };

/** What a form calls a line upwards, in the two names the server has for it: whoever it is not is taken away. */
function lineOf(line, id) {
    const [employee, person] = LINES[line];

    return { [employee]: isEmployee(id) ? numberOf(id) : null, [person]: id && !isEmployee(id) ? numberOf(id) : null };
}

/** The body of another place, of what somebody changed alone. */
export function placeOf(values) {
    const said = {};
    if ('department_id' in values) said.department_id = Number(values.department_id) || null;
    if ('responsible' in values) said.responsible_user_id = numberOf(values.responsible);
    for (const line of Object.keys(LINES)) if (line in values) Object.assign(said, lineOf(line, values[line]));

    return said;
}

/** The body of a promotion: what is filled in, and only that. */
export const promotionOf = ({ title, title_ar: arabic, leads, level }) => Object.fromEntries(Object.entries({
    title_en: title, title_ar: arabic, leads: leads === true || leads === 'yes' ? true : null, level: Number(level) || null,
}).filter(([, value]) => value !== null && value !== undefined && value !== ''));

/** Who reviews, manages and leads in its place: whoever is named for that, or else the employee its work goes to. */
const heirOf = ({ heir, successor }) => (isEmployee(heir) ? { successor_deployment_id: numberOf(heir) } : isEmployee(successor) ? { successor_deployment_id: numberOf(successor) } : {});

/** What a move is asked with before it is done. Null in an address is an empty word. */
export function questionOf(to, values = {}) {
    const own = { [PLACE]: placeOf, [PROMOTION]: promotionOf, [TRANSFER]: (its) => ({ office_id: Number(its.office_id) || null }) }[to]?.(values) ?? {};
    const successor = heirOf(values);

    return Object.fromEntries(Object.entries({ to, ...own, ...successor }).map(([key, value]) => [key, value === true ? 1 : value ?? '']));
}

/** Whether enough is said to ask what it would change. */
export const isAsked = (to, values) => ({
    [PLACE]: Object.keys(placeOf(values)).length > 0, [PROMOTION]: Object.keys(promotionOf(values)).length > 0, [TRANSFER]: Boolean(Number(values.office_id)),
}[to] ?? true);

/** The request that does it: `[method, path, body]`. */
export function requestOf(deployment, to, values, seen) {
    const at = `/deployments/${deployment}`;
    const own = { lock_version: seen, ...(values.reason ? { reason: values.reason } : {}) };
    const successor = heirOf(values);

    return {
        [PLACE]: ['put', `${at}/place`, { ...own, ...placeOf(values) }],
        [PROMOTION]: ['post', `${at}/promotion`, { ...own, ...promotionOf(values) }],
        [TRANSFER]: ['post', `${at}/transfer`, { ...own, office_id: Number(values.office_id), ...successor }],
    }[to] ?? ['post', `${at}/moves`, { ...own, to, ...successor }];
}

/** The tree of an office from its flat list: everybody with whoever stands under them, the ones without a line at the top. */
export function treeOf(nodes) {
    const under = Map.groupBy(nodes, (one) => one.under);
    const seen = new Set();
    const branch = (one) => {
        seen.add(one.id);

        return { ...one, team: (under.get(one.id) ?? []).filter(({ id }) => !seen.has(id)).map(branch) };
    };
    const top = nodes.filter((one) => one.under === null).map(branch);

    // A named line that goes round would leave its people out: they stand at the top, where they are seen.
    return [...top, ...nodes.filter(({ id }) => !seen.has(id)).map((one) => (seen.has(one.id) ? null : branch(one))).filter(Boolean)];
}

/** How many stand under somebody, at every depth. */
export const everybodyUnder = ({ team }) => team.reduce((many, one) => many + 1 + everybodyUnder(one), 0);
