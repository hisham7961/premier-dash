/*
 * Reading V4 §5's legal entities — the identity half of the Legal & Compliance Center.
 *
 * The payload is `GET /legal/entities` and `GET /legal/entities/{id}`. None of it is a `Metric`:
 * these are recorded facts about a company's identity rather than figures derived from the mirror,
 * so the unavailable vocabulary does not apply and each silence has to be read on its own terms.
 * There are five of them on this contract and every one is a different sentence:
 *
 *   `shareholding: null`     nobody has recorded an ownership register. NOT nought per cent, and
 *                            not a register that fails to add up.
 *   `masked: true`           a fact exists and this reader may not read its values.
 *   `source_note_masked`     there IS a note and it is withheld, as against there being none.
 *   `filing_period_days`     null is "event-driven, or nobody has researched the cycle" — §9 is
 *                            explicit that it must not read as annual.
 *   `warehouse_id: null`     either the place is not a warehouse or its warehouse is outside this
 *                            reader's company scope. The server cannot tell the two apart, so a
 *                            screen that said "not linked to a warehouse" would be guessing.
 *
 * ## The total goes with what it adds up
 *
 * `shareholding.total` is the masked percentages added together, and with one holder it is that
 * holder's percentage. The server keeps it back and says `withheld`. This module also drops it
 * wherever a sensitive fact came back masked, so an answer from an older server is not printed.
 */

/** §5's four kinds of entity, as `sourceOf()` names them. Ordered from most to least evidenced. */
export const ENTITY_SOURCES = ['odoo_linked', 'multi_source', 'link_proposed', 'standalone', 'planned'];

/** Live links against historical ones. `rejected` is history: it was proposed and refused. */
const LIVE_LINK_STATES = ['verified', 'proposed'];

/**
 * One row of the directory.
 *
 * `display_name` is the server's — it has already picked the locale's name, and a client that
 * re-picked would disagree with it the first time `name_ar` was absent.
 */
export function entityRows(payload) {
    return (payload?.data ?? []).map((entity) => ({
        id: entity.id,
        name: entity.display_name || entity.name,
        kind: entity.kind,
        status: entity.status,
        source: entity.source,
        country: entity.country_code ?? null,
        registrationNumber: entity.registration_number ?? null,
        currency: entity.functional_currency ?? null,
        connectionIds: liveConnectionIds(entity.company_links ?? []),
        counts: {
            facts: entity.fact_count,
            establishments: entity.establishment_count,
            registrations: entity.registration_count,
        },
    }));
}

/**
 * What the directory is a count OF.
 *
 * Registered and planned are reported apart because §4 forbids a planned entity inside a compliance
 * denominator: a company that does not exist yet cannot be non-compliant, and folding it in makes
 * every coverage percentage on the Control Tower read low for a reason nobody can see.
 */
export function entityCounts(payload) {
    const meta = payload?.meta ?? {};

    return {
        registered: Number.isInteger(meta.registered) ? meta.registered : null,
        planned: Number.isInteger(meta.planned) ? meta.planned : null,
        shown: (payload?.data ?? []).length,
        isCombined: meta.scope?.is_combined === true,
        connectionCount: new Set(meta.scope?.connection_ids ?? []).size,
    };
}

/** The companies whose books stand behind an entity: verified links only, as the server counts them. */
export function booksOf(entity) {
    return (entity?.company_links ?? [])
        .filter((link) => link.link_state === 'verified')
        .map((link) => link.company_name)
        .filter(Boolean);
}

/** What an entity's own books are chosen by. They are no company's, so they have no number. */
export const OWN_BOOKS = 'own';

/** What a set of books is chosen by: the number of its company, or the word for the entity's own. */
export const bookKey = (id) => id ?? OWN_BOOKS;

/** Whether an entity is not on Odoo, so that its figures come from its own books, empty or not. */
export const isNotOnOdoo = (entity) => entity?.own_books?.are_read === true;

/** Whether those books have an entry in them. */
export const readsOwnEntries = (entity) => isNotOnOdoo(entity) && entity.own_books.have_entries === true;

/** The companies behind an entity by number, as its verified links name them. */
export const companiesBehind = (entity) => (entity?.company_links ?? [])
    .filter((link) => link.link_state === 'verified')
    .map((link) => link.company_id);

/**
 * Whether anybody keeps books for the entity at all.
 *
 * `booksOf()` names only the companies this reader may open. Somebody let into the entity and into
 * none of its companies gets no names, and telling them no company is linked would be untrue.
 */
export function booksAreKept(entity) {
    return (entity?.company_links ?? []).some((link) => link.link_state === 'verified');
}

/**
 * The entity a page opens on: the one the reader chose, or else one with books behind it.
 *
 * The first name in the alphabet is often a holding company with no books at all, and a tax page opened
 * on it answers every question with "unavailable".
 */
export function entityToShow(rows, chosenId) {
    const registered = rows.filter((row) => row.kind === 'registered');

    return rows.find((row) => row.id === chosenId)
        ?? registered.find((row) => booksOf(row).length > 0 || readsOwnEntries(row))
        ?? registered[0]
        ?? rows[0]
        ?? null;
}

/** The entity whose books one company keeps: the one its verified link names, or null. */
export function booksOfCompany(rows, companyId) {
    return rows.find(({ company_links: links }) => (links ?? []).some((link) => link.link_state === 'verified' && link.company_id === companyId)) ?? null;
}

/** The distinct Odoo connections behind an entity's live links. */
function liveConnectionIds(links) {
    const ids = links
        .filter((link) => link.link_state === 'verified')
        .map((link) => link.odoo_connection_id);

    return [...new Set(ids)];
}

/**
 * An entity's company links, live and historical.
 *
 * The history is kept rather than filtered away: §5 asks for audit history, and "what was this
 * company linked to before" is a question a screen showing only the current state cannot answer.
 */
export function companyLinks(entity) {
    const links = entity?.company_links ?? [];

    return {
        live: links.filter((link) => LIVE_LINK_STATES.includes(link.link_state)),
        history: links.filter((link) => !LIVE_LINK_STATES.includes(link.link_state)),
    };
}

/**
 * Whether this entity's figures come from more than one Odoo connection.
 *
 * The owner's standing rule: never consolidate figures across independent connections. An entity
 * whose verified links span two is one where a total is not a thing this platform may compute, and
 * the screen says so rather than leaving a reader to add two cards together themselves.
 */
export function spansConnections(entity) {
    return liveConnectionIds(entity?.company_links ?? []).length > 1;
}

/**
 * The recorded facts, in a shape a screen can print without deciding anything.
 *
 * `fields` is the fact's own value object turned into rows. For a masked fact every value is the
 * server's «•••» and the keys survive, which is the point of masking rather than omitting: the
 * reader learns a shareholder is recorded and that they may not see who.
 */
export function factRows(entity) {
    return (entity?.facts ?? []).map((fact) => ({
        id: fact.id,
        key: fact.fact_key,
        sensitive: fact.sensitive === true,
        masked: fact.masked === true,
        noteWithheld: fact.source_note_masked === true,
        note: fact.source_note ?? null,
        provenance: fact.provenance,
        confidence: fact.confidence ?? null,
        from: fact.effective_from ?? null,
        to: fact.effective_to ?? null,
        // §8's two clocks, kept apart: when it became true, and when somebody wrote it down.
        recordedAt: fact.recorded_at ?? null,
        verifiedAt: fact.verified_at ?? null,
        fields: Object.entries(fact.value ?? {}).map(([field, value]) => ({ field, value })),
    }));
}

/** Whether any fact on this entity came back with its values withheld from this reader. */
export function hasMaskedFacts(entity) {
    return factRows(entity).some((fact) => fact.masked);
}

/**
 * `85`, and `33.3333` where thirds are recorded. The server keeps four places for every total, and
 * zeros nothing needed read as a precision nobody claimed.
 */
const trimmed = (digits) => (digits.includes('.') ? digits.replace(/\.?0+$/, '') : digits);

/**
 * The ownership register's arithmetic, in one of four states.
 *
 *   `absent`   nothing recorded. Not nought.
 *   `withheld` the percentages behind it are masked for this reader, so the total is not shown.
 *   `whole`    the authoritative holdings come to 100.
 *   `partial`  they do not, and the server says which way.
 *
 * `partial` is not an error on the screen. A cap table is entered over days, and `under_one_hundred`
 * on a Tuesday means one more shareholder is coming — so it is stated, with the figure, and left
 * for a person to judge.
 */
export function shareholding(entity) {
    const held = entity?.shareholding ?? null;

    if (held === null || held === undefined) {
        return { state: 'absent', percent: null, problem: null };
    }

    if (held.withheld === true || hasMaskedFacts(entity)) {
        return { state: 'withheld', percent: null, problem: null };
    }

    return {
        state: held.problem === null || held.problem === undefined ? 'whole' : 'partial',
        percent: held.total === null || held.total === undefined ? null : `${trimmed(String(held.total))}%`,
        problem: held.problem ?? null,
    };
}

/**
 * One registration with one authority.
 *
 * `cycleDays` is null for "event-driven, or not researched". The screen's word for that is unknown
 * and never annual: §9 forbids the implicit conversion, and a wrong filing cycle on a tax
 * registration is a missed deadline rather than a cosmetic error.
 */
export function registrationRows(entity) {
    return (entity?.registrations ?? []).map((row) => ({
        id: row.id,
        kind: row.kind,
        number: row.number ?? null,
        status: row.status,
        registeredOn: row.registered_on ?? null,
        from: row.effective_from ?? null,
        to: row.effective_to ?? null,
        cycleDays: Number.isInteger(row.filing_period_days) ? row.filing_period_days : null,
        notes: row.notes ?? null,
    }));
}

/**
 * The places the entity operates from.
 *
 * `warehouse` is only ever reported as present. Absent has two causes the payload cannot separate,
 * so the screen prints nothing rather than a sentence that is half the time false.
 */
export function establishmentRows(entity) {
    return (entity?.establishments ?? []).map((place) => ({
        id: place.id,
        name: place.display_name || place.name,
        kind: place.kind,
        country: place.country_code ?? null,
        licenceNumber: place.licence_number ?? null,
        address: place.address ?? null,
        warehouseId: Number.isInteger(place.warehouse_id) ? place.warehouse_id : null,
        openedOn: place.opened_on ?? null,
        closedOn: place.closed_on ?? null,
    }));
}

/**
 * The identity fields, as label/value pairs, with absence carried rather than hidden.
 *
 * A null here means nobody recorded it. The screen prints the row with an unknown word in it
 * instead of dropping the row, because a missing row reads as a field this platform does not hold
 * and the owner cannot tell that from one they have not filled in.
 */
export function identityFields(entity) {
    return [
        ['entityForm', entity?.entity_form ?? null],
        ['registrationNumber', entity?.registration_number ?? null],
        ['taxIdentificationNumber', entity?.tax_identification_number ?? null],
        ['formationDate', entity?.formation_date ?? null],
        ['dissolutionDate', entity?.dissolution_date ?? null],
        ['functionalCurrency', entity?.functional_currency ?? null],
        /*
         * Not defaulted to `country_code`. Where a company is registered and where it is tax
         * resident are different questions with different answers, and §10's whole withholding
         * treatment turns on the second — so an unrecorded residency reads as unrecorded.
         */
        ['taxResidency', entity?.tax_residency_country ?? null],
    ].map(([field, value]) => ({ field, value, known: value !== null && value !== '' }));
}
