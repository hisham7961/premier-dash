/*
 * What the guardrail pages are answered with in a test: one entity, one policy that holds files,
 * one record it is about. Every name is made up.
 */

const pair = (en, ar) => ({ en, ar });

/** `GET /legal/guardrail-vocabulary`, with the words a page reads and no others. */
export const vocabulary = () => ({
    data: {
        words: {
            posture: { observe: pair('Watches', 'تتابع'), warn: pair('Warns', 'تنبّه'), hold: pair('Asks for a person', 'تطلب موافقة شخص'), block: pair('Refuses', 'ترفض') },
            effect: { proceeded: pair('Went ahead', 'مضت'), warned: pair('Went ahead with a warning', 'مضت مع تنبيه'), released: pair('Released', 'أُذن بها'), held: pair('Held', 'معلَّقة'), blocked: pair('Refused', 'رُفضت') },
            would: { proceeded: pair('Would go ahead', 'ستمضي'), warned: pair('Would go ahead with a warning', 'ستمضي مع تنبيه'), held: pair('Would wait for a person', 'ستنتظر موافقة شخص'), blocked: pair('Would be refused', 'ستُرفض') },
            finding: { violation: pair('An established breach', 'مخالفة ثابتة'), none: pair('Nothing', 'لا شيء') },
            what_to_do: { violation: pair('Put right what it names and close it with proof.', 'صحّح ما تذكره، ثم أغلقها بما يثبت ذلك.') },
            trigger: { on_finding: pair('When something is on record', 'عند وجود شيء في السجلات'), every_time: pair('Every time', 'في كل مرة') },
            behaviour: { proceed: pair('Let it go ahead, and say so', 'تمضي العملية مع التنبيه'), hold: pair('Ask for a person', 'تُطلب موافقة شخص'), block: pair('Refuse', 'تُرفض') },
            situation: { missing_evidence: pair('When nothing on record shows a duty was met', 'إذا لم يكن في السجلات ما يثبت أداء واجب'), stale_rule: pair('When the rule can no longer be relied on', 'إذا لم تعد القاعدة صالحة للاعتماد عليها'), integration_unavailable: pair('When the accounts stop arriving', 'إذا توقّف وصول الحسابات'), outage: pair('When the registers cannot be read', 'إذا تعذّرت قراءة السجلات') },
            violation_type: { incomplete_records: pair('Incomplete records', 'سجلات ناقصة') },
            severity: { high: pair('High', 'عالية') },
            severity_threshold: { high: pair('High or worse', 'العالية فما فوق') },
            scope_kind: { global: pair('The whole group', 'المجموعة كلها'), legal_entity: pair('A legal entity', 'كيان قانوني'), company: pair('A company', 'شركة') },
            dimension: { scope: pair('Whose operation', 'لمن العملية'), severity: pair('How severe', 'شدتها'), operation: pair('Which operation', 'أي عملية') },
            dimension_state: { not_asked: pair('Any', 'أيًّا كان') },
            because: { no_policy_covers_this: pair('No policy covers this, so the platform advises and stops nothing.', 'لا سياسة تشملها، فتنبّه المنصة ولا توقف شيئاً.'), the_closest_of_several: pair('It is the closest of the policies that cover this.', 'هي الأقرب بين السياسات التي تشملها.') },
            closer_by: { scope: pair('is closer to this entity', 'أقرب إلى هذا الكيان') },
            release_kind: { override: pair('Override', 'إذن مؤقت'), correction: pair('Correction', 'تصحيح'), emergency: pair('Emergency release', 'إذن طارئ') },
            basis: {},
            made_by: { person: pair('A person', 'شخص'), schedule: pair('A schedule', 'جدولة') },
            policy_state: { in_force: pair('In force', 'سارية'), waiting_for_approval: pair('Waiting for approval', 'بانتظار الموافقة'), approved_not_in_force: pair('Agreed, not in force', 'وُوفق عليها ولم تسرِ'), ended: pair('Ended', 'انتهت'), cannot_run: pair('Not applied', 'لا تُطبَّق') },
            source: { risk: pair('Risk register', 'سجل المخاطر') },
            missing: {},
            detail: {},
        },
        operations: [
            { key: 'export.produce', ...pair('Producing a file from a report', 'إخراج ملف من تقرير') },
            { key: 'closing.advance', ...pair('Moving a closing period forward', 'نقل فترة إقفال إلى المرحلة التالية') },
        ],
        behaviours_allowed: {
            advisory: { outage: ['proceed'], stale_rule: ['proceed'], integration_unavailable: ['proceed'], missing_evidence: ['proceed'] },
            approval: { outage: ['proceed', 'hold'], stale_rule: ['proceed', 'hold'], integration_unavailable: ['proceed', 'hold'], missing_evidence: ['proceed', 'hold'] },
            enforcement: { outage: ['proceed', 'hold', 'block'], stale_rule: ['proceed', 'hold', 'block'], integration_unavailable: ['proceed', 'hold', 'block'], missing_evidence: ['proceed', 'hold'] },
        },
        longest_release_hours: { override: 168, correction: 720, emergency: 24 },
    },
    meta: {
        sentences: {
            without_a_policy: pair('Where no policy is written the platform only advises.', 'حيث لا توجد سياسة مكتوبة تكتفي المنصة بالتنبيه.'),
            reaches_only_this_platform: pair('Guardrails act on this platform’s own operations.', 'تعمل الضوابط على عمليات هذه المنصة وحدها.'),
            overrides_end: pair('A release has a reason and an end.', 'لكل إذن سبب ونهاية.'),
            policy_waits: pair('Nothing has changed yet.', 'لم يتغيّر شيء بعد.'),
            enforcement_waits: pair('Turning a refusal on waits for a qualified second person.', 'تفعيل الرفض ينتظر شخصاً ثانياً مؤهلاً.'),
            dry_run_changes_nothing: pair('Nothing was decided.', 'لم يُتَّخذ قرار.'),
            dry_run_reads_today: pair('Past operations are measured against today’s records.', 'تُقاس العمليات السابقة بسجلات اليوم.'),
            dry_run_ignores_arrivals: pair('Arrivals are not replayed.', 'لا يُعاد تمثيل وصول الحسابات.'),
            dry_run_counts_the_assistant: pair('The assistant is counted and not listed.', 'عمليات المساعد تُحصى ولا تُعرض.'),
            company_without_a_person: pair('A company matched to no legal entity is watched only.', 'الشركة التي لا يقابلها كيان قانوني تبقى تحت المتابعة.'),
        },
    },
});

export const entity = { id: 1, name: 'First Trading Company W.L.L.', name_ar: 'شركة الأولى للتجارة ذ.م.م' };
export const company = { id: 1, name: 'First Trading', name_ar: 'First Trading' };

const rule = 'records.example 2026.01.13';
const holdsFiles = { id: 2, version_id: 3, version_number: 2, title: 'Files wait', title_ar: 'الملفات تنتظر', posture: 'hold', scope_kind: 'legal_entity' };

/** What one operation meets, as the standing, a decision and a trial all give it. */
export const meets = (over = {}) => ({
    entity, companies: [company], companies_not_named: 0, effect: 'held', finding: 'violation', posture: 'hold', detail: null,
    policy: holdsFiles, because: 'the_closest_of_several',
    dimensions: [
        { key: 'scope', state: 'matched', wanted: null, had: null },
        { key: 'severity', state: 'matched', wanted: pair('High or worse', 'العالية فما فوق'), had: pair('High', 'عالية') },
        { key: 'operation', state: 'not_asked', wanted: null, had: pair('Producing a file from a report', 'إخراج ملف من تقرير') },
    ],
    overruled: [{ policy_id: 1, version_number: 1, title: 'Say so', title_ar: 'التنبيه', scope_kind: 'global', posture: 'warn', firmer: false, because: 'scope' }],
    softens_a_firmer_policy: false, rule_version: rule, governing_record: null,
    considered: [{ kind: 'violation', source: 'risk', id: 7, violation_type: 'incomplete_records', severity: 'high', rule_version_label: rule, missing: [], since: '2026-11-26', jurisdiction: { id: 1, name: 'Kuwait', name_ar: 'الكويت' }, counted_as: 'violation', posture: 'hold', policy_id: 2 }],
    considered_total: 1, could_not_be_run: [], ...over,
});

const nothing = meets({ effect: 'proceeded', finding: 'none', posture: 'observe', policy: null, because: 'no_policy_covers_this', dimensions: [], overruled: [], considered: [], considered_total: 0, rule_version: null });
const counts = (over = {}) => ({ proceeded: 0, warned: 0, released: 0, held: 0, blocked: 0, ...over });

/** `GET /legal/entities/1/guardrails`: files wait, and nothing covers a closing. */
export const standing = (over = {}) => ({
    data: {
        entity, waiting: 1, policies_not_applied: [],
        operations: [
            { operation: 'export.produce', answers: [meets()], decided: counts({ held: 5, released: 2 }) },
            { operation: 'closing.advance', answers: [nothing], decided: counts() },
        ],
        ...over,
    },
    meta: { as_of: '2026-12-22T09:00:00Z', days: 30 },
});

/** The same where nobody has written a policy yet. */
export const nothingCovered = () => standing({
    waiting: 0, operations: ['export.produce', 'closing.advance'].map((operation) => ({ operation, answers: [nothing], decided: counts() })),
});

/** One operation a policy stopped: a row of the history, or with `asked` and `may` one that waits. */
export const decision = (over = {}) => ({
    id: 3, decided_at: '2026-12-18T11:38:37Z', operation: 'export.produce', subject: 'report:invoices',
    summary: { from: '2026-11-01', to: '2026-11-30', format: 'xlsx', report: 'invoices' }, what: pair('Invoice register', 'سجل الفواتير'),
    made_by: 'person', actor: { id: 6, name: 'Example clerk' }, effect: 'held', finding: 'violation', posture: 'hold',
    reason_en: `The policy “\u2068Files wait\u2069” holds this while an established breach of \u2068${rule}\u2069 is on record.`,
    reason_ar: `تعلّق سياسة «\u2068الملفات تنتظر\u2069» هذه العملية ما دامت مخالفة ثابتة للقاعدة \u2068${rule}\u2069 في السجلات.`,
    policy: holdsFiles, rule_version: rule, entity, companies: [company], companies_not_named: 0, releases: [], work: [],
    ...over,
});

export const waiting = (over = {}) => decision({
    asked: { approval_id: 31, seen_digest: 'digest-31', asked_at: '2026-12-18T11:38:37Z' },
    may: { release: true, override: true, correct: true, emergency: false, own: false },
    escalates_at: null, escalated: false, ...over,
});

export const holds = (rows = [waiting()], meta = {}) => ({ data: rows, meta: { as_of: '2026-12-22T09:00:00Z', may_decide: true, companies_without_an_entity: [], ...meta } });
export const decisions = (rows = [decision()], meta = {}) => ({ data: rows, meta: { total: rows.length, page: 1, per_page: 25, last_page: 1, ...meta } });

/** One version of a policy: the words, who proposed them, and where they stand. */
export const version = (over = {}) => ({
    id: 3, version_number: 2, mode: 'approval', advice: 'observe', posture: 'hold', trigger: 'on_finding',
    title: 'Files wait', title_ar: 'الملفات تنتظر', rationale: 'Somebody should look first.',
    on_outage: 'hold', on_stale_rule: 'proceed', on_integration_unavailable: 'proceed', on_missing_evidence: 'proceed', escalate_after_hours: 8,
    ends_policy: false, definition_version: 1, state: 'live', restores_version: null,
    proposed_by: { id: 9, name: 'Example officer' }, proposed_at: '2026-12-08T15:00:00Z',
    in_force_from: '2026-12-08T17:00:00Z', in_force_until: null, put_in_force_by: { id: 1, name: 'Test reader' },
    approval: { id: 24, status: 'approved', state: 'approved', decided_by: { id: 1, name: 'Test reader' }, decided_at: '2026-12-08T16:00:00Z', needs: { second_person: true, qualification: false } },
    ...over,
});

export const proposal = (over = {}) => version({
    id: 5, version_number: 3, state: 'proposed', in_force_from: null, put_in_force_by: null,
    approval: { id: 25, status: 'pending', state: 'waiting_for_approval', decided_by: null, decided_at: null, needs: { second_person: true, qualification: false } },
    ...over,
});

/** `GET /legal/guardrails/policies/2`, or a row of the list of them. */
export const policy = (over = {}) => {
    const live = 'in_force' in over ? over.in_force : version();

    return {
        id: 2,
        about: { scope_kind: 'legal_entity', company: null, entity, operation: 'export.produce', jurisdiction: null, violation_type: null, severity: 'high', activity: null, activity_code: null, rule_version: null },
        state: 'in_force', in_force: live, proposed: null, cannot_run_because: null,
        versions: [over.proposed, live].filter(Boolean), ...over,
    };
};
const whatTheReaderMay = { as_of: '2026-12-22T09:00:00Z', may_write: true, may_agree_to_refusals: true, is_owner: true };
export const policyAnswer = (over = {}, meta = {}) => ({ data: policy(over), meta: { ...whatTheReaderMay, ...meta } });
export const policies = (rows = [policy()], meta = {}) => ({ data: rows, meta: { ...whatTheReaderMay, ...meta } });

/** `GET /legal/approvals/25`: what the reader has to have seen, and what they may do about it. */
export const request = (over = {}) => ({
    data: { id: 25, payload_digest: 'digest-25', may_decide: true, is_mine: false, needs_a_second_person: true, needs_a_stated_qualification: false, needs_a_recent_password: true, ...over },
});

/** `GET /legal/guardrails/policy-form`: what a new policy may be about. */
export const policyForm = (over = {}) => ({
    data: {
        group: true, companies: [company], entities: [entity], places: [{ id: 1, name: 'Kuwait', name_ar: 'الكويت' }], activities: [],
        rule_versions: [
            { id: 13, label: rule, title: 'Keep the books', title_ar: 'الاحتفاظ بالدفاتر', may_refuse: true, why_not: [] },
            { id: 14, label: 'draft.example 2026.01.14', title: 'Not reviewed yet', title_ar: 'لم تُراجع بعد', may_refuse: false, why_not: [pair('The rule is not in force.', 'القاعدة غير سارية.')] },
        ],
        ...over,
    },
});

/** What trying a policy on the past answers. */
export const trial = (past = {}, now = [{ operation: 'export.produce', ...meets() }]) => ({
    data: {
        now,
        past: {
            from: '2026-09-23', to: '2026-12-22', days: 90, looked_at: 12, left_out: 0, different: 2, not_listed: 0,
            by_operation: [{ operation: 'export.produce', looked_at: 12, now: counts({ proceeded: 12 }), tried: counts({ proceeded: 10, held: 2 }) }],
            answers: [{ at: '2026-12-10T09:00:00Z', operation: 'export.produce', summary: {}, what: pair('Invoice register', 'سجل الفواتير'), before: 'proceeded', ...meets() }],
            ...past,
        },
    },
    meta: { as_of: '2026-12-22T09:00:00Z' },
});
