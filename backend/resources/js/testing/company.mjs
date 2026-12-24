/*
 * One company's record as the server answers it, with nothing on it until a test writes something
 * there. Every name and number is made up.
 */
import { legalEntities } from './legal.mjs';

const field = ([key, name, type = 'text', choices = []], required) => ({
    key, name, name_ar: `${name} بالعربية`, type, required, choices: choices.map(([one, said]) => ({ key: one, name: said, name_ar: `${said} بالعربية` })),
});
const kind = (key, section, name, needs, may = [], more = {}) => ({
    key, name, name_ar: `${name} بالعربية`, section, evidence: 'paper', sensitive: false, one_state: false, needs_verification: false,
    required: needs.map(([one]) => one), optional: may.map(([one]) => one),
    fields: [...needs.map((one) => field(one, true)), ...may.map((one) => field(one, false))], ...more,
});

const PROTECTED = { sensitive: true };
const NAME = ['name', 'Name'];
const LABEL = ['label', 'Name'];
const COUNTRY = ['country', 'Country', 'country'];
const PLACE = ['jurisdiction_code', 'Place', 'jurisdiction'];

/** The kinds of record, as `GET /legal/fact-keys` names them. */
const KINDS = [
    kind('registered_address', 'identity', 'Registered address', [['address', 'Address']], [], { one_state: true }),
    kind('shareholder', 'ownership', 'Shareholders', [NAME, ['percentage', 'Percentage', 'percentage']], [['is_entity', 'It is a company', 'yes_no'], ['holder_entity_id', 'Company on this platform', 'entity']], PROTECTED),
    kind('ultimate_beneficial_owner', 'ownership', 'Beneficial owners', [NAME], [['percentage', 'Percentage', 'percentage']], PROTECTED),
    kind('share_capital', 'ownership', 'Share capital', [['amount', 'Issued capital', 'amount'], ['currency', 'Currency', 'currency']], [], { ...PROTECTED, one_state: true }),
    kind('related_party', 'ownership', 'Related parties', [NAME], [], PROTECTED),
    kind('director', 'people', 'Directors', [NAME], [['role', 'Role']], PROTECTED),
    kind('assigned_advisor', 'people', 'Advisers and responsible officers', [NAME], [['role', 'Role', 'choice', [['auditor', 'Auditor']]]], PROTECTED),
    kind('employee_count', 'presence', 'Number of employees', [['count', 'Number', 'whole']], [], { one_state: true }),
    kind('licensed_activity', 'activities', 'Licensed activities', [LABEL], [['classification', 'Classification']]),
    kind('actual_activity', 'activities', 'What it actually does', [LABEL], [['code', 'Code'], ['classification', 'Classification']], { evidence: 'source' }),
    kind('market', 'activities', 'Markets it sells in', [COUNTRY], [['since', 'Since', 'date']], { evidence: 'source' }),
    kind('customer_country', 'activities', 'Countries of its customers', [COUNTRY], [], { evidence: 'source' }),
    kind('supplier_country', 'activities', 'Countries of its suppliers', [COUNTRY], [], { evidence: 'source' }),
    kind('licence', 'licences', 'Licences', [LABEL], [['number', 'Number'], PLACE, ['expires_on', 'Runs out on', 'date']]),
    kind('certificate', 'licences', 'Certificates', [LABEL], [['expires_on', 'Runs out on', 'date']]),
    kind('tax_classification', 'tax', 'Tax classification', [['classification', 'Classification']], [], { one_state: true }),
    kind('tax_residency', 'tax', 'Tax residency', [COUNTRY]),
    kind('fiscal_period', 'tax', 'Financial year', [['start_month', 'Month the year opens', 'month'], ['start_day', 'Day the year opens', 'day']], [], { one_state: true, evidence: 'source' }),
    kind('bank_account', 'money', 'Bank accounts', [['bank_name', 'Bank']], [['iban_last4', 'Last four characters of the IBAN', 'last_four']], PROTECTED),
    kind('accounting_source', 'money', 'Where its accounts are kept', [LABEL], [], { ...PROTECTED, evidence: 'word' }),
];

const word = (key, name) => ({ key, name, name_ar: `${name} بالعربية` });

export const factKinds = () => ({
    data: KINDS,
    meta: {
        establishment_kinds: [word('branch', 'Branch'), word('warehouse', 'Warehouse')],
        registration_kinds: [word('commercial_licence', 'Commercial register'), word('vat', 'Value added tax')],
        registration_statuses: [word('active', 'Active'), word('deregistered', 'Ended')],
        filing_frequencies: [word('month', 'Every month'), word('quarter', 'Every three months')],
        decided_by: { establishment: ['establishment_change'], registration: ['registration_change'], particulars: ['constitutional_amendment'], transfer: ['share_transfer'] },
    },
});

let next = 100;
const behind = {
    provenance: 'asserted', verified_at: null, verified_by: null, evidence: null, recorded_at: '2026-02-03T08:00:00Z', recorded_by: 'Test clerk',
};

/** One dated record, written down on 3 February 2026 about something true since 1 January 2024. */
export const fact = (key, value, over = {}) => ({
    id: next++, fact_key: key, sensitive: KINDS.find((one) => one.key === key).sensitive, masked: false, source_note_masked: false, value, names: {},
    state: 'in_force', expiry: null, confidence: null, effective_from: '2024-01-01', effective_to: null, source_note: null,
    caused_by_act_id: null, replaced_by_id: null, withdrawn_at: null, closing_note: null, closing_note_masked: false, ...behind, ...over,
});

/** The same as somebody sees it who may not see a company's parties: every field there, none of it readable. */
export const masked = (one) => ({ ...one, masked: true, value: Object.fromEntries(Object.keys(one.value).map((key) => [key, '•••'])), names: {} });

export const place = (over = {}) => ({
    id: next++, kind: 'branch', kind_name: word('branch', 'Branch'), name: 'Example branch', name_ar: 'فرع (مثال)', jurisdiction_id: 1,
    jurisdiction: { id: 1, code: 'KW', level: 'country', name: 'Kuwait', name_ar: 'الكويت' }, country_code: 'KW', licence_number: null, address: null,
    warehouse_id: null, warehouse: null, warehouse_withheld: false, opened_on: '2020-01-01', closed_on: null, is_open: true, ...behind, ...over,
});

export const registration = (over = {}) => ({
    id: next++, kind: 'vat', kind_name: word('vat', 'Value added tax'), is_tax: true, number: 'EXAMPLE-VAT-1', status: 'active', status_name: word('active', 'Active'),
    jurisdiction_id: 1, jurisdiction: { id: 1, code: 'KW', level: 'country', name: 'Kuwait', name_ar: 'الكويت' }, authority_id: null, authority: null,
    registered_on: '2023-01-01', effective_from: '2023-01-01', effective_to: null, filing_period_days: null, filing_cycle: 'unknown',
    filing_frequency: null, filing_frequency_name: null, filing_periods_from: null,
    group_registration: false, mirror: null, notes: null, masked: false, withheld_because: null, ...behind, ...over,
});

/** `GET /legal/entities/{entity}/registrations`, read by somebody who keeps every kind of them unless a test says otherwise. */
export const registrations = (rows = [], over = {}) => ({
    data: rows,
    meta: {
        as_of: null, kinds: ['trade_licence', 'vat', 'withholding'], taxes: ['vat', 'withholding'], statuses: ['active', 'pending', 'suspended', 'deregistered', 'expired'],
        may: { keep: true, keep_taxes: true }, taxes_withheld_because: null, waiting: [], ...over,
    },
});

/* ── Decisions ───────────────────────────────────────────────────────────────────────── */

const decides = (key, sensitive, may, needs = [], more = []) => ({
    key, sensitive, required_particulars: needs.map(([one]) => one), optional_particulars: more.map(([one]) => one), may_cause: may, default_requirement: 'unknown',
    fields: [...needs.map((one) => field(one, true)), ...more.map((one) => field(one, false))],
});

/** The kinds of decision, as `GET /legal/governance-act-kinds` names them. */
export const decisionKinds = () => ({
    data: [
        decides('capital_change', true, ['share_capital'], [['direction', 'What changes', 'choice', [['increase', 'Increase']]], ['currency', 'Currency', 'currency']], [['new_amount', 'New amount', 'amount']]),
        decides('shareholder_meeting', true, [], [['business', 'What was decided', 'long_text']], [['agenda', 'Agenda', 'lines']]),
        decides('signatory_authority', true, [], [['scope', 'What it covers', 'long_text']], [['signs', 'Signs alone or together', 'choice', [['alone', 'Alone'], ['jointly', 'Together']]]]),
        decides('authority_revocation', true, [], [['what_was_revoked', 'What was revoked', 'long_text']]),
        decides('expansion_decision', false, [], [['target_jurisdiction', 'Place chosen', 'jurisdiction']]),
    ],
    meta: {
        bodies: ['board', 'shareholders_extraordinary'], decision_modes: ['meeting', 'written_resolution'], record_states: ['drafted', 'recorded', 'withdrawn', 'superseded'],
        outcomes: ['filed', 'registered', 'refused'], instruments: ['certificate', 'letter'], requirements: ['required', 'not_required', 'unknown'], sensitive_kinds: [], on_any: [],
    },
});

/** What a page says a decision has done in law, by how far it has come. */
const EFFECTS = {
    draft: 'A draft. It decides nothing.',
    awaiting_registration: 'This is our own record of a decision. It has no effect in law until the authority registers it.',
    registered: 'An authority has registered this. Its proof is below.',
    refused: 'An authority refused to register this. It has no effect in law.',
};
const STAGES = { drafted: ['draft', 'Draft'], recorded: ['recorded', 'On record here'], withdrawn: ['withdrawn', 'Taken back'], superseded: ['superseded', 'Replaced'] };

/** One decision in full. `effect` names one of the sentences above. */
export function act({ effect = 'awaiting_registration', record_state: state = 'recorded', ...over } = {}) {
    const [stage, name] = STAGES[state];

    return {
        id: 7, kind: 'capital_change', sensitive: true, masked: false, title: 'Raise the capital', title_ar: 'زيادة رأس المال', particulars: {}, record_state: state,
        stage: word(stage, name), effect: { state: effect, text: EFFECTS[effect], text_ar: `${EFFECTS[effect]} بالعربية` },
        decided_by_body: 'shareholders_extraordinary', body_detail: null, decision_mode: 'meeting', decided_on: '2026-11-20', decided_on_is_unknown: false,
        operative_from: null, operative_to: null, minute_reference: 'EXAMPLE-MIN-6', approval_id: null, asked: null, recorded_at: '2026-11-21T08:00:00Z',
        settled_reason: null, settled_at: null, default_requirement: 'required', may_cause: ['share_capital'], documents: [], registrations: [],
        details: [], meeting: null, requests: [], supersedes: null, ended_by: null, superseded_by: null, authorised_by: null, carried_out_by: [], outcome: null, ...over,
    };
}

/** What an authority did about a decision. */
export const proof = (over = {}) => ({
    id: 3, outcome: 'registered', standing: true, requirement: 'required', requirement_basis: null, external_party: 'Example Registry', filed_on: '2026-12-01',
    registered_on: '2026-12-10', authority_reference: 'EXAMPLE-REG-1', instrument_kind: 'certificate', evidence: null, withdrawn_at: null, withdrawal_reason: null, ...over,
});

/** `GET /legal/entities`, with the registered and the planned counted apart. */
export function companies(...rows) {
    const list = legalEntities(...rows);
    const planned = list.data.filter((row) => row.kind === 'planned').length;

    return {
        data: list.data.map((row) => ({
            source: 'odoo_linked', registration_number: null, tax_identification_number: null, entity_form: null, formation_date: null,
            dissolution_date: null, tax_residency_country: null, notes: null, ...row,
            source: row.source === 'recorded' ? 'odoo_linked' : row.source,
            company_links: row.company_links.map((link) => ({ odoo_connection_id: 1, connection_name: 'First server', verified_at: '2026-01-05T08:00:00Z', unlinked_at: null, reason: null, ...link })),
        })),
        meta: { ...list.meta, registered: list.data.length - planned, planned },
    };
}

const none = { data: [] };

/** What nobody was given in the books a company keeps here, as the server says it. */
const noBooksRights = { prepare: false, record: false, review: false, approve: false, export: false };

/** What the pages about company 1 ask for, answered with an empty record unless a test says otherwise. */
export function recordOf({ company = {}, facts = [], ...over } = {}) {
    const at = '/legal/entities/1';

    return {
        '/legal/entities': companies(company),
        '/legal/fact-keys': factKinds(),
        '/legal/governance-act-kinds': decisionKinds(),
        [`${at}/facts`]: { data: facts, meta: { as_of: null, history: true } },
        [`${at}/registrations`]: registrations(),
        [`${at}/form-of-company`]: { data: { as_of: '2026-12-22', recorded: null, place: null, asks: [], offered: [], unsettled: [] } },
        [`${at}/establishments`]: { data: [], meta: { warehouses: [] } },
        [`${at}/ownership`]: { data: { as_of: '2026-12-22', withheld: false, state: 'unknown', classes: [], chain: [], beneficial_owners: { state: 'unknown', owners: [] } } },
        [`${at}/capital`]: { data: { as_of: '2026-12-22', withheld: false, state: 'unknown', classes: [], history: [] } },
        [`${at}/authorities`]: none,
        [`${at}/governance-acts`]: none,
        [`${at}/governance-standing`]: { data: { existence: { ready: false, supported: false, act_id: null, proof_id: null, problems: ['no_incorporation_act'] }, lifecycle: {} }, meta: {} },
        [`${at}/calendar`]: { data: [], meta: { is_recorded: false, today: null, text: 'Nobody has recorded when the financial year opens.', text_ar: 'لم يدوّن أحد متى تبدأ السنة المالية.' } },
        [`${at}/lifecycle`]: { data: { kind: 'registered', status: 'active', formation: null, closing: null, cases: [], bank_openings: [] }, meta: { plans: [], note: null } },
        '/legal/tasks/people': { data: [{ id: 5, name: 'Test clerk' }] },
        [`${at}/successions`]: { data: [], meta: { structures: [] } },
        [`${at}/timeline`]: { data: { events: [], undated: [] }, meta: { total: 0, shown: 0 } },
        [`${at}/changes`]: { data: [], meta: { total: 0, current_page: 1, per_page: 25, last_page: 1, subjects: [] } },
        [`${at}/twin`]: twin(),
        [`${at}/books`]: { data: [], meta: { rights: noBooksRights, source: null, columns: [], account_types: [], note: null } },
        [`${at}/books/months`]: { data: [], meta: { year: 2026, years: [2026], currency: 'KWD', books: { read_from: 'odoo' }, rights: noBooksRights, quiet: [], accounts: [], accounts_in_all: 0, account_types: [] } },
        [`${at}/books/rights`]: { data: { people: [], grants: [], rule: { one_person_reviews_and_approves: false, because: null, said_by: null }, closed_accounts: null }, meta: { permissions: [], may_give: [], may_say_who_answers: false, accounts: [] } },
        [`${at}/books/records`]: { data: { mine: [], of_others: [], to_review: [], to_approve: [] } },
        [`${at}/books/completeness`]: { data: [], meta: { year: 2026, years: [2026], currency: 'KWD', rights: noBooksRights, expected: [], proposed: [], accounts: [] } },
        [`${at}/footprint`]: { data: { from: '2025-12-23', to: '2026-12-22', books: { linked: 0, to_confirm: 0, out_of_reach: 0 }, sides: [] } },
        [`${at}/documents`]: none,
        '/legal/jurisdictions': { data: [{ id: 1, code: 'KW', level: 'country', country_code: 'KW', name: 'Kuwait', name_ar: 'الكويت', parent: null }] },
        ...Object.fromEntries(Object.entries(over).map(([path, body]) => [path.startsWith('/') ? `${at}${path}` : path, body])),
    };
}

/* ── The overview ────────────────────────────────────────────────────────────────────── */

/** One section of the overview, and one thing it lacks. */
export const section = (key, name, state, over = {}) => ({ key, name, name_ar: `${name} بالعربية`, state, on_record: 0, to_check: 0, not_recorded: 0, falls_short: 0, findings: [], facts: [], proposed: 0, ...over });
export const lack = (about, because, text, over = {}) => ({ section: 'x', about, state: 'unknown', because, rows: 0, ids: [], name: about, name_ar: `${about} بالعربية`, text, text_ar: `${text} بالعربية`, ...over });

/** `GET …/twin`, with nothing known until a test says so. */
export function twin({ sections = [], position = {}, obligations = {}, records = {}, record = {}, ...over } = {}) {
    return {
        data: {
            as_of: '2026-12-22', entity: { id: 1 },
            record: { state: 'unknown', asked: 20, on_record: 3, to_check: 0, not_recorded: 0, falls_short: 0, ...record },
            sections: [
                section('activities', 'What it does and for whom', 'unknown', { compared: { actual: [], licensed_only: [] } }), ...sections,
            ],
            obligations: { on_record: 0, counts: {}, next_due_on: null, places_without_rules: [], unanswered: 0, ...obligations },
            position: { figures: [], tax: null, companies_counted: 0, companies_to_confirm: 0, own_books: { state: 'none' }, ...position },
            evidence: { with_a_paper: 0, checked: 0, recorded: 3, proposed_by_a_model: 0 },
            records: { legal_entity: [{ id: 1, name: 'Example Trading' }], erp_company: [], branch: [], establishment: [], warehouse: [], tax_registration: [], planned_scenario: [], ...records },
            ...over,
        },
    };
}

/** The refusal of one field, as the server words it. */
export const refusal = (...reasons) => new Response(JSON.stringify({
    message: 'It was not saved.', message_ar: 'لم يُحفظ.', problems: reasons.map(([code]) => code),
    details: reasons.map(([code, text]) => ({ code, en: text, ar: `${text} (بالعربية)` })),
}), { status: 422 });
