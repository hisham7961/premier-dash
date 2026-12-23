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
        may_end_categories: ['commercial_licence', 'contract', 'unclassified'],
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
    removal_waits_for: null, bytes_discarded_at: null, bytes_available: true, may_download: true,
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
        withheld_count: 0, not_searched_count: 0, without_words_count: 0, parties_visible: true,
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
    decided_by: null, decided_at: null, rejection_reason: null, ...over,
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
        legal_hold_by: null, retirement: null, past_holds: [], renewal: null,
        version_chain: [{ id: 1, version: 1, state: 'active', recorded_at: '2026-12-22T09:00:00+00:00', superseded_at: null }],
        readings: [reading()], values: [], clauses: [], clauses_looked_for: [], links: [],
        relied_on_for: { entries: [], withheld: 0 }, same_file_as: [],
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

/* ── Letters ──────────────────────────────────────────────────────────────────────────── */

export const letterWords = () => ({
    data: {
        directions: ['incoming', 'outgoing'],
        classifications: ['information_request', 'penalty_notice', 'other'],
        classification_labels: {
            information_request: both('Information request', 'طلب معلومات'),
            penalty_notice: both('Penalty notice', 'إشعار غرامة'),
            other: both('Other', 'أخرى'),
        },
        severities: ['critical', 'high', 'medium', 'low', 'none'],
        severity_labels: {
            critical: both('Critical', 'حرجة'), high: both('High', 'عالية'), medium: both('Medium', 'متوسطة'),
            low: both('Low', 'منخفضة'), none: both('None', 'لا شيء'),
        },
        states: ['internal_draft', 'approved', 'sent', 'received', 'rejected', 'accepted', 'closed', 'withdrawn'],
        state_labels: {
            internal_draft: both('Internal draft', 'مسوّدة داخلية'), approved: both('Approved', 'مُعتمدة'), sent: both('Sent', 'مُرسلة'),
            received: both('Received', 'مُستلمة'), rejected: both('Rejected', 'مرفوضة'), accepted: both('Accepted', 'مقبولة'),
            closed: both('Closed', 'مغلقة'), withdrawn: both('Withdrawn', 'مسحوبة'),
        },
        external_states: ['sent', 'received', 'rejected', 'accepted'],
        due_soon_days: 14,
    },
    meta: { transmission: 'blocked', note: 'This platform does not send official replies.', note_ar: 'لا ترسل هذه المنصة الردود الرسمية.' },
});

/** Where a letter stands in time: `due('2027-01-09', 18)`, or `due(null, null, 'not_read')`. */
export const due = (on, days, position = days < 0 ? 'overdue' : 'due', over = {}) => ({
    position, on, zone: on ? 'Asia/Kuwait' : null, counted: null,
    days_remaining: days === null ? uncounted : { state: 'ok', value: days }, ...over,
});

/** A row of the inbox. */
export const letterRow = (over = {}) => ({
    id: 1, legal_entity_id: 1, company_id: null, jurisdiction_id: 1, authority_id: 2, jurisdiction: PLACE, authority: AUTHORITY,
    direction: 'incoming', classification: 'information_request', subject: 'Audited statements', subject_ar: 'القوائم المدققة',
    authority_reference: 'EX/2026/0412', masked: false, received_on: '2026-12-19', issued_on: '2026-12-16',
    requested_action: 'Please provide the audited statements.', requested_action_ar: null,
    requested_action_places: [{ page: 2, line: 1 }], requested_action_reviewed_at: '2026-12-20T09:00:00+00:00', demand_actionable: true,
    response_due_state: 'computed_from_receipt', response_due_at: '2027-01-09T00:00:00+00:00', response_due_zone: 'Asia/Kuwait',
    response_due_places: [{ page: 2, line: 3 }], response_due_reviewed_at: '2026-12-20T09:00:00+00:00', deadline_actionable: true,
    deadline: due('2027-01-09', 18, 'due', { counted: { days: 21, day_type: 'unstated', runs_from: 'receipt', from: '2026-12-19' } }),
    answered: false, stated_amount: null, stated_amount_withheld: false,
    severity: 'low', severity_reason: 'Graded from the kind of letter.', severity_reason_ar: 'قُدِّرت من نوع الرسالة.',
    state: 'received', legal_document_id: 12, replies_to_id: null, ...over,
});

const waiting = ({ id, legal_entity_id, authority, subject, subject_ar, masked, deadline, severity }) => (
    { id, legal_entity_id, authority, subject, subject_ar, masked, deadline, severity });

/** The inbox's answer. `next` is the letter to answer first. */
export const letters = (rows, { summary = {}, next = null, ...meta } = {}) => ({
    data: rows,
    meta: {
        legal_entity_id: 1, total: rows.length, per_page: 25, current_page: 1, last_page: 1,
        withheld_count: 0, not_searched_count: 0, without_words_count: 0, parties_visible: true, transmission: 'blocked',
        summary: { total: rows.length, unanswered: rows.length, overdue: 0, due_soon: 0, deadline_not_settled: 0, replies_in_preparation: 0, ...summary },
        next_to_answer: next && waiting(next),
        ...meta,
    },
});

export const mailboxes = (rows = [], over = {}) => ({
    data: rows,
    meta: {
        connected: false, blocked_by: 'not_connected:mailbox', may_authorise: true,
        note: 'No mail service is connected.', note_ar: 'لا توجد خدمة بريد مرتبطة.', ...over,
    },
});

/** What every page about letters asks for besides its own. */
export const aroundLetters = { ...aroundPapers, '/legal/correspondence-vocabulary': letterWords(), '/legal/mailboxes': mailboxes() };

/** One saved version of our answer, as the letter carries it. */
export const answerDraft = (over = {}) => {
    const { versions, ...latest } = {
        version: 1, method: 'written', author: 'Example officer', by_the_officer: false, authored_at: '2026-12-21T09:00:00+00:00', text_sha256: 'cd'.repeat(32),
        unsupported: 0, gaps: 0, masked: false,
        paragraphs: [
            { kind: 'wording', text: 'With reference to your letter.', text_ar: 'بالإشارة إلى كتابكم.', rests_on: [], supported: null, unsupported_because: [] },
            {
                kind: 'statement', text: 'Our licence is enclosed.', text_ar: 'نرفق رخصتنا.', supported: true, unsupported_because: [],
                rests_on: [{ kind: 'document', document_id: 1, version: 1, sha256: 'ab'.repeat(32), page: 1, line: 2, quote: 'Licence No: EX-1234567', title: 'Trade licence', title_ar: 'الرخصة التجارية' }],
            },
        ],
        ...over,
    };
    const { version, method, author, by_the_officer, authored_at, unsupported, gaps } = latest;

    return { ...latest, versions: versions ?? [{ version, method, author, by_the_officer, authored_at, unsupported, gaps }] };
};

/** What somebody was asked to approve, as the letter carries it. */
export const askedApproval = (over = {}) => ({
    id: 19, operation: 'legal.correspondence.send', status: 'pending', payload_digest: 'ef'.repeat(32), covers_this_letter: true,
    requested_by: 'Example officer', requested_at: '2026-12-21T10:00:00+00:00', request_note: 'Checked against the licence.',
    decided_by: null, decided_at: null, decision_note: null, expires_at: null, has_lapsed: false, consumed_at: null,
    may_decide: false, needs_a_recent_password: true, ...over,
});

/** A letter from an authority as its own page gets it. */
export const letter = (over = {}) => {
    const row = letterRow(over);

    return {
        data: {
            ...row,
            requirements: [], checklist: { required: 0, satisfied: 0, missing: 0, outstanding: 0, complete: null },
            draft: null, approval: null, enclosures: [], tasks: [], evidence: [],
            letters: [{ id: row.id, direction: row.direction, state: row.state, subject: row.subject, subject_ar: row.subject_ar, replies_to_id: row.replies_to_id }],
            timeline: [{ kind: 'moved', correspondence_id: row.id, at: '2026-12-19T08:00:00+00:00', by: 'Owner', from: null, to: 'received', approval_id: null, proof_kind: 'document', proof_document_id: 12, proof_received_on: null }],
            next_deadline: null, history: [], available_transitions: ['rejected', 'accepted', 'closed'], transmission: 'blocked',
            paper: row.legal_document_id === null ? null : {
                document: paperRow({ id: 12, classification: 'government_correspondence', title: row.subject, title_ar: row.subject_ar }),
                reading: reading(),
                demands: [readClause({ id: 9, clause: 'demand', quote: 'Please provide the audited statements.', cited_page: 2, cited_line: 1 })],
                deadlines: [readValue({ id: 26, key: 'document_period', kind: 'response', value: { days: 21, day_type: 'unstated', runs_from: 'receipt' }, quote: 'Please reply within 21 days of receipt.', cited_page: 2, cited_line: 3 })],
                amounts: [],
            },
            ...over,
        },
    };
};

/** Our answer to letter 1, as its own page gets it. */
export const ourLetter = (over = {}) => letter({
    id: 2, direction: 'outgoing', subject: 'Reply: Audited statements', subject_ar: 'رد: القوائم المدققة', state: 'internal_draft',
    replies_to_id: 1, legal_document_id: null, received_on: null, issued_on: null, severity: null, severity_reason: null, severity_reason_ar: null,
    requested_action: null, requested_action_places: [], requested_action_reviewed_at: null, response_due_state: 'unknown', response_due_at: null,
    response_due_reviewed_at: null, deadline: due(null, null, 'not_ours'), draft: answerDraft(),
    letters: [
        { id: 1, direction: 'incoming', state: 'received', subject: 'Audited statements', subject_ar: 'القوائم المدققة', replies_to_id: null },
        { id: 2, direction: 'outgoing', state: over.state ?? 'internal_draft', subject: 'Reply: Audited statements', subject_ar: 'رد: القوائم المدققة', replies_to_id: 1 },
    ],
    timeline: [], next_deadline: { correspondence_id: 1, deadline: due('2027-01-09', 18) },
    available_transitions: ['approved', 'withdrawn'],
    ...over,
});
