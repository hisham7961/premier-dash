/*
 * What the center can be narrowed to beside an office. A page says which of these its answers follow
 * (`takes` in its list), and only those are offered on it, stand in its address and go with its requests.
 *
 * `entity` is one company of a group. The office of a single company has nothing to choose there.
 */

/** In the order they are offered in. */
export const FILTERS = ['entity', 'department', 'role', 'days'];

/** Things of one office, which none of them takes along into the next. The days are those of the whole application. */
export const OF_AN_OFFICE = ['entity', 'department', 'role'];

/** What a link narrows a list to or opens a form with that one office has and no other. */
const OF_THIS_OFFICE = [
    'act', 'advice', 'change', 'deployment', 'deployment_id', 'employee', 'for', 'knowledge_id', 'made_by', 'order', 'person', 'project', 'proposal', 'result', 'reviewer', 'run', 'who',
];
const everywhere = ([name, value]) => (name === 'from' ? !/^(copy|template):/.test(value) : !OF_THIS_OFFICE.includes(name) || ['me', 'nobody'].includes(value));

/** An address as another office may have it: what belongs to the one that is left stays there. */
export const leavingAnOffice = (query) => Object.fromEntries(Object.entries(query).filter(everywhere));

/** The two ways to read a page that can be drawn as an office. */
export const VIEWS = ['office', 'management'];

/** An address of a page of an office, which says whose it is. Some of what the server gives says so already. */
export const inOffice = (to, id) => (!to || /[?&]office=/.test(to) ? to : `${to}${to.includes('?') ? '&' : '?'}office=${id}`);

/** Which names each of them has in an address. */
export const inAddress = (filter) => (filter === 'days' ? ['range', 'start', 'end'] : [filter]);

const once = (value) => (Array.isArray(value) ? value[0] : value);

/** A number as an address has it, or null. */
export const numberIn = (value) => (/^[1-9]\d{0,14}$/.test(once(value) ?? '') ? Number(once(value)) : null);

/** A word as it may stand in an address, or null for one that nobody could have chosen. */
export function wordIn(value) {
    const said = once(value);

    return typeof said === 'string' && said.trim() !== '' && said.length <= 120 ? said : null;
}
