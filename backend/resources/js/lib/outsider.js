/*
 * What somebody from outside the business may open on the screen: their own pages, their account, and
 * the pages of the center that they were given under the engagement they are working under.
 *
 * The server answers an adviser from a list of its own (`AdviserDoors`) and writes down every address
 * it refused them, in a log the business reads. So a page stands here only when all it asks for is on
 * that list: one that asked for a single thing more would put an attempt on record that nobody made.
 */

/** Pages of the center, by the part of an engagement that opens them. They are names of routes. */
export const PAGES = {
    obligations: ['legal.status', 'legal.duty', 'legal.calendar'],
    filings: ['legal.filings', 'legal.filing', 'legal.filing.forms', 'legal.filing.form', 'legal.filing.layout', 'legal.filing.taxonomies', 'legal.filing.taxonomy'],
    tax: [
        'legal.taxPosition', 'legal.taxReconciliation', 'legal.taxWorkings', 'legal.taxWorking', 'legal.taxAlternatives',
        'legal.otherTaxes', 'legal.withholding', 'legal.taxRegistrations', 'legal.taxStanding', 'legal.taxMatters', 'legal.thresholds',
        'legal.taxLedger', 'legal.taxLedger.register', 'legal.filing.adjustments',
    ],
    documents: ['legal.documents', 'legal.document', 'legal.correspondence', 'legal.letter'],
    corporate: ['legal.entities', 'legal.entity', 'legal.governance', 'legal.decision'],
    cases: ['legal.risks', 'legal.risk', 'legal.cases', 'legal.case'],
    rules: ['legal.rules', 'legal.pack', 'legal.rule', 'legal.sources', 'legal.source', 'legal.change', 'legal.jurisdiction'],
    reports: ['legal.portal.reports'],
};
const IN_A_PART = new Set(Object.values(PAGES).flat());

/**
 * Pages about the whole entity, by the name each is given under. They count and add up everything, so
 * one opens where it was given by that name. The other pages of a part show what was given one by one.
 */
export const GIVEN_AS = {
    compliance_standing: ['legal.status'],
    tax_position: [
        'legal.taxPosition', 'legal.taxReconciliation', 'legal.taxWorkings', 'legal.taxWorking', 'legal.taxAlternatives', 'legal.otherTaxes',
        'legal.withholding', 'legal.taxLedger', 'legal.taxLedger.register', 'legal.filing.adjustments',
    ],
    tax_registrations: ['legal.taxRegistrations', 'legal.taxStanding', 'legal.taxMatters'],
    tax_thresholds: ['legal.thresholds'],
    corporate_file: ['legal.entities', 'legal.entity'],
    governance: ['legal.governance', 'legal.decision'],
    law: ['legal.rules', 'legal.pack', 'legal.sources', 'legal.source', 'legal.change', 'legal.jurisdiction'],
};
const NAME_OF = Object.fromEntries(Object.entries(GIVEN_AS).flatMap(([given, pages]) => pages.map((page) => [page, given])));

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
export const isInTheirPart = (engagement, name) => engagement?.state === 'standing'
    && engagement.areas.some((area) => PAGES[area]?.includes(name));

/** Whether this page of the center is open to them today. */
export const opensPage = (engagement, name) => isInTheirPart(engagement, name)
    && (NAME_OF[name] === undefined || isGiven(engagement, NAME_OF[name]));

/** One that is theirs whatever the engagement opens: about their work, or about their account. */
const isTheirs = ({ name, meta }) => !IN_A_PART.has(name) && (Boolean(meta.fromOutside) || ALWAYS.includes(name));

/** Whether they can follow a link to it now. */
export const mayFollow = (engagement, page) => isTheirs(page) || opensPage(engagement, page.name);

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
        if (engagementFor(engagements, named)?.state !== 'standing') return IN_A_PART.has(to.name) ? own : null;

        if (opensPage(engagementFor(engagements, named), to.name)) return true;

        // A page of their own that another of their engagements opens leads to where this one starts.
        return to.meta.fromOutside ? own : null;
    }

    const opening = engagements.filter((one) => opensPage(one, to.name));

    return opening.length === 0 ? null : { path: to.path, query: { ...to.query, entity: engagementFor(opening, null, last).entity.id }, hash: to.hash };
}
