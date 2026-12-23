/*
 * What each form of the compliance pages asks for.
 *
 * A register's own fields are declared by the server and only joined here to the ones every entry
 * has. The rest are short lists: a requirement, an assessment, a control and its test, a notice, a
 * workflow, a cost. `t` gives the labels; the options come from the closed lists the server sends.
 */

/** Keys an entry keeps beside its register's own fields. */
const OF_EVERY_ENTRY = ['label', 'label_ar', 'parent_record_id', 'owner_user_id', 'jurisdiction_id', 'retain_until', 'legal_document_id', 'citation'];

/**
 * The fields of one register's form: what every entry has, around what this register declares.
 *
 * `under` is the register an entry of this one belongs to, where somebody still has to say to which
 * of its entries: a duty is added to a contract, and an app to an account.
 */
export function entryFields(kind, t, { under = null } = {}) {
    const word = (key) => t(`legal.compliance.form.${key}`);
    const inCountries = kind.fields.some((field) => field.type === 'jurisdictions');

    return [
        ...(under ? [{ key: 'parent_record_id', type: 'record', record_kind: under.key, label: under.label, label_ar: under.label_ar, required: true, wide: true }] : []),
        // An entry about a person has no title of its own, so nobody writes a name into one.
        ...(kind.names_people ? [] : [
            { key: 'label', type: 'text', label: word('nameEn'), required: true },
            { key: 'label_ar', type: 'text', label: word('nameAr') },
        ]),
        ...(inCountries ? [] : [{ key: 'jurisdiction_id', type: 'jurisdiction', label: word('country'), required: kind.in_one_country }]),
        ...kind.fields,
        { key: 'owner_user_id', type: 'person', label: word('owner') },
        { key: 'legal_document_id', type: 'document', label: word('document') },
        // The words of a paper are for whoever may read the names in them, and so is writing them down.
        ...(kind.extractable ? [{ key: 'citation', type: 'note', rows: 2, label: word('citation'), permission: 'legal.view_sensitive_parties' }] : []),
        ...(kind.holds_personal_data ? [{ key: 'retain_until', type: 'date', label: word('retainUntil'), help: word('retainUntilHelp'), required: true }] : []),
    ];
}

/** An entry as the values its form starts from. */
export function entryHeld(record) {
    if (!record) return [];

    return [
        { key: 'label', value: record.label },
        { key: 'label_ar', value: record.label_ar === record.label ? null : record.label_ar },
        { key: 'jurisdiction_id', value: record.jurisdiction?.id },
        { key: 'owner_user_id', value: record.owner?.id },
        { key: 'legal_document_id', value: record.document?.id },
        { key: 'citation', value: record.citation, withheld: record.citation_withheld },
        { key: 'retain_until', value: record.retain_until },
        ...record.fields,
    ];
}

/** The two halves of an entry, apart again: what every entry has, and `fields` for the register's own. */
export function entryPayload(values) {
    const own = Object.entries(values).filter(([key]) => !OF_EVERY_ENTRY.includes(key));

    return {
        ...Object.fromEntries(Object.entries(values).filter(([key]) => OF_EVERY_ENTRY.includes(key))),
        fields: Object.fromEntries(own),
    };
}

/** Values that only start a form, in the shape `held` takes. */
export const starting = (values) => Object.entries(values).map(([key, value]) => ({ key, value }));

/* ── Requirements ─────────────────────────────────────────────────────────────────────── */

/** The register a policy of the business's own is kept in, by version. */
const POLICY = 'published_policy';

/**
 * A requirement somebody writes down. A duty of law is not among the choices: the approved rules
 * are asked for those, so that nobody can type one in.
 */
export function requirementFields(t, words) {
    const word = (key) => t(`legal.compliance.requirement.${key}`);
    const asked = (...classes) => (values) => classes.includes(values.source_class);

    return [
        { key: 'source_class', type: 'choice', label: word('whoAsks'), required: true, options: words.source_classes.filter((one) => one.value !== 'statute') },
        { key: 'title', type: 'text', label: word('titleEn'), required: true },
        { key: 'title_ar', type: 'text', label: word('titleAr') },

        { key: 'counterparty', type: 'text', label: word('counterparty'), required: true, when: asked('contract') },
        { key: 'agreement_document_id', type: 'document', label: word('agreement'), required: true, when: asked('contract') },
        { key: 'clause', type: 'text', label: word('clause'), when: asked('contract') },

        { key: 'platform', type: 'choice', label: word('platform'), required: true, options: words.platforms, when: asked('platform_rule') },
        { key: 'document_title', type: 'text', label: word('documentTitle'), when: asked('platform_rule') },
        { key: 'document_reference', type: 'text', label: word('documentReference'), help: word('documentReferenceHelp'), required: true, when: asked('platform_rule') },
        { key: 'document_retrieved_on', type: 'date', label: word('documentRetrievedOn'), required: true, when: asked('platform_rule') },
        { key: 'document_version', type: 'text', label: word('documentVersion'), help: word('documentVersionHelp'), when: asked('platform_rule') },
        { key: 'document_dated_on', type: 'date', label: word('documentDatedOn'), when: asked('platform_rule') },

        { key: 'issuer', type: 'text', label: word('issuer'), required: true, when: asked('guidance') },

        { key: 'approved_by_name', type: 'text', label: word('approvedBy'), required: true, when: asked('internal_policy') },
        { key: 'approved_on', type: 'date', label: word('approvedOn'), required: true, when: asked('internal_policy') },
        { key: 'policy_record_id', type: 'record', record_kind: POLICY, label: word('policyOnFile'), when: asked('internal_policy') },

        { key: 'detail', type: 'note', label: word('detail') },
        { key: 'jurisdiction_id', type: 'jurisdiction', label: t('legal.compliance.form.country') },
        { key: 'owner_user_id', type: 'person', label: t('legal.compliance.form.owner') },
        { key: 'due_on', type: 'date', label: word('dueOn') },
        { key: 'next_review_on', type: 'date', label: word('nextReviewOn') },
    ];
}

/** What may be changed afterwards. A duty of law keeps what the rule decided. */
export function requirementEdits(t, requirement) {
    const word = (key) => t(`legal.compliance.requirement.${key}`);

    return [
        ...(requirement.origin === 'derived' ? [] : [
            { key: 'title', type: 'text', label: word('titleEn'), required: true },
            { key: 'title_ar', type: 'text', label: word('titleAr') },
        ]),
        { key: 'detail', type: 'note', label: word('detail') },
        { key: 'owner_user_id', type: 'person', label: t('legal.compliance.form.owner') },
        ...(requirement.due_is_set_by_law ? [] : [{ key: 'due_on', type: 'date', label: word('dueOn') }]),
        { key: 'next_review_on', type: 'date', label: word('nextReviewOn') },
    ];
}

export const requirementHeld = (requirement) => starting({
    title: requirement.title,
    title_ar: requirement.title_ar === requirement.title ? null : requirement.title_ar,
    detail: requirement.detail,
    owner_user_id: requirement.owner?.id,
    due_on: requirement.due_on,
    next_review_on: requirement.next_review_on,
});

/**
 * Whether it is met, judged on a date and from documents. A requirement that rests on a policy of
 * ours is judged against one version of it, so somebody says which.
 */
export function assessmentFields(t, words, { restsOnPolicy = false } = {}) {
    const word = (key) => t(`legal.compliance.requirement.${key}`);

    return [
        { key: 'outcome', type: 'choice', label: word('outcome'), required: true, options: words.statuses.filter((one) => ['met', 'not_met'].includes(one.value)) },
        { key: 'assessed_on', type: 'date', label: word('assessedOn'), required: true },
        ...(restsOnPolicy ? [{ key: 'policy_record_id', type: 'record', record_kind: POLICY, label: word('policyRead'), required: true }] : []),
        { key: 'note', type: 'note', label: word('assessmentNote'), help: word('assessmentNoteHelp'), required: true },
        { key: 'document_ids', type: 'documents', label: word('assessmentDocuments'), help: word('assessmentDocumentsHelp') },
        { key: 'next_review_on', type: 'date', label: word('nextReviewOn') },
    ];
}

/** Something stops this requirement from being met or judged, in words. */
export const blockingFields = (t) => [
    { key: 'status_reason', type: 'note', label: t('legal.compliance.requirement.blockedBecause'), required: true },
];

export const controlLinkFields = (t) => [
    { key: 'control', type: 'control', label: t('legal.compliance.requirement.control'), required: true, wide: true },
];

export const applicabilityFields = (t) => [
    { key: 'applicability_reason', type: 'note', label: t('legal.compliance.requirement.doesNotApplyBecause'), required: true },
];

/* ── Evidence, reviews and decisions, alike for entries and requirements ──────────────── */

export const evidenceFields = (t) => [
    { key: 'legal_document_id', type: 'document', label: t('legal.compliance.evidence.document'), required: true, wide: true },
    { key: 'note', type: 'text', label: t('legal.compliance.evidence.note'), wide: true },
];

/** An area can ask for more than the centre does, and only whoever may open it is offered. */
export const reviewFields = (t, area) => [
    { key: 'assigned_to', type: 'person', area, label: t('legal.compliance.review.who'), required: true },
    { key: 'target_on', type: 'date', label: t('legal.compliance.review.by') },
    { key: 'detail', type: 'note', label: t('legal.compliance.review.what') },
];

export const decisionFields = (t) => [
    { key: 'note', type: 'note', label: t('legal.compliance.decision.note') },
];

/* ── Notices ──────────────────────────────────────────────────────────────────────────── */

export const noticeFields = (t) => [
    { key: 'language', type: 'choice', label: t('legal.compliance.notice.language'), required: true, options: [{ value: 'ar', label: 'العربية' }, { value: 'en', label: 'English' }] },
    { key: 'recipient', type: 'text', label: t('legal.compliance.notice.recipient'), required: true },
    { key: 'body', type: 'note', rows: 12, label: t('legal.compliance.notice.body'), required: true },
];

export const noticeHeld = (notice) => starting({ language: notice.language, recipient: notice.recipient, body: notice.body });

export function handoverFields(t, words) {
    const word = (key) => t(`legal.compliance.notice.${key}`);

    return [
        { key: 'given_at', type: 'moment', label: word('givenAt'), required: true },
        { key: 'given_by_name', type: 'text', label: word('givenBy'), required: true },
        { key: 'given_how', type: 'choice', label: word('givenHow'), required: true, options: words.means },
        { key: 'given_reference', type: 'text', label: word('givenReference') },
        { key: 'proof_document_id', type: 'document', label: word('proof') },
    ];
}

export const noticeWithdrawal = (t) => [
    { key: 'withdrawn_because', type: 'note', label: t('legal.compliance.notice.withdrawnBecause'), required: true },
];

/* ── Controls, their tests and what a test found wrong ────────────────────────────────── */

export function controlFields(t, words, { revising = false } = {}) {
    const word = (key) => t(`legal.compliance.control.${key}`);

    return [
        ...(revising ? [] : [{ key: 'control_key', type: 'text', label: word('reference'), required: true }]),
        { key: 'title', type: 'text', label: word('titleEn'), required: true },
        { key: 'title_ar', type: 'text', label: word('titleAr') },
        { key: 'objective', type: 'note', label: word('objective') },
        { key: 'required_evidence', type: 'words', label: word('requiredEvidence') },
        { key: 'legal_obligation_id', type: 'duty', label: word('duty') },
        { key: 'legal_risk_id', type: 'risk', label: word('risk') },
        { key: 'test_frequency', type: 'choice', label: word('frequency'), options: words.frequencies },
        { key: 'owner_user_id', type: 'person', label: t('legal.compliance.form.owner') },
    ];
}

export const controlHeld = (control) => starting({
    title: control.title,
    title_ar: control.title_ar === control.title ? null : control.title_ar,
    objective: control.objective,
    required_evidence: control.required_evidence ?? [],
    legal_obligation_id: control.obligation?.id,
    test_frequency: control.test_frequency,
    owner_user_id: control.owner?.id,
}).concat({ key: 'legal_risk_id', value: control.risk?.id, withheld: control.risk?.withheld ?? false });

export function controlTestFields(t, words) {
    const word = (key) => t(`legal.compliance.control.${key}`);

    return [
        { key: 'result', type: 'choice', label: word('result'), required: true, options: words.results },
        { key: 'severity', type: 'choice', label: word('severity'), required: true, options: words.severities, when: (values) => values.result === 'ineffective' },
        { key: 'period_start', type: 'date', label: word('periodStart'), required: true },
        { key: 'period_end', type: 'date', label: word('periodEnd'), required: true },
        { key: 'examined', type: 'words', label: word('examined') },
        { key: 'document_ids', type: 'documents', label: word('examinedDocuments') },
        { key: 'note', type: 'note', label: word('note') },
    ];
}

export function remedyFields(t) {
    const word = (key) => t(`legal.compliance.control.${key}`);

    return [
        { key: 'remediation_plan', type: 'note', label: word('plan'), required: true },
        { key: 'owner_user_id', type: 'person', label: t('legal.compliance.form.owner') },
        { key: 'target_date', type: 'date', label: word('target'), required: true },
    ];
}

export const remedyHeld = (exception) => starting({
    remediation_plan: exception.remediation_plan,
    owner_user_id: exception.owner?.id,
    target_date: exception.target_date,
});

export const closureFields = (t) => [
    { key: 'remediation_document_id', type: 'document', label: t('legal.compliance.control.proof'), required: true, wide: true },
];

/* ── Workflows ────────────────────────────────────────────────────────────────────────── */

export function workflowFields(t, words, modules) {
    const word = (key) => t(`legal.compliance.workflow.${key}`);

    return [
        { key: 'title', type: 'text', label: word('titleEn'), required: true },
        { key: 'title_ar', type: 'text', label: word('titleAr') },
        { key: 'module_key', type: 'choice', label: word('module'), options: modules, required: true },
        { key: 'recurrence', type: 'choice', label: word('recurrence'), options: words.recurrences },
        { key: 'starts_on', type: 'date', label: word('startsOn'), when: (values) => values.recurrence !== '' },
        { key: 'owner_user_id', type: 'person', label: t('legal.compliance.form.owner') },
        { key: 'steps', type: 'steps', label: word('steps'), required: true },
    ];
}

/** What a step says, as the server keeps it. A step nobody named is one nobody meant to add. */
export const workflowPayload = (values) => ({
    ...values,
    steps: (values.steps ?? []).filter((step) => step.title.trim() !== '').map((step) => ({
        title: step.title.trim(),
        title_ar: step.title_ar?.trim() || null,
        due_offset_days: String(step.due_offset_days ?? '').trim() === '' ? null : Number(step.due_offset_days),
        evidence_wanted: step.evidence_wanted?.trim() || null,
        needs_approval: step.needs_approval === true,
        // Nobody named: the step is done by whoever is responsible for the whole workflow.
        ...(step.owner_user_id ? { owner_user_id: Number(step.owner_user_id) } : {}),
    })),
});

export const workflowHeld = (workflow) => starting({
    title: workflow.title,
    title_ar: workflow.title_ar === workflow.title ? null : workflow.title_ar,
    module_key: workflow.module,
    recurrence: workflow.recurrence,
    starts_on: workflow.starts_on,
    owner_user_id: workflow.owner?.id,
    steps: workflow.steps.map((step) => ({ ...step, title_ar: step.title_ar === step.title ? null : step.title_ar, owner_user_id: String(step.owner?.id ?? '') })),
});

/** What a run of steps can be about, one thing at most. */
const SUBJECTS = ['legal_obligation_id', 'compliance_record_id', 'compliance_requirement_id'];

const countedFrom = (t) => ({ key: 'started_on', type: 'date', label: t('legal.compliance.workflow.countedFrom'), help: t('legal.compliance.workflow.fromToday') });

/**
 * What this time through is for, and the day its steps are counted from. Once one thing is chosen
 * the other two are not asked for.
 *
 * @param {string|null} module the area the workflow belongs to, whose entries and requirements are offered
 */
export function startFields(t, module) {
    const word = (key) => t(`legal.compliance.workflow.${key}`);
    const about = (key, type, label, over = {}) => ({
        key, type, module, label: word(label), wide: true, when: (values) => SUBJECTS.every((other) => other === key || !values[other]), ...over,
    });

    return [
        about('legal_obligation_id', 'duty', 'duty'),
        about('compliance_record_id', 'entry', 'entry', { help: word('entryHelp') }),
        about('compliance_requirement_id', 'requirement', 'requirement'),
        countedFrom(t),
    ];
}

/** Which steps are begun about the entry or the requirement that is on the page. */
export const beginFields = (t) => [
    { key: 'workflow', type: 'workflow', label: t('legal.compliance.workflow.which'), help: t('legal.compliance.workflow.whichHelp'), required: true, wide: true },
    countedFrom(t),
];

export const stepFields = (t) => [{ key: 'note', type: 'note', label: t('legal.compliance.workflow.note') }];

export const stopFields = (t) => [{ key: 'stopped_because', type: 'note', label: t('legal.compliance.workflow.stoppedBecause'), required: true }];

/* ── Names compared with lists ────────────────────────────────────────────────────────── */

export const screeningFields = (t, words) => [
    { key: 'subject_kind', type: 'choice', label: t('legal.compliance.screening.kind'), required: true, options: words.subject_kinds },
    { key: 'subject_label', type: 'text', label: t('legal.compliance.screening.name'), required: true },
];

/** How bad a confirmed party is and how likely, which a person says and nobody works out. */
export const riskFields = (t, words) => [['severity', words.severities], ['likelihood', words.likelihoods]].map(([key, values]) => ({
    key, type: 'choice', label: t(`legal.officer.suggestions.${key}`), required: true, options: values.map((value) => ({ value, label: t(`legal.risk.${key}.${value}`) })),
}));

/** `opensRisk`: whoever decides may record risks, and none is open about this party yet. */
export const matchFields = (t, words, { opensRisk = false } = {}) => [
    { key: 'adjudication', type: 'choice', label: t('legal.compliance.screening.decision'), required: true, wide: true, options: words.adjudications.filter((one) => one.value !== 'pending') },
    ...(opensRisk ? riskFields(t, words).map((field) => ({ ...field, help: t('legal.compliance.screening.forTheRisk'), when: ({ adjudication }) => adjudication === 'confirmed' })) : []),
    { key: 'reason', type: 'note', label: t('legal.compliance.screening.reason'), required: true },
];

export const liftFields = (t) => [{ key: 'reason', type: 'note', label: t('legal.compliance.screening.liftWhy'), required: true }];

export const sanctionsListFields = (t) => [
    { key: 'file', type: 'file', accept: '.csv,.txt', label: t('legal.compliance.screening.file'), help: t('legal.compliance.screening.fileHelp'), required: true },
    { key: 'list_key', type: 'text', label: t('legal.compliance.screening.listKey'), help: t('legal.compliance.screening.listKeyHelp'), required: true },
    { key: 'published_on', type: 'date', label: t('legal.compliance.screening.publishedOn') },
    { key: 'publisher', type: 'text', label: t('legal.compliance.screening.publisherEn'), required: true },
    { key: 'publisher_ar', type: 'text', label: t('legal.compliance.screening.publisherAr') },
];

/* ── What legal work costs ────────────────────────────────────────────────────────────── */

export function costFields(t, words) {
    const word = (key) => t(`legal.compliance.cost.${key}`);

    return [
        { key: 'category', type: 'choice', label: word('category'), required: true, options: words.categories },
        { key: 'state', type: 'choice', label: word('state'), required: true, options: words.states },
        { key: 'amount', type: 'amount', label: word('amount'), required: true },
        { key: 'on_date', type: 'date', label: word('onDate'), required: true },
        { key: 'reference', type: 'text', label: word('reference') },
        { key: 'description', type: 'note', rows: 2, label: word('descriptionEn') },
        { key: 'description_ar', type: 'note', rows: 2, label: word('descriptionAr') },
    ];
}

export const costHeld = (entry) => starting({
    category: entry.category,
    state: entry.state,
    amount: { amount: entry.amount, currency: entry.currency },
    on_date: entry.on_date,
    reference: entry.reference,
    description: entry.description,
    description_ar: entry.description_ar,
});

/** The amount and its currency are two columns there and one thing to a person. */
export const costPayload = ({ amount: written, ...values }) => ({ ...values, amount: written?.amount ?? null, currency: written?.currency ?? null });

/* ── The budget for them ──────────────────────────────────────────────────────────────── */

/** A share of it that leaves time to act, where nobody chose one. */
const WARNED_AT = 80;

export const budgetAmount = (t, called) => ({ key: 'amount', type: 'amount', label: t(`legal.compliance.cost.budget.${called}`), required: true });

/** @param {string|null|undefined} cadence `monthly` where the amount is for each month and not for the year */
export function budgetFields(t, cadence) {
    const word = (key) => t(`legal.compliance.cost.budget.${key}`);

    return [
        budgetAmount(t, cadence === 'monthly' ? 'amountMonthly' : 'amount'),
        { key: 'alert_at_percent', type: 'number', label: word('alert'), help: word('alertHint'), required: true },
        { key: 'note', type: 'note', rows: 2, label: word('note') },
    ];
}

/** @param {object|null} set what is written down already */
export const budgetHeld = (set, currency) => starting({
    amount: { amount: set?.amount ?? '', currency: set?.currency ?? currency },
    alert_at_percent: set?.alert_at_percent ?? WARNED_AT,
    note: set?.note ?? '',
});

export const budgetPayload = ({ amount: written, ...values }) => ({ ...values, amount: written?.amount ?? null, currency_code: written?.currency ?? null });
