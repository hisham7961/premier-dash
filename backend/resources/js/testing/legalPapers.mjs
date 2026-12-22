/*
 * Papers and what a page about them asks for, in the shapes the server sends. Everything in them is
 * invented.
 */
import { legalEntities, unavailable } from './legal.mjs';

const both = (en, ar) => ({ en, ar });

export const documentWords = (over = {}) => ({
    data: {
        categories: ['commercial_licence', 'contract', 'audit_report', 'unclassified'],
        category_labels: {
            commercial_licence: both('Commercial licence', 'رخصة تجارية'),
            contract: both('Contract', 'عقد'),
            audit_report: both('Audit report', 'تقرير تدقيق'),
            unclassified: both('Unclassified', 'غير مصنَّف'),
        },
        expirable_categories: ['commercial_licence'],
        sensitive_categories: ['contract'],
        states: ['active', 'superseded', 'retired'],
        expiry_positions: ['lapsed', 'lapsing', 'current', 'unknown'],
        default_expiry_window_days: 60,
        clause_labels: {
            auto_renewal: both('Automatic renewal', 'تجديد تلقائي'),
            penalty: both('Penalty', 'شرط جزائي'),
            termination: both('Termination', 'إنهاء العقد'),
        },
        risky_clauses: ['penalty'],
        link_kinds: ['obligation', 'correspondence'],
        accepted_extensions: ['pdf', 'png'],
        max_bytes: 10485760,
        ...over,
    },
});

export const AUTHORITY = { id: 2, jurisdiction_id: 1, name: 'Example Commercial Registry', name_ar: 'السجل التجاري المثال' };
const PLACE = { id: 1, name: 'Kuwait', name_ar: 'الكويت' };

const uncounted = unavailable('not_yet_measured', 'Awaiting review.', 'بانتظار المراجعة.');

/** Where a paper stands in time: `ends('2027-01-31', 40)`, `ends('2026-12-10', -12)`, or `ends()`. */
export function ends(on = null, days = null, over = {}) {
    let position = 'unknown';
    if (days !== null) position = days < 0 ? 'lapsed' : days <= 60 ? 'lapsing' : 'current';

    return {
        expires_on: on, window_days: 60, provenance: on ? 'verified' : null, proposed: false, renewal_obligation: null,
        position, days_remaining: days === null ? uncounted : { state: 'ok', value: String(days) },
        note: '', note_ar: '', ...over,
    };
}

/** A row of the register. */
export const paperRow = (over = {}) => ({
    id: 1, legal_entity_id: 1, jurisdiction_id: 1, authority_id: 2,
    classification: 'commercial_licence', classification_is_suggested: false,
    title: 'Trade licence', title_ar: 'الرخصة التجارية', reference: 'EX-1234567', masked: false,
    issued_on: '2026-01-31', expires_on: '2027-01-31', expiry_provenance: 'verified', expiry_is_authoritative: true,
    version: 1, supersedes_id: null, superseded_by_id: null, state: 'active',
    legal_hold: false, legal_hold_reason: null, legal_hold_reason_withheld: false, legal_hold_at: null, retain_until: null,
    bytes_discarded_at: null, bytes_available: true, may_download: true,
    sha256: 'ab'.repeat(32), original_name: 'licence.pdf', bytes: 1400000,
    extraction_state: 'extracted', scan_state: 'not_scanned', encrypted_at_rest: true, content_flags: [],
    jurisdiction: PLACE, authority: AUTHORITY, expiry: ends('2027-01-31', 40), to_check: 0,
    ...over,
});

/** The register's answer. */
export const papers = (rows, { summary = {}, ...meta } = {}) => ({
    data: rows,
    meta: {
        legal_entity_id: 1, total: rows.length, per_page: 25, current_page: 1, last_page: 1,
        withheld_count: 0, not_searched_count: 0, parties_visible: true,
        summary: { total: rows.length, current: rows.length, lapsed: 0, lapsing: 0, awaiting_review: 0, on_hold: 0, ...summary },
        ...meta,
    },
});

const reading = (over = {}) => ({
    version: 1, state: 'extracted', failure: null, reader: 'pdf', reader_version: '2', recogniser: null, recogniser_version: null,
    pages: 1, characters: 172, truncated: false, read_at: '2026-12-22T09:00:00+00:00', ...over,
});

/** One thing read off a paper. */
export const readValue = (over = {}) => ({
    id: 5, key: 'document_identifier', kind: 'licence', value: { number: 'EX-1234567' }, value_sha256: '5a'.repeat(32), masked: false,
    state: 'proposed', confidence: '0.9000', extraction_version: 1,
    quote: 'Licence No: EX-1234567', quote_withheld: false, cited_page: 1, cited_line: 2, cited_section: null,
    decided_by: null, decided_at: null, ...over,
});

/** One clause a paper was searched for. */
export const readClause = (over = {}) => ({
    id: 8, clause: 'auto_renewal', risky: false, found: true, stated_on: '2027-07-10', stated_days: 90,
    review_state: 'proposed', review_note: null, reviewed_by: null, reviewed_at: null, extraction_version: 1,
    legal_obligation_id: null, obligation_due_on: null,
    quote: 'This Agreement renews unless either party gives 90 days notice.', quote_withheld: false,
    cited_page: 1, cited_line: 8, cited_section: '1.2', ...over,
});

/** One paper as its own page gets it. */
export const paper = ({ file = {}, ...over } = {}) => ({
    data: {
        ...paperRow(),
        file: file && {
            state: 'extracted', readable: true, sentence: 'The text was read.', warnings: [],
            scan: { state: 'not_scanned', engine: null, at: null, sentence: 'This file was not scanned for malware.' }, ...file,
        },
        legal_hold_by: null, renewal: null,
        version_chain: [{ id: 1, version: 1, state: 'active', recorded_at: '2026-12-22T09:00:00+00:00', superseded_at: null }],
        readings: [reading()], values: [], clauses: [], clauses_looked_for: [], links: [], same_file_as: [],
        access_history: [],
        ...over,
    },
});

/** What every page about papers asks for besides its own. */
export const aroundPapers = {
    '/legal/entities': legalEntities(),
    '/legal/document-vocabulary': documentWords(),
    '/legal/authorities': { data: [AUTHORITY] },
    '/legal/jurisdictions': { data: [{ ...PLACE, code: 'KW', level: 'country' }] },
};
