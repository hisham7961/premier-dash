/*
 * What the server says about a compliance area, in the least a page can be drawn from.
 *
 * The shapes are the server's own; the words are invented. A test names only what it is about.
 */

const statusCounts = (over = {}) => ({ unknown: 0, needs_review: 0, met: 0, not_met: 0, blocked: 0, not_applicable: 0, ...over });
const entryCounts = (over = {}) => ({ live: 0, expired: 0, expiring: 0, not_counted: 0, ended: 0, ...over });

export const UNDECIDED = { state: 'unknown', basis: 'Nothing on record decides this yet.', basis_ar: 'لا يوجد في السجل ما يحسم ذلك بعد.', evidence: [] };
export const RULED = { state: 'applicable', basis: 'An approved rule applies: Example rule.', basis_ar: 'تنطبق قاعدة معتمدة: قاعدة تجريبية.', evidence: ['rule_version:12'] };

/** One area as the index and its own page both say it. */
export const area = ({ requirements, entries, waiting, ...over } = {}) => ({
    key: 'licences_permits', label: 'Licences and permits', label_ar: 'الرخص والتصاريح',
    about: 'What the business is allowed to do.', about_ar: 'ما يُسمح للمنشأة به.',
    workspaces: ['controls'], serves_every_entity: false, record_kinds: ['permit'], panels: ['required_and_held'],
    permitted: true, required_permission: 'legal.view', applicability: RULED,
    standing: { requirements: statusCounts(requirements), entries: entryCounts(entries), waiting: { names: 0, faults: 0, ...waiting } },
    ...over,
});

/** An area this reader may not open: that it exists, and nothing of what is in it. */
export const closedArea = (over = {}) => ({
    ...area({ permitted: false, required_permission: 'legal.view_sensitive_parties', applicability: null, ...over }), standing: null,
});

export const areas = (...modules) => ({
    data: { legal_entity_id: 1, modules, decided_share: { state: 'estimated', value: '5.26' } },
    meta: {
        absence_note: 'An area with nothing in it says so.', absence_note_ar: 'المجال الذي لا شيء فيه يذكر ذلك.',
        applicability_note: 'An area nobody researched is not known.', applicability_note_ar: 'المجال الذي لم يبحثه أحد غير معروف.',
    },
});

const words = (list) => list.map(([value, label, labelAr]) => ({ value, label, label_ar: labelAr }));

export const WORDS = {
    source_classes: words([
        ['statute', 'Law', 'قانون'], ['contract', 'Contract', 'عقد'], ['platform_rule', 'Platform rule', 'قاعدة منصة'],
        ['internal_policy', 'Our own policy', 'سياسة داخلية'], ['guidance', 'Guidance, not binding', 'إرشاد غير ملزم'],
    ]),
    statuses: words([
        ['unknown', 'Not assessed', 'لم يُقيَّم'], ['needs_review', 'Needs review', 'يحتاج مراجعة'], ['met', 'Met', 'مستوفى'],
        ['not_met', 'Not met', 'غير مستوفى'], ['blocked', 'Blocked', 'متوقف'], ['not_applicable', 'Does not apply', 'لا ينطبق'],
    ]),
    applicability: words([['applies', 'Applies', 'ينطبق'], ['does_not_apply', 'Does not apply', 'لا ينطبق'], ['undecided', 'Not known whether it applies', 'لا يُعرف إن كان ينطبق']]),
    platforms: words([['apple', 'Apple App Store', 'متجر تطبيقات Apple'], ['google', 'Google Play', 'متجر Google Play']]),
};

const SOURCES = {
    statute: { rule_version_id: 12, rule_version: '2026.01', effective_from: '2026-01-01', obligation_id: null, citations: [{ source: 'Example Gazette', source_ar: 'الجريدة التجريبية', version: '2026.01', article: 'Article 4' }] },
    contract: { counterparty: 'Example Hosting Ltd', counterparty_withheld: false, document: { id: 7, title: 'Hosting agreement', title_ar: 'اتفاقية الاستضافة' }, document_version: 1, clause: '8.2' },
    platform_rule: { platform: 'apple', document_reference: 'example-guideline-5', document_title: 'Example guideline', document_version: '7', document_dated_on: null, document_retrieved_on: '2026-12-01' },
    internal_policy: { approved_by_name: 'Example Board', approved_on: '2026-11-01', policy: null },
    guidance: { issuer: 'Example Association' },
};

/** One thing that is asked of the business. */
export const requirement = ({ source_class: asks = 'statute', status = 'unknown', applicability = 'applies', ...over } = {}) => ({
    id: 2, module: 'licences_permits', title: 'Hold a storage permit', title_ar: 'حيازة تصريح تخزين',
    source_class: asks, source_label: labelIn(WORDS.source_classes, asks), source_label_ar: labelIn(WORDS.source_classes, asks, 'label_ar'),
    binding: asks !== 'guidance', origin: asks === 'statute' ? 'derived' : 'entered', about: null,
    jurisdiction: { id: 1, name: 'Kuwait', name_ar: 'الكويت' }, activity_codes: [],
    applicability, applicability_label: labelIn(WORDS.applicability, applicability), applicability_label_ar: labelIn(WORDS.applicability, applicability, 'label_ar'),
    applicability_reason: 'An approved rule applies to this business.', applicability_reason_ar: 'تنطبق قاعدة معتمدة على هذه المنشأة.',
    missing_facts: null, missing_facts_ar: null,
    status, status_label: labelIn(WORDS.statuses, status), status_label_ar: labelIn(WORDS.statuses, status, 'label_ar'), status_reason: null, status_reason_ar: null,
    owner: null, due_on: null, due_is_set_by_law: false, last_reviewed_on: null, next_review_on: null,
    source: SOURCES[asks],
    controls: { state: 'unknown', label: 'No control is linked, so this is not known', label_ar: 'لا يوجد ضابط مرتبط، فالأمر غير معروف', controls: [] },
    retired_at: null, retired_because: null, retired_because_ar: null,
    ...over,
});

/** The same with what only its own page says. */
export const requirementPage = (over = {}) => ({
    data: { ...requirement(over), module_label: 'Licences and permits', module_label_ar: 'الرخص والتصاريح', detail: null, detail_ar: null, evidence: [], assessments: [], work: [], runs: [], ...over },
    meta: { legal_entity_id: 1, words: WORDS },
});

function labelIn(list, value, key = 'label') {
    return list.find((one) => one.value === value)?.[key] ?? value;
}

/** How each kind of thing that asks stands, counted the way the server does. */
export const bySource = (rows) => WORDS.source_classes
    .map(({ value, label, label_ar: labelAr }) => ({ value, label, labelAr, of: rows.filter((row) => row.source_class === value && row.retired_at === null) }))
    .filter(({ of }) => of.length > 0)
    .map(({ value, label, labelAr, of }) => ({
        source_class: value, label, label_ar: labelAr, total: of.length,
        by_status: statusCounts(Object.fromEntries(WORDS.statuses.map((one) => [one.value, of.filter((row) => row.status === one.value).length]))),
    }));

export const requirements = (...rows) => ({
    data: rows,
    meta: { legal_entity_id: 1, count: rows.length, total: rows.length, by_source: bySource(rows), by_status: statusCounts(), words: WORDS },
});

const field = (key, type, label, labelAr, over = {}) => ({
    key, type, label, label_ar: labelAr, required: false, completes: false, personal: false, record_kind: null, help: null, help_ar: null, options: [], ...over,
});

/** A register as the server declares it: here the one licences are kept in. */
export const permits = ({ entries, ...over } = {}) => ({
    key: 'permit', module: 'licences_permits', label: 'Licence or permit', label_ar: 'رخصة أو تصريح', plural: 'Licences and permits', plural_ar: 'الرخص والتصاريح',
    about: 'A permission an authority gave.', about_ar: 'إذن منحته جهة رسمية.', parent: null,
    names_people: false, versioned: false, decided: false, expires: true, has_a_clock: false, needs_an_applicable_rule: false, in_one_country: false, extractable: false,
    notices: [], holds_personal_data: false,
    statuses: words([['active', 'In use', 'قيد الاستخدام'], ['retired', 'No longer used', 'لم يعد مستخدماً']]),
    dates: { ends_on: { label: 'Expires on', label_ar: 'تاريخ الانتهاء' } },
    fields: [
        field('permit_type', 'choice', 'Type', 'النوع', { required: true, options: words([['trade_licence', 'Trade licence', 'رخصة تجارية'], ['storage', 'Storage permit', 'تصريح تخزين']]) }),
        field('permit_number', 'text', 'Permit number', 'رقم التصريح', { completes: true }),
        field('starts_on', 'date', 'Valid from', 'ساري من'),
        field('ends_on', 'date', 'Expires on', 'تاريخ الانتهاء', { completes: true }),
    ],
    ...entryCounts(entries),
    ...over,
});

/** One entry of that register. */
export const permit = ({ values = {}, ...over } = {}) => {
    const held = { permit_type: 'trade_licence', permit_number: 'TL-7', starts_on: '2026-01-01', ends_on: '2027-12-31', ...values };

    return {
        id: 5, module: 'licences_permits', kind: 'permit', kind_label: 'Licence or permit', kind_label_ar: 'رخصة أو تصريح',
        label: 'Trade licence 2026', label_ar: 'الرخصة التجارية 2026', names_people: false, reference: held.permit_number,
        jurisdiction: { id: 1, name: 'Kuwait', name_ar: 'الكويت' }, activity_code: null, status: 'active', status_label: 'In use', status_label_ar: 'قيد الاستخدام',
        standing: 'current', standing_label: 'Current', standing_label_ar: 'سارٍ', days_left: 374, missing: [], counts: true, findings: [],
        starts_on: held.starts_on, ends_on: held.ends_on, due_on: null, review_on: null, occurred_at: null, known_at: null,
        owner: null, awaits_confirmation: false, decision: null, version: 1, parent_record_id: null,
        fields: Object.entries(held).map(([key, value]) => ({ key, value, withheld: false, erased: false })),
        ...over,
    };
};

/** The same with what only its own page says. */
export const recordPage = ({ definition = permits(), notices = null, ...over } = {}) => ({
    data: {
        ...permit(over), module_label: 'Licences and permits', module_label_ar: 'الرخص والتصاريح',
        authority: null, document: null, evidence: [], provenance: 'entered', citation: null, confidence: null, confirmed_by: null, confirmed_at: null, decided: null, rule: null,
        deadlines: [], retain_until: null, personal_data_erased_at: null, supersedes_id: null, superseded_by_id: null,
        recorded_by: 'Test reader', recorded_at: '2026-12-01T09:00:00+00:00',
        definition, registers_under: [], under_it: [], requirements: [], notices: [], work: [], runs: [],
        may: { revise: true, supersede: false, confirm: false, ask_for_decision: false, move_to: ['retired'], draft_notice: [] },
        ...over,
    },
    meta: { legal_entity_id: 1, may_read_people: true, may_read_money: true, notices, words: WORDS },
});

export const records = (...rows) => ({
    data: rows,
    meta: { legal_entity_id: 1, total: rows.length, page: 1, per_page: 50, pages: 1, live: rows.length, ended: 0, expired: 0, may_read_people: true, may_read_money: true },
});

/** What one country asks for in an area: `rows` where it has approved rules, or why nothing is known of it. */
export const country = (name, nameAr, { state = 'covered', rows = [], drafts = 0 } = {}) => ({
    jurisdiction: { id: null, name, name_ar: nameAr }, state, rule_version_ids: [], contested: [], drafts, by_source: bySource(rows),
});

/** One area's own page. `rows` are the requirements it is asked for, so its totals agree with them. */
export const areaPage = ({ registers = [], rows = [], held = [], coverage = [], ...over } = {}) => ({
    data: {
        ...area(over), legal_entity_id: 1, applicability_lines: [], coverage,
        requirements: { total: rows.length, by_status: statusCounts(), by_source: bySource(rows) },
        registers, required_and_held: held, on_file: [],
    },
    meta: {
        absence_note: 'An area with nothing in it says so.',
        held_states: words([['missing', 'Missing', 'غير موجود'], ['lapsed', 'Lapsed', 'منتهٍ'], ['unknown', 'Not known', 'غير معروف'], ['held', 'Held', 'موجود']]),
        requirement_statuses: WORDS.statuses,
    },
});

export const dueItem = (over = {}) => ({
    key: 'record:5:ends_on', subject: 'record', subject_id: 5, module: 'licences_permits', kind: 'permit',
    title: 'Trade licence 2026', title_ar: 'الرخصة التجارية 2026', reference: 'TL-7', event: 'Expires on', event_ar: 'تاريخ الانتهاء',
    due_on: '2026-12-07', days_left: -15, overdue: true, timezone: 'Asia/Kuwait', set_by_law: false, rule_version_id: null, owner: { id: 1, name: 'Example Reviewer' }, ...over,
});

export const dueItems = (items = [], meta = {}) => ({
    data: items,
    meta: { legal_entity_id: 1, within_days: 90, count: items.length, overdue: items.filter((item) => item.overdue).length, withheld: 0, not_confirmed: 0, ...meta },
});

/** What a form of these pages chooses from. */
export const choices = {
    '/legal/tasks/people': { data: [{ id: 1, name: 'Example Reviewer' }] },
    '/legal/entities/1/documents': { data: [
        { id: 7, title: 'Hosting agreement', title_ar: 'اتفاقية الاستضافة', state: 'active', superseded_by_id: null },
        { id: 6, title: 'Hosting agreement, first draft', title_ar: 'اتفاقية الاستضافة، المسودة الأولى', state: 'active', superseded_by_id: 7 },
    ] },
    '/legal/jurisdictions': { data: [{ id: 1, name: 'Kuwait', name_ar: 'الكويت' }] },
};

/** A refusal in the server's own sentences. */
export const refusal = (...details) => new Response(JSON.stringify({
    error: 'unprocessable', message: details[0].en, message_ar: details[0].ar, problems: details.map((one) => one.code), details,
}), { status: 422 });
