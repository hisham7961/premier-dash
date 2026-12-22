import assert from 'node:assert/strict';
import test from 'node:test';
import {
    companyLinks,
    entityCounts,
    entityRows,
    establishmentRows,
    factRows,
    hasMaskedFacts,
    identityFields,
    registrationRows,
    shareholding,
    spansConnections,
} from './legalEntities.js';

/** One entity as `GET /legal/entities/{id}` presents it, with every field the presenter publishes. */
function entity(over = {}) {
    return {
        id: 7,
        kind: 'registered',
        status: 'active',
        name: 'Fixture Holdings',
        name_ar: 'شركة النموذج',
        short_name: 'Fixture',
        display_name: 'Fixture Holdings',
        country_code: 'KW',
        jurisdiction: { id: 2, code: 'KW', level: 'country', name: 'Kuwait', name_ar: 'الكويت', country_code: 'KW' },
        entity_form: 'wll',
        registration_number: 'FIXTURE-1',
        tax_identification_number: null,
        formation_date: '2020-03-01',
        dissolution_date: null,
        functional_currency: 'KWD',
        tax_residency_country: null,
        accent_color: null,
        notes: null,
        fact_count: 2,
        establishment_count: 1,
        registration_count: 1,
        company_links: [],
        source: 'odoo_linked',
        facts: [],
        establishments: [],
        registrations: [],
        shareholding: null,
        ...over,
    };
}

function link(over = {}) {
    return {
        id: 1,
        company_id: 11,
        company_name: 'Fixture Trading',
        odoo_connection_id: 3,
        connection_name: 'Fixture connection',
        link_state: 'verified',
        verified_at: '2026-02-01T00:00:00+00:00',
        unlinked_at: null,
        reason: null,
        ...over,
    };
}

test('a planned entity is counted apart from a registered one', () => {
    /*
     * §4 forbids a planned entity inside a compliance denominator — a company that does not exist
     * yet cannot be non-compliant. The counts come from the server's own meta rather than from
     * counting the rows, because the rows are filtered and the meta is not.
     */
    const counts = entityCounts({
        data: [entity(), entity({ id: 8, kind: 'planned', source: 'planned' })],
        meta: { registered: 4, planned: 1, scope: { connection_ids: [3, 4], is_combined: true } },
    });

    assert.equal(counts.registered, 4);
    assert.equal(counts.planned, 1);
    assert.equal(counts.shown, 2);
    assert.equal(counts.connectionCount, 2);
    assert.equal(counts.isCombined, true);
});

test('a count the server did not send is null rather than nought', () => {
    const counts = entityCounts({ data: [], meta: {} });

    assert.equal(counts.registered, null);
    assert.equal(counts.planned, null);
    assert.equal(counts.shown, 0);
});

test('a directory row carries the server display name, not a name the client re-picked', () => {
    const [row] = entityRows({ data: [entity({ display_name: 'شركة النموذج' })] });

    assert.equal(row.name, 'شركة النموذج');
    assert.equal(row.kind, 'registered');
    assert.equal(row.source, 'odoo_linked');
    assert.equal(row.currency, 'KWD');
});

test('live links and historical ones are told apart, and a rejected proposal is history', () => {
    const links = companyLinks(entity({
        company_links: [
            link({ id: 1, link_state: 'verified' }),
            link({ id: 2, link_state: 'proposed', verified_at: null }),
            link({ id: 3, link_state: 'rejected', verified_at: null, reason: 'wrong company' }),
            link({ id: 4, link_state: 'unlinked', unlinked_at: '2026-03-01T00:00:00+00:00' }),
        ],
    }));

    assert.deepEqual(links.live.map((row) => row.id), [1, 2]);

    // Kept, not filtered away: §5 asks for audit history, and "what was this linked to before" is
    // a question a screen showing only the live state cannot answer.
    assert.deepEqual(links.history.map((row) => row.id), [3, 4]);
});

test('an entity whose verified links span two connections is flagged, and one proposal is not', () => {
    /*
     * The owner's standing rule: never consolidate figures across independent Odoo connections. A
     * PROPOSED link to a second connection is not yet a second source of figures, so it must not
     * raise the flag — otherwise proposing a link would silently change what the screen claims
     * about the entity's totals.
     */
    assert.equal(spansConnections(entity({
        company_links: [link({ id: 1, odoo_connection_id: 3 }), link({ id: 2, odoo_connection_id: 4 })],
    })), true);

    assert.equal(spansConnections(entity({
        company_links: [
            link({ id: 1, odoo_connection_id: 3 }),
            link({ id: 2, odoo_connection_id: 4, link_state: 'proposed', verified_at: null }),
        ],
    })), false);

    assert.equal(spansConnections(entity()), false);
});

test('a masked fact keeps its keys and its count, and loses only its values', () => {
    const [fact] = factRows(entity({
        facts: [{
            id: 9,
            fact_key: 'shareholder',
            sensitive: true,
            masked: true,
            source_note_masked: true,
            value: { name: '•••', percentage: '•••' },
            provenance: 'asserted',
            confidence: 'high',
            effective_from: '2026-01-01',
            effective_to: null,
            recorded_at: '2026-12-01T00:00:00+00:00',
            verified_at: null,
            source_note: null,
        }],
    }));

    assert.equal(fact.masked, true);
    assert.deepEqual(fact.fields.map((row) => row.field), ['name', 'percentage']);

    // "There is no note" against "there is a note you may not read". Different facts, and a screen
    // that inferred the first from a null `source_note` would state the wrong one.
    assert.equal(fact.noteWithheld, true);
    assert.equal(fact.note, null);

    // §8's two clocks, both kept: when it became true, and when somebody wrote it down.
    assert.equal(fact.from, '2026-01-01');
    assert.equal(fact.recordedAt, '2026-12-01T00:00:00+00:00');
    assert.equal(fact.verifiedAt, null);
});

test('an ownership register nobody has entered is absent, which is not nought per cent', () => {
    const held = shareholding(entity({ shareholding: null }));

    assert.equal(held.state, 'absent');
    assert.equal(held.percent, null);
});

test('a register that adds up is whole, and one that does not says which way', () => {
    assert.deepEqual(shareholding(entity({ shareholding: { total: '100.0000', problem: null } })), {
        state: 'whole',
        percent: '100%',
        problem: null,
    });

    // Not an error on the screen: a cap table is entered over days, and under a hundred on a
    // Tuesday means one more shareholder is coming.
    assert.deepEqual(shareholding(entity({ shareholding: { total: '60.0000', problem: 'under_one_hundred' } })), {
        state: 'partial',
        percent: '60%',
        problem: 'under_one_hundred',
    });

    // Thirds keep the places they were recorded to.
    assert.equal(
        shareholding(entity({ shareholding: { total: '66.6660', problem: 'under_one_hundred' } })).percent,
        '66.666%',
    );
});

test('the total is dropped where the percentages behind it are withheld from this reader', () => {
    // The server keeps the total back itself and says so. The second half is an older server, which
    // sent the total beside the bullets; it is not printed either.
    const said = shareholding(entity({ shareholding: { total: null, problem: null, withheld: true } }));

    assert.deepEqual(said, { state: 'withheld', percent: null, problem: null });

    const withheld = shareholding(entity({
        shareholding: { total: '60.0000', problem: 'under_one_hundred' },
        facts: [{
            id: 9,
            fact_key: 'shareholder',
            sensitive: true,
            masked: true,
            source_note_masked: false,
            value: { name: '•••', percentage: '•••' },
            provenance: 'asserted',
            confidence: null,
            effective_from: '2026-01-01',
            effective_to: null,
            recorded_at: null,
            verified_at: null,
            source_note: null,
        }],
    }));

    assert.equal(withheld.state, 'withheld');
    assert.equal(withheld.percent, null, 'the masked percentage came back through the total');
    assert.equal(hasMaskedFacts(entity()), false);
});

test('a filing cycle the server left null stays null, and never becomes annual', () => {
    const [eventDriven, quarterly] = registrationRows(entity({
        registrations: [
            { id: 1, kind: 'vat', number: null, status: 'active', filing_period_days: null, notes: null },
            { id: 2, kind: 'vat', number: 'V-1', status: 'active', filing_period_days: 90, notes: null },
        ],
    }));

    // §9: no implicit conversion of unknown to not applicable. A wrong filing cycle on a tax
    // registration is a missed deadline, not a cosmetic error.
    assert.equal(eventDriven.cycleDays, null);
    assert.equal(quarterly.cycleDays, 90);
});

test('a place with no warehouse carries null, for the screen to say nothing about', () => {
    /*
     * Null has two causes here — the place is not a warehouse, or its warehouse is outside this
     * reader's company scope — and the payload cannot separate them. A screen that printed "not
     * linked to a warehouse" would be wrong half the time, so it prints nothing.
     */
    const [place] = establishmentRows(entity({
        establishments: [{
            id: 3,
            kind: 'branch',
            name: 'Fixture Branch',
            display_name: 'Fixture Branch',
            country_code: 'KW',
            licence_number: 'L-1',
            address: null,
            warehouse_id: null,
            opened_on: '2021-01-01',
            closed_on: null,
        }],
    }));

    assert.equal(place.warehouseId, null);
    assert.equal(place.licenceNumber, 'L-1');
});

test('an unrecorded tax residency is unrecorded, and never the country of registration', () => {
    const fields = identityFields(entity({ country_code: 'KW', tax_residency_country: null }));
    const residency = fields.find((row) => row.field === 'taxResidency');

    // §10's withholding treatment turns on tax residence, which is a different question from where
    // the company is registered. Defaulting one to the other invents a legal conclusion.
    assert.equal(residency.value, null);
    assert.equal(residency.known, false);

    const recorded = identityFields(entity({ tax_residency_country: 'AE' }));

    assert.equal(recorded.find((row) => row.field === 'taxResidency').value, 'AE');
    assert.equal(recorded.find((row) => row.field === 'taxIdentificationNumber').known, false);
});
