/*
 * What somebody from outside the business may open on the screen: their own pages, their account, and
 * the pages of the center that they were given under the engagement they are working under.
 *
 * The server answers an adviser from a list of its own (`AdviserDoors`) and writes down every address
 * it refused them, in a log the business reads. Which pages an engagement opens is part of the answer
 * that names it: `open_pages`, by area, and `closed_pages`, those of its areas that count over the whole entity
 * and were not given by their name. Which single records it opens is `open_records`, their numbers by kind.
 */

/** The pages an engagement opens now, by the names of the routes, and every page of the areas it names. */
const openedBy = (engagement) => Object.values(engagement?.open_pages ?? {}).flat();
const pagesOf = (engagement) => [...openedBy(engagement), ...(engagement?.closed_pages ?? [])];

/** A page of the part of an engagement, and not one that is theirs whatever they are engaged for. */
const isOfAPart = (engagements, { name, meta }) => Boolean(meta.ofAPart) || engagements.some((one) => pagesOf(one).includes(name));

/** Theirs whatever they are engaged for. */
const ALWAYS = ['notifications', 'settings', 'password', 'forbidden', 'not-found'];

/** Where somebody who works here starts, or reads an engagement. For the adviser it is their own page of it. */
const STARTS = ['dashboard', 'legal.overview', 'legal.engagement'];

const numbered = (value) => (/^[1-9]\d*$/.test(value ?? '') ? Number(value) : null);

/** The entity an address is about, by number, or null where it names none. */
export const entityNamed = ({ query, params }) => numbered(query?.entity ?? params?.entity);

/**
 * The engagement a page is read under: that of the entity its address names, the one read last, or
 * the first, which is one that stands wherever there is one. Null where the address names an entity
 * they were never engaged for.
 *
 * @param {Array<object>} engagements `engagements` of `/auth/me`, one for each entity
 */
export function engagementFor(engagements, named, last = null) {
    const of = (id) => engagements.find(({ entity }) => entity.id === id) ?? null;

    return named === null ? of(last) ?? engagements[0] ?? null : of(named);
}

/** Whether a page about the whole entity was given under an engagement: `pages` of `/auth/me` names those that were. */
export const isGiven = (engagement, given) => engagement?.pages?.includes(given) === true;

/** Whether the part of the center a page is in is one the engagement names. */
export const isInTheirPart = (engagement, name) => engagement?.state === 'standing' && pagesOf(engagement).includes(name);

/** Whether this page of the center is open to them today. */
export const opensPage = (engagement, name) => engagement?.state === 'standing' && openedBy(engagement).includes(name);

/** One that is theirs whatever the engagement opens: about their work, or about their account. */
const isTheirs = ({ name, meta }) => !meta.ofAPart && (Boolean(meta.fromOutside) || ALWAYS.includes(name));

/**
 * Whether the record a page is about is one the engagement opens. A page about one record says in its `meta`
 * of which kind, where in its address the number stands, and under which name all of the kind are given at once.
 * An answer that names no records says nothing of them, and the server refuses by itself.
 */
export function opensRecord(engagement, { meta, params }) {
    const about = meta?.record;
    const open = engagement?.open_records;
    if (!about || !open || (about.orAll && isGiven(engagement, about.orAll))) return true;

    return open[about.kind]?.includes(numbered(params?.[about.in])) === true;
}

/** Whether they can follow a link to it now: the page is open to them, and so is the record it is about. */
export const mayFollow = (engagement, page) => (isTheirs(page) || opensPage(engagement, page.name)) && opensRecord(engagement, page);

/**
 * What becomes of a navigation of theirs: `true` to go on, another address, or null where it is not
 * part of what they are engaged for.
 *
 * Every page of the center is opened with its entity in the address, because the server answers an
 * adviser for one entity at a time.
 *
 * @param {object} to the navigation
 * @param {Array<object>} engagements
 * @param {?number} last the entity read last
 */
export function wayIn(to, engagements, last) {
    const named = entityNamed(to);
    const own = { name: 'legal.portal', query: named === null ? {} : { entity: named } };

    if (STARTS.includes(to.name)) return own;
    if (isTheirs(to)) return true;

    if (named !== null) {
        // One that has ended, or was never theirs, is named on their own page and not refused in general words.
        if (engagementFor(engagements, named)?.state !== 'standing') return isOfAPart(engagements, to) ? own : null;

        if (opensPage(engagementFor(engagements, named), to.name)) return true;

        // A page of their own that another of their engagements opens leads to where this one starts.
        return to.meta.fromOutside ? own : null;
    }

    const opening = engagements.filter((one) => opensPage(one, to.name));

    return opening.length === 0 ? null : { path: to.path, query: { ...to.query, entity: engagementFor(opening, null, last).entity.id }, hash: to.hash };
}
