/*
 * Answers of the pages about official texts, as the server sends them. Every name, law and rate is
 * invented.
 */
import { place, worded } from './legalDuty.mjs';

const KINDS = { tax_authority: ['Tax authority', 'جهة ضريبية'], ministry: ['Ministry', 'وزارة'], official_gazette: ['Official gazette', 'جريدة رسمية'] };
const TIERS = { official: ['Official', 'رسمي'], secondary: ['Reported by somebody else', 'منقول عن غيره'] };
const REVIEWS = { proposed: ['Nobody has accepted it yet', 'لم يعتمده أحد بعد'], accepted: ['Accepted as a source', 'معتمد مصدراً'], rejected: ['Refused as a source', 'رُفض مصدراً'], retired: ['No longer used', 'لم يعد مستخدماً'] };
const HEALTH = {
    current: ['Read on time', 'قُرئ في موعده'], overdue: ['Not read in time', 'لم يُقرأ في موعده'],
    out_of_reach: ['Could not be read', 'تعذّرت قراءته'], not_watched: ['Not watched', 'لا يُراقَب'],
};
const TEXTS = { draft: ['Draft', 'مسودة'], accepted: ['Accepted', 'معتمد'], rejected: ['Refused', 'مرفوض'], withdrawn: ['Taken back', 'مسحوب'] };
const CHECKED = { human_verified: ['A person compared it with the official text.', 'قارنه شخص بالنص الرسمي.'], unverified: ['Nobody has compared it with the official text.', 'لم يقارنه أحد بالنص الرسمي.'] };
const COPIES = { read: ['The words were read and are kept.', 'قُرئت الكلمات وحُفظت.'], not_kept: ['Its terms do not allow a copy, so only its fingerprint is kept.', 'لا تسمح شروطه بنسخة.'], no_words: ['It is a picture of a page, and nothing can be read from it.', 'هو صورة صفحة، ولا يمكن أن يُقرأ منها شيء.'] };
const CHANGES = { open: ['Waiting for a decision', 'بانتظار قرار'], accepted: ['Accepted as a change in the law', 'اعتُمد تغييراً في القانون'], refused: ['Not a change in the law', 'ليس تغييراً في القانون'] };
const MEANS = { unclassified: ['Nobody has read it yet', 'لم يقرأه أحد بعد'], amendment: ['The text was amended', 'عُدّل النص'], future_effective: ['Announced, and not in force yet', 'أُعلن ولم يبدأ العمل به بعد'] };
const STEPS = {
    review_rule: ['Read this rule again', 'اقرأ هذه القاعدة من جديد'], amend_rule: ['Change this rule', 'عدّل هذه القاعدة'],
    end_rule: ['End this rule', 'أنهِ العمل بهذه القاعدة'], new_rule: ['Write a new rule', 'اكتب قاعدة جديدة'],
    record_text: ['Record the new text as a version of the source', 'سجّل النص الجديد نسخةً من المصدر'],
};
const DECIDED = { proposed: ['Proposed', 'مقترحة'], accepted: ['Followed', 'أُخذ بها'], rejected: ['Left', 'تُركت'] };

const words = (table, code) => worded(code, ...(table[code] ?? [code, code]));
const all = (table) => Object.keys(table).map((code) => words(table, code));

/* ── Sources ───────────────────────────────────────────────────────────────────────────── */

export const source = ({ kind = 'tax_authority', trust_tier = 'official', review_state = 'accepted', health = 'current', ...over } = {}) => ({
    id: 21, country_code: 'KW', kind, name: 'Example Revenue Office: sales tax law', name_ar: 'مكتب الإيرادات التجريبي: قانون ضريبة المبيعات',
    url: 'https://tax.example.gov/kw/sales-tax', fetch_host: 'tax.example.gov', fetch_allowed: true, document_identifier: null,
    access: worded('network', 'It is read at its own address.', 'يُقرأ في عنوانه.'),
    original_language: 'en', trust_tier, is_authoritative: trust_tier === 'official', text_is_permitted: true, terms_note: null,
    monitoring_state: 'healthy', staleness_days: 30, last_checked_at: '2026-12-22T08:00:00+00:00', last_succeeded_at: '2026-12-22T08:00:00+00:00',
    consecutive_failures: 0, last_failure_reason: null, is_stale: health === 'overdue',
    worded: { kind: words(KINDS, kind), trust_tier: words(TIERS, trust_tier), review_state: words(REVIEWS, review_state), health: words(HEALTH, health) },
    health: worded(health, `Sentence about ${health}.`), undecided_changes: 0, reader: null,
    reading: { why_not: null, is_under_way: false, asked: null },
    review_state, review_note: null, reviewed_at: null, is_citable: review_state === 'accepted', versions_count: 1,
    jurisdiction: place({ level: 'country' }), authority: null,
    ...over,
});

const WORDED = { kinds: all(KINDS), trust_tiers: all(TIERS), review_states: all(REVIEWS), health: all(HEALTH) };

export const sourceList = (...rows) => ({
    data: rows, meta: { worded: WORDED, health: all(HEALTH), coverage_note: 'Adding a source certifies nothing.' },
});

/** A text on record. */
export const lawText = ({ status = 'accepted', verification_state = 'human_verified', ...over } = {}) => ({
    id: 31, version_label: 'Example law 7 of 2025', article_section: null, original_text: 'Article 2. The rate of the tax is 5 percent.',
    evidence_reference: null, interpretation: null, published_on: null, effective_from: '2026-01-01', effective_to: null,
    translation: null, translation_language: null, applicability_note: null, exceptions_note: null, confidence: null,
    comparison: null, is_verified: verification_state === 'human_verified',
    status, verification_state, is_frozen: status === 'accepted', is_citable: status === 'accepted', source_note: null,
    worded: { status: words(TEXTS, status), verification_state: words(CHECKED, verification_state), text_came_from: null },
    request: null,
    ...over,
});

/** `GET /legal/sources/{id}` */
export const wholeSource = ({ versions = [lawText()], ...over } = {}) => ({
    data: { ...source(over), versions, versions_count: versions.length },
    meta: {
        worded: WORDED, verification_states: all(CHECKED),
        version_kinds: [worded('initial', 'The first text of it'), worded('amendment', 'An amendment')],
    },
});

/** A copy that came in. */
export const copy = ({ state = 'read', from = ['fetched', 'Read from its address', 'قُرئ من عنوانه'], ...over } = {}) => ({
    id: 3, came_from: from[0], from: worded(...from), obtained_at: '2026-12-22T08:00:00+00:00', original_name: null, content_type: 'text/html',
    bytes: 562, pages: null, state: words(COPIES, state), truncated: false, flags: [], addresses_an_assistant: false, is_intact: true,
    ...over,
});
export const copyList = (...rows) => ({ data: rows, meta: { text_is_permitted: true, accepted_types: ['txt', 'pdf', 'docx'] } });

export const look = (over = {}) => ({
    id: 5, checked_at: '2026-12-22T08:00:00+00:00', outcome: 'changed', succeeded: true,
    said: worded('changed', 'It says something other than what is on record.', 'يقول غير ما هو مسجَّل.'), ...over,
});

/** One country or place, and who signed for what is on record about it. */
export const placeOnRecord = ({ state = 'uncertified', sources = {}, texts = {}, ...over } = {}) => ({
    jurisdiction: place({ level: 'country', country_code: 'KW', coverage_status: 'active' }),
    state: worded(state, `Sentence about ${state}.`),
    worded: { state: worded(state, ...{ unknown: ['Nothing on record', 'لا شيء مسجَّل'], uncertified: ['Not signed', 'غير موقَّع'], certified: ['Signed', 'موقَّع'], lapsed: ['Signed, and changed since', 'وُقّع ثم تغيّر'] }[state]) },
    certification: null, request: null,
    support: { level: { code: 'rules_approved', en: 'Rules approved', ar: 'القواعد معتمدة', means: { en: 'Rules are in force.', ar: 'القواعد سارية.' } }, rule_versions: [1, 2], accepted_filings: 0, signed: false },
    sources: { total: 2, accepted: 2, stale: 0, not_watched: 0, ...sources },
    texts: { unverified: 1, machine_checked: 0, human_verified: 1, disputed: 0, unknown: 0, ...texts },
    changes_waiting: 0, texts_asked_for: 0, rules_on_uncompared_texts: 0,
    ...over,
});

/* ── Changed texts ─────────────────────────────────────────────────────────────────────── */

/** One changed text as a list names it. */
export const change = ({ state = 'open', kind = 'unclassified', ...over } = {}) => ({
    id: 5, source: { id: 21, name: 'Example Revenue Office: sales tax law', name_ar: 'مكتب الإيرادات التجريبي: قانون ضريبة المبيعات', country_code: 'KW', trust_tier: 'official', is_authoritative: true, jurisdiction: place() },
    detected_at: '2026-12-22T08:00:00+00:00', found_by: worded('monitoring', 'The scheduled reading found it.', 'وجدته القراءة المجدولة.'),
    before_version: { id: 31, version_label: 'Example law 7 of 2025', effective_from: '2026-01-01' },
    size: { changed: 1, added: 1, removed: 0 }, kind: words(MEANS, kind), takes_effect_on: null,
    reading_note: null, read_by: null, read_at: null, state: words(CHANGES, state), approval: null,
    decided_by: null, decided_at: null, decision_note: null,
    task: { id: 1, state: 'open', target_on: '2026-12-29', assignee: { id: 1, name: 'Example owner' } }, entities_concerned: 1,
    ...over,
});

/** The same after somebody has said what it is. */
export const read = (over = {}) => ({ kind: 'amendment', takes_effect_on: '2027-04-01', reading_note: 'The rate goes up for goods.', read_by: 'Example reader', read_at: '2026-12-22T09:00:00+00:00', ...over });

/** What could follow from it. */
export const step = ({ kind = 'review_rule', state = 'proposed', ...over } = {}) => ({
    id: 2, kind: words(STEPS, kind), state: words(DECIDED, state), from: worded('derived', 'Worked out from which rules quote the text'), confidence: null,
    rule: kind === 'record_text' ? null : { id: 7, key: 'vat.standard', title: 'Standard rate of sales tax (example)', title_ar: 'النسبة الأساسية لضريبة المبيعات (مثال)', version_id: 70, version_label: '2026.01', status: 'active', rate: '5' },
    article: kind === 'record_text' ? null : 'Article 2', what: null, proposed: null, proposed_by: null,
    decided_by: null, decided_at: null, decision_note: null, drafted_version_id: null, drafted: null,
    ...over,
});
export const recordIt = (over = {}) => step({ id: 1, kind: 'record_text', ...over });

export const PASSAGES = [
    {
        kind: 'changed', label: 'Article 2.', before: 'Article 2. The rate is 5 percent.', after: 'Article 2. The rate is 7 percent.',
        parts: [{ do: 'same', words: 'Article 2. The rate is' }, { do: 'removed', words: '5' }, { do: 'added', words: '7' }, { do: 'same', words: 'percent.' }],
    },
    { kind: 'added', label: 'Article 6.', before: null, after: 'Article 6. A late return costs 100 dinars.', parts: [] },
];

/** `GET /legal/changes/{id}`. Nobody may decide on a change that nobody has read, or a second time. */
export const wholeChange = ({ passages = PASSAGES, state = 'open', may = null, ...over } = {}) => ({
    data: {
        ...change({ state, ...over }),
        comparison: passages && { unit: 'articles', passages, changed: 1, added: 1, removed: 0, same: 3, shortened: false },
        before: copy({ id: 2 }), after: copy({ id: 3 }), suggestion: null, recorded_version_id: null,
        recommendations: [recordIt(), step()], looked_at_again: [], work: [],
        may: may ?? { read: state === 'open', decide: state === 'open' && Boolean(over.read_at) },
        ...Object.fromEntries(Object.entries(over).filter(([key]) => key !== 'kind')),
    },
    meta: { kinds: all(MEANS).filter(({ code }) => code !== 'unclassified'), recommendations: all(STEPS), verification_states: all(CHECKED) },
});

/** `GET /legal/changes/{id}/impact` */
export const impact = (figure = null) => ({
    data: {
        entities: [{
            entity: { id: 1, name: 'First Trading', name_ar: 'الأولى للتجارة' }, activities: [], rule_version_ids: [70], assessed_at: '2026-12-22T08:00:00+00:00',
            reasons: [{ ...worded('in_the_jurisdiction', 'The entity is present where this law applies.', 'للكيان وجود حيث يسري هذا القانون.'), found: {} }],
        }],
        activities: [], figure,
    },
});
