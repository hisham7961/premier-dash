/*
 * Answers of the pages about duties, as the server sends them. Every name and date is invented.
 */

/** A code with its sentence in both languages. */
export const worded = (code, en, ar = `جملة ${code}`) => ({ code, en, ar });

const LABELS = {
    compliant: 'Compliant', pending: 'Pending', at_risk: 'At risk', non_compliant: 'Non-compliant',
    unknown: 'Unknown', not_applicable: 'Not applicable', under_review: 'Under review',
};

export const place = (over = {}) => ({ id: 1, code: 'KW', name: 'Kuwait', name_ar: 'الكويت', ...over });

/** What a status rests on. */
export const proof = (over = {}) => ({
    id: 1, kind: 'filing_receipt', shows: 'fulfilment', provenance: 'observed', occurred_on: '2026-07-22', valid_until: null,
    standing: worded('stands', 'Accepted, and still proves it.', 'مقبول، وما زال يُثبت الوفاء.'),
    freshness: { age_days: 153, days_left: null, running_out: false },
    review_state: 'accepted', reviewed_by: 'Example reviewer', reviewed_at: '2026-07-23T08:00:00+00:00', accepted_by_its_recorder: false,
    ...over,
});

/** One line of the status report. */
export const dutyRow = (over = {}) => ({
    id: 16, title: { en: 'Sales tax return (example)', ar: 'إقرار ضريبة المبيعات (مثال)' }, topic: 'value_added_tax',
    jurisdiction: place(), period_key: '2026-Q3', due_on: '2026-10-30', due_timezone: 'Asia/Kuwait',
    lifecycle_state: 'assigned', applicability: 'yes', owner: 'Example owner',
    status: 'pending', label: { en: LABELS[over.status ?? 'pending'], ar: 'حالة' },
    because: worded('nothing_shows_it_was_met_yet', 'The duty applies and nothing accepted shows yet that it was met.'),
    since: '2026-12-22T08:00:00+00:00', worked_out_status: 'pending', worked_out_because: null, override: null,
    rule_version: { id: 4711, legal_rule_id: 9, version_label: '2026.01', status: 'active', effective_from: '2026-01-01', effective_to: null },
    rule_approval_state: worded('in_force', 'Approved, and in force for this period.', 'معتمدة ونافذة في هذه الفترة.'),
    rests_on: null, evidence_awaiting: 0, missing: [],
    ...over,
});

const NOBODY = {
    count: 0, listed: 0, items: [],
    what_it_is: { en: 'Duties that were shown not to be met.', ar: 'التزامات ظهر أنها لم تُستوفَ.' },
};

export const finding = (over = {}) => ({
    kind: 'obligation', id: 16, legal_entity: { id: 1, name: 'First Trading', name_ar: 'الأولى للتجارة' }, jurisdiction: 'KW', place: place(),
    title: { en: 'Sales tax return (example)', ar: 'إقرار ضريبة المبيعات (مثال)' }, period_key: '2026-Q3', due_on: '2026-10-30',
    since: '2026-12-22T08:00:00+00:00', because: worded('accepted_evidence_shows_it_was_not_met', 'Accepted evidence shows that the duty was not met.'),
    rule_version_id: 4711, ...over,
});

export const findings = (...items) => ({ ...NOBODY, count: items.length, listed: items.length, items });

export const counts = (over = {}) => ({
    total: 0, applicable: 0, compliant: 0, pending: 0, at_risk: 0, non_compliant: 0, unknown: 0, not_applicable: 0, under_review: 0, uncovered: 0, ...over,
});

/** `GET /legal/status/{entity}` */
export function statusReport({ rows = [dutyRow()], score, meta = {}, ...over } = {}) {
    const tally = counts({ total: rows.length });
    rows.forEach(({ status }) => { tally[status] += 1; });
    tally.applicable = rows.length - tally.not_applicable;

    return {
        data: {
            confirmed_critical: findings(),
            legal_entity: { id: 1, name: 'First Trading', name_ar: 'الأولى للتجارة' },
            today: '2026-12-22', timezone: { zone: 'Asia/Kuwait', from: 'the_jurisdiction' },
            counts: tally,
            score: score ?? {
                state: 'ok', value: '50.00',
                meta: { method: { how_this_was_measured: { en: 'Every duty counts the same.', ar: 'لكل التزام الوزن نفسه.' } } },
            },
            topics: [...new Set(rows.map(({ topic }) => topic))],
            total: rows.length, rows,
            missing: { obligations_unknown: 0, obligations_undated: 0, pieces_missing: 0, items: [] },
            uncovered: { year: { from: '2026-01-01', to: '2026-12-31' }, jurisdictions: [], obligations: [], subjects_uncovered: 0, note: { en: 'Nobody has approved a rule here, so nothing can be said about it.', ar: 'لم يعتمد أحد قاعدة هنا.' } },
            ...over,
        },
        meta: {
            labels: LABELS, near_days: 14, running_out_days: 30, limit: 200, rule_trust: {},
            boundary: { en: 'At risk is not a breach.', ar: 'معرّض للمخالفة لا يعني مخالفًا.' },
            steps: [], ...meta,
        },
    };
}

/** `GET /legal/status`: a line an entity. */
export const everyEntity = (...entities) => ({
    data: {
        confirmed_critical: findings(),
        entities: (entities.length > 0 ? entities : [{}]).map((one, index) => ({
            id: index + 1, name: 'First Trading', name_ar: 'الأولى للتجارة', planned: false, confirmed: 0,
            counts: counts({ total: 1, applicable: 1, pending: 1 }), score: { state: 'ok', value: '0.00' }, ...one,
        })),
    },
});

export const piece = (over = {}) => ({
    stops: 'applicability', input: 'staff', fact_key: 'employee_count', derived_key: null, called: null,
    why: worded('nobody_recorded_it', 'Nobody has recorded this for the entity.', 'لم يسجّل أحد هذه المعلومة للكيان.'),
    remediation: { ...worded('record_it', 'Record it on the entity, with where it came from.', 'سجّلها على الكيان مع ذكر مصدرها.'), path: '/legal/entities/1/who' },
    ...over,
});

/** `GET /legal/obligations/{id}` */
export function wholeDuty({ meta = {}, status = {}, ...over } = {}) {
    const row = dutyRow();
    const standing = {
        status: row.status, label: row.label, because: row.because, since: row.since, worked_out_status: row.status,
        worked_out_because: row.because, override: null, rule_version: row.rule_version, rule_approval_state: row.rule_approval_state, ...status,
    };

    return {
        data: {
            id: 16, legal_entity_id: 1, legal_entity: 'First Trading', legal_entity_ar: 'الأولى للتجارة',
            jurisdiction_id: 1, jurisdiction: 'KW', jurisdiction_name: 'Kuwait', jurisdiction_name_ar: 'الكويت',
            title: row.title, topic: row.topic, origin: 'derived', period_key: '2026-Q3', applicability: 'yes',
            applies_because: worded('its_conditions_are_met', 'What is recorded about this entity meets the conditions of the rule.', 'ما هو مسجّل يستوفي شروط القاعدة.'),
            compliance_status: standing.status, lifecycle_state: 'in_progress', status: standing,
            due_on: '2026-12-31', due_timezone: 'Asia/Kuwait', is_overdue: false,
            due_from: { anchor: worded('period_end', 'The end of the period', 'نهاية الفترة'), on: '2026-09-30' },
            due_by_rule: { id: 8, key: 'vat.return.due', title: 'Date of the return', title_ar: 'موعد الإقرار' },
            due_by_version: { id: 81, legal_rule_id: 8, version_label: '2026.02', status: 'active', effective_from: '2026-01-01', effective_to: null },
            due_day: { day: { ...worded('working', 'Working day', 'يوم عمل'), holiday: null }, moved_from: null, says: null },
            no_due_date_because: null, manual_provenance: null, closure_reason: null, recorded_by: null,
            owner: null, owner_id: null, missing: [], evidence: [], overrides: [], escalations: [], assignees: [],
            next_steps: ['submitted'], exceptions: [],
            contributions: [{
                id: 1, rule: { id: 9, key: 'vat.return', title: 'Sales tax return (example)', title_ar: 'إقرار ضريبة المبيعات (مثال)' },
                rule_version: row.rule_version, applicability: 'yes',
                applies_because: worded('its_conditions_are_met', 'What is recorded about this entity meets the conditions of the rule.'),
                sources: [{ article_note: 'Article 3', source_version: { id: 21, legal_source_id: 21, source: { id: 21, name: 'Example sales tax law', name_ar: 'قانون ضريبة المبيعات (مثال)' }, version_label: '7 of 2025', status: 'accepted' } }],
            }],
            ...over,
        },
        meta: {
            today: '2026-12-22',
            evidence_kinds: ['filing_receipt', 'document', 'source_version', 'transaction', 'attestation', 'external_reference'],
            evidence_provenances: ['observed', 'asserted', 'ai_extracted', 'verified'],
            evidence_shows: ['fulfilment', 'failure'],
            override_may_say: ['pending', 'at_risk', 'non_compliant', 'unknown', 'under_review'],
            boundary: { en: 'At risk is not a breach.', ar: 'معرّض للمخالفة لا يعني مخالفًا.' },
            rule_trust: { verification: worded('unverified', 'Nobody has compared it with the official text.', 'لم يقارنه أحد بالنص الرسمي.'), is_stale: false, has_undecided_change: false, sources: [] },
            ...meta,
        },
    };
}

/** A piece of evidence as the duty's own page shows it. */
export const evidence = (over = {}) => ({
    ...proof(), reference: 'EXAMPLE-RECEIPT-1', description: null, recorded_at: '2026-07-22T08:00:00.000000Z', recorded_by: 'Example owner',
    review_note: null, version: 1, replaces_id: null, legal_document_id: null, document: null, transaction: null, reference_is_a_number: false, is_independent: true, legal_hold: false, legal_hold_reason: null, legal_hold_by: null,
    ...over,
});

export const evaluation = (over = {}) => ({
    id: 5, sequence: 1, evaluated_at: '2026-12-22T08:00:00+00:00', judged_on: '2026-12-22', cause: 'scheduled', caused_by: null,
    applicability: 'yes', status: 'pending', worked_out_status: 'pending',
    because: worded('nothing_shows_it_was_met_yet', 'The duty applies and nothing accepted shows yet that it was met.'),
    due_on: '2026-12-31', rule_version_id: 4711, rule_version: '2026.01', ...over,
});
